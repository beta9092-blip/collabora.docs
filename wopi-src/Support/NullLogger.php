<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

final class NullLogger implements WopiLogger
{
    public function log(string $level, string $message, array $context = []): void
    {
    }
}
