<?php

declare(strict_types=1);

namespace A4\WopiHost\Discovery;

/** GET a URL and return the body; throw DiscoveryException on any failure. (No PSR-18 dependency.) */
interface HttpGetter
{
    public function get(string $url): string;
}
