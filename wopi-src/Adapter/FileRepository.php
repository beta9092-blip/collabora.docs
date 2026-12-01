<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

use Psr\Http\Message\StreamInterface;

/**
 * Read side of the platform storage. The minimum for profile V.
 *
 * Write abilities are separate interfaces (WritableFileRepository and friends):
 * the core derives SupportsUpdate / SupportsRename / SupportsDeleteFile /
 * UserCanNotWriteRelative from which of them the adapter implements, so the
 * CheckFileInfo hint can never promise what the adapter cannot do.
 */
interface FileRepository
{
    /** null -> 404 */
    public function find(string $fileId): ?FileInfo;

    /**
     * Content stream for GetFile. Return a PSR-7 stream or a readable resource;
     * the core streams it out and never loads it into memory.
     *
     * @return StreamInterface|resource
     */
    public function open(string $fileId);
}
