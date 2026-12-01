<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

use Bitrix\Disk\Document\FileData;
use Bitrix\Main\Application;
use Bitrix\Main\Localization\Loc;

/**
 * Обработчик документов Диска: пункт «Редактировать в Collabora Online».
 *
 * КАК ДИСК ВИДИТ СТОРОННИЙ РЕДАКТОР. Contract Диска писан под облачные
 * сервисы: «выгрузить файл наружу → править там → скачать обратно». Нам
 * выгружать некуда и незачем — файл остаётся в Диске, а редактор приходит за
 * ним сам по WOPI. Поэтому:
 *   · createFile()/createBlankFile() НЕ копируют файл никуда, а возвращают
 *     ссылку на нашу страницу хоста для этого объекта;
 *   · queryAccessToken()/hasAccessToken() отвечают «есть», иначе
 *     DocumentHandlersManager::isReady() не пустит обработчик в список;
 *   · downloadFile() отдаёт ТЕКУЩЕЕ содержимое объекта: к моменту нажатия
 *     «Сохранить» в портальном диалоге правки уже записаны через PutFile,
 *     и скачивать надо то, что лежит в Диске, а не кэш сеанса.
 *
 * ОГОВОРКА ПРО ДИАЛОГ. Сторонний обработчик открывается в отдельном окне, а в
 * портале висит диалог «Сохранить / Отмена» (так устроен общий путь Диска для
 * облачных сервисов). При WOPI сохранение идёт сразу, поэтому «Отмена» ничего
 * не откатывает. Это шероховатость чужого интерфейса, а не наша; в подписи к
 * пункту меню об этом сказано словами.
 */
