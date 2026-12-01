<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

final class PdfStream
{
    public static function viewerPage(string $pdfUrl, string $title): string
    {
        $url = htmlspecialchars($pdfUrl, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $buttonLabel = 'Открыть PDF в новой вкладке';

        return <<<HTML
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>{$safeTitle}</title>
<style>
html,body{width:100%;height:100%;margin:0;overflow:hidden;font-family:system-ui,sans-serif}
.toolbar{height:44px;box-sizing:border-box;display:flex;align-items:center;padding:0 12px;background:#f3f4f6;border-bottom:1px solid #d1d5db}
.toolbar a{display:inline-flex;align-items:center;min-height:30px;padding:0 12px;border:1px solid #1158c7;border-radius:6px;background:#1f6feb;color:#fff;font-size:13px;font-weight:600;text-decoration:none}
.toolbar a:hover{background:#1158c7}
.toolbar a:focus-visible{outline:2px solid #0969da;outline-offset:2px}
iframe{display:block;width:100%;height:calc(100% - 44px);border:0}
</style>
</head>
<body>
<div class="toolbar"><a href="{$url}" target="_blank" rel="noopener noreferrer">{$buttonLabel}</a></div>
<iframe src="{$url}" title="{$safeTitle}"></iframe>
</body>
</html>
HTML;
    }

    /**
     * Stream an authorized Disk PDF for the browser's built-in viewer.
     *
     * @param array{id:string,name:string,size:int,versionId:string,updatedAt:int} $file
     */
    public static function send(string $fileId, array $file): never
    {
        $size = (int) ($file['size'] ?? -1);
        if ($size < 0) {
            self::fail(500, 'Не удалось определить размер PDF-файла.');
        }

        $source = Factory::gateway()->openContent($fileId);
        if (!is_resource($source)) {
            self::fail(500, 'Не удалось прочитать PDF-файл.');
        }

        $updatedAt = max(0, (int) ($file['updatedAt'] ?? 0));
        $etag = '"' . hash('sha256', implode(':', [
            $fileId,
            (string) ($file['versionId'] ?? ''),
            (string) $size,
            (string) $updatedAt,
        ])) . '"';
        $rangeHeader = trim((string) ($_SERVER['HTTP_RANGE'] ?? ''));
        $ifRange = trim((string) ($_SERVER['HTTP_IF_RANGE'] ?? ''));
        if ($rangeHeader !== '' && $ifRange !== '' && !hash_equals($etag, $ifRange)) {
            $rangeHeader = '';
        }

        [$status, $start, $end] = self::resolveRange($rangeHeader, $size);
        if ($status === 416) {
            fclose($source);
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            header('Content-Length: 0');
            header('Cache-Control: private, no-store');
            exit;
        }
        if ($start > 0 && fseek($source, $start) !== 0) {
            fclose($source);
            self::fail(500, 'Не удалось прочитать PDF-файл.');
        }

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            fclose($source);
            self::fail(500, 'Не удалось передать PDF-файл браузеру.');
        }

        $name = str_replace('\\', '/', (string) ($file['name'] ?? 'document.pdf'));
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?: 'document.pdf';
        $asciiName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?: 'document.pdf';
        $asciiName = addcslashes($asciiName, '\\"');
        $length = max(0, $end - $start + 1);

        http_response_code($status);
        header('Content-Type: application/pdf');
        header(
            'Content-Disposition: inline; filename="' . $asciiName
            . '"; filename*=UTF-8\'\'' . rawurlencode($name)
        );
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $length);
        header('ETag: ' . $etag);
        if ($updatedAt > 0) {
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $updatedAt) . ' GMT');
        }
        if ($status === 206) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }

        while (ob_get_level() > 0) {
            if (!ob_end_clean()) {
                error_log('[collabora.docs] Unable to clear an output buffer before streaming a PDF.');
                break;
            }
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD' && $length > 0) {
            $copied = stream_copy_to_stream($source, $output, $length);
            if ($copied === false || $copied !== $length) {
                error_log('[collabora.docs] PDF stream ended before the advertised content length.');
            }
        }

        fclose($output);
        fclose($source);
        exit;
    }

    /**
     * @return array{int,int,int} status, first byte, last byte
     */
    private static function resolveRange(string $header, int $size): array
    {
        $fullResponse = [200, 0, $size - 1];
        if ($header === '' || !str_starts_with($header, 'bytes=')) {
            return $fullResponse;
        }

        $specification = substr($header, 6);
        if (str_contains($specification, ',')
            || preg_match('/^(\d*)-(\d*)$/D', $specification, $matches) !== 1
            || ($matches[1] === '' && $matches[2] === '')) {
            return $fullResponse;
        }
        if ($size === 0) {
            return [416, 0, -1];
        }

        if ($matches[1] === '') {
            $suffixLength = self::parseUnsigned($matches[2]);
            if ($suffixLength === 0) {
                return [416, 0, -1];
            }
            $start = $suffixLength === null ? 0 : max(0, $size - $suffixLength);

            return [206, $start, $size - 1];
        }

        $start = self::parseUnsigned($matches[1]);
        if ($start === null || $start >= $size) {
            return [416, 0, -1];
        }

        $end = $matches[2] === '' ? $size - 1 : self::parseUnsigned($matches[2]);
        $end = $end === null ? $size - 1 : min($end, $size - 1);
        if ($end < $start) {
            return [416, 0, -1];
        }

        return [206, $start, $end];
    }

    private static function parseUnsigned(string $value): ?int
    {
        $normalized = ltrim($value, '0');
        if ($normalized === '') {
            return 0;
        }

        $maximum = (string) PHP_INT_MAX;
        if (strlen($normalized) > strlen($maximum)
            || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) > 0)) {
            return null;
        }

        return (int) $normalized;
    }

    private static function fail(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $message;
        exit;
    }
}
