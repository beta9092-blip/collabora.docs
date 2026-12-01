<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

/** Builds the one-row lock insert for the portal database dialect. */
final class BitrixLockSql
{
    public static function copyFromLegacy(string $databaseType, string $legacyTable, string $targetTable): string
    {
        $select = " (FILE_ID, LOCK_ID, EXPIRES_AT) SELECT FILE_ID, LOCK_ID, EXPIRES_AT FROM {$legacyTable}";
        if (strtolower($databaseType) === 'pgsql') {
            return 'INSERT INTO ' . $targetTable . $select
                . ' ON CONFLICT (FILE_ID) DO UPDATE SET LOCK_ID = EXCLUDED.LOCK_ID, EXPIRES_AT = EXCLUDED.EXPIRES_AT';
        }

        return 'INSERT INTO ' . $targetTable . $select
            . ' ON DUPLICATE KEY UPDATE LOCK_ID = VALUES(LOCK_ID), EXPIRES_AT = VALUES(EXPIRES_AT)';
    }

    public static function insertIfAbsent(
        string $databaseType,
        string $table,
        string $fileId,
        string $lockId,
        int $expiresAt
    ): string {
        $values = " (FILE_ID, LOCK_ID, EXPIRES_AT) VALUES ({$fileId}, {$lockId}, {$expiresAt})";
        if (strtolower($databaseType) === 'pgsql') {
            return 'INSERT INTO ' . $table . $values . ' ON CONFLICT (FILE_ID) DO NOTHING';
        }

        // Bitrix uses INSERT IGNORE for its non-PostgreSQL installations.
        return 'INSERT IGNORE INTO ' . $table . $values;
    }
}
