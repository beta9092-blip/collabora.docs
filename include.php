<?php

declare(strict_types=1);

$moduleRoot = __DIR__;
$moduleAutoload = [
    'Collabora\\Docs\\Bitrix\\' => $moduleRoot . '/lib/',
    'A4\\WopiHost\\' => $moduleRoot . '/wopi-src/',
    'Psr\\Http\\Message\\' => [
        $moduleRoot . '/vendor-dev/http-message/src/',
        $moduleRoot . '/vendor-dev/http-factory/src/',
    ],
    'Psr\\Http\\Server\\' => $moduleRoot . '/vendor-dev/http-server-handler/src/',
    'Nyholm\\Psr7\\' => $moduleRoot . '/vendor-dev/psr7/src/',
];

spl_autoload_register(static function (string $class) use ($moduleAutoload): void {
    foreach ($moduleAutoload as $prefix => $directories) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        foreach ((array) $directories as $directory) {
            $file = $directory . $relative;
            if (is_file($file)) {
                require_once $file;

                return;
            }
        }
    }
});

