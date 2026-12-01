<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

use A4\WopiHost\Adapter\PermissionResolver;
use A4\WopiHost\Adapter\Permissions;

/**
 * Права Диска → права WOPI. Правило записано здесь целиком, потому что именно
 * на нём держится обещание «файл живёт по правам портала, а не по правам
 * редактора».
 *
 * ЗАМОК ДИСКА СИЛЬНЕЕ ПРАВА. Если объект заперт другим человеком, право на
 * запись снимается, даже когда портал его даёт: иначе два редактора начнут
 * писать версии поверх друг друга, и история Диска перестанет быть историей.
 */
final class DiskPermissionResolver implements PermissionResolver
{
    public function __construct(private readonly DiskGateway $disk)
    {
    }

    public function resolve(string $platformUserId, string $fileId): Permissions
    {
        $п = $this->disk->rights($platformUserId, $fileId);
        if (!$п->canRead) {
            return Permissions::none();
        }
        if (!$п->canEdit || $п->lockedByOther) {
            return Permissions::readOnly();
        }

        return new Permissions(
            canRead: true,
            canWrite: true,
            // Переименование и «сохранить как» — это правка ПАПКИ, а не файла:
            // без права добавлять в папку их обещать нельзя.
            canRename: $п->canAddToFolder,
            canWriteRelative: $п->canAddToFolder,
            canDelete: $п->canDelete,
        );
    }
}
