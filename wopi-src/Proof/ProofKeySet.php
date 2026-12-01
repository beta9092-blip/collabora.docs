<?php

declare(strict_types=1);

namespace A4\WopiHost\Proof;

/** Current and old public proof keys of the WOPI client (from discovery). */
final class ProofKeySet
{
    /**
     * @param \OpenSSLAsymmetricKey      $current
     * @param \OpenSSLAsymmetricKey|null $old
     */
    public function __construct(
        public readonly mixed $current,
        public readonly mixed $old = null,
    ) {
    }

    /**
     * From the attributes of <proof-key>: modulus/exponent preferred,
     * value (CSP blob) as a fallback; the same for old*.
     *
     * @param array<string, string> $attributes
     */
    public static function fromDiscoveryAttributes(array $attributes): ?self
    {
        $current = self::key($attributes, 'modulus', 'exponent', 'value');
        if ($current === null) {
            return null;
        }

        return new self($current, self::key($attributes, 'oldmodulus', 'oldexponent', 'oldvalue'));
    }

    /** @param array<string, string> $a */
    private static function key(array $a, string $mod, string $exp, string $blob): mixed
    {
        try {
            if (($a[$mod] ?? '') !== '' && ($a[$exp] ?? '') !== '') {
                return RsaPublicKey::fromModulusExponent($a[$mod], $a[$exp]);
            }
            if (($a[$blob] ?? '') !== '') {
                return RsaPublicKey::fromCspBlob($a[$blob]);
            }
        } catch (\InvalidArgumentException) {
            return null;
        }

        return null;
    }
}
