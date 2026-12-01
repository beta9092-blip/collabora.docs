<?php

declare(strict_types=1);

namespace A4\WopiHost\HostPage;

final class HostPageOptions
{
    /**
     * @param string                $actionUrl       from ActionUrlBuilder (no token inside)
     * @param int                   $accessTokenTtl  epoch MILLISECONDS (AccessToken::ttl())
     * @param ?string               $editorOrigin    defaults to the origin of $actionUrl
     * @param array<string, string> $wdParams        wd* query parameters of the host-page request
     * @param array<string, string> $extraFormFields extra fields required by a compatible editor
     * @param bool                  $extendedIframePermissions sandbox allow-downloads/allow-modals + media "allow"
     * @param bool                  $allowModals      permit window.print() and other modal dialogs in the editor frame
     * @param ?string               $editUrl          optional URL for opening the document in edit mode
     */
    public function __construct(
        public readonly string $actionUrl,
        #[\SensitiveParameter] public readonly string $accessToken,
        public readonly int $accessTokenTtl,
        public readonly string $title = 'Document',
        public readonly ?string $faviconUrl = null,
        public readonly ?string $closeUrl = null,
        public readonly ?string $sessionEndUrl = null,
        public readonly ?string $editorOrigin = null,
        public readonly ?string $userId = null,
        public readonly ?string $ownerId = null,
        public readonly array $wdParams = [],
        public readonly array $extraFormFields = [],
        public readonly bool $extendedIframePermissions = false,
        public readonly bool $allowModals = false,
        public readonly ?string $cspNonce = null,
        public readonly string $lang = 'en',
        public readonly ?string $editUrl = null,
    ) {
    }
}
