<?php

declare(strict_types=1);

namespace A4\WopiHost\Server;

use A4\WopiHost\Adapter\CheckFileInfoExtender;
use A4\WopiHost\Adapter\FileInfo;
use A4\WopiHost\Adapter\Permissions;
use A4\WopiHost\Adapter\UrlGenerator;
use A4\WopiHost\Adapter\UserInfo;
use A4\WopiHost\HostPage\HostPageRenderer;
use A4\WopiHost\Support\WopiId;
use A4\WopiHost\Support\WopiLogger;
use A4\WopiHost\Support\WopiTime;

/**
 * CheckFileInfo JSON: never a null, booleans are real JSON true/false,
 * Version is a string, OwnerId/UserId are A-Z0-9, capability flags are
 * computed from Capabilities — an extender cannot override them.
 */
final class CheckFileInfoBuilder
{
    /** Properties the core owns. An extender may not set these. */
    private const RESERVED_PREFIXES = ['Supports', 'UserCan'];
    private const RESERVED = ['BaseFileName', 'OwnerId', 'Size', 'UserId', 'Version', 'ReadOnly', 'LastModifiedTime',
        'FileExtension', 'SHA256', 'IsAnonymousUser', 'UserFriendlyName', 'PostMessageOrigin', 'ClosePostMessage',
        'HostEditUrl', 'HostViewUrl', 'CloseUrl', 'FileVersionUrl', 'DownloadUrl', 'SupportedShareUrlTypes'];

    /** Known boolean properties from supported WOPI clients — always cast to bool. */
    private const BOOLEANS = ['AllowAdditionalMicrosoftServices', 'AllowErrorReportPrompt', 'AllowExternalMarketplace',
        'ClosePostMessage', 'DisablePrint', 'DisableTranslation', 'EditModePostMessage', 'EditNotificationPostMessage',
        'FileSharingPostMessage', 'FileVersionPostMessage', 'FileEmbedCommandPostMessage', 'IsAnonymousUser', 'IsEduUser',
        'LicenseCheckForEditIsEnabled', 'ReadOnly', 'RestrictedWebViewOnly', 'TemporarilyNotWritable', 'WebEditingDisabled',
        'IsAdminUser', 'DisableExport', 'DisableCopy', 'HidePrintOption', 'HideSaveOption', 'HideExportOption',
        'EnableOwnerTermination', 'EnableInsertRemoteImage', 'EnableShare', 'HideUserList', 'UserCanOnlyComment',
        'UserCanReview', 'SupportsReviewing', 'DownloadAsPostMessage', 'IsUserLocked', 'EnableRemoteLinkPicker',
        'EnableInsertRemoteFile', 'EnableRemoteAIContent', 'HasContentRange'];

