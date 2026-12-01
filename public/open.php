<?php

declare(strict_types=1);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Collabora\Docs\Bitrix\Factory;
use Collabora\Docs\Bitrix\OpenPageFailure;
use Collabora\Docs\Bitrix\UrlBuilder;
use A4\WopiHost\Discovery\ActionUrlBuilder;
use A4\WopiHost\HostPage\HostPageOptions;
use A4\WopiHost\HostPage\HostPageRenderer;

$respond = static function (int $status, string $text): never {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $text;
    exit;
};

try {
    if (!Loader::includeModule('collabora.docs')) {
        $respond(503, 'Модуль Collabora Online для Диска не установлен.');
    }

    global $USER;
    if (!$USER || !$USER->IsAuthorized()) {
        $respond(401, 'Войдите в портал и откройте файл заново.');
    }

    $fileId = (string) ($_GET['id'] ?? '');
    $action = ($_GET['action'] ?? 'edit') === 'view' ? 'view' : 'edit';
    $file = $fileId === '' ? null : Factory::gateway()->getFile($fileId);
    $rights = $file === null
        ? \Collabora\Docs\Bitrix\Adapter\DiskRights::none()
        : Factory::gateway()->rights((string) $USER->GetID(), $fileId);
    if ($file === null || !$rights->canRead) {
        // Одинаковый ответ для «файла нет» и «нет доступа»: страница не должна выдавать,
        // существует ли чужой файл (так же поступает и ядро WOPI).
        $respond(404, 'Файл не найден или у вашей учётной записи нет к нему доступа.');
    }
    $canWrite = $action === 'edit' && $rights->canEdit && !$rights->lockedByOther;

    $extension = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if ($extension === 'pdf') {
        $pdfUrl = (new UrlBuilder())->hostPage($fileId, 'view') . '&raw=1';
        if (($_GET['raw'] ?? '') === '1') {
            \Collabora\Docs\Bitrix\PdfStream::send($fileId, $file);
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo \Collabora\Docs\Bitrix\PdfStream::viewerPage($pdfUrl, (string) $file['name']);
        exit;
    }

    $discovery = Factory::discovery($extension)->get();
    $discoveryAction = $canWrite ? $discovery->find($extension, 'edit') : null;
    if ($discoveryAction === null) {
        $canWrite = false;
        $discoveryAction = $discovery->find($extension, 'view')
            ?? $discovery->find($extension, 'edit');
    }
    if ($discoveryAction === null) {
        $respond(415, 'Этот тип файла редакторы не открывают: .' . $extension);
    }
    $token = Factory::tokens()->issue((string) $USER->GetID(), $fileId, $canWrite);
    $urls = new UrlBuilder();
    $officeLocale = 'ru-RU';
    $canOpenEdit = $action === 'view'
        && $rights->canEdit
        && !$rights->lockedByOther
        && $discovery->find($extension, 'edit') !== null;
    $editUrl = $canOpenEdit ? $urls->hostPage($fileId, 'edit') : null;
    $actionUrl = (new ActionUrlBuilder())->build(
        $discoveryAction->urlsrc,
        $urls->wopiSrc($fileId),
    ) . '&lang=' . rawurlencode($officeLocale);
    $page = (new HostPageRenderer())->render(new HostPageOptions(
        actionUrl: $actionUrl,
        accessToken: $token->value,
        accessTokenTtl: $token->ttl(),
        title: (string) $file['name'],
        closeUrl: $urls->close($fileId),
        sessionEndUrl: $urls->sessionEnd($fileId),
        allowModals: true,
        lang: $officeLocale,
        editUrl: $editUrl,
    ));
} catch (\Throwable $error) {
    error_log('[collabora.docs] ' . get_class($error) . ': ' . $error->getMessage());
    $respond(502, OpenPageFailure::editorUnavailable($error));
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo $page->html;
