<?php

declare(strict_types=1);

namespace A4\WopiHost\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * For platforms without PSR-7 (Bitrix, Dolibarr, GLPI legacy entry points):
 * build a ServerRequest from the SAPI globals and emit a response by streaming.
 *
 * The body is php://input as a stream, never $_POST. Group-Office-style
 * multipart/form-data: with enable_post_data_reading=On PHP consumes the body
 * and php://input is empty; then the single uploaded file becomes the body.
 */
final class SapiBridge
{
    /**
     * @param array<string, mixed>|null $server defaults to $_SERVER
     * @param array<string, mixed>|null $query  defaults to $_GET
     * @param array<string, mixed>|null $files  defaults to $_FILES
     */
    public static function fromGlobals(
        ServerRequestFactoryInterface $requests,
        StreamFactoryInterface $streams,
        ?array $server = null,
        ?array $query = null,
        ?array $files = null,
        string $inputStream = 'php://input',
    ): ServerRequestInterface {
        $server ??= $_SERVER;
        $query ??= $_GET;
        $files ??= $_FILES;

        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        $https = !empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off';
        $host = (string) ($server['HTTP_HOST'] ?? $server['SERVER_NAME'] ?? 'localhost');
        $uri = ($https ? 'https' : 'http') . '://' . $host . (string) ($server['REQUEST_URI'] ?? '/');

        $request = $requests->createServerRequest($method, $uri, $server)->withQueryParams($query);
        foreach (self::headers($server) as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $input = @fopen($inputStream, 'rb');
        $body = $input === false ? $streams->createStream('') : $streams->createStreamFromResource($input);
        if (stripos($request->getHeaderLine('Content-Type'), 'multipart/form-data') !== false && self::isEmpty($body)) {
            $tmp = self::singleUpload($files);
            if ($tmp !== null) {
                $body = $streams->createStreamFromFile($tmp, 'rb');
            }
        }

        return $request->withBody($body);
    }

    /**
     * Stream the response out: no output buffering, no zlib on this route
     * (compression breaks Content-Length and holds the file in memory).
     */
    public static function emit(ResponseInterface $response, int $chunk = 65536): void
    {
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            // Bitrix urlrewrite.php writes an explicit `HTTP/1.1 200 OK` before
            // including the endpoint. `http_response_code()` alone does not
            // reliably replace that raw status line under FPM, so emit the
            // status line explicitly (numeric code only) and replace the router's header.
            $status = (int) $response->getStatusCode();
            header('HTTP/1.1 ' . $status, true, $status);
            foreach ($response->getHeaders() as $name => $values) {
                foreach ($values as $i => $value) {
                    header($name . ': ' . $value, $i === 0);
                }
            }
        }
        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof()) {
            $data = $body->read($chunk);
            if ($data === '') {
                break;
            }
            echo $data;
            flush();
        }
    }

    /** @return array<string, string> */
    public static function headers(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($value) && !is_int($value)) {
                continue;
            }
            $key = (string) $key;
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = (string) $value;
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $headers[$key === 'CONTENT_TYPE' ? 'Content-Type' : 'Content-Length'] = (string) $value;
            }
        }
        // Some SAPIs hide Authorization (Bearer tokens from SharePoint-style clients).
        if (!isset($headers['Authorization']) && isset($server['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['Authorization'] = (string) $server['REDIRECT_HTTP_AUTHORIZATION'];
        }

        return $headers;
    }

    private static function isEmpty(\Psr\Http\Message\StreamInterface $body): bool
    {
        $size = $body->getSize();
        if ($size !== null) {
            return $size === 0;
        }
        if (!$body->isSeekable()) {
            return false;
        }
        $empty = $body->read(1) === '';
        $body->rewind();

        return $empty;
    }

    private static function singleUpload(array $files): ?string
    {
        $found = [];
        foreach ($files as $file) {
            if (is_array($file) && is_string($file['tmp_name'] ?? null) && ($file['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
                $found[] = $file['tmp_name'];
            }
        }

        return count($found) === 1 ? $found[0] : null;
    }
}