    public function __construct(
        private readonly Capabilities $caps,
        private readonly UrlGenerator $urls,
        private readonly WopiConfig $config,
        private readonly WopiLogger $logger,
        private readonly ?CheckFileInfoExtender $extender = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(FileInfo $file, UserInfo $user, Permissions $perm): array
    {
        $canWrite = $this->caps->userCanWrite($perm);
        $info = [
            'BaseFileName' => $file->baseName,
            'OwnerId' => WopiId::fromPlatformId($file->ownerId),
            'Size' => $file->size,
            'UserId' => WopiId::fromPlatformId($user->wopiUserId),
            'Version' => (string) $file->version,
            'UserFriendlyName' => $user->friendlyName !== '' ? $user->friendlyName : 'Guest',
            'IsAnonymousUser' => $user->isAnonymous,
            'LastModifiedTime' => WopiTime::format($file->lastModified),

            'SupportsLocks' => $this->caps->locks,
            'SupportsGetLock' => $this->caps->locks,
            'SupportsExtendedLockLength' => $this->caps->locks,
            'SupportsUpdate' => $this->caps->update,
            'SupportsRename' => $this->caps->rename,
            'SupportsDeleteFile' => $this->caps->delete,
            'SupportsUserInfo' => false,
            'SupportsContainers' => false,
            'SupportsEcosystem' => false,
            'SupportsCobalt' => false,

            'UserCanWrite' => $canWrite,
            'ReadOnly' => !$canWrite,
            'UserCanRename' => $this->caps->userCanRename($perm),
            'UserCanNotWriteRelative' => !$this->caps->userCanWriteRelative($perm),
            'IsAdminUser' => $user->isAdmin,
        ];
        if ($file->extension !== '') {
            $info['FileExtension'] = $file->extension;
        }
        if ($file->sha256Base64 !== null) {
            $info['SHA256'] = $file->sha256Base64;
        }
        if ($this->config->fileNameMaxLength !== null) {
            $info['FileNameMaxLength'] = $this->config->fileNameMaxLength;
        }

        $origin = HostPageRenderer::origin($this->urls->publicBaseUrl());
        if ($origin !== null) {
            $info['PostMessageOrigin'] = $origin;
        }
        $close = $this->urls->close($file->id);
        if ($close !== null) {
            $info['CloseUrl'] = $close;
            $info['ClosePostMessage'] = true; // MS: a PostMessage flag only together with its URL
        }
        $edit = $this->urls->hostPage($file->id, 'edit');
        if ($edit !== null && $canWrite) {
            $info['HostEditUrl'] = $edit;
        }
        $view = $this->urls->hostPage($file->id, 'view');
        if ($view !== null) {
            $info['HostViewUrl'] = $view;
        }
        $versions = $this->urls->versions($file->id);
        if ($versions !== null) {
            $info['FileVersionUrl'] = $versions;
        }
        $download = $this->urls->download($file->id);
        if ($download !== null) {
            $info['DownloadUrl'] = $download;
        }
        if ($file->folderName !== null) {
            $info['BreadcrumbFolderName'] = $file->folderName;
        }
        if ($file->folderUrl !== null) {
            $info['BreadcrumbFolderUrl'] = $file->folderUrl;
        }
        if ($this->config->breadcrumbBrandName !== null) {
            $info['BreadcrumbBrandName'] = $this->config->breadcrumbBrandName;
        }
        if ($this->config->breadcrumbBrandUrl !== null) {
            $info['BreadcrumbBrandUrl'] = $this->config->breadcrumbBrandUrl;
        }
        $extra = array_filter(['avatar' => $user->avatarUrl, 'mail' => $user->email], static fn ($v) => $v !== null && $v !== '');
        if ($extra !== []) {
            $info['UserExtraInfo'] = $extra;
        }

        if ($this->extender !== null) {
            foreach ($this->extender->extra($file, $user, $perm) as $key => $value) {
                $key = (string) $key;
                if ($this->isReserved($key)) {
                    $this->logger->log('warning', 'CheckFileInfo extender tried to set a core property; ignored', ['property' => $key]);
                    continue;
                }
                $info[$key] = $value;
            }
        }

        return self::normalise($info);
    }

    private function isReserved(string $key): bool
    {
        if (in_array($key, self::RESERVED, true)) {
            return true;
        }
        foreach (self::RESERVED_PREFIXES as $p) {
            if (str_starts_with($key, $p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Drops nulls at every level and casts known booleans (ownCloud 10 sent
     * UserCanWrite as the integer result of a bitwise AND).
     *
     * @param array<string|int, mixed> $data
     * @return array<string|int, mixed>
     */
    public static function normalise(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if ($v === null) {
                continue;
            }
            if (is_array($v)) {
                $v = self::normalise($v);
            } elseif (is_string($k) && (in_array($k, self::BOOLEANS, true) || str_starts_with($k, 'Supports') || str_starts_with($k, 'UserCan'))) {
                $v = self::toBool($v);
            }
            $out[$k] = $v;
        }

        return $out;
    }

    private static function toBool(mixed $v): bool
    {
        if (is_string($v)) {
            return in_array(strtolower(trim($v)), ['1', 'true', 'yes', 'on'], true);
        }

        return (bool) $v;
    }
}
