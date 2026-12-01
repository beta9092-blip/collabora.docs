<?php

declare(strict_types=1);

namespace A4\WopiHost\Compat;

use Psr\Http\Message\ServerRequestInterface;
use A4\WopiHost\Adapter\FileInfo;
use A4\WopiHost\Support\WopiTime;

/**
 * Collabora extensions that our editor and Collabora CODE both send.
 *
 * - X-COOL-WOPI-Timestamp (old: X-LOOL-WOPI-Timestamp) = LastModifiedTime the
 *   editor knows. Mismatch with storage -> 409 {"COOLStatusCode":1010} and NO write.
 * - Successful PutFile returns {"LastModifiedTime": "..."}; otherwise the next
 *   save carries a stale time and gets a false 1010 (online#5680).
 * - X-COOL-WOPI-IsAutosave / IsExitSave / IsModifiedByUser -> save reason.
 * The comparison is a byte-exact string compare against WopiTime::format().
 */
final class CollaboraCompat
{
    /** @return ?array{0: 'COOL'|'LOOL', 1: string} */
    public static function requestTimestamp(ServerRequestInterface $request): ?array
    {
        foreach (['COOL', 'LOOL'] as $flavour) {
            $value = trim($request->getHeaderLine('X-' . $flavour . '-WOPI-Timestamp'));
            if ($value !== '') {
                return [$flavour, $value];
            }
        }

        return null;
    }

    /** true when the editor's view of the file is out of date (-> 1010). */
    public static function isStale(ServerRequestInterface $request, FileInfo $file): bool
    {
        $ts = self::requestTimestamp($request);

        return $ts !== null && $ts[1] !== WopiTime::format($file->lastModified);
    }

    public static function conflictBody(ServerRequestInterface $request): string
    {
        $flavour = self::requestTimestamp($request)[0] ?? 'COOL';

        return json_encode([$flavour . 'StatusCode' => 1010], JSON_THROW_ON_ERROR);
    }

    public static function putFileBody(FileInfo $file): string
    {
        return json_encode(['LastModifiedTime' => WopiTime::format($file->lastModified)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** 'exitsave' | 'autosave' | 'user' | null */
    public static function saveReason(ServerRequestInterface $request): ?string
    {
        foreach (['COOL', 'LOOL'] as $f) {
            if (self::flag($request, "X-{$f}-WOPI-IsExitSave")) {
                return 'exitsave';
            }
            if (self::flag($request, "X-{$f}-WOPI-IsAutosave")) {
                return 'autosave';
            }
            if (self::flag($request, "X-{$f}-WOPI-IsModifiedByUser")) {
                return 'user';
            }
        }

        return null;
    }

    private static function flag(ServerRequestInterface $request, string $header): bool
    {
        return strtolower(trim($request->getHeaderLine($header))) === 'true';
    }
}
