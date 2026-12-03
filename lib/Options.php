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
    private const BITRIX24_DOCS_PREVIOUS_ENABLED = 'bitrix24_docs_previous_documents_enabled';
    private const NO_OPTION_SNAPSHOT = '__collabora_docs_no_snapshot__';
    private const MISSING_DISK_OPTION = '__collabora_docs_missing__';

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

    /** Скрыть Google Docs, MS Office Online и Office365 из меню Диска (0.3.12). */
    public static function onlyCollaboraInMenu(): bool
    {
        return \Bitrix\Main\Config\Option::get(self::MODULE_ID, 'only_collabora_in_menu', 'N') === 'Y';
    }

    public static function updateBitrix24DocsVisibility(bool $hide): void
    {
        $previousValue = \Bitrix\Main\Config\Option::get(
            self::MODULE_ID,
            self::BITRIX24_DOCS_PREVIOUS_ENABLED,
            self::NO_OPTION_SNAPSHOT
        );

        if ($hide) {
            if ($previousValue === self::NO_OPTION_SNAPSHOT) {
                $previousValue = \Bitrix\Main\Config\Option::get(
                    'disk',
                    'documents_enabled',
                    self::MISSING_DISK_OPTION
                );
                \Bitrix\Main\Config\Option::set(
                    self::MODULE_ID,
                    self::BITRIX24_DOCS_PREVIOUS_ENABLED,
                    $previousValue
                );
            }

            \Bitrix\Main\Config\Option::set('disk', 'documents_enabled', 'N');
            \Bitrix\Main\Config\Option::set(self::MODULE_ID, 'hide_bitrix24_docs', 'Y');
            return;
        }

        self::restoreBitrix24DocsVisibility();
        \Bitrix\Main\Config\Option::set(self::MODULE_ID, 'hide_bitrix24_docs', 'N');
    }

    public static function restoreBitrix24DocsVisibility(): void
    {
        $previousValue = \Bitrix\Main\Config\Option::get(
            self::MODULE_ID,
            self::BITRIX24_DOCS_PREVIOUS_ENABLED,
            self::NO_OPTION_SNAPSHOT
        );
        if ($previousValue === self::NO_OPTION_SNAPSHOT) {
            return;
        }

        if (\Bitrix\Main\Config\Option::get('disk', 'documents_enabled', 'N') === 'N') {
            if ($previousValue === self::MISSING_DISK_OPTION) {
                \Bitrix\Main\Config\Option::delete('disk', ['name' => 'documents_enabled']);
            } else {
                \Bitrix\Main\Config\Option::set('disk', 'documents_enabled', $previousValue);
            }
        }
        \Bitrix\Main\Config\Option::delete(self::MODULE_ID, [
            'name' => self::BITRIX24_DOCS_PREVIOUS_ENABLED,
        ]);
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
