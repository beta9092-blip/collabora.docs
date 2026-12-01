<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/** Time source. Tests use FrozenClock to walk through the 20- and 30-minute windows. */
interface Clock
{
    public function now(): \DateTimeImmutable;
}
