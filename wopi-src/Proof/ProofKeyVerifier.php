<?php

declare(strict_types=1);

namespace A4\WopiHost\Proof;

use A4\WopiHost\Support\Clock;
use A4\WopiHost\Support\SystemClock;

/**
 * X-WOPI-Proof check (MS "Proof keys", RSA SHA-256 PKCS#1 v1.5).
 *
 * Signed bytes: int32BE(len token) . token . int32BE(len URL) . UPPER(URL)
 *             . int32BE(8) . int64BE(ticks).
 * URL = the full request URL with the query string, as the client saw it —
 * i.e. built from the PUBLIC WOPISrc, not from $_SERVER (TLS-proxy trap).
 *
 * Accepted combinations (MS; validator ProofKeys.*):
 *   Proof + current key · ProofOld + current key · Proof + old key.
 * Timestamp older (or further in the future) than 20 minutes -> rejected.
 */
final class ProofKeyVerifier
{
    public function __construct(
        private readonly Clock $clock = new SystemClock(),
        private readonly int $maxAgeSeconds = 1200,
    ) {
    }

    public function verify(
        ProofKeySet $keys,
        string $accessToken,
        string $signedUrl,
        string $timestampHeader,
        string $proofHeader,
        string $proofOldHeader,
    ): ProofResult {
        $ticks = DotNetTicks::parse($timestampHeader);
        if ($ticks === null || trim($proofHeader) === '') {
            return ProofResult::Missing;
        }
        try {
            $sent = DotNetTicks::toDateTime($ticks);
        } catch (\InvalidArgumentException) {
            return ProofResult::Invalid;
        }
        $age = abs($this->clock->now()->getTimestamp() - $sent->getTimestamp());
        if ($age > $this->maxAgeSeconds) {
            return ProofResult::Expired;
        }

        $data = self::expectedBytes($accessToken, $signedUrl, $ticks);
        if (self::check($data, $proofHeader, $keys->current)) {
            return ProofResult::Valid;
        }
        if (self::check($data, $proofOldHeader, $keys->current)) {
            return ProofResult::ValidProofOldWithCurrentKey;
        }
        if ($keys->old !== null && self::check($data, $proofHeader, $keys->old)) {
            return ProofResult::ValidProofWithOldKey;
        }

        return ProofResult::Invalid;
    }

    public static function expectedBytes(string $accessToken, string $url, int $ticks): string
    {
        $upper = self::asciiUpper($url);

        return pack('N', strlen($accessToken)) . $accessToken
            . pack('N', strlen($upper)) . $upper
            . pack('N', 8) . pack('J', $ticks);
    }

    /**
     * .NET ToUpperInvariant for the ASCII range. Not strtoupper(): before PHP 8.2
     * it follows the locale, and a Turkish locale turns "i" into something else.
     */
    public static function asciiUpper(string $s): string
    {
        return strtr($s, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }

    private static function check(string $data, string $signatureB64, mixed $key): bool
    {
        $signatureB64 = trim($signatureB64);
        if ($signatureB64 === '') {
            return false;
        }
        $signature = base64_decode($signatureB64, true);
        if ($signature === false || $signature === '') {
            return false;
        }

        return openssl_verify($data, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }
}
