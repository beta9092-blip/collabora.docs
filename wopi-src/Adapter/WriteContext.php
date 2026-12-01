<?php

declare(strict_types=1);

namespace A4\WopiHost\Adapter;

/** Who writes and why. */
final class WriteContext
{
    /**
     * @param string   $platformUserId owner of the token used for this write
     * @param string[] $editors        WOPI user ids from X-WOPI-Editors (all co-authors of this save)
     * @param ?string  $reason         'autosave' | 'exitsave' | 'user' | null (Collabora X-COOL-WOPI-Is* headers)
     */
    public function __construct(
        public readonly string $platformUserId,
        public readonly array $editors,
        public readonly ?string $reason = null,
    ) {
    }
}
