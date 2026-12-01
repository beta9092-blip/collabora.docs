<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Adapter;

/**
 * Единственное место, где модуль разговаривает с Диском Битрикса.
 *
 * Зачем интерфейс: портал в тестах не поднять, а проверять адаптер надо. Всё
 * общение сведено к пяти вопросам, у каждого из которых есть заглушка в
 * tests/Doubles/FakeDisk.php и боевая реализация BitrixDiskGateway.
 */
interface DiskGateway
{
    /**
     * @return array{id:string,name:string,size:int,versionId:string,updatedAt:int,ownerId:string,
     *               folderName?:string,folderUrl?:string}|null
     */
    public function getFile(string $fileId): ?array;

    /** @return resource|null поток содержимого ТЕКУЩЕЙ версии */
    public function openContent(string $fileId);

    /**
     * Новая версия объекта Диска от имени человека.
     * @param resource|\Psr\Http\Message\StreamInterface $body
     * @return string идентификатор новой версии
     */
    public function addVersion(string $fileId, $body, int $size, string $platformUserId): string;

    /** Права человека на объект, как их считает сам Диск. */
    public function rights(string $platformUserId, string $fileId): DiskRights;

    /** @return array{id:string,name:string,email?:string,avatarUrl?:string,isAdmin?:bool}|null */
    public function user(string $platformUserId): ?array;
}
