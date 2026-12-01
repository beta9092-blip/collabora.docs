<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter\Exception;

/** Platform limit is lower than the core limit -> 413. */
final class FileTooLargeException extends \RuntimeException
{
}
