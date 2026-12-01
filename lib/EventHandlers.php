<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

/**
 * Единственная точка встраивания в портал: Диск в конце сборки списка
 * редакторов шлёт `disk:onDocumentHandlerBuildList`, и мы добавляем себя.
 *
 * ВАЖНО ПРО ПОРЯДОК. Диск бросает SystemException, если названный класс не
 * существует. Поэтому обработчик события регистрируется установкой модуля
 * ВМЕСТЕ с классом, а не раньше: иначе один неудачный апдейт кладёт весь
 * список редакторов портала, включая чужие.
 *
 * «ТОЛЬКО COLLABORA В МЕНЮ». Меню «Редактировать» и «Создать» Диск строит из
 * облачных служб, у которых isSelectableForCreation() = true; штатной настройки,
 * чтобы убрать Google Docs и Office365, в Диске нет. Событие позволяет
 * переопределить класс по коду службы, поэтому при включённой настройке мы
 * подменяем три облачные службы наследниками, которые в меню не попадают.
 * Коды и всё прочее поведение служб не меняются.
 */
final class EventHandlers
{
    /** Код службы Диска → наш наследник без пункта меню. */
    private const HIDDEN = [
        'gdrive' => Hidden\GoogleHandler::class,
        'onedrive' => Hidden\OneDriveHandler::class,
        'office365' => Hidden\Office365Handler::class,
    ];

    public static function onDocumentHandlerBuildList(?\Bitrix\Main\Event $event = null): \Bitrix\Main\EventResult
    {
        if ($event !== null && Options::onlyCollaboraInMenu()) {
            foreach (self::HIDDEN as $code => $class) {
                if (class_exists($class)) {
                    $event->addResult(new \Bitrix\Main\EventResult(
                        \Bitrix\Main\EventResult::SUCCESS,
                        ['CODE_NAME' => $code, 'CLASS' => $class],
                        Options::MODULE_ID
                    ));
                }
            }
        }

        return new \Bitrix\Main\EventResult(
            \Bitrix\Main\EventResult::SUCCESS,
            ['CODE_NAME' => DocumentHandler::CODE, 'CLASS' => DocumentHandler::class],
            Options::MODULE_ID
        );
    }
}
