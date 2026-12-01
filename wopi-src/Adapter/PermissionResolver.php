<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

/**
 * Live permission check. Called on EVERY WOPI request: the token only says
 * who and which file; whether the person may still write is asked here, so a
 * right revoked mid-session takes effect on the next save.
 */
interface PermissionResolver
{
    public function resolve(string $platformUserId, string $fileId): Permissions;
}
