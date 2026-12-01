<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

/**
 * Права Диска в том виде, в каком их отдаёт портал: читать, менять, удалять,
 * создавать рядом. Переводом в права WOPI занимается DiskPermissionResolver —
 * отдельно, чтобы правило перевода было видно и проверяемо.
 */
final class DiskRights
{
    public function __construct(
        public readonly bool $canRead = false,
        public readonly bool $canEdit = false,
        public readonly bool $canDelete = false,
        public readonly bool $canAddToFolder = false,
        public readonly bool $lockedByOther = false,
    ) {
    }

    public static function none(): self
    {
        return new self();
    }
}
