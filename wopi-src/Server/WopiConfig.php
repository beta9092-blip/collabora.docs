<?php

declare(strict_types=1);

namespace A4\WopiHost\Server;

final class WopiConfig
{
    /**
     * @param int    $maxUploadBytes host limit for PutFile / PutRelativeFile (-> 413). Keep it below
     *                               nginx client_max_body_size and PHP post_max_size / upload limits.
     * @param string $routePattern   regex with (1) file id and (2) optional "/contents"
     */
    public function __construct(
        public readonly ProofMode $proofMode = ProofMode::Required,
        public readonly int $maxUploadBytes = 104857600,
        public readonly int $lockTtlSeconds = 1800,
        public readonly int $proofMaxAgeSeconds = 1200,
        public readonly string $routePattern = '#/wopi/files/([^/]+)(/contents)?/?$#D',
        public readonly bool $acceptBearerHeader = true,
        public readonly ?int $fileNameMaxLength = null,
        public readonly ?string $breadcrumbBrandName = null,
        public readonly ?string $breadcrumbBrandUrl = null,
    ) {
        if ($maxUploadBytes < 1) {
            throw new \InvalidArgumentException('maxUploadBytes must be positive');
        }
    }
}
