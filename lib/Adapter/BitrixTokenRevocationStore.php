<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

use A4\WopiHost\Token\TokenRevocationStore;

/** Portal-wide token deny-list; hashes JTI values before persistence. */
final class BitrixTokenRevocationStore implements TokenRevocationStore
{
    public const TABLE = 'collabora_docs_token_revoke';
    private static bool $ready = false;

    public function revoke(string $jti, int $expiresAtMs): void
    {
        $this->ensureTable();
        $connection = \Bitrix\Main\Application::getConnection();
        $helper = $connection->getSqlHelper();
        $hash = "'" . $helper->forSql(hash('sha256', $jti)) . "'";
        $expiresAt = intdiv($expiresAtMs, 1000);
        $type = strtolower((string) $connection->getType());
        if (str_contains($type, 'mysql')) {
            $sql = 'INSERT INTO ' . self::TABLE . " (JTI_HASH, EXPIRES_AT) VALUES ({$hash}, {$expiresAt}) "
                . 'ON DUPLICATE KEY UPDATE EXPIRES_AT = VALUES(EXPIRES_AT)';
        } elseif (str_contains($type, 'pgsql')) {
            $sql = 'INSERT INTO ' . self::TABLE . " (JTI_HASH, EXPIRES_AT) VALUES ({$hash}, {$expiresAt}) "
                . 'ON CONFLICT (JTI_HASH) DO UPDATE SET EXPIRES_AT = EXCLUDED.EXPIRES_AT';
        } else {
            $connection->queryExecute('DELETE FROM ' . self::TABLE . " WHERE JTI_HASH = {$hash}");
            $sql = 'INSERT INTO ' . self::TABLE . " (JTI_HASH, EXPIRES_AT) VALUES ({$hash}, {$expiresAt})";
        }
        $connection->queryExecute($sql);
        $connection->queryExecute('DELETE FROM ' . self::TABLE . ' WHERE EXPIRES_AT <= ' . time());
    }

    public function isRevoked(string $jti, int $nowMs): bool
    {
        $this->ensureTable();
        $connection = \Bitrix\Main\Application::getConnection();
        $hash = $connection->getSqlHelper()->forSql(hash('sha256', $jti));
        $row = $connection->query(
            'SELECT EXPIRES_AT FROM ' . self::TABLE . " WHERE JTI_HASH = '{$hash}'"
        )->fetch();

        return is_array($row) && (int) ($row['EXPIRES_AT'] ?? 0) > intdiv($nowMs, 1000);
    }

    /** Existing Marketplace installations replace files without calling DoInstall(). */
    private function ensureTable(): void
    {
        if (self::$ready) {
            return;
        }
        $connection = \Bitrix\Main\Application::getConnection();
        if (!$connection->isTableExists(self::TABLE)) {
            try {
                $connection->queryExecute(
                    'CREATE TABLE ' . self::TABLE . ' ('
                    . 'JTI_HASH VARCHAR(64) NOT NULL PRIMARY KEY, '
                    . 'EXPIRES_AT INT NOT NULL'
                    . ')'
                );
                $connection->queryExecute(
                    'CREATE INDEX IX_COLLABORA_DOCS_WOPI_REVOKE_EXP ON ' . self::TABLE . ' (EXPIRES_AT)'
                );
            } catch (\Throwable $error) {
                // Two first requests may race after an update. A duplicate-table error is benign.
                if (!$connection->isTableExists(self::TABLE)) {
                    throw $error;
                }
            }
        }
        self::$ready = true;
    }
}
