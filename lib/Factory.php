<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

use Nyholm\Psr7\Factory\Psr17Factory;
use Collabora\Docs\Bitrix\Adapter\BitrixDiskGateway;
use Collabora\Docs\Bitrix\Adapter\BitrixLockTable;
use Collabora\Docs\Bitrix\Adapter\BitrixTokenRevocationStore;
use Collabora\Docs\Bitrix\Adapter\DiskFileRepository;
use Collabora\Docs\Bitrix\Adapter\DiskGateway;
use Collabora\Docs\Bitrix\Adapter\DiskLockStore;
use Collabora\Docs\Bitrix\Adapter\DiskPermissionResolver;
use Collabora\Docs\Bitrix\Adapter\DiskUserDirectory;
use A4\WopiHost\Discovery\DiscoveryClient;
use A4\WopiHost\Server\ProofMode;
use A4\WopiHost\Server\WopiConfig;
use A4\WopiHost\Server\WopiServer;
use A4\WopiHost\Support\FilesystemCache;
use A4\WopiHost\Support\SystemClock;
use A4\WopiHost\Token\TokenCodec;

final class Factory
{
    private static ?DiskGateway $gateway = null;

    public static function setGateway(DiskGateway $gateway): void
    {
        self::$gateway = $gateway;
    }

    public static function gateway(): DiskGateway
    {
        return self::$gateway ??= new BitrixDiskGateway();
    }

    public static function tokens(): TokenCodec
    {
        $keys = Secrets::tokenKeys();

        return new TokenCodec(
            $keys['keys'],
            $keys['activeKid'],
            new SystemClock(),
            TokenCodec::DEFAULT_TTL_SECONDS,
            new BitrixTokenRevocationStore(),
        );
    }

    public static function discovery(string $extension = ''): DiscoveryClient
    {
        $url = Options::discoveryUrlFor($extension);
        if ($url === '') {
            throw new \RuntimeException('модуль не настроен: не указан адрес Collabora Online discovery');
        }

        return new DiscoveryClient(
            $url,
            new FilesystemCache(self::cacheDirectory(), new SystemClock()),
            clock: new SystemClock(),
        );
    }

    /**
     * Кэш discovery — внутри сайта (/bitrix/cache), а не в общем системном /tmp:
     * в общей временной папке другой пользователь сервера мог бы заранее создать каталог
     * и подложить поддельный discovery (адрес редактора и ключи проверки подписи).
     */
    private static function cacheDirectory(): string
    {
        $root = rtrim((string) \Bitrix\Main\Application::getDocumentRoot(), '/\\');
        $personal = defined('BX_PERSONAL_ROOT') ? (string) BX_PERSONAL_ROOT : '/bitrix';

        return $root . $personal . '/cache/collabora.docs';
    }

    public static function server(string $extension = ''): WopiServer
    {
        $http = new Psr17Factory();
        $gateway = self::gateway();
        $discovery = self::discovery($extension);

        return new WopiServer(
            files: new DiskFileRepository($gateway),
            permissions: new DiskPermissionResolver($gateway),
            users: new DiskUserDirectory($gateway),
            urls: new UrlBuilder(),
            tokens: self::tokens(),
            responses: $http,
            streams: $http,
            config: new WopiConfig(
                // Подпись проверяется для всех файлов одинаково; отключить её может только администратор
                // явной настройкой «Проверять подписи запросов редактора» — не тип файла из адреса.
                proofMode: Options::verifyProof() ? ProofMode::Required : ProofMode::Off,
            ),
            locks: new DiskLockStore(new BitrixLockTable()),
            discovery: $discovery,
            clock: new SystemClock(),
        );
    }
}
