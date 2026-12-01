<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/**
 * OwnerId and UserId may contain only A-Z, a-z, 0-9 (MS CheckFileInfo).
 * A platform id like "domain\user", an e-mail or a UUID with dashes is mapped
 * to a stable hash instead of being sent as is.
 */
final class WopiId
{
    public static function isValid(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9]{1,128}$/D', $id) === 1;
    }

    public static function fromPlatformId(string $platformId): string
    {
        if (self::isValid($platformId)) {
            return $platformId;
        }

        return 'u' . substr(hash('sha256', 'wopi-user-id:' . $platformId), 0, 40);
    }
}
