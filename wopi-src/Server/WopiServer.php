<?php

declare(strict_types=1);

namespace A4\WopiHost\Server;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use A4\WopiHost\Adapter\CheckFileInfoExtender;
use A4\WopiHost\Adapter\DeletableFileRepository;
use A4\WopiHost\Adapter\Exception\FileTooLargeException;
use A4\WopiHost\Adapter\Exception\InvalidFileNameException;
use A4\WopiHost\Adapter\Exception\StorageFullException;
use A4\WopiHost\Adapter\FileInfo;
use A4\WopiHost\Adapter\FileRepository;
use A4\WopiHost\Adapter\PermissionResolver;
use A4\WopiHost\Adapter\Permissions;
use A4\WopiHost\Adapter\RelativeFileRepository;
use A4\WopiHost\Adapter\RenamableFileRepository;
use A4\WopiHost\Adapter\UrlGenerator;
use A4\WopiHost\Adapter\UserDirectory;
use A4\WopiHost\Adapter\UserInfo;
use A4\WopiHost\Adapter\WritableFileRepository;
use A4\WopiHost\Adapter\WriteContext;
use A4\WopiHost\Compat\CollaboraCompat;
use A4\WopiHost\Discovery\DiscoveryClient;
use A4\WopiHost\Http\BodyBuffer;
use A4\WopiHost\Http\PayloadTooLargeException;
use A4\WopiHost\Lock\LockOutcome;
use A4\WopiHost\Lock\LockService;
use A4\WopiHost\Lock\LockStoreInterface;
use A4\WopiHost\Proof\ProofKeyVerifier;
use A4\WopiHost\Proof\ProofResult;
use A4\WopiHost\Support\Clock;
use A4\WopiHost\Support\FileName;
use A4\WopiHost\Support\NullLogger;
use A4\WopiHost\Support\SystemClock;
use A4\WopiHost\Support\Utf7;
use A4\WopiHost\Support\WopiId;
use A4\WopiHost\Support\WopiLogger;
use A4\WopiHost\Token\AccessToken;
use A4\WopiHost\Token\TokenCodec;

/**
 * WOPI Files endpoint as a PSR-15 request handler.
 *
 *   GET  …/files/{id}            CheckFileInfo
 *   GET  …/files/{id}/contents   GetFile
 *   POST …/files/{id}/contents   PutFile
 *   POST …/files/{id}            X-WOPI-Override: LOCK (±OldLock) | UNLOCK | REFRESH_LOCK | GET_LOCK
 *                                | PUT_RELATIVE | RENAME_FILE | DELETE | anything else -> 501
 *
 * Order of checks: route -> proof (500) -> token bound to file (401) ->
 * user (401) -> live permissions + file (404) -> operation.
 * Mount it OUTSIDE the platform's CSRF protection and session middleware:
 * WOPI calls are server-to-server and are authorised by the token only.
 */
final class WopiServer implements RequestHandlerInterface
{
    private readonly Capabilities $caps;
    private readonly ?LockService $lockService;
    private readonly CheckFileInfoBuilder $cfi;
    private readonly BodyBuffer $buffer;
    private readonly ProofKeyVerifier $verifier;

    public function __construct(
        private readonly FileRepository $files,
        private readonly PermissionResolver $permissions,
        private readonly UserDirectory $users,
        private readonly UrlGenerator $urls,
        private readonly TokenCodec $tokens,
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
        private readonly WopiConfig $config = new WopiConfig(),
        ?LockStoreInterface $locks = null,
        private readonly ?DiscoveryClient $discovery = null,
        private readonly Clock $clock = new SystemClock(),
        private readonly WopiLogger $logger = new NullLogger(),
        ?CheckFileInfoExtender $extender = null,
    ) {
        if ($config->proofMode === ProofMode::Required && $discovery === null) {
            throw new \InvalidArgumentException('ProofMode::Required needs a DiscoveryClient (proof keys come from discovery)');
        }
        $this->caps = new Capabilities($files, $locks);
        $this->lockService = $locks === null ? null : new LockService($locks, $clock, $config->lockTtlSeconds);
        $this->cfi = new CheckFileInfoBuilder($this->caps, $urls, $config, $logger, $extender);
        $this->buffer = new BodyBuffer($streams);
        $this->verifier = new ProofKeyVerifier($clock, $config->proofMaxAgeSeconds);
    }

