<?php

declare(strict_types=1);

namespace A4\WopiHost\Token;

/** Persistent deny-list for access-token sessions closed before their TTL. */
interface TokenRevocationStore
{
    public function revoke(string $jti, int $expiresAtMs): void;

    public function isRevoked(string $jti, int $nowMs): bool;
}
