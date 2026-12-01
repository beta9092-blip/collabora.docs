<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

interface UserDirectory
{
    /** null (user deleted or disabled) -> 401 */
    public function get(string $platformUserId): ?UserInfo;
}
