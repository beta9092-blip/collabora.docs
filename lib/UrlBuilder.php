<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

use A4\WopiHost\Adapter\UrlGenerator;

/**
 * Адреса модуля. Держим их в одном месте, потому что их читают сразу трое:
 * обработчик Диска (куда вести человека), ядро WOPI (какой WOPISrc положить в
 * токен) и страница хоста (куда слать форму в редактор).
 */
final class UrlBuilder implements UrlGenerator
{
    /** Страница хоста: выдаёт токен и отправляет человека в редактор. */
    public function hostPage(string $fileId, string $action = 'edit'): string
    {
        return Options::publicBase() . '/collabora/open.php?id=' . rawurlencode($fileId)
            . '&action=' . rawurlencode($action);
    }

    /** WOPISrc: адрес САМОГО файла у нас, его редактор кладёт в каждый запрос. */
    public function wopiSrc(string $fileId): string
    {
        return Options::publicBase() . '/collabora/wopi/files/' . rawurlencode($fileId);
    }

    /** Куда вернуть человека из редактора: карточка файла в Диске. */
    public function close(string $fileId): string
    {
        return Options::publicBase() . '/docs/file/' . rawurlencode($fileId) . '/';
    }

    /** Same-origin endpoint used by the host page to revoke this editor session. */
    public function sessionEnd(string $fileId): string
    {
        // publicBase is the address reachable from editor containers and may be
        // host.docker.internal. A browser must send the revocation beacon back
        // to the portal origin that served the host page, so keep it relative.
        return '/collabora/session/close.php?id=' . rawurlencode($fileId);
    }

    public function versions(string $fileId): ?string
    {
        return null;
    }

    public function download(string $fileId): ?string
    {
        return null;
    }

    public function publicBaseUrl(): string
    {
        return Options::publicBase();
    }
}
