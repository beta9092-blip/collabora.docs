<?php

declare(strict_types=1);

namespace A4\WopiHost\Lock;

use A4\WopiHost\Support\Clock;
use A4\WopiHost\Support\SystemClock;

/**
 * MS-WOPI lock semantics (research §1.6), on top of an atomic LockStoreInterface.
 *
 *                   | free              | lock == X-WOPI-Lock      | lock != X-WOPI-Lock
 * Lock              | set -> 200        | refresh -> 200           | 409 + current
 * RefreshLock       | 409 + ""          | refresh (30 min) -> 200  | 409 + current
 * Unlock            | 409 + ""          | release -> 200           | 409 + current
 * UnlockAndRelock   | 409 + ""          | OldLock matches -> swap  | 409 + current
 * GetLock           | 200 + ""          | 200 + current            | 200 + current
 * PutFile           | 0-byte file ->200,| write -> 200             | 409 + current
 *                   | else 409 + ""     |                          |
 * RenameFile        | 200               | 200                      | 409 + current
 * DeleteFile        | 200               | 409 + current            | 409 + current
 *
 * Missing/empty X-WOPI-Lock on the lock operations -> 400. Lock ids up to
 * 1024 ASCII characters (SupportsExtendedLockLength). The lock belongs to the
 * FILE: any user with write access who presents the id may unlock it.
 * Races are resolved by the store's compare-and-set; on a lost race the
 * decision is re-evaluated against the new state (bounded retries).
 */
final class LockService
{
    public const MAX_LOCK_LENGTH = 1024;
    public const DEFAULT_TTL_SECONDS = 1800;
    private const ATTEMPTS = 4;

    public function __construct(
        private readonly LockStoreInterface $store,
        private readonly Clock $clock = new SystemClock(),
        private readonly int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
    ) {
    }

    public function current(string $fileId): ?Lock
    {
        return $this->store->get($fileId, $this->clock->now());
    }

    public function lock(string $fileId, ?string $requested): LockOutcome
    {
        if (($bad = self::validate($requested)) !== null) {
            return $bad;
        }
        for ($i = 0; $i < self::ATTEMPTS; ++$i) {
            $now = $this->clock->now();
            $current = $this->store->get($fileId, $now);
            if ($current === null) {
                if ($this->store->compareAndSet($fileId, null, $requested, $this->expiry($now), $now)) {
                    return LockOutcome::ok();
                }
                continue; // somebody locked it meanwhile: re-evaluate
            }
            if ($current->id !== $requested) {
                return LockOutcome::conflict(self::expressible($current->id), 'Locked with another lock id');
            }
            if ($this->store->compareAndSet($fileId, $requested, $requested, $this->expiry($now), $now)) {
                return LockOutcome::ok();
            }
        }

        return $this->conflictNow($fileId, 'Lock state kept changing');
    }

    public function refresh(string $fileId, ?string $requested): LockOutcome
    {
        if (($bad = self::validate($requested)) !== null) {
            return $bad;
        }
        for ($i = 0; $i < self::ATTEMPTS; ++$i) {
            $now = $this->clock->now();
            $current = $this->store->get($fileId, $now);
            if ($current === null) {
                return LockOutcome::conflict('', 'File is not locked');
            }
            if ($current->id !== $requested) {
                return LockOutcome::conflict(self::expressible($current->id), 'Locked with another lock id');
            }
            if ($this->store->compareAndSet($fileId, $requested, $requested, $this->expiry($now), $now)) {
                return LockOutcome::ok();
            }
        }

        return $this->conflictNow($fileId, 'Lock state kept changing');
    }

