<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

/** DeleteFile (optional; Office for the web does not need it). Turns on SupportsDeleteFile. */
interface DeletableFileRepository extends FileRepository
{
    public function delete(string $fileId): void;
}
