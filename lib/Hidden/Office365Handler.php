<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix\Hidden;

/**
 * Служба Диска «Office365» без пункта в меню «Создать» и «Редактировать».
 * Подставляется вместо штатной, только когда в настройках включено
 * «Показывать в меню только Collabora Online». Всё остальное (импорт из облака, просмотр)
 * наследуется от штатного класса Диска без изменений.
 */
class Office365Handler extends \Bitrix\Disk\Document\Office365Handler
{
    public static function isSelectableForCreation(): bool
    {
        return false;
    }
}
