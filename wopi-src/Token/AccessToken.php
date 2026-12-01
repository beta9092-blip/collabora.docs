<?php

declare(strict_types=1);

namespace A4\WopiHost\Token;

final class AccessToken
{
    /**
     * @param string $userId    platform user id (sub)
     * @param string $fileId    the ONLY file this token opens (fid)
     * @param string $perm      'r' or 'w' — a hint; rights are re-checked live
     * @param int    $expiresAt epoch MILLISECONDS = access_token_ttl
     */
    public function __construct(
        public readonly string $value,
        public readonly string $userId,
        public readonly string $fileId,
        public readonly string $perm,
        public readonly int $expiresAt,
        public readonly string $jti,
        public readonly string $kid,
    ) {
    }

    /** access_token_ttl for the host page form: expiry in ms since epoch, NOT a duration. */
    public function ttl(): int
    {
        return $this->expiresAt;
    }
}
