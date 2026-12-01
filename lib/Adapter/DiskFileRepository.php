<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

use A4\WopiHost\Adapter\Exception\FileTooLargeException;
use A4\WopiHost\Adapter\FileInfo;
use A4\WopiHost\Adapter\FileRepository;
use A4\WopiHost\Adapter\WriteContext;
use A4\WopiHost\Adapter\WritableFileRepository;

/**
 * «Диск» Битрикс24 как хранилище файлов для ядра WOPI.
 *
 * ЗАЧЕМ ОТДЕЛЬНЫЙ СЛОЙ. Ядро ничего не знает про Битрикс: оно просит файл по
 * идентификатору, читает поток и пишет новую версию. Вся кухня Диска —
 * объекты, версии, права, замки — живёт здесь, и только здесь.
 *
 * ГРАНИЦА ВЕРСИЙ. Каждый PutFile — НОВАЯ ВЕРСИЯ объекта Диска, а не подмена
 * содержимого: у Диска на версиях держатся история, восстановление и
 * подписки. Версию WOPI берём из идентификатора версии Диска, поэтому
 * X-WOPI-ItemVersion меняется ровно тогда, когда у файла появляется новая
 * версия — и ни раньше, ни позже.
 *
 * СВЯЗЬ С БИТРИКСОМ вынесена в DiskGateway: в бою это тонкая обёртка над
 * \Bitrix\Disk\File, в тестах — заглушка. Так модуль проверяется без портала.
 */
final class DiskFileRepository implements FileRepository, WritableFileRepository
{
    public function __construct(
        private readonly DiskGateway $disk,
        private readonly int $maxUploadBytes = 104_857_600,
    ) {
    }

    public function find(string $fileId): ?FileInfo
    {
        $объект = $this->disk->getFile($fileId);
        if ($объект === null) {
            return null;
        }

        return new FileInfo(
            id: (string) $объект['id'],
            baseName: (string) $объект['name'],
            size: (int) $объект['size'],
            // Версия объекта Диска. Пустой она не бывает: у только что
            // созданного файла это идентификатор первой версии.
            version: (string) $объект['versionId'],
            lastModified: new \DateTimeImmutable('@' . (int) $объект['updatedAt'], new \DateTimeZone('UTC')),
            ownerId: (string) $объект['ownerId'],
            folderName: isset($объект['folderName']) ? (string) $объект['folderName'] : null,
            folderUrl: isset($объект['folderUrl']) ? (string) $объект['folderUrl'] : null,
        );
    }

    /** @return resource */
    public function open(string $fileId)
    {
        $поток = $this->disk->openContent($fileId);
        if ($поток === null) {
            throw new \RuntimeException("файл Диска {$fileId} не открывается на чтение");
        }

        return $поток;
    }

    public function write(string $fileId, $body, int $size, WriteContext $ctx): FileInfo
    {
        if ($size > $this->maxUploadBytes) {
            throw new FileTooLargeException("правка {$size} Б больше предела {$this->maxUploadBytes} Б");
        }

        // Новая версия — от имени того, кто правит, а не от имени модуля:
        // в истории Диска должен стоять человек, иначе «кто менял» врёт.
        $версия = $this->disk->addVersion($fileId, $body, $size, $ctx->platformUserId);
        $после = $this->find($fileId);
        if ($после === null) {
            throw new \RuntimeException("файл Диска {$fileId} исчез сразу после записи версии {$версия}");
        }

        return $после;
    }
}
