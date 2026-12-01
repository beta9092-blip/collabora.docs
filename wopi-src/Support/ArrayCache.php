<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/** In-process cache. Tests only: it forgets everything at the end of the request. */
final class ArrayCache implements KeyValueCache
{
    /** @var array<string, array{0: string, 1: int}> */
    private array $items = [];

    public function __construct(private readonly Clock $clock = new SystemClock())
    {
    }

    public function get(string $key): ?string
    {
        $item = $this->items[$key] ?? null;
        if ($item === null) {
            return null;
        }
        if ($item[1] <= $this->clock->now()->getTimestamp()) {
            unset($this->items[$key]);

            return null;
        }

        return $item[0];
    }

    public function set(string $key, string $value, int $ttlSeconds): void
    {
        $this->items[$key] = [$value, $this->clock->now()->getTimestamp() + max(1, $ttlSeconds)];
    }

    public function delete(string $key): void
    {
        unset($this->items[$key]);
    }
}
