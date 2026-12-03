<?php

declare(strict_types=1);

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\EventManager;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

/**
 * Установка модуля: таблица замков, обработчик события Диска, ничего больше.
 *
 * Чего установка НЕ делает намеренно: не трогает чужие настройки Диска, не
 * назначает себя просмотрщиком по умолчанию и не выключает чужие модули. Выбор
 * редактора — дело человека и администратора портала, а не установщика.
 */
class collabora_docs extends CModule
{
    public $MODULE_ID = 'collabora.docs';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME = '';
    public $PARTNER_URI = '';

    public function __construct()
    {
        $версия = include __DIR__ . '/version.php';
        $this->MODULE_VERSION = $версия['VERSION'];
        $this->MODULE_VERSION_DATE = $версия['VERSION_DATE'];
        $this->MODULE_NAME = Loc::getMessage('COLLABORA_DOCS_WOPI_MODULE_NAME') ?: 'Collabora Online for Drive';
        $this->MODULE_DESCRIPTION = Loc::getMessage('COLLABORA_DOCS_WOPI_MODULE_DESC') ?: '';
    }

    public function DoInstall(): bool
    {
        global $APPLICATION;
        require_once dirname(__DIR__) . '/include.php';
        $legacy = $this->legacyIdentity();
        $legacyOptions = $this->readLegacyOptions($legacy['module']);

        ModuleManager::registerModule($this->MODULE_ID);
        $this->createTables();
        $this->copyLegacyLocks($legacy['table']);
        CopyDirFiles(__DIR__ . '/../public', $_SERVER['DOCUMENT_ROOT'] . '/collabora', true, true);
        \CUrlRewriter::Add([
            'CONDITION' => '#^/collabora/wopi/files/(.+)$#',
            'RULE' => '',
            'ID' => '',
            'PATH' => '/collabora/wopi/index.php',
        ]);
        EventManager::getInstance()->registerEventHandler(
            'disk',
            'onDocumentHandlerBuildList',
            $this->MODULE_ID,
            \Collabora\Docs\Bitrix\EventHandlers::class,
            'onDocumentHandlerBuildList'
        );
        $this->writeMigratedOptions($legacyOptions);
        if ($legacyOptions !== null) {
            Option::set($this->MODULE_ID, 'legacy_module_pending_removal', 'Y');
        }
        $APPLICATION->IncludeAdminFile(
            Loc::getMessage('COLLABORA_DOCS_WOPI_INSTALL_TITLE') ?: 'Установка модуля «Collabora Online для Диска»',
            __DIR__ . '/step.php'
        );

        return true;
    }

    public function DoUninstall(): bool
    {
        global $APPLICATION;
        require_once dirname(__DIR__) . '/include.php';
        $this->assertSessionsAreClosed(\Collabora\Docs\Bitrix\Adapter\BitrixLockTable::TABLE);
        $this->assertCurrentFilesCanBeRemoved();
        EventManager::getInstance()->unRegisterEventHandler(
            'disk',
            'onDocumentHandlerBuildList',
            $this->MODULE_ID,
            \Collabora\Docs\Bitrix\EventHandlers::class,
            'onDocumentHandlerBuildList'
        );
        \CUrlRewriter::Delete([
            'CONDITION' => '#^/collabora/wopi/files/(.+)$#',
            'PATH' => '/collabora/wopi/index.php',
        ]);
        \Collabora\Docs\Bitrix\Options::updateOnlyCollaboraInMenu(false);
        $this->deleteCurrentTree('/collabora');
        $this->dropTables();
        Option::delete($this->MODULE_ID);
        ModuleManager::unRegisterModule($this->MODULE_ID);
        $APPLICATION->IncludeAdminFile(
            Loc::getMessage('COLLABORA_DOCS_WOPI_UNINSTALL_TITLE') ?: 'Удаление модуля «Collabora Online для Диска»',
            __DIR__ . '/unstep.php'
        );

        return true;
    }

    private function createTables(): void
    {
        $c = Application::getConnection();
        if (!$c->isTableExists(\Collabora\Docs\Bitrix\Adapter\BitrixLockTable::TABLE)) {
            $c->queryExecute(
                'CREATE TABLE ' . \Collabora\Docs\Bitrix\Adapter\BitrixLockTable::TABLE . ' ('
                . 'FILE_ID VARCHAR(64) NOT NULL PRIMARY KEY, '
                . 'LOCK_ID VARCHAR(1024) NOT NULL, '
                . 'EXPIRES_AT INT NOT NULL'
                . ')'
            );
            $c->queryExecute(
                'CREATE INDEX IX_COLLABORA_DOCS_WOPI_LOCK_EXP ON '
                . \Collabora\Docs\Bitrix\Adapter\BitrixLockTable::TABLE . ' (EXPIRES_AT)'
            );
        }
        if (!$c->isTableExists(\Collabora\Docs\Bitrix\Adapter\BitrixTokenRevocationStore::TABLE)) {
            $c->queryExecute(
                'CREATE TABLE ' . \Collabora\Docs\Bitrix\Adapter\BitrixTokenRevocationStore::TABLE . ' ('
                . 'JTI_HASH VARCHAR(64) NOT NULL PRIMARY KEY, '
                . 'EXPIRES_AT INT NOT NULL'
                . ')'
            );
            $c->queryExecute(
                'CREATE INDEX IX_COLLABORA_DOCS_WOPI_REVOKE_EXP ON '
                . \Collabora\Docs\Bitrix\Adapter\BitrixTokenRevocationStore::TABLE . ' (EXPIRES_AT)'
            );
        }
    }

