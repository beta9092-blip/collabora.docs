<?php

declare(strict_types=1);

namespace A4\WopiHost\Server;

enum ProofMode: string
{
    /** Every request must carry a valid X-WOPI-Proof (production). */
    case Required = 'required';
    /**
     * No signature check. ONLY for the open wopi-validator-core CLI (it does
     * not sign requests) and for adapter Conformance runs. Never in production.
     */
    case Off = 'off';
}
