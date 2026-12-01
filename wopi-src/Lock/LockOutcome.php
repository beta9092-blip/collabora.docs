<?php

declare(strict_types=1);

namespace A4\WopiHost\Lock;

/**
 * Result of a lock decision.
 * $lockHeader: null = do not send X-WOPI-Lock; '' = send it empty (file unlocked).
 */
final class LockOutcome
{
    private function __construct(
        public readonly int $status,
        public readonly ?string $lockHeader,
        public readonly ?string $failureReason = null,
    ) {
    }

    public static function ok(): self
    {
        return new self(200, null);
    }

    /** 200 with X-WOPI-Lock (GetLock). */
    public static function okWithLock(string $current): self
    {
        return new self(200, $current);
    }

    public static function conflict(string $current, string $reason): self
    {
        return new self(409, $current, $reason);
    }

    public static function badRequest(string $reason): self
    {
        return new self(400, null, $reason);
    }

    public function isOk(): bool
    {
        return $this->status === 200;
    }
}
