<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

/**
 * Everything CheckFileInfo is built from. The adapter fills it from platform data.
 *
 * Rules the adapter must keep (the Conformance suite checks them):
 * - $id never changes on edit, rename or move and is the same for all users;
 * - $version is a string that changes on every content change and never repeats
 *   for this file (a counter or a hash plus counter, not the mtime in seconds);
 * - $lastModified is UTC with microseconds where the storage has them;
 * - $ownerId is the platform owner id; the core maps it to A-Z0-9 if needed.
 */
final class FileInfo
{
    public readonly string $extension;

    public function __construct(
        public readonly string $id,
        public readonly string $baseName,
        public readonly int $size,
        public readonly string $version,
        public readonly \DateTimeImmutable $lastModified,
        public readonly string $ownerId,
        ?string $extension = null,
        public readonly ?string $sha256Base64 = null,
        public readonly ?string $folderName = null,
        public readonly ?string $folderUrl = null,
    ) {
        if ($version === '') {
            throw new \InvalidArgumentException('FileInfo.version must be a non-empty string');
        }
        if ($size < 0) {
            throw new \InvalidArgumentException('FileInfo.size must be >= 0');
        }
        if ($extension === null) {
            $dot = strrpos($baseName, '.');
            $extension = $dot === false ? '' : substr($baseName, $dot);
        }
        if ($extension !== '' && $extension[0] !== '.') {
            $extension = '.' . $extension;
        }
        $this->extension = $extension;
    }
}
