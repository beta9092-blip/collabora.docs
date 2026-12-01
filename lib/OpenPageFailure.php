<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

/**
 * Safe text for failures that happen before the editor page is rendered.
 *
 * Discovery errors can contain internal host names, paths and transport
 * details. They belong in the server log, not in the employee's browser.
 * The browser has not received an editor page, so PutFile cannot have run and
 * it is truthful to say that the Disk file was not changed.
 */
final class OpenPageFailure
{
    public static function editorUnavailable(\Throwable $cause): string
    {
        return 'Сервер редакторов временно недоступен. Файл в Диске не изменён. '
            . 'Повторите попытку позже или обратитесь к администратору.';
    }
}
