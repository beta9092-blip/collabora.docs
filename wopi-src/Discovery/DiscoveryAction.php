<?php

declare(strict_types=1);

namespace A4\WopiHost\Discovery;

final class DiscoveryAction
{
    /** @param string[] $requires */
    public function __construct(
        public readonly string $zone,
        public readonly string $appName,
        public readonly ?string $favIconUrl,
        public readonly string $name,
        public readonly string $ext,
        public readonly string $urlsrc,
        public readonly array $requires = [],
        public readonly bool $isDefault = false,
        public readonly ?string $progid = null,
    ) {
    }

    /** "update" = PutFile + PutRelativeFile, "locks" = Lock family (MS discovery). */
    public function requires(string $capability): bool
    {
        return in_array($capability, $this->requires, true);
    }
}
