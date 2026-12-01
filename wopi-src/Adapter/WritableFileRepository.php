<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

use Psr\Http\Message\StreamInterface;
use A4\WopiHost\Adapter\Exception\FileTooLargeException;
use A4\WopiHost\Adapter\Exception\StorageFullException;

/** PutFile. Implementing it turns on SupportsUpdate. */
interface WritableFileRepository extends FileRepository
{
    /**
     * Replace the content atomically: write to a temporary file, check quota /
     * free space, then swap (see Storage\AtomicFileWriter). A failed write must
     * leave the old content intact and throw; never truncate.
     *
     * $body is already buffered by the core (seekable, size known = $size).
     * Record $ctx->editors in the version history.
     *
     * @return FileInfo the file after the write (new version and time)
     * @throws StorageFullException|FileTooLargeException
     */
    public function write(string $fileId, StreamInterface $body, int $size, WriteContext $ctx): FileInfo;
}