    public function capabilities(): Capabilities
    {
        return $this->caps;
    }

    /** Does this request belong to the WOPI endpoint? (for mounting in a router) */
    public function matches(ServerRequestInterface $request): bool
    {
        return preg_match($this->config->routePattern, $request->getUri()->getPath()) === 1;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if (preg_match($this->config->routePattern, $path, $m) !== 1) {
            return $this->status(404);
        }
        $fileId = rawurldecode($m[1]);
        $contents = ($m[2] ?? '') !== '';
        $method = strtoupper($request->getMethod());
        $override = strtoupper(trim($request->getHeaderLine('X-WOPI-Override')));
        $op = self::operation($method, $contents, $override, $request->hasHeader('X-WOPI-OldLock'));

        try {
            $token = $this->accessTokenString($request);

            if ($this->config->proofMode === ProofMode::Required) {
                $proof = $this->checkProof($request, $fileId, $contents, $token ?? '');
                if (!$proof->accepted()) {
                    $this->log('warning', 'WOPI proof rejected', $op, $fileId, ['result' => $proof->value]);

                    return $this->status(500, ['X-WOPI-ServerError' => 'Proof key validation failed (' . $proof->value . ')']);
                }
            }

            $access = $token === null ? null : $this->tokens->decode($token, $fileId);
            if ($access === null) {
                return $this->status(401);
            }
            $user = $this->users->get($access->userId);
            if ($user === null) {
                return $this->status(401);
            }
            $perm = $this->permissions->resolve($access->userId, $fileId);
            $file = $perm->canRead ? $this->files->find($fileId) : null;
            if ($file === null) {
                return $this->status(404); // no file OR no right: do not reveal which
            }
            if ($access->perm !== 'w') {
                // A read-scoped token must not regain write access from live platform rights.
                // CheckFileInfo and operation enforcement must reflect the token's narrower scope.
                $perm = Permissions::readOnly();
            }

            $response = match ($op) {
                'CheckFileInfo' => $this->checkFileInfo($file, $user, $perm),
                'GetFile' => $this->getFile($request, $file),
                'PutFile' => $this->putFile($request, $file, $access, $user, $perm),
                'Lock' => $this->lockOp($perm, $file, fn (LockService $l) => $l->lock($fileId, self::header($request, 'X-WOPI-Lock'))),
                'UnlockAndRelock' => $this->lockOp($perm, $file, fn (LockService $l) => $l->unlockAndRelock($fileId, self::header($request, 'X-WOPI-OldLock'), self::header($request, 'X-WOPI-Lock'))),
                'Unlock' => $this->lockOp($perm, $file, fn (LockService $l) => $l->unlock($fileId, self::header($request, 'X-WOPI-Lock'))),
                'RefreshLock' => $this->lockOp($perm, $file, fn (LockService $l) => $l->refresh($fileId, self::header($request, 'X-WOPI-Lock'))),
                'GetLock' => $this->getLock($file),
                'PutRelativeFile' => $this->putRelative($request, $file, $access, $user, $perm),
                'RenameFile' => $this->rename($request, $file, $perm),
                'DeleteFile' => $this->delete($file, $perm),
                default => $this->status(501),
            };
            $this->log('info', 'WOPI ' . $op, $op, $fileId, ['status' => $response->getStatusCode()]);

            return $response;
        } catch (\Throwable $e) {
            $this->log('error', 'WOPI operation failed', $op, $fileId, ['error' => get_class($e) . ': ' . $e->getMessage()]);

            return $this->status(500, ['X-WOPI-ServerError' => 'Internal error']);
        }
    }

    // ---- dispatch -------------------------------------------------------------------

