<?php

declare(strict_types=1);

namespace A4\WopiHost\Conformance;

use Psr\Http\Message\ResponseInterface;

/** Tiny in-process WOPI client used by the Conformance scenarios. */
final class WopiTestClient
{
    public function __construct(private readonly ConformanceFixture $f)
    {
    }

    /** @return array<string, mixed> */
    public function checkFileInfo(string $user, string $file): array
    {
        $r = $this->request('GET', $user, $file);
        if ($r->getStatusCode() !== 200) {
            throw new ConformanceFailure("CheckFileInfo({$user}, {$file}) answered " . $r->getStatusCode());
        }
        $data = json_decode((string) $r->getBody(), true);
        if (!is_array($data)) {
            throw new ConformanceFailure('CheckFileInfo is not a JSON object');
        }

        return $data;
    }

    /** @param array<string, string> $headers */
    public function post(string $user, string $file, string $override, array $headers = [], string $body = ''): ResponseInterface
    {
        return $this->request('POST', $user, $file, false, ['X-WOPI-Override' => $override] + $headers, $body);
    }

    /** @param array<string, string> $headers */
    public function putFile(string $user, string $file, string $body, array $headers = [], bool $withLength = true): ResponseInterface
    {
        $h = ['X-WOPI-Override' => 'PUT'] + $headers;
        if ($withLength) {
            $h['Content-Length'] = (string) strlen($body);
        }

        return $this->request('POST', $user, $file, true, $h, $body);
    }

    /** @param array<string, string> $headers */
    public function request(string $method, string $user, string $file, bool $contents = false, array $headers = [], string $body = ''): ResponseInterface
    {
        [$token] = $this->f->tokenFor($user, $file);

        return $this->raw($method, $file, $contents, $token, $headers, $body);
    }

    /** @param array<string, string> $headers */
    public function raw(string $method, string $file, bool $contents, string $token, array $headers = [], string $body = ''): ResponseInterface
    {
        $url = $this->f->wopiSrc($file) . ($contents ? '/contents' : '') . ($token !== '' ? '?access_token=' . rawurlencode($token) : '');

        return $this->absolute($method, $url, $headers, $body);
    }

    /** @param array<string, string> $headers */
    public function absolute(string $method, string $url, array $headers = [], string $body = ''): ResponseInterface
    {
        $request = $this->f->requestFactory()->createServerRequest($method, $url, ['REQUEST_METHOD' => $method, 'REQUEST_URI' => self::requestUri($url)]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $request = $request->withQueryParams($query);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        $request = $request->withBody($this->f->streamFactory()->createStream($body));

        return $this->f->server()->handle($request);
    }

    private static function requestUri(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return $path . ($query !== null && $query !== false && $query !== '' ? '?' . $query : '');
    }
}
