<?php

declare(strict_types=1);

namespace A4\WopiHost\Discovery;

use A4\WopiHost\Support\Clock;
use A4\WopiHost\Support\KeyValueCache;
use A4\WopiHost\Support\NullLogger;
use A4\WopiHost\Support\SystemClock;
use A4\WopiHost\Support\WopiLogger;

/**
 * Discovery with a persistent cache.
 *
 * - fresh for $ttlSeconds (default 12 h; MS: refresh every 12–24 h; the
 *   HTTP Expires header is NOT trusted);
 * - refresh() on proof failure (or success only on the old key), throttled so a
 *   flood of bad signatures cannot turn into a flood of discovery fetches;
 * - on fetch failure a stale copy is served, and the failure is retried after
 *   $failureRetrySeconds — never cached for an hour (EGroupware trap);
 * - purge() for "editor was upgraded" (laravel-wopi: wopi:clear-discovery).
 */
final class DiscoveryClient
{
    private ?Discovery $memo = null;

    public function __construct(
        private readonly string $discoveryUrl,
        private readonly KeyValueCache $cache,
        private readonly HttpGetter $http = new StreamHttpGetter(),
        private readonly Clock $clock = new SystemClock(),
        private readonly WopiLogger $logger = new NullLogger(),
        private readonly int $ttlSeconds = 43200,
        private readonly int $refreshThrottleSeconds = 60,
        private readonly int $failureRetrySeconds = 300,
        private readonly int $staleKeepSeconds = 604800,
    ) {
    }

    public function get(): Discovery
    {
        if ($this->memo !== null) {
            return $this->memo;
        }
        $entry = $this->readEntry();
        $now = $this->clock->now()->getTimestamp();
        if ($entry !== null && $entry['fresh_until'] > $now) {
            return $this->memo = Discovery::parse($entry['xml']);
        }
        if ($entry !== null && ($entry['retry_after'] ?? 0) > $now) {
            return $this->memo = Discovery::parse($entry['xml']); // stale, fetch recently failed
        }

        return $this->memo = $this->fetch($entry);
    }

    /** Force a re-fetch (throttled). Returns the discovery to use now. */
    public function refresh(): Discovery
    {
        $now = $this->clock->now()->getTimestamp();
        $entry = $this->readEntry();
        if ($entry !== null && ($entry['fetched_at'] + $this->refreshThrottleSeconds) > $now) {
            return $this->memo = Discovery::parse($entry['xml']);
        }

        return $this->memo = $this->fetch($entry);
    }

    public function purge(): void
    {
        $this->memo = null;
        $this->cache->delete($this->key());
    }

    /** @param ?array{xml: string, fetched_at: int, fresh_until: int, retry_after?: int} $stale */
    private function fetch(?array $stale): Discovery
    {
        $now = $this->clock->now()->getTimestamp();
        try {
            $xml = $this->http->get($this->discoveryUrl);
            $discovery = Discovery::parse($xml); // validate before caching
        } catch (\Throwable $e) {
            $this->logger->log('warning', 'WOPI discovery fetch failed', ['error' => $e->getMessage()]);
            if ($stale !== null) {
                $stale['retry_after'] = $now + $this->failureRetrySeconds;
                $this->writeEntry($stale);

                return Discovery::parse($stale['xml']);
            }
            throw new DiscoveryException('WOPI discovery unavailable', 0, $e);
        }
        $this->writeEntry(['xml' => $xml, 'fetched_at' => $now, 'fresh_until' => $now + $this->ttlSeconds]);

        return $discovery;
    }

    /** @return ?array{xml: string, fetched_at: int, fresh_until: int, retry_after?: int} */
    private function readEntry(): ?array
    {
        $raw = $this->cache->get($this->key());
        if ($raw === null) {
            return null;
        }
        $entry = json_decode($raw, true);

        return is_array($entry) && is_string($entry['xml'] ?? null) && is_int($entry['fetched_at'] ?? null) && is_int($entry['fresh_until'] ?? null)
            ? $entry : null;
    }

    /** @param array<string, mixed> $entry */
    private function writeEntry(array $entry): void
    {
        $this->cache->set($this->key(), json_encode($entry, JSON_THROW_ON_ERROR), $this->ttlSeconds + $this->staleKeepSeconds);
    }

    private function key(): string
    {
        return 'wopi-discovery:' . $this->discoveryUrl;
    }
}
