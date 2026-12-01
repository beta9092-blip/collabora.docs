<?php

declare(strict_types=1);

namespace A4\WopiHost\Conformance;

use Psr\Http\Message\ResponseInterface;
use A4\WopiHost\Support\Utf7;

/**
 * Contract tests every adapter MUST pass (profile E), run over HTTP against
 * the adapter's real WopiServer, storage, permissions and lock store.
 * Framework-free: run it from PHPUnit, from our runner or from a platform CLI.
 *
 *   $report = ConformanceSuite::run(fn () => new MyPlatformFixture());
 *   exit($report->failed() ? 1 : 0);
 */
final class ConformanceSuite
{
    /**
     * Lock state table (research §1.6). Current lock is "A" unless the file is free;
     * 'same' sends "A", 'other' sends "B". [expected status, expected X-WOPI-Lock (null = absent/any)].
     */
    public const LOCK_TABLE = [
        'LOCK/free' => ['LOCK', 'free', 200, null],
        'LOCK/same' => ['LOCK', 'same', 200, null],
        'LOCK/other' => ['LOCK', 'other', 409, 'A'],
        'REFRESH_LOCK/free' => ['REFRESH_LOCK', 'free', 409, ''],
        'REFRESH_LOCK/same' => ['REFRESH_LOCK', 'same', 200, null],
        'REFRESH_LOCK/other' => ['REFRESH_LOCK', 'other', 409, 'A'],
        'UNLOCK/free' => ['UNLOCK', 'free', 409, ''],
        'UNLOCK/same' => ['UNLOCK', 'same', 200, null],
        'UNLOCK/other' => ['UNLOCK', 'other', 409, 'A'],
        'RELOCK/free' => ['RELOCK', 'free', 409, ''],
        'RELOCK/same' => ['RELOCK', 'same', 200, null],
        'RELOCK/other' => ['RELOCK', 'other', 409, 'A'],
        'GET_LOCK/free' => ['GET_LOCK', 'free', 200, ''],
        'GET_LOCK/same' => ['GET_LOCK', 'same', 200, 'A'],
        'GET_LOCK/other' => ['GET_LOCK', 'other', 200, 'A'],
        'PUT/free' => ['PUT', 'free', 409, ''],
        'PUT/same' => ['PUT', 'same', 200, null],
        'PUT/other' => ['PUT', 'other', 409, 'A'],
        'PUT-empty-file/free' => ['PUT_EMPTY', 'free', 200, null],
        'RENAME_FILE/free' => ['RENAME_FILE', 'free', 200, null],
        'RENAME_FILE/same' => ['RENAME_FILE', 'same', 200, null],
        'RENAME_FILE/other' => ['RENAME_FILE', 'other', 409, 'A'],
        'DELETE/free' => ['DELETE', 'free', 200, null],
        'DELETE/locked' => ['DELETE', 'other', 409, 'A'],
    ];

    /** @return array<string, \Closure(ConformanceFixture): void> */
    public static function scenarios(): array
    {
        $s = [
            'CheckFileInfo.Shape' => self::checkFileInfoShape(...),
            'CheckFileInfo.FlagsMatchBehaviour' => self::flagsMatchBehaviour(...),
            'CheckFileInfo.ReaderIsReadOnly' => self::readerIsReadOnly(...),
            'Auth.InvalidTokenIs401' => self::invalidToken(...),
            'Auth.TokenBoundToFile' => self::tokenBoundToFile(...),
            'Auth.MissingFileIs404' => self::missingFile(...),
            'Auth.TtlIsEpochMillis' => self::ttlIsEpochMillis(...),
            'Urls.WopiSrcHasNoQuery' => self::wopiSrcHasNoQuery(...),
            'GetFile.ContentAndVersion' => self::getFileContent(...),
            'GetFile.MaxExpectedSizeIs412' => self::getFile412(...),
            'Locks.MissingOrEmptyLockIs400' => self::lockHeaderRequired(...),
            'Locks.ExtendedLength1024' => self::extendedLockLength(...),
            'Locks.BelongToFileNotUser' => self::lockBelongsToFile(...),
            'Locks.ExpireAfter30Minutes' => self::lockExpires(...),
            'Locks.RefreshExtends' => self::lockRefreshExtends(...),
            'PutFile.VersionChangesNeverRepeats' => self::versionMonotonic(...),
            'PutFile.LastModifiedTimeRoundTrip' => self::lastModifiedRoundTrip(...),
            'PutFile.Collabora1010' => self::collabora1010(...),
            'PutFile.Lool1010' => self::lool1010(...),
            'PutFile.TooLargeIs413' => self::tooLarge(...),
            'PutFile.RevokedWriteMidSession' => self::revokedWrite(...),
            'PutFile.EditorsHeaderAccepted' => self::editorsHeader(...),
            'RenameFile.KeepsIdAndExtension' => self::renameKeepsId(...),
            'RenameFile.Utf7Name' => self::renameUtf7(...),
            'RenameFile.InvalidName' => self::renameInvalid(...),
            'PutRelativeFile.SuggestedNeverConflicts' => self::putRelativeSuggested(...),
            'PutRelativeFile.RelativeExistingIs409' => self::putRelativeExisting(...),
            'PutRelativeFile.BothHeadersRejected' => self::putRelativeBoth(...),
            'Unsupported.Is501' => self::unsupported(...),
        ];
        foreach (self::LOCK_TABLE as $name => $row) {
            $s['LockTable.' . $name] = static fn (ConformanceFixture $f) => self::lockTableRow($f, ...$row);
        }

        return $s;
    }

