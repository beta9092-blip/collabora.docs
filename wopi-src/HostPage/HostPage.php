<?php

declare(strict_types=1);

namespace A4\WopiHost\HostPage;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

final class HostPage
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly string $html,
        public readonly array $headers,
    ) {
    }

    public function toResponse(ResponseFactoryInterface $responses, StreamFactoryInterface $streams): ResponseInterface
    {
        $response = $responses->createResponse(200)->withBody($streams->createStream($this->html));
        foreach ($this->headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
