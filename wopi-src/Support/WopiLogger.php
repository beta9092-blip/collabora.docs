<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/**
 * Minimal logger seam (the core has no psr/log dependency; an adapter wraps
 * its PSR-3 logger in three lines).
 *
 * The core never passes a query string or a token here: WOPI tokens travel in
 * the URL, so a logged URL is a leaked token. Context values are scalars.
 */
interface WopiLogger
{
    /**
     * @param 'debug'|'info'|'warning'|'error' $level
     * @param array<string, scalar|null> $context
     */
    public function log(string $level, string $message, array $context = []): void;
}
