<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/** A clock that only moves when told to. For tests and the Conformance suite. */
final class FrozenClock implements Clock
{
    private \DateTimeImmutable $now;

    public function __construct(?\DateTimeImmutable $now = null)
    {
        $this->now = ($now ?? new \DateTimeImmutable('2026-09-25T12:00:00.000000Z'))->setTimezone(new \DateTimeZone('UTC'));
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function set(\DateTimeImmutable $now): void
    {
        $this->now = $now->setTimezone(new \DateTimeZone('UTC'));
    }

    public function advance(int $seconds, int $microseconds = 0): void
    {
        $this->now = $this->now->modify(sprintf('%+d seconds %+d microseconds', $seconds, $microseconds));
    }
}
