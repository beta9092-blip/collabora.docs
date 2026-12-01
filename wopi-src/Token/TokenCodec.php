<?php

declare(strict_types=1);

namespace A4\WopiHost\Token;

use A4\WopiHost\Support\Clock;
use A4\WopiHost\Support\SystemClock;
use A4\WopiHost\Support\WopiTime;

/**
 * Compact signed access token: "w1.<kid>.<payload>.<mac>", all base64url, so
 * it is URL-safe as is (the signed URL and the token bytes stay identical).
 *
 * payload = {"sub","fid","perm","exp"(ms),"jti"}; mac = HMAC-SHA256(key[kid], "w1.<kid>.<payload>").
 * Several keys may be active (rotation): new tokens use $activeKid, old kids still verify.
 * Secrets come from platform settings, never from code.
 */
final class TokenCodec
{
    private const PREFIX = 'w1';
    // Keep the established 10-hour contract for every connector using the shared
    // codec. A normal editor close is revoked immediately by hosts that provide a
    // revocation store; shortening this global fallback would break long sessions.
    public const DEFAULT_TTL_SECONDS = 36000;

    /** @var array<string, string> */
    private readonly array $keys;

    /**
     * @param array<string, string> $keys kid => secret (>= 32 bytes each)
     */
    public function __construct(
        #[\SensitiveParameter] array $keys,
        private readonly string $activeKid,
        private readonly Clock $clock = new SystemClock(),
        private readonly int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
        private readonly ?TokenRevocationStore $revocations = null,
    ) {
        foreach ($keys as $kid => $secret) {
            if (preg_match('/^[A-Za-z0-9_-]{1,32}$/D', (string) $kid) !== 1) {
                throw new \InvalidArgumentException('Token key id must be [A-Za-z0-9_-]{1,32}');
            }
            if (strlen($secret) < 32) {
                throw new \InvalidArgumentException('Token secret must be at least 32 bytes');
            }
        }
        if (!isset($keys[$activeKid])) {
            throw new \InvalidArgumentException('Active token key id is not among the keys');
        }
        $this->keys = $keys;
    }

    public function issue(string $userId, string $fileId, bool $canWrite): AccessToken
    {
        $exp = WopiTime::epochMillis($this->clock->now()) + $this->ttlSeconds * 1000;

        return $this->issueUntil($userId, $fileId, $canWrite ? 'w' : 'r', $exp);
    }

    /** For PutRelativeFile: the new token must not outlive the original (token-exchange rule). */
    public function issueUntil(string $userId, string $fileId, string $perm, int $expiresAtMs): AccessToken
    {
        $payload = [
            'sub' => $userId,
            'fid' => $fileId,
            'perm' => $perm === 'w' ? 'w' : 'r',
            'exp' => $expiresAtMs,
            'jti' => self::b64(random_bytes(12)),
        ];
        $body = self::PREFIX . '.' . $this->activeKid . '.' . self::b64(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $value = $body . '.' . self::b64(hash_hmac('sha256', $body, $this->keys[$this->activeKid], true));

        return new AccessToken($value, $userId, $fileId, $payload['perm'], $expiresAtMs, $payload['jti'], $this->activeKid);
    }

    /** null = forged, expired, malformed or issued for another file. */
    public function decode(string $value, string $expectedFileId): ?AccessToken
    {
        if (strlen($value) > 4096) {
            return null;
        }
        $parts = explode('.', $value);
        if (count($parts) !== 4 || $parts[0] !== self::PREFIX) {
            return null;
        }
        [$prefix, $kid, $payloadB64, $mac] = $parts;
        $secret = $this->keys[$kid] ?? null;
        if ($secret === null) {
            return null;
        }
        $expected = self::b64(hash_hmac('sha256', $prefix . '.' . $kid . '.' . $payloadB64, $secret, true));
        if (!hash_equals($expected, $mac)) {
            return null;
        }
        $json = self::unb64($payloadB64);
        $payload = $json === null ? null : json_decode($json, true);
        if (!is_array($payload)
            || !is_string($payload['sub'] ?? null) || !is_string($payload['fid'] ?? null)
            || !is_int($payload['exp'] ?? null) || !is_string($payload['jti'] ?? null)) {
            return null;
        }
        // Bound to one file: token for file A must not open file B (Drupal: "Found fid … in token payload").
        if (!hash_equals($payload['fid'], $expectedFileId)) {
            return null;
        }
        $nowMs = WopiTime::epochMillis($this->clock->now());
        if ($payload['exp'] <= $nowMs) {
            return null;
        }
        if ($this->revocations?->isRevoked($payload['jti'], $nowMs) === true) {
            return null;
        }

        return new AccessToken($value, $payload['sub'], $payload['fid'], ($payload['perm'] ?? 'r') === 'w' ? 'w' : 'r', $payload['exp'], $payload['jti'], $kid);
    }

    /** End one editor session immediately; other sessions for the same file stay valid. */
    public function revoke(AccessToken $token): void
    {
        $this->revocations?->revoke($token->jti, $token->expiresAt);
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function unb64(string $text): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]*$/D', $text) !== 1) {
            return null;
        }
        $raw = base64_decode(strtr($text, '-_', '+/'), true);

        return $raw === false ? null : $raw;
    }
}
