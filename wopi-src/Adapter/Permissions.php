<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

/** What the platform allows this user on this file right now. */
final class Permissions
{
    public function __construct(
        public readonly bool $canRead,
        public readonly bool $canWrite = false,
        public readonly bool $canRename = false,
        public readonly bool $canWriteRelative = false,
        public readonly bool $canDelete = false,
    ) {
    }

    public static function none(): self
    {
        return new self(false);
    }

    public static function readOnly(): self
    {
        return new self(true);
    }

    public static function full(): self
    {
        return new self(true, true, true, true, true);
    }
}
