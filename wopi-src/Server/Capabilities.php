<?php

declare(strict_types=1);

namespace A4\WopiHost\Server;

use A4\WopiHost\Adapter\DeletableFileRepository;
use A4\WopiHost\Adapter\FileRepository;
use A4\WopiHost\Adapter\Permissions;
use A4\WopiHost\Adapter\RelativeFileRepository;
use A4\WopiHost\Adapter\RenamableFileRepository;
use A4\WopiHost\Adapter\WritableFileRepository;
use A4\WopiHost\Lock\LockStoreInterface;

/**
 * ONE place that decides both the CheckFileInfo hint and the enforcement,
 * so they cannot drift apart (the ILIAS / Nextcloud lesson).
 * Host capabilities come from what the adapter really implements.
 */
final class Capabilities
{
    public readonly bool $update;
    public readonly bool $relative;
    public readonly bool $rename;
    public readonly bool $delete;
    public readonly bool $locks;

    public function __construct(FileRepository $files, ?LockStoreInterface $locks)
    {
        $this->update = $files instanceof WritableFileRepository;
        $this->relative = $files instanceof RelativeFileRepository;
        $this->rename = $files instanceof RenamableFileRepository;
        $this->delete = $files instanceof DeletableFileRepository;
        $this->locks = $locks !== null;
    }

    public function userCanWrite(Permissions $p): bool
    {
        return $this->update && $p->canRead && $p->canWrite;
    }

    public function userCanRename(Permissions $p): bool
    {
        return $this->rename && $p->canRead && $p->canWrite && $p->canRename;
    }

    public function userCanWriteRelative(Permissions $p): bool
    {
        return $this->relative && $p->canRead && $p->canWriteRelative;
    }

    public function userCanDelete(Permissions $p): bool
    {
        return $this->delete && $p->canRead && $p->canDelete;
    }

    /** Lock operations need write access: they exist to guard edits. */
    public function userCanLock(Permissions $p): bool
    {
        return $this->locks && $this->userCanWrite($p);
    }
}
