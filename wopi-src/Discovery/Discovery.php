<?php

declare(strict_types=1);

namespace A4\WopiHost\Discovery;

use A4\WopiHost\Proof\ProofKeySet;

/** Parsed WOPI discovery XML. */
final class Discovery
{
    /**
     * @param DiscoveryAction[]    $actions
     * @param array<string,string> $proofKeyAttributes
     */
    public function __construct(
        public readonly array $actions,
        public readonly array $proofKeyAttributes,
    ) {
    }

    public static function parse(string $xml): self
    {
        if (trim($xml) === '') {
            throw new DiscoveryException('Empty discovery document');
        }
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new DiscoveryException('DTDs are not allowed in discovery (XXE)');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            // No network, no entity expansion; discovery is small.
            $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($doc === false || $doc->getName() !== 'wopi-discovery') {
            throw new DiscoveryException('Not a wopi-discovery document');
        }

        $actions = [];
        foreach ($doc->{'net-zone'} as $zone) {
            $zoneName = (string) ($zone['name'] ?? '');
            foreach ($zone->app as $app) {
                $appName = (string) ($app['name'] ?? '');
                $fav = (string) ($app['favIconUrl'] ?? '');
                foreach ($app->action as $action) {
                    $urlsrc = (string) ($action['urlsrc'] ?? '');
                    $name = (string) ($action['name'] ?? '');
                    if ($urlsrc === '' || $name === '') {
                        continue;
                    }
                    $requires = array_values(array_filter(array_map('trim', explode(',', (string) ($action['requires'] ?? '')))));
                    $actions[] = new DiscoveryAction(
                        $zoneName,
                        $appName,
                        $fav !== '' ? $fav : null,
                        $name,
                        strtolower((string) ($action['ext'] ?? '')),
                        $urlsrc,
                        $requires,
                        strtolower((string) ($action['default'] ?? '')) === 'true',
                        ($action['progid'] ?? null) !== null ? (string) $action['progid'] : null,
                    );
                }
            }
        }

        $proof = [];
        foreach ($doc->{'proof-key'} as $key) {
            foreach ($key->attributes() as $k => $v) {
                $proof[strtolower((string) $k)] = (string) $v;
            }
            break;
        }

        return new self($actions, $proof);
    }

    /**
     * Action for an extension (without dot) and an action name, honouring
     * net-zone preference. Zones not listed come last, in document order.
     *
     * @param string[] $zonePreference e.g. ['external-https', 'external-http']
     */
    public function find(string $extension, string $action, array $zonePreference = []): ?DiscoveryAction
    {
        $extension = strtolower(ltrim($extension, '.'));
        $best = null;
        $bestRank = PHP_INT_MAX;
        foreach ($this->actions as $candidate) {
            if ($candidate->name !== $action || $candidate->ext !== $extension) {
                continue;
            }
            $rank = array_search($candidate->zone, $zonePreference, true);
            $rank = $rank === false ? count($zonePreference) : $rank;
            if ($rank < $bestRank) {
                $best = $candidate;
                $bestRank = $rank;
            }
        }

        return $best;
    }

    public function proofKeys(): ?ProofKeySet
    {
        return $this->proofKeyAttributes === [] ? null : ProofKeySet::fromDiscoveryAttributes($this->proofKeyAttributes);
    }
}
