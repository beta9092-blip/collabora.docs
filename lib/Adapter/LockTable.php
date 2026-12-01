<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

/**
 * Таблица замков. Интерфейс — чтобы адаптер проверялся без базы портала;
 * боевая реализация BitrixLockTable ходит в `\Bitrix\Main\Application::getConnection()`.
 */
interface LockTable
{
    /** @return array{lockId:string,expiresAt:int}|null */
    public function find(string $fileId): ?array;

    /** Поставить замок, только если сейчас лежит ровно $expected (или ничего при null). */
    public function compareAndSet(string $fileId, ?string $expected, string $new, int $expiresAt, int $now): bool;

    /** Снять замок, только если он ровно $expected. */
    public function release(string $fileId, string $expected, int $now): bool;
}
