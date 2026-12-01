<?php

declare(strict_types=1);

namespace Collabora\Docs\Bitrix;

final class Secrets
{
    /** @return array{keys: array<string,string>, activeKid: string} */
    public static function tokenKeys(): array
    {
        $raw = (string) \Bitrix\Main\Config\Option::get(Options::MODULE_ID, 'token_keys', '');
        $data = $raw === '' ? null : json_decode($raw, true);
        if (is_array($data) && isset($data['keys'], $data['activeKid']) && $data['keys'] !== []) {
            return ['keys' => $data['keys'], 'activeKid' => (string) $data['activeKid']];
        }

        $kid = 'k' . date('Ymd');
        $created = ['keys' => [$kid => base64_encode(random_bytes(32))], 'activeKid' => $kid];
        \Bitrix\Main\Config\Option::set(
            Options::MODULE_ID,
            'token_keys',
            json_encode($created, JSON_THROW_ON_ERROR)
        );

        return $created;
    }
}

