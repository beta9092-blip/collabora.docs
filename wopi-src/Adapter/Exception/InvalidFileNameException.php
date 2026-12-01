<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter\Exception;

/** RenameFile: no acceptable name -> 400 with X-WOPI-InvalidFileNameError (message, ASCII). */
final class InvalidFileNameException extends \RuntimeException
{
}