    public function unlock(string $fileId, ?string $requested): LockOutcome
    {
        if (($bad = self::validate($requested)) !== null) {
            return $bad;
        }
        for ($i = 0; $i < self::ATTEMPTS; ++$i) {
            $now = $this->clock->now();
            $current = $this->store->get($fileId, $now);
            if ($current === null) {
                return LockOutcome::conflict('', 'File is not locked');
            }
            if ($current->id !== $requested) {
                return LockOutcome::conflict(self::expressible($current->id), 'Locked with another lock id');
            }
            if ($this->store->release($fileId, $requested, $now)) {
                return LockOutcome::ok();
            }
        }

        return $this->conflictNow($fileId, 'Lock state kept changing');
    }

    public function unlockAndRelock(string $fileId, ?string $old, ?string $new): LockOutcome
    {
        if (($bad = self::validate($new)) !== null) {
            return $bad;
        }
        if (($bad = self::validate($old)) !== null) {
            return $bad;
        }
        for ($i = 0; $i < self::ATTEMPTS; ++$i) {
            $now = $this->clock->now();
            $current = $this->store->get($fileId, $now);
            if ($current === null) {
                return LockOutcome::conflict('', 'File is not locked');
            }
            if ($current->id !== $old) {
                return LockOutcome::conflict(self::expressible($current->id), 'X-WOPI-OldLock does not match');
            }
            if ($this->store->compareAndSet($fileId, $old, $new, $this->expiry($now), $now)) {
                return LockOutcome::ok();
            }
        }

        return $this->conflictNow($fileId, 'Lock state kept changing');
    }

    public function getLock(string $fileId): LockOutcome
    {
        $current = $this->current($fileId);

        return LockOutcome::okWithLock($current === null ? '' : self::expressible($current->id));
    }

    /**
     * PutFile precondition. $currentSize is the size of the file IN STORAGE
     * (MS: an unlocked file may be written only while it is 0 bytes — editnew).
     */
    public function checkPutFile(string $fileId, ?string $requested, int $currentSize): LockOutcome
    {
        $current = $this->current($fileId);
        if ($current === null) {
            return $currentSize === 0 ? LockOutcome::ok() : LockOutcome::conflict('', 'File is not locked');
        }
        if ($requested === null || $current->id !== $requested) {
            return LockOutcome::conflict(self::expressible($current->id), 'Locked with another lock id');
        }

        return LockOutcome::ok();
    }

    /** RenameFile precondition: free or matching lock. */
    public function checkRename(string $fileId, ?string $requested): LockOutcome
    {
        $current = $this->current($fileId);
        if ($current === null || ($requested !== null && $current->id === $requested)) {
            return LockOutcome::ok();
        }

        return LockOutcome::conflict(self::expressible($current->id), 'Locked with another lock id');
    }

    /** DeleteFile / overwrite by PutRelativeFile: only when free. */
    public function checkUnlocked(string $fileId): LockOutcome
    {
        $current = $this->current($fileId);

        return $current === null ? LockOutcome::ok() : LockOutcome::conflict(self::expressible($current->id), 'File is locked');
    }

    private function conflictNow(string $fileId, string $reason): LockOutcome
    {
        $current = $this->current($fileId);

        return LockOutcome::conflict($current === null ? '' : self::expressible($current->id), $reason);
    }

    private function expiry(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify('+' . $this->ttlSeconds . ' seconds');
    }

    /** @phpstan-assert-if-false string $lock */
    private static function validate(?string $lock): ?LockOutcome
    {
        if ($lock === null || $lock === '') {
            return LockOutcome::badRequest('X-WOPI-Lock is missing or empty');
        }
        if (strlen($lock) > self::MAX_LOCK_LENGTH) {
            return LockOutcome::badRequest('Lock id is longer than 1024 characters');
        }
        if (preg_match('/^[\x20-\x7E]+$/D', $lock) !== 1) {
            return LockOutcome::badRequest('Lock id must be printable ASCII');
        }

        return null;
    }

    /** A lock set outside WOPI that cannot be expressed as a WOPI lock is reported as "". */
    private static function expressible(string $id): string
    {
        return strlen($id) <= self::MAX_LOCK_LENGTH && preg_match('/^[\x20-\x7E]+$/D', $id) === 1 ? $id : '';
    }
}
