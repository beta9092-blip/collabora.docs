<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

/**
 * Замки в базе портала. Условная запись делается ОДНИМ запросом на каждый
 * случай, а не «прочитали — подумали — записали»: между чтением и записью
 * успевает вклиниться второй редактор, и оба уверены, что замок их.
 */
final class BitrixLockTable implements LockTable
{
    public const TABLE = 'collabora_docs_lock';

    public function find(string $fileId): ?array
    {
        $c = \Bitrix\Main\Application::getConnection();
        $строка = $c->query(
            'SELECT LOCK_ID, EXPIRES_AT FROM ' . self::TABLE . " WHERE FILE_ID = '" . $c->getSqlHelper()->forSql($fileId) . "'"
        )->fetch();

        return $строка === false || $строка === null
            ? null
            : ['lockId' => (string) $строка['LOCK_ID'], 'expiresAt' => (int) $строка['EXPIRES_AT']];
    }

    public function compareAndSet(string $fileId, ?string $expected, string $new, int $expiresAt, int $now): bool
    {
        $c = $this->conn();
        $h = $c->getSqlHelper();
        $f = "'" . $h->forSql($fileId) . "'";
        $n = "'" . $h->forSql($new) . "'";

        if ($expected === null) {
            // Свободно или просрочено — занимаем. Вставка с уникальным ключом
            // по FILE_ID: если строка уже есть, вставка не пройдёт, и мы
            // честно пробуем обновить просроченную.
            $c->queryExecute(BitrixLockSql::insertIfAbsent(
                (string) $c->getType(),
                self::TABLE,
                $f,
                $n,
                $expiresAt
            ));
            if ($c->getAffectedRowsCount() > 0) {
                return true;
            }

            return $this->обновить("FILE_ID = {$f} AND EXPIRES_AT <= {$now}", $n, $expiresAt);
        }

        $e = "'" . $h->forSql($expected) . "'";

        return $this->обновить("FILE_ID = {$f} AND LOCK_ID = {$e} AND EXPIRES_AT > {$now}", $n, $expiresAt);
    }

    public function release(string $fileId, string $expected, int $now): bool
    {
        $c = $this->conn();
        $h = $c->getSqlHelper();
        $c->queryExecute(
            'DELETE FROM ' . self::TABLE . " WHERE FILE_ID = '" . $h->forSql($fileId) . "'"
            . " AND LOCK_ID = '" . $h->forSql($expected) . "' AND EXPIRES_AT > {$now}"
        );

        return $c->getAffectedRowsCount() > 0;
    }

    private function обновить(string $условие, string $новый, int $срок): bool
    {
        $c = $this->conn();
        $c->queryExecute('UPDATE ' . self::TABLE . " SET LOCK_ID = {$новый}, EXPIRES_AT = {$срок} WHERE {$условие}");

        return $c->getAffectedRowsCount() > 0;
    }

    private function conn(): \Bitrix\Main\DB\Connection
    {
        return \Bitrix\Main\Application::getConnection();
    }
}
