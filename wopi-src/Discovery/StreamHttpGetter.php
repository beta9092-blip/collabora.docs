<?php

declare(strict_types=1);

namespace A4\WopiHost\Discovery;

/** Fetch discovery over cURL when available, otherwise PHP streams. */
final class StreamHttpGetter implements HttpGetter
{
    public function __construct(
        private readonly int $timeoutSeconds = 15,
        private readonly ?string $caFile = null,
        private readonly int $maxBytes = 4 * 1024 * 1024,
    ) {
    }

    public function get(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'https' && $scheme !== 'http') {
            throw new DiscoveryException('Discovery URL must be http(s)');
        }
        if (function_exists('curl_init')) {
            return $this->getWithCurl($url);
        }

        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        if ($this->caFile !== null) {
            $ssl['cafile'] = $this->caFile;
        }
        $context = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => $this->timeoutSeconds, 'ignore_errors' => true, 'follow_location' => 1, 'max_redirects' => 3,
                'header' => "Accept: application/xml, text/xml\r\nUser-Agent: collabora-docs-wopi-host\r\n"],
            'ssl' => $ssl,
        ]);
        $handle = @fopen($url, 'rb', false, $context);
        if ($handle === false) {
            throw new DiscoveryException('Discovery is unreachable');
        }
        try {
            $meta = stream_get_meta_data($handle);
            $status = 0;
            foreach ((array) ($meta['wrapper_data'] ?? []) as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m) === 1) {
                    $status = (int) $m[1];
                }
            }
            if ($status !== 0 && $status !== 200) {
                throw new DiscoveryException('Discovery answered HTTP ' . $status);
            }
            $body = stream_get_contents($handle, $this->maxBytes + 1);
        } finally {
            fclose($handle);
        }
        if ($body === false || strlen($body) > $this->maxBytes) {
            throw new DiscoveryException('Discovery body unreadable or too large');
        }

        return $body;
    }

    private function getWithCurl(string $url): string
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new DiscoveryException('Discovery is unreachable');
        }

        $body = '';
        $tooLarge = false;
        $maxBytes = $this->maxBytes;
        $protocols = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        $options = [
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeoutSeconds),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => ['Accept: application/xml, text/xml'],
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => $protocols,
            CURLOPT_REDIR_PROTOCOLS => $protocols,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_USERAGENT => 'collabora-docs-wopi-host',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;

                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ];
        if ($this->caFile !== null) {
            $options[CURLOPT_CAINFO] = $this->caFile;
        }

        try {
            if (!curl_setopt_array($handle, $options)) {
                throw new DiscoveryException('Unable to configure discovery request');
            }
            $result = curl_exec($handle);
            if ($tooLarge) {
                throw new DiscoveryException('Discovery body unreadable or too large');
            }
            if ($result === false) {
                throw new DiscoveryException('Discovery is unreachable: ' . curl_error($handle));
            }
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($status !== 200) {
                throw new DiscoveryException('Discovery answered HTTP ' . $status);
            }
        } finally {
            curl_close($handle);
        }

        return $body;
    }
}
