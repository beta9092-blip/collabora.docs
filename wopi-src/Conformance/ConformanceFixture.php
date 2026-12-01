<?php

declare(strict_types=1);

namespace A4\WopiHost\Conformance;

use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * What an adapter provides to run the Conformance suite on ITS storage,
 * permissions and lock store. A fresh fixture is created for every scenario.
 *
 * Required data set:
 *   users  'alice' (write), 'bob' (write), 'reader' (read only on every file)
 *   files  'doc'   non-empty (any content), 'empty' 0 bytes, 'other' non-empty
 *          — all in one folder; 'missing' = an id that does not exist
 * The server must be built with ProofMode::Off (proof keys are core logic and
 * are tested by the core's own tests).
 */
interface ConformanceFixture
{
    public function server(): RequestHandlerInterface;

    public function requestFactory(): ServerRequestFactoryInterface;

    public function streamFactory(): StreamFactoryInterface;

    public function fileId(string $fileKey): string;

    /** WOPISrc of the file (UrlGenerator::wopiSrc). */
    public function wopiSrc(string $fileKey): string;

    /** @return array{0: string, 1: int} token and access_token_ttl (epoch ms) */
    public function tokenFor(string $userKey, string $fileKey): array;

    /** Take write access away from a user in the PLATFORM (mid-session revocation). */
    public function revokeWrite(string $userKey, string $fileKey): void;

    /** Change the file in storage behind the editor's back (-> 1010 scenario). */
    public function modifyExternally(string $fileKey, string $content): void;

    /** Current bytes of the file straight from storage. */
    public function content(string $fileKey): string;

    /** Host upload limit configured for this fixture (WopiConfig::maxUploadBytes). */
    public function maxUploadBytes(): int;

    /** Move the core clock forward; return false if the adapter cannot (time scenarios are skipped). */
    public function advanceClock(int $seconds): bool;
}
