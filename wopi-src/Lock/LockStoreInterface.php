<?php

declare(strict_types=1);

namespace A4\WopiHost\Lock;

/**
 * Storage of lock ids. The SEMANTICS (the §1.6 table) live in LockService;
 * the store only has to be atomic and durable.
 *
 * Default: a SQL table in the platform DB (PdoLockStore). A cache, APCu or
 * a PSR-6 pool is FORBIDDEN here: eviction silently drops a lock.
 *
 * Lock ids are compared byte-exactly (case-sensitive): mind MySQL collations.
 * Compared with the §4.3 sketch, compareAndSet/release also take $now so the
 * store can treat an expired row as "free" without its own clock.
 */
interface LockStoreInterface
{
    /** Current lock or null when free or expired at $now. */
    public function get(string $fileId, \DateTimeImmutable $now): ?Lock;

    /**
     * Atomically set lock $new (until $expiresAt) iff the current lock is
     * $expected; $expected === null means "free or expired at $now".
     * Setting $new == $expected with a later expiry is a refresh.
     */
    public function compareAndSet(string $fileId, ?string $expected, string $new, \DateTimeImmutable $expiresAt, \DateTimeImmutable $now): bool;

    /** Atomically remove the lock iff it is $expected and not expired. */
    public function release(string $fileId, string $expected, \DateTimeImmutable $now): bool;
}
