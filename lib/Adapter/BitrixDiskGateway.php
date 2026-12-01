<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

final class BitrixDiskGateway implements DiskGateway
{
    public function getFile(string $fileId): ?array
    {
        $file = \Bitrix\Disk\File::loadById((int) $fileId, ['STORAGE']);
        if ($file === null) {
            return null;
        }
        $folder = $file->getParent();

        return [
            'id' => (string) $file->getId(),
            'name' => (string) $file->getName(),
            'size' => (int) $file->getSize(),
            'versionId' => (string) ($file->getFileId() ?: $file->getId()),
            'updatedAt' => $file->getUpdateTime()?->getTimestamp() ?? time(),
            'ownerId' => (string) $file->getCreatedBy(),
            'folderName' => $folder ? (string) $folder->getName() : null,
            'folderUrl' => $folder
                ? (string) \Bitrix\Disk\Driver::getInstance()->getUrlManager()->getPathFolderList($folder)
                : null,
        ];
    }

    public function openContent(string $fileId)
    {
        $file = \Bitrix\Disk\File::loadById((int) $fileId);
        if ($file === null) {
            return null;
        }
        $path = \CFile::GetPath($file->getFileId());
        if (!is_string($path) || $path === '') {
            return null;
        }

        return @fopen($_SERVER['DOCUMENT_ROOT'] . $path, 'rb') ?: null;
    }

    public function addVersion(string $fileId, $body, int $size, string $platformUserId): string
    {
        $file = \Bitrix\Disk\File::loadById((int) $fileId);
        if ($file === null) {
            throw new \RuntimeException("файл Диска {$fileId} исчез до записи версии");
        }

        $temporary = tempnam(sys_get_temp_dir(), 'collabora-wopi-');
        if ($temporary === false) {
            throw new \RuntimeException('не удалось создать временный файл');
        }
        try {
            $target = fopen($temporary, 'wb');
            if ($target === false) {
                throw new \RuntimeException('не удалось открыть временный файл');
            }
            $source = is_resource($body) ? $body : $body->detach();
            stream_copy_to_stream($source, $target);
            fclose($target);

            $description = \CFile::MakeFileArray($temporary);
            $description['name'] = $file->getName();
            $description['MODULE_ID'] = \Bitrix\Disk\Driver::INTERNAL_MODULE_ID;
            $storedId = \CFile::SaveFile($description, \Bitrix\Disk\Driver::INTERNAL_MODULE_ID, true, true);
            if (!$storedId) {
                throw new \RuntimeException('Диск не сохранил содержимое новой версии');
            }
            $version = $file->addVersion([
                'ID' => $storedId,
                'FILE_SIZE' => (int) ($description['size'] ?? $size),
            ], (int) $platformUserId, true);
            if (!$version) {
                \CFile::Delete($storedId);
                throw new \RuntimeException('Диск не принял новую версию');
            }

            return (string) (is_object($version) ? $version->getId() : $version);
        } finally {
            @unlink($temporary);
        }
    }

    public function rights(string $platformUserId, string $fileId): DiskRights
    {
        $file = \Bitrix\Disk\File::loadById((int) $fileId, ['STORAGE']);
        if ($file === null || $file->getStorage() === null) {
            return DiskRights::none();
        }
        $userId = (int) $platformUserId;
        $security = $file->getStorage()->getSecurityContext($userId);
        $folder = $file->getParent();
        $lock = $file->getLock();

        return new DiskRights(
            canRead: $file->canRead($security),
            canEdit: $file->canUpdate($security),
            canDelete: $file->canDelete($security),
            canAddToFolder: $folder !== null && $folder->canAdd($security),
            lockedByOther: $lock !== null && (int) $lock->getCreatedBy() !== $userId,
        );
    }

    public function user(string $platformUserId): ?array
    {
        // Только активная учётная запись: деактивированный после выдачи токена пользователь
        // получает 401 на следующем же запросе (интерфейс UserDirectory: null -> 401).
        $row = \Bitrix\Main\UserTable::getRow([
            'select' => ['ID', 'NAME', 'LAST_NAME', 'LOGIN', 'EMAIL', 'ACTIVE'],
            'filter' => ['=ID' => (int) $platformUserId, '=ACTIVE' => 'Y'],
        ]);
        if (!is_array($row)) {
            return null;
        }
        $name = trim(((string) ($row['NAME'] ?? '')) . ' ' . ((string) ($row['LAST_NAME'] ?? '')));

        return [
            'id' => (string) $row['ID'],
            'name' => $name !== '' ? $name : (string) $row['LOGIN'],
            'email' => (string) ($row['EMAIL'] ?? ''),
            'avatarUrl' => '',
            'isAdmin' => false,
        ];
    }
}
