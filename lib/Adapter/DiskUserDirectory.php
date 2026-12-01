<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

use A4\WopiHost\Adapter\UserDirectory;
use A4\WopiHost\Adapter\UserInfo;

/**
 * Кто правит книгу — именем портала, а не «пользователь 42».
 *
 * Аватарку отдаём только подписанным или публичным адресом: редактор грузит её
 * БЕЗ кук портала, и ссылка «как в интранете» там просто не откроется.
 */
final class DiskUserDirectory implements UserDirectory
{
    public function __construct(private readonly DiskGateway $disk)
    {
    }

    public function get(string $platformUserId): ?UserInfo
    {
        $ч = $this->disk->user($platformUserId);
        if ($ч === null) {
            return null;
        }

        return new UserInfo(
            wopiUserId: (string) $ч['id'],
            friendlyName: trim((string) $ч['name']) !== '' ? (string) $ч['name'] : 'ID ' . $ч['id'],
            email: isset($ч['email']) && $ч['email'] !== '' ? (string) $ч['email'] : null,
            avatarUrl: isset($ч['avatarUrl']) && $ч['avatarUrl'] !== '' ? (string) $ч['avatarUrl'] : null,
            isAnonymous: false,
            isAdmin: (bool) ($ч['isAdmin'] ?? false),
        );
    }
}