    /** @param callable(): ConformanceFixture $fixtureFactory */
    public static function run(callable $fixtureFactory, string $filter = ''): ConformanceReport
    {
        $report = new ConformanceReport();
        foreach (self::scenarios() as $name => $scenario) {
            if ($filter !== '' && stripos($name, $filter) === false) {
                continue;
            }
            try {
                $scenario($fixtureFactory());
                $report->add($name, 'pass');
            } catch (ConformanceSkipped $e) {
                $report->add($name, 'skip', $e->getMessage());
            } catch (\Throwable $e) {
                $report->add($name, 'fail', ($e instanceof ConformanceFailure ? '' : get_class($e) . ': ') . $e->getMessage());
            }
        }

        return $report;
    }

    // ---- scenarios ------------------------------------------------------------------

    private static function checkFileInfoShape(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        foreach (['BaseFileName' => 'string', 'OwnerId' => 'string', 'Size' => 'integer', 'UserId' => 'string', 'Version' => 'string'] as $k => $type) {
            self::assert(array_key_exists($k, $info), "required property {$k} missing");
            self::assert(gettype($info[$k]) === $type, "{$k} must be {$type}, got " . gettype($info[$k]));
        }
        self::assert($info['Version'] !== '', 'Version must be non-empty');
        self::assert(preg_match('/^[A-Za-z0-9]+$/D', $info['OwnerId']) === 1, 'OwnerId must be A-Z a-z 0-9 only');
        self::assert(preg_match('/^[A-Za-z0-9]+$/D', $info['UserId']) === 1, 'UserId must be A-Z a-z 0-9 only');
        self::noNulls($info, 'CheckFileInfo');
        foreach ($info as $k => $v) {
            if (str_starts_with($k, 'Supports') || str_starts_with($k, 'UserCan') || in_array($k, ['ReadOnly', 'IsAnonymousUser', 'IsAdminUser', 'ClosePostMessage'], true)) {
                self::assert(is_bool($v), "{$k} must be a JSON boolean, got " . gettype($v));
            }
        }
        if (isset($info['LastModifiedTime'])) {
            self::assert(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{7}Z$/D', $info['LastModifiedTime']) === 1, 'LastModifiedTime must be ISO 8601 UTC with 7 fractional digits');
        }
        self::assert(($info['Size'] ?? -1) === strlen($f->content('doc')), 'Size must equal the stored bytes');
        if (isset($info['PostMessageOrigin'])) {
            self::assert($info['PostMessageOrigin'] !== '*', 'PostMessageOrigin must not be *');
        }
    }

    private static function flagsMatchBehaviour(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        $lock = $c->post('alice', 'doc', 'LOCK', ['X-WOPI-Lock' => 'flags-probe']);
        if ($info['SupportsLocks'] ?? false) {
            self::assert($lock->getStatusCode() === 200, 'SupportsLocks=true but LOCK answered ' . $lock->getStatusCode());
            $get = $c->post('alice', 'doc', 'GET_LOCK');
            self::assert($get->getStatusCode() === 200 && $get->getHeaderLine('X-WOPI-Lock') === 'flags-probe', 'SupportsGetLock but GET_LOCK does not return the lock');
            $c->post('alice', 'doc', 'UNLOCK', ['X-WOPI-Lock' => 'flags-probe']);
        } else {
            self::assert($lock->getStatusCode() === 501, 'SupportsLocks=false but LOCK is not 501');
        }
        $put = $c->putFile('alice', 'empty', 'x');
        if (($info['SupportsUpdate'] ?? false) === false) {
            self::assert($put->getStatusCode() === 501, 'SupportsUpdate=false but PutFile is not 501');
        } else {
            self::assert($put->getStatusCode() !== 501, 'SupportsUpdate=true but PutFile is 501');
        }
        $rel = $c->post('alice', 'doc', 'PUT_RELATIVE', ['X-WOPI-SuggestedTarget' => '.' . self::ext($info['BaseFileName']), 'X-WOPI-Size' => '1'], 'y');
        if ($info['UserCanNotWriteRelative'] ?? true) {
            self::assert($rel->getStatusCode() === 501, 'UserCanNotWriteRelative=true but PutRelativeFile is ' . $rel->getStatusCode());
        } else {
            self::assert($rel->getStatusCode() === 200, 'UserCanNotWriteRelative=false but PutRelativeFile is ' . $rel->getStatusCode());
        }
        $ren = $c->post('alice', 'doc', 'RENAME_FILE', ['X-WOPI-RequestedName' => 'Flags probe']);
        if ($info['SupportsRename'] ?? false) {
            self::assert($ren->getStatusCode() !== 501, 'SupportsRename=true but RenameFile is 501');
        } else {
            self::assert($ren->getStatusCode() === 501, 'SupportsRename=false but RenameFile is not 501');
        }
    }

    private static function readerIsReadOnly(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('reader', 'doc');
        self::assert(($info['UserCanWrite'] ?? null) === false, 'reader: UserCanWrite must be false');
        self::assert(($info['ReadOnly'] ?? null) === true, 'reader: ReadOnly must be true');
        self::assert(!isset($info['HostEditUrl']), 'reader: no HostEditUrl');
        $before = $f->content('doc');
        $r = $c->putFile('reader', 'doc', 'reader overwrite');
        self::assert(in_array($r->getStatusCode(), [401, 404, 409, 501], true), 'reader PutFile must be refused, got ' . $r->getStatusCode());
        self::assert($f->content('doc') === $before, 'reader PutFile changed the file');
        $l = $c->post('reader', 'doc', 'LOCK', ['X-WOPI-Lock' => 'reader']);
        self::assert($l->getStatusCode() !== 200, 'reader must not take a lock');
    }

    private static function invalidToken(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        self::assert($c->raw('GET', 'doc', false, 'garbage.token')->getStatusCode() === 401, 'garbage token must be 401');
        self::assert($c->raw('GET', 'doc', false, '')->getStatusCode() === 401, 'missing token must be 401');
        [$tok] = $f->tokenFor('alice', 'doc');
        $tampered = substr($tok, 0, -2) . (substr($tok, -2) === 'AA' ? 'BB' : 'AA');
        self::assert($c->raw('GET', 'doc', false, $tampered)->getStatusCode() === 401, 'tampered token must be 401');
    }

    private static function tokenBoundToFile(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        [$tokOther] = $f->tokenFor('alice', 'other');
        $r = $c->raw('GET', 'doc', false, $tokOther);
        self::assert(in_array($r->getStatusCode(), [401, 404], true), 'token of another file must not open this one, got ' . $r->getStatusCode());
    }

    private static function missingFile(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $r = $c->request('GET', 'alice', 'missing');
        self::assert($r->getStatusCode() === 404, 'missing file must be 404, got ' . $r->getStatusCode());
    }

    private static function ttlIsEpochMillis(ConformanceFixture $f): void
    {
        [, $ttl] = $f->tokenFor('alice', 'doc');
        $nowMs = (int) (microtime(true) * 1000);
        self::assert($ttl > 1_000_000_000_000, 'access_token_ttl must be epoch milliseconds, got ' . $ttl);
        self::assert($ttl < $nowMs + 3 * 86400 * 1000 + 365 * 86400 * 1000, 'access_token_ttl is absurdly far away');
    }

    private static function wopiSrcHasNoQuery(ConformanceFixture $f): void
    {
        foreach (['doc', 'empty', 'other'] as $k) {
            $src = $f->wopiSrc($k);
            self::assert(!str_contains($src, '?') && !str_contains($src, '#'), "WOPISrc must not contain '?' or '#': {$src}");
            self::assert(preg_match('#^https?://[^/]+/.*files/[^/]+$#D', $src) === 1, "WOPISrc must be absolute and end with files/<id>: {$src}");
        }
    }

    private static function getFileContent(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        $r = $c->request('GET', 'alice', 'doc', true);
        self::assert($r->getStatusCode() === 200, 'GetFile must be 200');
        self::assert((string) $r->getBody() === $f->content('doc'), 'GetFile body differs from storage');
        if ($r->hasHeader('X-WOPI-ItemVersion')) {
            self::assert($r->getHeaderLine('X-WOPI-ItemVersion') === $info['Version'], 'X-WOPI-ItemVersion must equal CheckFileInfo.Version');
        }
        $empty = $c->request('GET', 'alice', 'empty', true);
        self::assert($empty->getStatusCode() === 200 && (string) $empty->getBody() === '', '0-byte file must be served');
    }

    private static function getFile412(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $size = strlen($f->content('doc'));
        $r = $c->request('GET', 'alice', 'doc', true, ['X-WOPI-MaxExpectedSize' => (string) max(0, $size - 1)]);
        self::assert($r->getStatusCode() === 412, 'file larger than X-WOPI-MaxExpectedSize must be 412, got ' . $r->getStatusCode());
        $ok = $c->request('GET', 'alice', 'doc', true, ['X-WOPI-MaxExpectedSize' => (string) $size]);
        self::assert($ok->getStatusCode() === 200, 'file equal to the limit must be served');
    }

    private static function lockHeaderRequired(ConformanceFixture $f): void
    {
        $c = self::lockingClient($f);
        foreach (['LOCK', 'UNLOCK', 'REFRESH_LOCK'] as $op) {
            self::assert($c->post('alice', 'doc', $op)->getStatusCode() === 400, "{$op} without X-WOPI-Lock must be 400");
            self::assert($c->post('alice', 'doc', $op, ['X-WOPI-Lock' => ''])->getStatusCode() === 400, "{$op} with empty X-WOPI-Lock must be 400");
        }
        self::assert($c->post('alice', 'doc', 'LOCK', ['X-WOPI-Lock' => '', 'X-WOPI-OldLock' => 'x'])->getStatusCode() === 400, 'UnlockAndRelock with empty lock must be 400');
    }

    private static function extendedLockLength(ConformanceFixture $f): void
    {
        $c = self::lockingClient($f);
        $long = str_repeat('L', 1024);
        self::assert($c->post('alice', 'doc', 'LOCK', ['X-WOPI-Lock' => $long])->getStatusCode() === 200, '1024-char lock must be accepted');
        $g = $c->post('alice', 'doc', 'GET_LOCK');
        self::assert($g->getHeaderLine('X-WOPI-Lock') === $long, 'the 1024-char lock must come back intact (column too short?)');
        self::assert($c->post('alice', 'other', 'LOCK', ['X-WOPI-Lock' => $long . 'X'])->getStatusCode() === 400, '1025-char lock must be 400');
    }

    private static function lockBelongsToFile(ConformanceFixture $f): void
    {
        $c = self::lockingClient($f);
        self::assert($c->post('alice', 'doc', 'LOCK', ['X-WOPI-Lock' => 'shared'])->getStatusCode() === 200, 'alice LOCK');
        self::assert($c->post('bob', 'doc', 'REFRESH_LOCK', ['X-WOPI-Lock' => 'shared'])->getStatusCode() === 200, 'bob refreshes alice\'s lock id');
        self::assert($c->putFile('bob', 'doc', 'bob wrote', ['X-WOPI-Lock' => 'shared'])->getStatusCode() === 200, 'bob writes under the same lock');
        self::assert($c->post('bob', 'doc', 'UNLOCK', ['X-WOPI-Lock' => 'shared'])->getStatusCode() === 200, 'bob unlocks alice\'s lock');
        self::assert($c->post('alice', 'doc', 'GET_LOCK')->getHeaderLine('X-WOPI-Lock') === '', 'file is free afterwards');
    }

    private static function lockExpires(ConformanceFixture $f): void
    {
        $c = self::lockingClient($f);
        $c->post('alice', 'doc', 'LOCK', ['X-WOPI-Lock' => 'A']);
        if (!$f->advanceClock(29 * 60)) {
            throw new ConformanceSkipped('fixture cannot move the clock');
        }
        self::assert($c->post('bob', 'doc', 'LOCK', ['X-WOPI-Lock' => 'B'])->getStatusCode() === 409, 'lock must still hold at 29 min');
        $f->advanceClock(2 * 60);
        self::assert($c->post('bob', 'doc', 'LOCK', ['X-WOPI-Lock' => 'B'])->getStatusCode() === 200, 'lock must expire after 30 min');
    }

    private static function lockRefreshExtends(ConformanceFixture $f): void
    {
        $c = self::lockingClient($f);
        $c->post('alice', 'doc', 'LOCK', ['X-WOPI-Lock' => 'A']);
        if (!$f->advanceClock(20 * 60)) {
            throw new ConformanceSkipped('fixture cannot move the clock');
        }
        self::assert($c->post('alice', 'doc', 'REFRESH_LOCK', ['X-WOPI-Lock' => 'A'])->getStatusCode() === 200, 'refresh at 20 min');
        $f->advanceClock(20 * 60);
        self::assert($c->post('alice', 'doc', 'GET_LOCK')->getHeaderLine('X-WOPI-Lock') === 'A', 'refreshed lock must hold 40 min after LOCK');
    }

    private static function versionMonotonic(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $seen = [$c->checkFileInfo('alice', 'doc')['Version']];
        $lock = self::maybeLock($c, 'doc');
        foreach (['one', 'two', 'one'] as $content) { // same bytes again must still be a NEW version
            $r = $c->putFile('alice', 'doc', $content, $lock);
            self::assert($r->getStatusCode() === 200, 'PutFile must be 200, got ' . $r->getStatusCode());
            $v = $c->checkFileInfo('alice', 'doc')['Version'];
            self::assert(is_string($v), 'Version must stay a string');
            self::assert(!in_array($v, $seen, true), 'Version repeated: ' . $v);
            if ($r->hasHeader('X-WOPI-ItemVersion')) {
                self::assert($r->getHeaderLine('X-WOPI-ItemVersion') === $v, 'X-WOPI-ItemVersion in PutFile must be the version AFTER the write');
            }
            self::assert($f->content('doc') === $content, 'content not stored');
            $seen[] = $v;
        }
    }

    private static function lastModifiedRoundTrip(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $lock = self::maybeLock($c, 'doc');
        $ts = $c->checkFileInfo('alice', 'doc')['LastModifiedTime'] ?? null;
        self::assert(is_string($ts), 'LastModifiedTime is required for the Collabora flow');
        // Two saves back to back (same second): each uses the time returned by the previous one.
        for ($i = 0; $i < 3; ++$i) {
            $r = $c->putFile('alice', 'doc', 'save ' . $i, $lock + ['X-COOL-WOPI-Timestamp' => $ts]);
            self::assert($r->getStatusCode() === 200, "save {$i} got a false conflict (" . $r->getStatusCode() . ' ' . $r->getBody() . ')');
            $body = json_decode((string) $r->getBody(), true);
            self::assert(is_array($body) && is_string($body['LastModifiedTime'] ?? null), 'PutFile must return {"LastModifiedTime": …}');
            $cfiTs = $c->checkFileInfo('alice', 'doc')['LastModifiedTime'];
            self::assert($body['LastModifiedTime'] === $cfiTs, 'PutFile and CheckFileInfo format LastModifiedTime differently');
            $ts = $body['LastModifiedTime'];
        }
    }

    private static function collabora1010(ConformanceFixture $f): void
    {
        self::stale($f, 'X-COOL-WOPI-Timestamp', 'COOLStatusCode');
    }

    private static function lool1010(ConformanceFixture $f): void
    {
        self::stale($f, 'X-LOOL-WOPI-Timestamp', 'LOOLStatusCode');
    }

    private static function stale(ConformanceFixture $f, string $header, string $key): void
    {
        $c = new WopiTestClient($f);
        $lock = self::maybeLock($c, 'doc');
        $ts = $c->checkFileInfo('alice', 'doc')['LastModifiedTime'];
        $f->advanceClock(5);
        $f->modifyExternally('doc', 'changed in storage');
        $r = $c->putFile('alice', 'doc', 'editor copy', $lock + [$header => $ts]);
        self::assert($r->getStatusCode() === 409, 'stale timestamp must be 409, got ' . $r->getStatusCode());
        $body = json_decode((string) $r->getBody(), true);
        self::assert(($body[$key] ?? null) === 1010, "body must be {\"{$key}\":1010}");
        self::assert($f->content('doc') === 'changed in storage', 'stale save must not overwrite');
    }

    private static function tooLarge(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $lock = self::maybeLock($c, 'doc');
        $before = $f->content('doc');
        $big = str_repeat('x', $f->maxUploadBytes() + 1);
        $r = $c->putFile('alice', 'doc', $big, $lock);
        self::assert($r->getStatusCode() === 413, 'body over the host limit must be 413, got ' . $r->getStatusCode());
        self::assert($f->content('doc') === $before, '413 must leave the file intact');
        // Same without a Content-Length (chunked upload): the stream limit must hold too.
        $r2 = $c->putFile('alice', 'doc', $big, $lock, false);
        self::assert($r2->getStatusCode() === 413, 'chunked body over the limit must be 413, got ' . $r2->getStatusCode());
    }

    private static function revokedWrite(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        self::assert($c->checkFileInfo('alice', 'doc')['UserCanWrite'] === true, 'alice starts as a writer');
        $lock = self::maybeLock($c, 'doc');
        $f->revokeWrite('alice', 'doc');
        $before = $f->content('doc');
        $r = $c->putFile('alice', 'doc', 'after revoke', $lock);
        self::assert(in_array($r->getStatusCode(), [401, 404], true), 'PutFile after revocation must be 401/404, got ' . $r->getStatusCode());
        self::assert($f->content('doc') === $before, 'revoked user changed the file');
        self::assert($c->checkFileInfo('alice', 'doc')['UserCanWrite'] === false, 'CheckFileInfo must reflect the revocation');
    }

    private static function editorsHeader(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $lock = self::maybeLock($c, 'doc');
        $r = $c->putFile('alice', 'doc', 'coauthored', $lock + ['X-WOPI-Editors' => 'alice,bob']);
        self::assert($r->getStatusCode() === 200, 'PutFile with X-WOPI-Editors must be 200');
    }

    private static function renameKeepsId(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        if (!($info['SupportsRename'] ?? false)) {
            throw new ConformanceSkipped('adapter does not rename');
        }
        $lock = self::maybeLock($c, 'doc');
        $r = $c->post('alice', 'doc', 'RENAME_FILE', $lock + ['X-WOPI-RequestedName' => 'Renamed report']);
        self::assert($r->getStatusCode() === 200, 'RenameFile must be 200, got ' . $r->getStatusCode());
        $name = json_decode((string) $r->getBody(), true)['Name'] ?? null;
        self::assert(is_string($name) && $name !== '', 'response must carry {"Name": …}');
        self::assert(!str_ends_with($name, '.' . self::ext($info['BaseFileName'])), 'Name must come back WITHOUT the extension');
        $after = $c->checkFileInfo('alice', 'doc'); // same WOPISrc = same id
        self::assert($after['BaseFileName'] === $name . '.' . self::ext($info['BaseFileName']), 'extension must be kept, got ' . $after['BaseFileName']);
    }

    private static function renameUtf7(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        if (!($info['SupportsRename'] ?? false)) {
            throw new ConformanceSkipped('adapter does not rename');
        }
        $lock = self::maybeLock($c, 'doc');
        $r = $c->post('alice', 'doc', 'RENAME_FILE', $lock + ['X-WOPI-RequestedName' => Utf7::encode('Отчёт 2026 + итоги')]);
        self::assert($r->getStatusCode() === 200, 'UTF-7 rename must be 200');
        self::assert(str_starts_with($c->checkFileInfo('alice', 'doc')['BaseFileName'], 'Отчёт 2026 + итоги'), 'UTF-7 must be decoded');
    }

    private static function renameInvalid(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        if (!($info['SupportsRename'] ?? false)) {
            throw new ConformanceSkipped('adapter does not rename');
        }
        $lock = self::maybeLock($c, 'doc');
        $r = $c->post('alice', 'doc', 'RENAME_FILE', $lock + ['X-WOPI-RequestedName' => 'a/b:c*?']);
        if ($r->getStatusCode() === 200) {
            $name = json_decode((string) $r->getBody(), true)['Name'] ?? '';
            self::assert(preg_match('#[/\\\\:*?"<>|]#', (string) $name) !== 1, 'forbidden characters must not reach storage');
        } else {
            self::assert($r->getStatusCode() === 400 && $r->hasHeader('X-WOPI-InvalidFileNameError'), 'invalid name: 200 with a fixed name or 400 + X-WOPI-InvalidFileNameError');
        }
        $r2 = $c->post('alice', 'doc', 'RENAME_FILE', $lock + ['X-WOPI-RequestedName' => '///']);
        self::assert($r2->getStatusCode() === 400 && $r2->hasHeader('X-WOPI-InvalidFileNameError'), 'unfixable name must be 400 + X-WOPI-InvalidFileNameError');
    }

    private static function putRelativeSuggested(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        if ($info['UserCanNotWriteRelative'] ?? true) {
            throw new ConformanceSkipped('adapter does not implement PutRelativeFile');
        }
        $ext = self::ext($info['BaseFileName']);
        $names = [];
        foreach (['.' . $ext, '.' . $ext, $info['BaseFileName'], Utf7::encode('Копия.' . $ext), 'bad/name?.' . $ext] as $suggested) {
            $r = $c->post('alice', 'doc', 'PUT_RELATIVE', ['X-WOPI-SuggestedTarget' => $suggested], 'copy');
            self::assert($r->getStatusCode() === 200, 'SuggestedTarget must never be 400/409, got ' . $r->getStatusCode() . " for {$suggested}");
            $body = json_decode((string) $r->getBody(), true);
            self::assert(is_string($body['Name'] ?? null) && is_string($body['Url'] ?? null), 'response needs Name and Url');
            self::noNulls($body, 'PutRelativeFile');
            self::assert(!in_array($body['Name'], $names, true), 'Suggested mode must pick a FREE name, got a duplicate ' . $body['Name']);
            self::assert(str_ends_with($body['Name'], '.' . $ext), 'extension must be kept');
            self::assert(!preg_match('#[/\\\\:*?"<>|]#', $body['Name']), 'name must be sanitised');
            $names[] = $body['Name'];
            // Url = WOPISrc of the new file WITH a token; it must work.
            $cfi = $c->absolute('GET', $body['Url']);
            self::assert($cfi->getStatusCode() === 200, 'Url of the new file must open (CheckFileInfo ' . $cfi->getStatusCode() . ')');
            $newInfo = json_decode((string) $cfi->getBody(), true);
            self::assert(($newInfo['BaseFileName'] ?? null) === $body['Name'], 'new file name mismatch');
        }
        self::assert($f->content('doc') !== 'copy', 'Save As must not overwrite the source');
    }

    private static function putRelativeExisting(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        if ($info['UserCanNotWriteRelative'] ?? true) {
            throw new ConformanceSkipped('adapter does not implement PutRelativeFile');
        }
        $otherName = $c->checkFileInfo('alice', 'other')['BaseFileName'];
        $r = $c->post('alice', 'doc', 'PUT_RELATIVE', ['X-WOPI-RelativeTarget' => Utf7::encode($otherName)], 'new');
        self::assert($r->getStatusCode() === 409, 'existing RelativeTarget without overwrite must be 409, got ' . $r->getStatusCode());
        self::assert($r->getHeaderLine('X-WOPI-ValidRelativeTarget') !== '', '409 should offer X-WOPI-ValidRelativeTarget');
        $alt = Utf7::decode($r->getHeaderLine('X-WOPI-ValidRelativeTarget'));
        self::assert($alt !== null && $alt !== $otherName, 'the offered name must be different and valid UTF-7');
        $retry = $c->post('alice', 'doc', 'PUT_RELATIVE', ['X-WOPI-RelativeTarget' => $r->getHeaderLine('X-WOPI-ValidRelativeTarget')], 'new');
        self::assert($retry->getStatusCode() === 200, 'retry with ValidRelativeTarget must be 200');
        $ow = $c->post('alice', 'doc', 'PUT_RELATIVE', ['X-WOPI-RelativeTarget' => Utf7::encode($otherName), 'X-WOPI-OverwriteRelativeTarget' => 'true'], 'overwritten');
        self::assert($ow->getStatusCode() === 200, 'overwrite=true must be 200, got ' . $ow->getStatusCode());
        self::assert($f->content('other') === 'overwritten', 'overwrite did not replace the content');
    }

    private static function putRelativeBoth(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        if ($c->checkFileInfo('alice', 'doc')['UserCanNotWriteRelative'] ?? true) {
            throw new ConformanceSkipped('adapter does not implement PutRelativeFile');
        }
        $r = $c->post('alice', 'doc', 'PUT_RELATIVE', ['X-WOPI-SuggestedTarget' => '.x', 'X-WOPI-RelativeTarget' => 'y.x'], 'z');
        self::assert(in_array($r->getStatusCode(), [400, 501], true), 'both targets must be 400/501');
    }

    private static function unsupported(ConformanceFixture $f): void
    {
        $c = new WopiTestClient($f);
        foreach (['PUT_USER_INFO', 'GET_SHARE_URL', 'COBALT', 'NO_SUCH_OPERATION'] as $op) {
            $r = $c->post('alice', 'doc', $op, [], 'x');
            self::assert($r->getStatusCode() === 501, "{$op} must be 501, got " . $r->getStatusCode());
        }
    }

    private static function lockTableRow(ConformanceFixture $f, string $op, string $state, int $status, ?string $lockHeader): void
    {
        $c = new WopiTestClient($f);
        $info = $c->checkFileInfo('alice', 'doc');
        if (!($info['SupportsLocks'] ?? false)) {
            throw new ConformanceSkipped('adapter runs without locks');
        }
        if ($op === 'DELETE' && !($info['SupportsDeleteFile'] ?? false)) {
            throw new ConformanceSkipped('adapter does not delete');
        }
        if ($op === 'RENAME_FILE' && !($info['SupportsRename'] ?? false)) {
            throw new ConformanceSkipped('adapter does not rename');
        }
        $file = $op === 'PUT_EMPTY' ? 'empty' : 'doc';
        if ($state !== 'free') {
            $set = $c->post('alice', $file, 'LOCK', ['X-WOPI-Lock' => 'A']);
            self::assert($set->getStatusCode() === 200, 'setup LOCK failed: ' . $set->getStatusCode());
        }
        $sent = $state === 'other' ? 'B' : 'A';
        $before = $f->content($file);
        $r = match ($op) {
            'PUT', 'PUT_EMPTY' => $c->putFile('bob', $file, 'new content', ['X-WOPI-Lock' => $sent]),
            'RELOCK' => $c->post('bob', $file, 'LOCK', ['X-WOPI-Lock' => 'C', 'X-WOPI-OldLock' => $sent]),
            'GET_LOCK' => $c->post('bob', $file, 'GET_LOCK'),
            'DELETE' => $c->post('bob', $file, 'DELETE'),
            'RENAME_FILE' => $c->post('bob', $file, 'RENAME_FILE', ['X-WOPI-Lock' => $sent, 'X-WOPI-RequestedName' => 'Lock table']),
            default => $c->post('bob', $file, $op, ['X-WOPI-Lock' => $sent]),
        };
        self::assert($r->getStatusCode() === $status, "{$op}/{$state}: expected {$status}, got " . $r->getStatusCode());
        if ($lockHeader !== null) {
            self::assert($r->hasHeader('X-WOPI-Lock'), "{$op}/{$state}: X-WOPI-Lock header is mandatory here");
            self::assert($r->getHeaderLine('X-WOPI-Lock') === $lockHeader, "{$op}/{$state}: X-WOPI-Lock expected '{$lockHeader}', got '" . $r->getHeaderLine('X-WOPI-Lock') . "'");
        }
        if ($status === 200 && !in_array($op, ['GET_LOCK', 'PUT', 'PUT_EMPTY', 'RENAME_FILE', 'DELETE'], true)) {
            self::assert(!$r->hasHeader('X-WOPI-Lock') || $op === 'GET_LOCK', "{$op}: 200 must not carry X-WOPI-Lock");
        }
        // Post-conditions on the lock and the content.
        if ($op === 'DELETE' && $status === 200) {
            return;
        }
        $now = $c->post('alice', $file, 'GET_LOCK')->getHeaderLine('X-WOPI-Lock');
        $expectedLock = match (true) {
            $op === 'UNLOCK' && $status === 200 => '',
            $op === 'RELOCK' && $status === 200 => 'C',
            $op === 'LOCK' && $state === 'free' => 'A',
            $state === 'free' => '',
            default => 'A',
        };
        self::assert($now === $expectedLock, "{$op}/{$state}: lock afterwards expected '{$expectedLock}', got '{$now}'");
        if (in_array($op, ['PUT', 'PUT_EMPTY'], true)) {
            self::assert($f->content($file) === ($status === 200 ? 'new content' : $before), "{$op}/{$state}: content");
        }
    }

    // ---- helpers --------------------------------------------------------------------

    private static function lockingClient(ConformanceFixture $f): WopiTestClient
    {
        $c = new WopiTestClient($f);
        if (!($c->checkFileInfo('alice', 'doc')['SupportsLocks'] ?? false)) {
            throw new ConformanceSkipped('adapter runs without locks');
        }

        return $c;
    }

    /** Locks the file when the adapter supports locks; returns headers to send with writes. */
    private static function maybeLock(WopiTestClient $c, string $file): array
    {
        if (!($c->checkFileInfo('alice', $file)['SupportsLocks'] ?? false)) {
            return [];
        }
        $r = $c->post('alice', $file, 'LOCK', ['X-WOPI-Lock' => 'conformance']);
        self::assert($r->getStatusCode() === 200, 'LOCK for the write scenario failed');

        return ['X-WOPI-Lock' => 'conformance'];
    }

    private static function ext(string $name): string
    {
        $dot = strrpos($name, '.');

        return $dot === false ? '' : substr($name, $dot + 1);
    }

    private static function noNulls(array $data, string $where): void
    {
        foreach ($data as $k => $v) {
            self::assert($v !== null, "{$where}: property {$k} is null (omit it instead)");
            if (is_array($v)) {
                self::noNulls($v, $where . '.' . $k);
            }
        }
    }

    private static function assert(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new ConformanceFailure($message);
        }
    }
}
