<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

final class UserInfo
{
    /**
     * @param string  $wopiUserId stable id; mapped to A-Z0-9 by the core if needed
     * @param ?string $avatarUrl  must load WITHOUT cookies (public or signed URL):
     *                            the editor fetches it from its own origin (SameSite)
     */
    public function __construct(
        public readonly string $wopiUserId,
        public readonly string $friendlyName,
        public readonly ?string $email = null,
        public readonly ?string $avatarUrl = null,
        public readonly bool $isAnonymous = false,
        public readonly bool $isAdmin = false,
    ) {
    }
}
