<?php

declare(strict_types=1);

namespace A4\WopiHost\Lock;

/** A WOPI lock: an opaque ASCII string (≤ 1024) on ONE file, not owned by a user. */
final class Lock
{
    public function __construct(
        public readonly string $id,
        public readonly \DateTimeImmutable $expiresAt,
    ) {
    }
}
