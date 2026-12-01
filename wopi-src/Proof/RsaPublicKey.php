<?php

declare(strict_types=1);

namespace A4\WopiHost\Proof;

/**
 * RSA public keys from discovery's <proof-key>, for ext-openssl (no phpseclib).
 *
 * - modulus/exponent: Base64 big-endian integers -> SubjectPublicKeyInfo DER -> PEM;
 * - value: .NET CSP PUBLICKEYBLOB (little-endian modulus) — used when a client
 *   publishes only value/oldvalue.
 */
final class RsaPublicKey
{
    /** @return \OpenSSLAsymmetricKey */
    public static function fromModulusExponent(string $modulusB64, string $exponentB64)
    {
        $modulus = base64_decode($modulusB64, true);
        $exponent = base64_decode($exponentB64, true);
        if ($modulus === false || $exponent === false || $modulus === '' || $exponent === '') {
            throw new \InvalidArgumentException('Proof key modulus/exponent is not Base64');
        }

        return self::fromBinary($modulus, $exponent);
    }

    /** @return \OpenSSLAsymmetricKey */
    public static function fromCspBlob(string $blobB64)
    {
        [$modulus, $exponent] = self::parseCspBlob($blobB64);

        return self::fromBinary($modulus, $exponent);
    }

    /**
     * PUBLICKEYBLOB = BLOBHEADER{bType=0x06, bVersion=0x02, reserved(2), aiKeyAlg(4)}
     *               + RSAPUBKEY{magic "RSA1", bitlen(4 LE), pubexp(4 LE)} + modulus (LE, bitlen/8).
     *
     * @return array{0: string, 1: string} big-endian modulus and exponent
     */
    public static function parseCspBlob(string $blobB64): array
    {
        $blob = base64_decode($blobB64, true);
        if ($blob === false || strlen($blob) < 20) {
            throw new \InvalidArgumentException('Proof key value is not a CSP blob');
        }
        if (ord($blob[0]) !== 0x06 || ord($blob[1]) !== 0x02 || substr($blob, 8, 4) !== 'RSA1') {
            throw new \InvalidArgumentException('Proof key value is not an RSA PUBLICKEYBLOB');
        }
        $header = unpack('Vbitlen/Vexp', substr($blob, 12, 8));
        $bytes = intdiv((int) $header['bitlen'], 8);
        if ($bytes < 128 || strlen($blob) < 20 + $bytes) {
            throw new \InvalidArgumentException('Proof key blob is truncated');
        }
        $modulus = strrev(substr($blob, 20, $bytes));
        $exponent = ltrim(pack('N', (int) $header['exp']), "\0");

        return [$modulus, $exponent];
    }

    /** @return \OpenSSLAsymmetricKey */
    private static function fromBinary(string $modulus, string $exponent)
    {
        $rsa = self::sequence(self::integer($modulus) . self::integer($exponent));
        $algorithm = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00"; // rsaEncryption, NULL
        $bitString = "\x03" . self::length(strlen($rsa) + 1) . "\x00" . $rsa;
        $spki = self::sequence($algorithm . $bitString);
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new \InvalidArgumentException('openssl rejected the proof key');
        }

        return $key;
    }

    private static function sequence(string $content): string
    {
        return "\x30" . self::length(strlen($content)) . $content;
    }

    private static function integer(string $bigEndian): string
    {
        $bigEndian = ltrim($bigEndian, "\0");
        if ($bigEndian === '' || (ord($bigEndian[0]) & 0x80) !== 0) {
            $bigEndian = "\0" . $bigEndian;
        }

        return "\x02" . self::length(strlen($bigEndian)) . $bigEndian;
    }

    private static function length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = ltrim(pack('N', $length), "\0");

        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}
