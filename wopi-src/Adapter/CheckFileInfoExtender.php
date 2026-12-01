<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

/**
 * Optional: extra CheckFileInfo properties (breadcrumbs, DLP switches,
 * compatible-editor extensions). The core drops nulls, casts known booleans
 * to real bool and REFUSES to let the extender set capability or permission
 * properties (Supports*, UserCan*, ReadOnly…): those are computed.
 */
interface CheckFileInfoExtender
{
    /** @return array<string, mixed> */
    public function extra(FileInfo $file, UserInfo $user, Permissions $permissions): array;
}