    private static function operation(string $method, bool $contents, string $override, bool $hasOldLock): string
    {
        if ($contents) {
            return match (true) {
                $method === 'GET' => 'GetFile',
                $method === 'POST' && ($override === 'PUT' || $override === '') => 'PutFile',
                default => 'Unsupported',
            };
        }
        if ($method === 'GET') {
            return 'CheckFileInfo';
        }
        if ($method !== 'POST') {
            return 'Unsupported';
        }

        return match ($override) {
            'LOCK' => $hasOldLock ? 'UnlockAndRelock' : 'Lock',
            'UNLOCK' => 'Unlock',
            'REFRESH_LOCK' => 'RefreshLock',
            'GET_LOCK' => 'GetLock',
            'PUT_RELATIVE' => 'PutRelativeFile',
            'RENAME_FILE' => 'RenameFile',
            'DELETE' => 'DeleteFile',
            default => 'Unsupported', // PUT_USER_INFO, GET_SHARE_URL, COBALT, containers…
        };
    }

    // ---- operations -----------------------------------------------------------------

    private function checkFileInfo(FileInfo $file, UserInfo $user, Permissions $perm): ResponseInterface
    {
        return $this->json(200, $this->cfi->build($file, $user, $perm));
    }

    private function getFile(ServerRequestInterface $request, FileInfo $file): ResponseInterface
    {
        $limitHeader = trim($request->getHeaderLine('X-WOPI-MaxExpectedSize'));
        $limit = ctype_digit($limitHeader) ? (int) $limitHeader : 2147483647; // MS: default = max int32
        if ($file->size > $limit) {
            return $this->status(412);
        }
        $body = $this->files->open($file->id);
        $stream = $body instanceof StreamInterface ? $body : $this->streams->createStreamFromResource($body);

        return $this->responses->createResponse(200)
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Length', (string) $file->size)
            ->withHeader('X-WOPI-ItemVersion', $file->version)
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($stream);
    }

    private function putFile(ServerRequestInterface $request, FileInfo $file, AccessToken $access, UserInfo $user, Permissions $perm): ResponseInterface
    {
        if (!$this->caps->update) {
            return $this->status(501);
        }
        if (!$this->caps->userCanWrite($perm)) {
            return $this->status(401);
        }
        $requestedLock = self::header($request, 'X-WOPI-Lock');
        // Lock and freshness decisions come BEFORE reading the body.
        if ($this->lockService !== null) {
            $outcome = $this->lockService->checkPutFile($file->id, $requestedLock, $file->size);
            if (!$outcome->isOk()) {
                return $this->lockResponse($outcome, $file);
            }
        }
        if (CollaboraCompat::isStale($request, $file)) {
            return $this->responses->createResponse(409)
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream(CollaboraCompat::conflictBody($request)));
        }
        if (self::declaredSize($request) > $this->config->maxUploadBytes) {
            return $this->status(413);
        }
        try {
            [$body, $size] = $this->buffer->buffer($request->getBody(), $this->config->maxUploadBytes);
        } catch (PayloadTooLargeException) {
            return $this->status(413);
        }
        // Re-check the lock after the (possibly long) upload.
        if ($this->lockService !== null) {
            $outcome = $this->lockService->checkPutFile($file->id, $requestedLock, $file->size);
            if (!$outcome->isOk()) {
                return $this->lockResponse($outcome, $file);
            }
        }
        /** @var WritableFileRepository $repo */
        $repo = $this->files;
        try {
            $new = $repo->write($file->id, $body, $size, $this->writeContext($request, $access, $user));
        } catch (FileTooLargeException) {
            return $this->status(413);
        } catch (StorageFullException) {
            return $this->status(500, ['X-WOPI-ServerError' => 'Insufficient storage; file not changed']);
        }

