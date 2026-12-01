<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

use Psr\Http\Message\StreamInterface;

/**
 * PutRelativeFile ("Save as", "Save a copy"). Without it the core answers
 * 501 and sets UserCanNotWriteRelative=true.
 */
interface RelativeFileRepository extends FileRepository
{
    /** The file with exactly this name next to $fileId (same folder), or null. */
    public function findSibling(string $fileId, string $name): ?FileInfo;

    /**
     * Create (or, with $overwrite, replace) the file $name next to $fileId.
     * $name is already validated and UTF-8. Must be atomic like write().
     */
    public function createRelative(string $fileId, string $name, StreamInterface $body, int $size, bool $overwrite, WriteContext $ctx): FileInfo;
}
