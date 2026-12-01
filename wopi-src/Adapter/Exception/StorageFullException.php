<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter\Exception;

/** Quota or disk exhausted before the swap; the old content is intact. */
final class StorageFullException extends \RuntimeException
{
}
