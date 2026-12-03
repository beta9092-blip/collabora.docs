<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

/**
 * Настройки модуля:
 *   · единый адрес Collabora Online discovery,
 *   · проверять ли подписи (proof keys),
 *   · публичный адрес портала (для WOPISrc, когда за портал говорит прокси),
 *   · показывать ли в меню Диска только Collabora Online.
 */
final class Options
{
    public const MODULE_ID = 'collabora.docs';
    public const DEFAULT_DISCOVERY_URL = 'https://collabora.example.com/hosting/discovery';
    private const DISK_DOCUMENTS_ENABLED_BEFORE_ONLY_COLLABORA = 'disk_documents_enabled_before_only_collabora';

    public static function discoveryUrl(): string
    {
        return trim((string) \Bitrix\Main\Config\Option::get(
            self::MODULE_ID,
            'discovery_url',
            self::DEFAULT_DISCOVERY_URL
        ));
    }

    public static function discoveryUrlFor(string $_extension): string
    {
        return self::discoveryUrl();
    }

    /** Скрыть штатные и сторонние альтернативы Collabora в меню Диска. */
    public static function onlyCollaboraInMenu(): bool
    {
        return \Bitrix\Main\Config\Option::get(self::MODULE_ID, 'only_collabora_in_menu', 'N') === 'Y';
    }

    public static function updateOnlyCollaboraInMenu(bool $enabled): void
    {
        $previousValue = \Bitrix\Main\Config\Option::get(
            self::MODULE_ID,
            self::DISK_DOCUMENTS_ENABLED_BEFORE_ONLY_COLLABORA,
            ''
        );

        if ($enabled) {
            if ($previousValue === '') {
                $previousValue = \Bitrix\Main\Config\Option::get('disk', 'documents_enabled', 'Y');
                \Bitrix\Main\Config\Option::set(
                    self::MODULE_ID,
                    self::DISK_DOCUMENTS_ENABLED_BEFORE_ONLY_COLLABORA,
                    $previousValue
                );
            }

            \Bitrix\Main\Config\Option::set('disk', 'documents_enabled', 'N');
            return;
        }

        if ($previousValue !== '') {
            \Bitrix\Main\Config\Option::set('disk', 'documents_enabled', $previousValue);
            \Bitrix\Main\Config\Option::delete(self::MODULE_ID, [
                'name' => self::DISK_DOCUMENTS_ENABLED_BEFORE_ONLY_COLLABORA,
            ]);
        }
    }

    /** Штатный флажок Диска: без него меню «Редактировать» не показывает внешние службы. */
    public static function diskCloudEditingEnabled(): bool
    {
        return \Bitrix\Main\Config\Option::get('disk', 'disk_allow_create_file_by_cloud', 'Y') === 'Y';
    }

    public static function verifyProof(): bool
    {
        return \Bitrix\Main\Config\Option::get(self::MODULE_ID, 'verify_proof', 'Y') === 'Y';
    }

    public static function publicBase(): string
    {
        // Ни хост, ни схема не берутся из запроса (Host, X-Forwarded-Host, X-Forwarded-Proto, HTTPS):
        // от этого адреса зависят access_token в WOPISrc, closeUrl и PostMessageOrigin.
        $явный = rtrim(trim((string) \Bitrix\Main\Config\Option::get(self::MODULE_ID, 'public_base', '')), '/');
        if ($явный !== '') {
            if (!preg_match('#^[a-z][a-z0-9+.\-]*://#i', $явный)) {
                $явный = 'https://' . $явный;
            }
            if (!preg_match('#^https?://[A-Za-z0-9.\-]+(:[0-9]{1,5})?$#i', $явный)) {
                throw new \RuntimeException(
                    'collabora.docs: публичный адрес портала задан неверно. Укажите его в виде https://портал.пример.ру'
                );
            }

            return $явный;
        }
        // Хост — из настроек главного модуля («URL сайта»), схема — https: открытый http
        // администратор задаёт только явно, в «Публичном адресе портала».
        $хост = trim((string) \Bitrix\Main\Config\Option::get('main', 'server_name', ''));
        $хост = (string) preg_replace('#^https?://#i', '', $хост);
        $хост = rtrim($хост, '/');
        if ($хост === '' || !preg_match('#^[A-Za-z0-9.\-]+(:[0-9]{1,5})?$#', $хост)) {
            throw new \RuntimeException(
                'collabora.docs: не задан публичный адрес портала. Укажите его в настройках модуля '
                . '(«Публичный адрес портала») или в настройках главного модуля («URL сайта»).'
            );
        }
        return 'https://' . $хост;
    }
}
