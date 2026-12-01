<?php

declare(strict_types=1);

define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NOT_CHECK_PERMISSIONS', true);
define('DisableEventsCheck', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Nyholm\Psr7\Factory\Psr17Factory;
use Collabora\Docs\Bitrix\Factory;
use A4\WopiHost\Http\SapiBridge;

try {
    if (!Loader::includeModule('collabora.docs')) {
        throw new \RuntimeException('модуль collabora.docs не установлен');
    }
    $http = new Psr17Factory();
    $request = SapiBridge::fromGlobals($http, $http);
    // Расширение нужно, чтобы выбрать редактор (discovery и ключи подписи). Объект Диска читаем
    // только после того, как access_token прошёл проверку подписи, срока и привязки к этому файлу:
    // без действительного токена ответ не зависит от того, существует ли файл и какого он типа.
    $extension = '';
    if (preg_match('#/wopi/files/([^/]+)#', $request->getUri()->getPath(), $match) === 1) {
        $fileId = rawurldecode($match[1]);
        $token = $request->getQueryParams()['access_token'] ?? null;
        if ((!is_string($token) || $token === '')
            && preg_match('/^Bearer\s+(\S+)$/i', $request->getHeaderLine('Authorization'), $bearer) === 1) {
            $token = $bearer[1];
        }
        if (is_string($token) && $token !== '' && Factory::tokens()->decode($token, $fileId) !== null) {
            $file = Factory::gateway()->getFile($fileId);
            $extension = strtolower((string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        }
    }
    $server = Factory::server($extension);
    if (!$server->matches($request)) {
        http_response_code(404);
        exit;
    }

    SapiBridge::emit($server->handle($request));
} catch (\Throwable $error) {
    error_log('[collabora.docs] ' . get_class($error) . ': ' . $error->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'WOPI endpoint error';
}
