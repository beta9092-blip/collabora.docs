<?php

declare(strict_types=1);

namespace A4\WopiHost\Http;

use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Copies a request body (normally php://input) into a temporary stream in
 * 64 KiB chunks, enforcing the host limit BEFORE anything reaches storage.
 * php://temp keeps ≤ 2 MiB in memory and spills to disk above that, so
 * memory_limit is never the limit on file size.
 */
final class BodyBuffer
{
    public function __construct(private readonly StreamFactoryInterface $streams)
    {
    }

    /**
     * @return array{0: StreamInterface, 1: int} rewound stream and its size
     * @throws PayloadTooLargeException
     */
    public function buffer(StreamInterface $body, int $maxBytes): array
    {
        $tmp = fopen('php://temp/maxmemory:2097152', 'w+b');
        if ($tmp === false) {
            throw new \RuntimeException('Cannot open a temporary stream');
        }
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $size = 0;
        while (!$body->eof()) {
            $chunk = $body->read(65536);
            if ($chunk === '') {
                if ($body->eof()) {
                    break;
                }
                continue;
            }
            $size += strlen($chunk);
            if ($size > $maxBytes) {
                fclose($tmp);
                throw new PayloadTooLargeException('Body exceeds ' . $maxBytes . ' bytes');
            }
            $written = fwrite($tmp, $chunk);
            if ($written !== strlen($chunk)) {
                fclose($tmp);
                throw new \RuntimeException('Temporary storage write failed');
            }
        }
        rewind($tmp);

        return [$this->streams->createStreamFromResource($tmp), $size];
    }
}
