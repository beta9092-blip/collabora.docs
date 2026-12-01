<?php

declare(strict_types=1);

namespace A4\WopiHost\Conformance;

final class ConformanceReport
{
    /** @var list<array{name: string, status: 'pass'|'fail'|'skip', message: string}> */
    public array $results = [];

    /** @param 'pass'|'fail'|'skip' $status */
    public function add(string $name, string $status, string $message = ''): void
    {
        $this->results[] = ['name' => $name, 'status' => $status, 'message' => $message];
    }

    public function count(string $status): int
    {
        return count(array_filter($this->results, static fn ($r) => $r['status'] === $status));
    }

    public function failed(): bool
    {
        return $this->count('fail') > 0;
    }

    public function toText(): string
    {
        $lines = [];
        foreach ($this->results as $r) {
            $lines[] = sprintf('%-4s %s%s', strtoupper($r['status']), $r['name'], $r['message'] !== '' ? ' — ' . $r['message'] : '');
        }
        $lines[] = sprintf('Conformance: %d pass, %d fail, %d skip', $this->count('pass'), $this->count('fail'), $this->count('skip'));

        return implode("\n", $lines) . "\n";
    }
}
