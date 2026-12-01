<?php

declare(strict_types=1);

namespace A4\WopiHost\Proof;

enum ProofResult: string
{
    /** X-WOPI-Proof verified with the current key. */
    case Valid = 'valid';
    /** X-WOPI-ProofOld verified with the current key: the client rotated, our discovery is stale. */
    case ValidProofOldWithCurrentKey = 'valid-proofold-current-key';
    /** X-WOPI-Proof verified with the old key: a client node has not picked up the new key yet. */
    case ValidProofWithOldKey = 'valid-proof-old-key';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case Missing = 'missing';

    public function accepted(): bool
    {
        return $this === self::Valid || $this === self::ValidProofOldWithCurrentKey || $this === self::ValidProofWithOldKey;
    }

    /** Refresh discovery when the check failed or passed only on the old combination. */
    public function wantsDiscoveryRefresh(): bool
    {
        return $this !== self::Valid && $this !== self::Expired && $this !== self::Missing;
    }
}