        return $this->responses->createResponse(200)
            ->withHeader('X-WOPI-ItemVersion', $new->version)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streams->createStream(CollaboraCompat::putFileBody($new)));
    }

    /** @param \Closure(LockService): LockOutcome $action */
    private function lockOp(Permissions $perm, FileInfo $file, \Closure $action): ResponseInterface
    {
        if ($this->lockService === null) {
            return $this->status(501);
        }
        if (!$this->caps->userCanLock($perm)) {
            return $this->status(401);
        }

        return $this->lockResponse($action($this->lockService), $file);
    }

    private function getLock(FileInfo $file): ResponseInterface
    {
        if ($this->lockService === null) {
            return $this->status(501);
        }

        return $this->lockResponse($this->lockService->getLock($file->id), $file);
    }

    private function putRelative(ServerRequestInterface $request, FileInfo $file, AccessToken $access, UserInfo $user, Permissions $perm): ResponseInterface
    {
        if (!$this->caps->userCanWriteRelative($perm)) {
            return $this->status(501); // same function feeds UserCanNotWriteRelative
        }
        /** @var RelativeFileRepository $repo */
        $repo = $this->files;
        $suggested = $request->hasHeader('X-WOPI-SuggestedTarget') ? $request->getHeaderLine('X-WOPI-SuggestedTarget') : null;
        $relative = $request->hasHeader('X-WOPI-RelativeTarget') ? $request->getHeaderLine('X-WOPI-RelativeTarget') : null;
        if (($suggested === null) === ($relative === null)) {
            return $this->status(400, ['X-WOPI-ServerError' => 'Exactly one of X-WOPI-SuggestedTarget / X-WOPI-RelativeTarget is required']);
        }
        if (self::declaredSize($request, 'X-WOPI-Size') > $this->config->maxUploadBytes) {
            return $this->status(413);
        }

        $overwrite = false;
        if ($suggested !== null) {
            // Suggested mode: NEVER 400/409 — the host must find an acceptable free name.
            $name = $this->uniqueName($repo, $file, $this->suggestedName($suggested, $file));
        } else {
            $decoded = Utf7::decode($relative);
            if ($decoded === null || !FileName::isValid($decoded)) {
                $fallback = $this->uniqueName($repo, $file, $this->suggestedName($relative, $file));

                return $this->status(400, ['X-WOPI-ValidRelativeTarget' => Utf7::encode($fallback)]);
            }
            $name = $decoded;
            $existing = $repo->findSibling($file->id, $name);
            if ($existing !== null) {
                $overwrite = strtolower(trim($request->getHeaderLine('X-WOPI-OverwriteRelativeTarget'))) === 'true';
                if (!$overwrite) {
                    return $this->status(409, ['X-WOPI-ValidRelativeTarget' => Utf7::encode($this->uniqueName($repo, $file, $name))]);
                }
                if ($this->lockService !== null) {
                    $outcome = $this->lockService->checkUnlocked($existing->id);
                    if (!$outcome->isOk()) {
                        return $this->lockResponse($outcome, $existing);
                    }
                }
                if (!$this->caps->userCanWrite($this->permissions->resolve($access->userId, $existing->id))) {
                    return $this->status(501);
                }
            }
        }

        try {
            [$body, $size] = $this->buffer->buffer($request->getBody(), $this->config->maxUploadBytes);
        } catch (PayloadTooLargeException) {
            return $this->status(413);
        }
        try {
            $new = $repo->createRelative($file->id, $name, $body, $size, $overwrite, $this->writeContext($request, $access, $user));
        } catch (FileTooLargeException) {
            return $this->status(413);
        } catch (StorageFullException) {
            return $this->status(500, ['X-WOPI-ServerError' => 'Insufficient storage']);
        }

        // Token exchange: the new token lives no longer than the one that created it.
        $newPerm = $this->permissions->resolve($access->userId, $new->id);
        $newToken = $this->tokens->issueUntil($access->userId, $new->id, $this->caps->userCanWrite($newPerm) ? 'w' : 'r', $access->expiresAt);
        $result = [
            'Name' => $new->baseName,
            'Url' => $this->urls->wopiSrc($new->id) . '?access_token=' . rawurlencode($newToken->value),
            'HostViewUrl' => $this->urls->hostPage($new->id, 'view'),
            'HostEditUrl' => $this->caps->userCanWrite($newPerm) ? $this->urls->hostPage($new->id, 'edit') : null,
        ];

        return $this->json(200, CheckFileInfoBuilder::normalise($result));
    }

    private function rename(ServerRequestInterface $request, FileInfo $file, Permissions $perm): ResponseInterface
    {
        if (!$this->caps->rename) {
            return $this->status(501);
        }
        if (!$this->caps->userCanRename($perm)) {
            return $this->status(401);
        }
        if ($this->lockService !== null) {
            $outcome = $this->lockService->checkRename($file->id, self::header($request, 'X-WOPI-Lock'));
            if (!$outcome->isOk()) {
                return $this->lockResponse($outcome, $file);
            }
        }
        $decoded = Utf7::decode($request->getHeaderLine('X-WOPI-RequestedName'));
        $stem = $decoded === null ? '' : FileName::sanitizeStem($decoded);
        if ($stem === '') {
            return $this->status(400, ['X-WOPI-InvalidFileNameError' => 'The requested name is empty or not allowed']);
        }
        /** @var RenamableFileRepository $repo */
        $repo = $this->files;
        try {
            $final = $repo->rename($file->id, $stem);
        } catch (InvalidFileNameException $e) {
            return $this->status(400, ['X-WOPI-InvalidFileNameError' => self::ascii($e->getMessage() !== '' ? $e->getMessage() : 'Invalid name')]);
        }

        return $this->json(200, ['Name' => $final]); // without extension (unlike PutRelativeFile)
    }

    private function delete(FileInfo $file, Permissions $perm): ResponseInterface
    {
        if (!$this->caps->delete) {
            return $this->status(501);
        }
        if (!$this->caps->userCanDelete($perm)) {
            return $this->status(401);
        }
        if ($this->lockService !== null) {
            $outcome = $this->lockService->checkUnlocked($file->id);
            if (!$outcome->isOk()) {
                return $this->lockResponse($outcome, $file);
            }
        }
        /** @var DeletableFileRepository $repo */
        $repo = $this->files;
        $repo->delete($file->id);

        return $this->status(200);
    }

    // ---- helpers --------------------------------------------------------------------

    private function checkProof(ServerRequestInterface $request, string $fileId, bool $contents, string $token): ProofResult
    {
        \assert($this->discovery !== null);
        $signedUrl = $this->urls->wopiSrc($fileId) . ($contents ? '/contents' : '');
        $query = self::rawQuery($request);
        if ($query !== '') {
            $signedUrl .= '?' . $query;
        }
        $args = [$token, $signedUrl, $request->getHeaderLine('X-WOPI-TimeStamp'), $request->getHeaderLine('X-WOPI-Proof'), $request->getHeaderLine('X-WOPI-ProofOld')];

        $keys = $this->discovery->get()->proofKeys();
        $result = $keys === null ? ProofResult::Invalid : $this->verifier->verify($keys, ...$args);
        if ($result->wantsDiscoveryRefresh()) {
            // Failed, or passed only on an old combination: our keys may be stale.
            $fresh = $this->discovery->refresh()->proofKeys();
            if (!$result->accepted() && $fresh !== null) {
                $result = $this->verifier->verify($fresh, ...$args);
            }
        }

        return $result;
    }

    /** Query string exactly as sent (REQUEST_URI keeps the client's percent-encoding). */
    private static function rawQuery(ServerRequestInterface $request): string
    {
        $uri = $request->getServerParams()['REQUEST_URI'] ?? null;
        if (is_string($uri) && ($q = strpos($uri, '?')) !== false) {
            return substr($uri, $q + 1);
        }

        return $request->getUri()->getQuery();
    }

    private function accessTokenString(ServerRequestInterface $request): ?string
    {
        $q = $request->getQueryParams()['access_token'] ?? null;
        if (!is_string($q) || $q === '') {
            parse_str($request->getUri()->getQuery(), $parsed);
            $q = $parsed['access_token'] ?? null;
        }
        if (is_string($q) && $q !== '') {
            return $q;
        }
        if ($this->config->acceptBearerHeader && preg_match('/^Bearer\s+(\S+)$/i', $request->getHeaderLine('Authorization'), $m) === 1) {
            return $m[1];
        }

        return null;
    }

    private function writeContext(ServerRequestInterface $request, AccessToken $access, UserInfo $user): WriteContext
    {
        $editors = array_values(array_filter(array_map('trim', explode(',', $request->getHeaderLine('X-WOPI-Editors'))), static fn ($e) => $e !== ''));
        if ($editors === []) {
            $editors = [WopiId::fromPlatformId($user->wopiUserId)];
        }

        return new WriteContext($access->userId, $editors, CollaboraCompat::saveReason($request));
    }

    private function suggestedName(string $header, FileInfo $source): string
    {
        [$sourceStem, $sourceExt] = FileName::split($source->baseName);
        $decoded = Utf7::decode($header) ?? '';
        $decoded = trim($decoded);
        if ($decoded !== '' && $decoded[0] === '.') {
            $ext = preg_match('/^\.[A-Za-z0-9]{1,16}$/D', $decoded) === 1 ? $decoded : $sourceExt;

            return $sourceStem . $ext;
        }
        [$stem, $ext] = FileName::split($decoded);
        $stem = FileName::sanitizeStem($stem);
        if ($ext !== '' && preg_match('/^\.[A-Za-z0-9]{1,16}$/D', $ext) !== 1) {
            $ext = $sourceExt;
        }

        return ($stem !== '' ? $stem : (FileName::sanitizeStem($sourceStem) ?: 'Document')) . ($ext !== '' ? $ext : $sourceExt);
    }

    private function uniqueName(RelativeFileRepository $repo, FileInfo $source, string $name): string
    {
        if ($repo->findSibling($source->id, $name) === null) {
            return $name;
        }
        [$stem, $ext] = FileName::split($name);
        for ($i = 1; $i <= 200; ++$i) {
            $candidate = $stem . ' (' . $i . ')' . $ext;
            if ($repo->findSibling($source->id, $candidate) === null) {
                return $candidate;
            }
        }

        return $stem . ' ' . bin2hex(random_bytes(4)) . $ext;
    }

    private function lockResponse(LockOutcome $outcome, FileInfo $file): ResponseInterface
    {
        $headers = [];
        if ($outcome->lockHeader !== null) {
            $headers['X-WOPI-Lock'] = $outcome->lockHeader;
        }
        if ($outcome->status === 409 && $outcome->failureReason !== null) {
            $headers['X-WOPI-LockFailureReason'] = $outcome->failureReason;
        }
        if ($outcome->status === 400 && $outcome->failureReason !== null) {
            $headers['X-WOPI-ServerError'] = $outcome->failureReason;
        }
        if ($outcome->status === 200) {
            $headers['X-WOPI-ItemVersion'] = $file->version;
        }

        return $this->status($outcome->status, $headers);
    }

    private static function header(ServerRequestInterface $request, string $name): ?string
    {
        return $request->hasHeader($name) ? trim($request->getHeaderLine($name)) : null;
    }

    private static function declaredSize(ServerRequestInterface $request, string $header = 'Content-Length'): int
    {
        $values = [$request->getHeaderLine($header), $request->getHeaderLine('X-WOPI-Size')];
        $max = 0;
        foreach ($values as $v) {
            $v = trim($v);
            if ($v !== '' && ctype_digit($v)) {
                $max = max($max, (int) $v);
            }
        }

        return $max;
    }

    private static function ascii(string $s): string
    {
        return preg_replace('/[^\x20-\x7E]/', '?', $s) ?? 'Invalid name';
    }

    /** @param array<string, string> $headers */
    private function status(int $code, array $headers = []): ResponseInterface
    {
        $response = $this->responses->createResponse($code);
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    /** @param array<string|int, mixed> $data */
    private function json(int $code, array $data): ResponseInterface
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->responses->createResponse($code)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($this->streams->createStream($body));
    }

    /** Never logs the query string or the token. */
    private function log(string $level, string $message, string $op, string $fileId, array $extra = []): void
    {
        $this->logger->log($level, $message, ['operation' => $op, 'file' => $fileId] + $extra);
    }
}
