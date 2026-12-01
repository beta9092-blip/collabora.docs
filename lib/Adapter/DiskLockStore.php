<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

use A4\WopiHost\Lock\Lock;
use A4\WopiHost\Lock\LockStoreInterface;

/**
 * Замки WOPI в своей таблице портала (`collabora_docs_lock`).
 *
 * ПОЧЕМУ НЕ ЗАМОК ДИСКА. У Диска свой замок — «файл редактируется», он живёт
 * по своим правилам и снимается портальным интерфейсом. Замок WOPI — про
 * другое: он держит ПРАВО ЗАПИСИ за конкретным клиентом и обязан вести себя
 * ровно по букве протокола (совпадение идентификатора, продление, освобождение
 * по сроку). Смешивать их — значит сломать одно из двух. Поэтому замок WOPI
 * хранится отдельно, а замок Диска проверяется правами (см.
 * DiskPermissionResolver: чужой замок Диска снимает право записи).
 *
 * ВСЁ ЧЕРЕЗ УСЛОВНУЮ ЗАПИСЬ. Ставим и снимаем замок только сравнением с тем,
 * что лежит: два редактора, пришедшие в одну миллисекунду, не должны оба
 * получить «замок мой».
 */
final class DiskLockStore implements LockStoreInterface
{
    public function __construct(private readonly LockTable $table)
    {
    }

    public function get(string $fileId, \DateTimeImmutable $now): ?Lock
    {
        $строка = $this->table->find($fileId);
        if ($строка === null) {
            return null;
        }
        if ($строка['expiresAt'] <= $now->getTimestamp()) {
            // Просроченный замок — это отсутствие замка, а не «чужой».
            return null;
        }

        return new Lock($строка['lockId'], (new \DateTimeImmutable('@' . $строка['expiresAt']))->setTimezone(new \DateTimeZone('UTC')));
    }

    public function compareAndSet(
        string $fileId,
        ?string $expected,
        string $new,
        \DateTimeImmutable $expiresAt,
        \DateTimeImmutable $now
    ): bool {
        return $this->table->compareAndSet($fileId, $expected, $new, $expiresAt->getTimestamp(), $now->getTimestamp());
    }

    public function release(string $fileId, string $expected, \DateTimeImmutable $now): bool
    {
        return $this->table->release($fileId, $expected, $now->getTimestamp());
    }
}
