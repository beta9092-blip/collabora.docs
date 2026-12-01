<?php

declare(strict_types=1);

namespace A4\WopiHost\Token;

/** In-process store for tests and single-process hosts. Production adapters persist it. */
final class MemoryTokenRevocationStore implements TokenRevocationStore
{
    /** @var array<string,int> */
    private array $revoked = [];

    public function revoke(string $jti, int $expiresAtMs): void
    {
        $this->revoked[hash('sha256', $jti)] = $expiresAtMs;
    }

    public function isRevoked(string $jti, int $nowMs): bool
    {
        $key = hash('sha256', $jti);
        $expiresAt = $this->revoked[$key] ?? null;
        if ($expiresAt === null) {
            return false;
        }
        if ($expiresAt <= $nowMs) {
            unset($this->revoked[$key]);

            return false;
        }

        return true;
    }
}
