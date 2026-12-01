<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Hidden;

/**
 * Служба Диска «MS Office Online» без пункта в меню «Создать» и «Редактировать».
 * Подставляется вместо штатной, только когда в настройках включено
 * «Показывать в меню только Collabora Online». Всё остальное (импорт из облака, просмотр)
 * наследуется от штатного класса Диска без изменений.
 */
class OneDriveHandler extends \Bitrix\Disk\Document\OneDriveHandler
{
    public static function isSelectableForCreation(): bool
    {
        return false;
    }
}
