<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

/**
 * Public URLs of the platform. All of them are built from the configured
 * PUBLIC base URL, never from $_SERVER: behind a TLS-terminating proxy PHP sees
 * http:// while the editor signed https:// (proof-key trap).
 */
interface UrlGenerator
{
    /** https://host/…/wopi/files/<id> — no '?', no token. */
    public function wopiSrc(string $fileId): string;

    /** Host page for 'view' / 'edit' / 'editnew'. */
    public function hostPage(string $fileId, string $action): ?string;

    /** CloseUrl, or null. */
    public function close(string $fileId): ?string;

    /** FileVersionUrl, or null. */
    public function versions(string $fileId): ?string;

    /** DownloadUrl, or null. */
    public function download(string $fileId): ?string;

    /** e.g. https://crm.example.com — scheme, host and port the browser sees. */
    public function publicBaseUrl(): string;
}
