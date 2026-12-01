<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

use A4\WopiHost\Adapter\Exception\InvalidFileNameException;

/** RenameFile. Implementing it turns on SupportsRename. */
interface RenamableFileRepository extends FileRepository
{
    /**
     * Rename WITHOUT changing the file id. $newStem has no extension; the
     * extension stays. If the name is taken, pick a close free one.
     *
     * @return string the final name without extension
     * @throws InvalidFileNameException when no acceptable name can be made
     */
    public function rename(string $fileId, string $newStem): string;
}