class DocumentHandler extends \Bitrix\Disk\Document\DocumentHandler implements
    \Bitrix\Disk\Document\Contract\FileCreatable,
    \Bitrix\Disk\Document\IViewer
{
    public const CODE = 'collabora';

    /** Пометка черновика «Добавить → Collabora Online»: blank_draft_<id объекта> = id автора. */
    public const DRAFT_PREFIX = 'blank_draft_';

    /** Пустые шаблоны модуля (blankdocs/) — единственный источник нового файла. */
    private const BLANK_TEMPLATES = ['docx' => 'blank.docx', 'xlsx' => 'blank.xlsx', 'pptx' => 'blank.pptx'];

    public static function getCode(): string
    {
        return self::CODE;
    }

    public static function getName(): string
    {
        Loc::loadMessages(__FILE__);

        return Loc::getMessage('COLLABORA_DOCS_WOPI_HANDLER_NAME') ?: 'Collabora Online';
    }

    /** Поддерживаемые форматы; PDF открываем только в режиме просмотра. */
    public static function listEditableExtensions(): array
    {
        return ['xlsx', 'xlsm', 'xlsb', 'docx', 'pptx', 'odt', 'ods', 'odp', 'pdf'];
    }

    public function checkAccessibleTokenService(): bool
    {
        // «Служба токенов» у нас своя: настройка модуля с адресом discovery.
        return Options::discoveryUrl() !== '';
    }

    public function getUrlForAuthorizeInTokenService($mode = 'modal'): string
    {
        return '';   // OAuth нет: портал уже знает, кто пришёл
    }

    public function queryAccessToken(): self
    {
        $this->accessToken = 'portal-session';

        return $this;
    }

    public function hasAccessToken(): bool
    {
        return true;
    }

    /**
     * «Добавить → Collabora Online → Документ / Таблица / Презентация».
     *
     * Было (до 0.3.8): возвращали createFile(), а он ищет objectId в запросе.
     * У нового файла объекта ещё нет, поэтому получался null, и Диск
     * показывал пустую страницу.
     *
     * Диск ведёт сторонний сервис облачным путём: publishBlank → окно сервиса
     * → «Сохранить» → saveBlank скачивает файл (downloadFile) и кладёт его в
     * папку, где нажали «Добавить», → deleteFile у сервиса. Редактору WOPI
     * объект Диска нужен ДО правки, поэтому заводим черновик в папке
     * «Созданные файлы» текущего пользователя. Правка пишется в черновик по
     * WOPI; по «Сохранить» Диск копирует его в нужную папку, а deleteFile
     * убирает черновик в корзину.
     *
     * Граница (0.3.9): шаблон берётся ТОЛЬКО из blankdocs/ модуля по белому
     * списку расширений — никакого пути из FileData или запроса.
     */
    public function createBlankFile(FileData $fileData)
    {
        // Сообщения лежат в lang/<язык>/handler.php модуля.
        Loc::loadMessages(dirname(__DIR__) . '/handler.php');
        $userId = (int) \Bitrix\Main\Engine\CurrentUser::get()->getId();
        $extension = strtolower((string) pathinfo((string) $fileData->getName(), PATHINFO_EXTENSION));
        $template = self::BLANK_TEMPLATES[$extension] ?? null;
        $storage = $userId > 0 ? \Bitrix\Disk\Driver::getInstance()->getStorageByUserId($userId) : null;
        $folder = $storage ? $storage->getFolderForCreatedFiles() : null;
        if ($template === null || $folder === null) {
            $this->errorCollection->add([new \Bitrix\Main\Error(
                Loc::getMessage('COLLABORA_DOCS_WOPI_BLANK_FAILED') ?: 'Collabora Online: could not create a new file'
            )]);

            return null;
        }

        $fileArray = \CFile::MakeFileArray(dirname(__DIR__) . '/blankdocs/' . $template);
        $fileArray['name'] = $fileData->getName();
        $fileArray['type'] = $fileData->getMimeType();
        $draft = $folder->uploadFile($fileArray, [
            'NAME' => $fileData->getName(),
            'CREATED_BY' => $userId,
        ], [], true);
        if (!$draft) {
            $this->errorCollection->add($folder->getErrors());

            return null;
        }

        $draftId = (string) $draft->getId();
        \Bitrix\Main\Config\Option::set(Options::MODULE_ID, self::DRAFT_PREFIX . $draftId, (string) $userId);
        $fileData
            ->setId($draftId)
            ->setLinkInService((new UrlBuilder())->hostPage($draftId, 'edit'));

        return $fileData;
    }

    public function createFile(FileData $fileData)
    {
        if (strtolower((string) pathinfo($fileData->getName(), PATHINFO_EXTENSION)) === 'pdf') {
            return null;
        }

        $objectId = (string) Application::getInstance()->getContext()->getRequest()->get('objectId');
        if (preg_match('/^[1-9][0-9]{0,18}$/', $objectId) !== 1) {
            return null;
        }
        // Граница (0.3.10): objectId из запроса — только объект Диска, который
        // текущий пользователь может и читать, и править. Чужой или
        // несуществующий objectId — ни ссылки на редактор, ни правки отметок.
        $userId = (int) \Bitrix\Main\Engine\CurrentUser::get()->getId();
        if ($userId <= 0) {
            return null;
        }
        $file = \Bitrix\Disk\File::loadById((int) $objectId, ['STORAGE']);
        $storage = $file !== null ? $file->getStorage() : null;
        if ($file === null || $storage === null) {
            return null;
        }
        $securityContext = $storage->getSecurityContext($userId);
        if (!$file->canRead($securityContext) || !$file->canUpdate($securityContext)) {
            return null;
        }
        // Файл открыли на правку как обычный объект Диска — даже если он
        // родился черновиком «Добавить → Collabora Online», теперь это файл человека, и
        // deleteFile() его трогать не должен. Снимает отметку только её
        // владелец, как в deleteFile().
        $owner = (int) \Bitrix\Main\Config\Option::get(Options::MODULE_ID, self::DRAFT_PREFIX . $objectId, '0');
        if ($owner === $userId) {
            \Bitrix\Main\Config\Option::delete(Options::MODULE_ID, ['name' => self::DRAFT_PREFIX . $objectId]);
        }
        $fileData
            ->setId($objectId)
            ->setLinkInService((new UrlBuilder())->hostPage($objectId, 'edit'));

        return $fileData;
    }

    public function getDataForViewFile(FileData $fileData)
    {
        $file = $fileData->getFile();
        if ($file === null) {
            return null;
        }

        return [
            'id' => $file->getId(),
            'viewUrl' => (new UrlBuilder())->hostPage((string) $file->getId(), 'view'),
            'neededDelete' => false,
            'neededCheckView' => false,
        ];
    }

    public function getFileMetadata(FileData $fileData)
    {
        $file = Factory::gateway()->getFile((string) $fileData->getId());
        if ($file === null) {
            return null;
        }

        return ['id' => $file['id'], 'title' => $file['name'], 'size' => $file['size'], 'etag' => $file['versionId']];
    }

    public function downloadFile(FileData $fileData)
    {
        $source = Factory::gateway()->openContent((string) $fileData->getId());
        $target = fopen((string) $fileData->getSrc(false), 'wb');
        if ($source === null || $target === false) {
            return null;
        }
        stream_copy_to_stream($source, $target);
        fclose($source);
        fclose($target);

        return $fileData;
    }

    public function downloadPartFile(FileData $fileData, $startRange, $chunkSize)
    {
        $source = Factory::gateway()->openContent((string) $fileData->getId());
        $target = fopen((string) $fileData->getSrc(false), 'wb');
        if ($source === null || $target === false) {
            return null;
        }
        fseek($source, (int) $startRange);
        stream_copy_to_stream($source, $target, (int) $chunkSize);
        fclose($source);
        fclose($target);

        return $fileData;
    }

    public function deleteFile(FileData $fileData)
    {
        // Обычный файл живёт в Диске, снаружи удалять нечего. Убираем только
        // черновик «Добавить → Collabora Online», который Диск уже скопировал в нужную папку
        // (saveBlank) или от которого человек отказался (discardBlank).
        // Граница (0.3.9): только свой черновик текущего пользователя, только
        // из его личного хранилища и только при праве на удаление — в корзину.
        $id = (string) $fileData->getId();
        if (preg_match('/^[1-9][0-9]{0,18}$/', $id) !== 1) {
            return true;
        }
        $userId = (int) \Bitrix\Main\Engine\CurrentUser::get()->getId();
        $owner = (int) \Bitrix\Main\Config\Option::get(Options::MODULE_ID, self::DRAFT_PREFIX . $id, '0');
        if ($userId <= 0 || $owner !== $userId) {
            return true;
        }
        $draft = \Bitrix\Disk\File::loadById((int) $id, ['STORAGE']);
        $storage = $draft !== null ? $draft->getStorage() : null;
        $ownStorage = \Bitrix\Disk\Driver::getInstance()->getStorageByUserId($userId);
        if ($draft === null || $storage === null || $ownStorage === null
            || (int) $storage->getId() !== (int) $ownStorage->getId()
            || !$draft->canMarkDeleted($storage->getSecurityContext($userId))) {
            return true;
        }
        \Bitrix\Main\Config\Option::delete(Options::MODULE_ID, ['name' => self::DRAFT_PREFIX . $id]);
        $draft->markDeleted($userId);

        return true;
    }

}