    private function dropTables(): void
    {
        $connection = Application::getConnection();
        foreach ([
            \Collabora\Docs\Bitrix\Adapter\BitrixTokenRevocationStore::TABLE,
            \Collabora\Docs\Bitrix\Adapter\BitrixLockTable::TABLE,
        ] as $table) {
            if ($connection->isTableExists($table)) {
                $connection->queryExecute('DROP TABLE ' . $table);
            }
        }
    }

    /** @return array{module:string, route:string, handler:string, table:string} */
    private function legacyIdentity(): array
    {
        return [
            'module' => 'a4office.wopi',
            'route' => '/a4office',
            'handler' => 'A4Office\\Bitrix\\EventHandlers',
            'table' => 'a4office_wopi_lock',
        ];
    }

    /** @return array{discovery_url:string,slides_discovery_url:string,verify_proof:string,public_base:string,token_keys:string}|null */
    private function readLegacyOptions(string $moduleId): ?array
    {
        if (!ModuleManager::isModuleInstalled($moduleId)) {
            return null;
        }

        return [
            'discovery_url' => (string) Option::get($moduleId, 'discovery_url', ''),
            'slides_discovery_url' => (string) Option::get($moduleId, 'slides_discovery_url', ''),
            'verify_proof' => (string) Option::get($moduleId, 'verify_proof', 'Y'),
            'public_base' => (string) Option::get($moduleId, 'public_base', ''),
            'token_keys' => (string) Option::get($moduleId, 'token_keys', ''),
        ];
    }

    /** @param array{discovery_url:string,slides_discovery_url:string,verify_proof:string,public_base:string,token_keys:string}|null $options */
    private function writeMigratedOptions(?array $options): void
    {
        if ($options === null) {
            return;
        }
        foreach ($options as $name => $value) {
            Option::set($this->MODULE_ID, $name, $value);
        }
        Option::set($this->MODULE_ID, 'migration_completed', 'Y');
    }

    private function copyLegacyLocks(string $legacyTable): void
    {
        $connection = Application::getConnection();
        if (!$connection->isTableExists($legacyTable)) {
            return;
        }
        $connection->queryExecute(\Collabora\Docs\Bitrix\Adapter\BitrixLockSql::copyFromLegacy(
            (string) $connection->getType(),
            $legacyTable,
            \Collabora\Docs\Bitrix\Adapter\BitrixLockTable::TABLE
        ));
    }

    private function assertSessionsAreClosed(string $table): void
    {
        $connection = Application::getConnection();
        if (!$connection->isTableExists($table)) {
            return;
        }
        $row = $connection->query(
            'SELECT COUNT(*) AS CNT FROM ' . $table . ' WHERE EXPIRES_AT >= ' . time()
        )->fetch();
        if ((int) ($row['CNT'] ?? 0) !== 0) {
            throw new \RuntimeException(
                'Перед обновлением модуля закройте все открытые редакторы и дождитесь окончания замков.'
            );
        }
    }

    private function assertCurrentFilesCanBeRemoved(): void
    {
        $documentRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        $path = $documentRoot . '/collabora';
        if (!file_exists($path)) {
            return;
        }
        if (
            !is_dir($path)
            || !is_readable($path)
            || !is_writable($path)
            || !is_executable($path)
            || !is_writable(dirname($path))
            || !is_executable(dirname($path))
        ) {
            throw new \RuntimeException(
                'Установщик Collabora Docs не может удалить публичные файлы модуля. '
                . 'Исправьте владельца и права каталога, затем повторите удаление.'
            );
        }
    }

    private function deleteCurrentTree(string $relativePath): void
    {
        DeleteDirFilesEx($relativePath);
        $absolutePath = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . $relativePath;
        if (is_dir($absolutePath)) {
            @rmdir($absolutePath);
        }
        clearstatcache(true, $absolutePath);
        if (file_exists($absolutePath)) {
            throw new \RuntimeException(
                'Установщик Collabora Docs не смог полностью удалить публичные файлы модуля. '
                . 'Исправьте владельца и права каталога, затем повторите удаление.'
            );
        }
    }
}
