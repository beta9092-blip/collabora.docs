<?php

declare(strict_types=1);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Collabora\Docs\Bitrix\Factory;

http_response_code(204);
header('Cache-Control: no-store');

if (!Loader::includeModule('collabora.docs')) {
    exit;
}
global $USER;
if (!$USER || !$USER->IsAuthorized()) {
    exit;
}

$fileId = (string) ($_GET['id'] ?? '');
$value = (string) ($_POST['access_token'] ?? '');
if ($fileId === '' || $value === '') {
    exit;
}
$codec = Factory::tokens();
$token = $codec->decode($value, $fileId);
if ($token === null || !hash_equals($token->userId, (string) $USER->GetID())) {
    exit;
}
$codec->revoke($token);
