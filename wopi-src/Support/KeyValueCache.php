<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/**
 * Small string cache for discovery. Must survive between requests (PHP-FPM
 * does not keep memory), so adapters back it with the platform cache or DB.
 *
 * NEVER use it for locks: a cache may evict at any moment (wopi-lib#21).
 */
interface KeyValueCache
{
    public function get(string $key): ?string;

    public function set(string $key, string $value, int $ttlSeconds): void;

    public function delete(string $key): void;
}
