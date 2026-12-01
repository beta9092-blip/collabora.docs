<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/**
 * UTF-7 (RFC 2152) for WOPI file-name headers: X-WOPI-SuggestedTarget,
 * X-WOPI-RelativeTarget, X-WOPI-RequestedName, X-WOPI-ValidRelativeTarget.
 *
 * Own implementation so the core does not depend on ext-mbstring
 * (utf8_encode is deprecated and wrong for this, see laravel-wopi#13).
 */
final class Utf7
{
    private const B64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

    /** Returns UTF-8, or null when the input is not valid UTF-7. */
    public static function decode(string $input): ?string
    {
        $out = '';
        $len = strlen($input);
        $i = 0;
        while ($i < $len) {
            $c = $input[$i];
            if (ord($c) > 0x7F) {
                return null;
            }
            if ($c !== '+') {
                $out .= $c;
                ++$i;
                continue;
            }
            ++$i;
            if ($i < $len && $input[$i] === '-') {
                $out .= '+';
                ++$i;
                continue;
            }
            $run = '';
            while ($i < $len && strpos(self::B64, $input[$i]) !== false) {
                $run .= $input[$i];
                ++$i;
            }
            if ($i < $len && $input[$i] === '-') {
                ++$i; // the '-' terminator is absorbed
            }
            $bytes = self::decodeBase64Run($run);
            if ($bytes === null) {
                return null;
            }
            $text = self::utf16beToUtf8($bytes);
            if ($text === null) {
                return null;
            }
            $out .= $text;
        }

        return $out;
    }

    /** UTF-8 in, pure-ASCII UTF-7 out (safe as an HTTP header value). */
    public static function encode(string $utf8): string
    {
        if (preg_match('//u', $utf8) !== 1) {
            throw new \InvalidArgumentException('Input is not valid UTF-8');
        }
        $chars = preg_split('//u', $utf8, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        $pending = '';
        foreach ($chars as $ch) {
            if ($ch === '+') {
                $out .= self::flush($pending) . '+-';
                $pending = '';
            } elseif (strlen($ch) === 1 && self::isDirect($ch)) {
                $out .= self::flush($pending) . $ch;
                $pending = '';
            } else {
                $pending .= self::codepointToUtf16be(self::codepoint($ch));
            }
        }

        return $out . self::flush($pending);
    }

    private static function isDirect(string $ch): bool
    {
        // RFC 2152 Set D plus the safe part of Set O; '\\' and '~' are excluded on purpose.
        return preg_match('/^[A-Za-z0-9\'(),.\/:? !"#$%&*;<=>@\[\]^_`{|}-]$/D', $ch) === 1;
    }

    private static function flush(string $utf16): string
    {
        if ($utf16 === '') {
            return '';
        }

        return '+' . rtrim(base64_encode($utf16), '=') . '-';
    }

    private static function decodeBase64Run(string $run): ?string
    {
        if ($run === '') {
            return '';
        }
        $bits = 0;
        $acc = 0;
        $bytes = '';
        foreach (str_split($run) as $ch) {
            $acc = ($acc << 6) | strpos(self::B64, $ch);
            $bits += 6;
            if ($bits >= 8) {
                $bits -= 8;
                $bytes .= chr(($acc >> $bits) & 0xFF);
            }
            $acc &= (1 << $bits) - 1;
        }
        // Leftover bits must be zero padding (< 6 bits).
        if ($bits >= 6 || $acc !== 0) {
            return null;
        }

        return strlen($bytes) % 2 === 0 ? $bytes : null;
    }

    private static function utf16beToUtf8(string $bytes): ?string
    {
        $out = '';
        $n = strlen($bytes);
        for ($i = 0; $i < $n; $i += 2) {
            $unit = (ord($bytes[$i]) << 8) | ord($bytes[$i + 1]);
            if ($unit >= 0xD800 && $unit <= 0xDBFF) {
                if ($i + 3 >= $n) {
                    return null;
                }
                $low = (ord($bytes[$i + 2]) << 8) | ord($bytes[$i + 3]);
                if ($low < 0xDC00 || $low > 0xDFFF) {
                    return null;
                }
                $unit = 0x10000 + (($unit - 0xD800) << 10) + ($low - 0xDC00);
                $i += 2;
            } elseif ($unit >= 0xDC00 && $unit <= 0xDFFF) {
                return null;
            }
            $out .= self::utf8Char($unit);
        }

        return $out;
    }

    private static function utf8Char(int $cp): string
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }

        return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }

    private static function codepoint(string $ch): int
    {
        $b = array_values(unpack('C*', $ch) ?: []);
        return match (count($b)) {
            1 => $b[0],
            2 => (($b[0] & 0x1F) << 6) | ($b[1] & 0x3F),
            3 => (($b[0] & 0x0F) << 12) | (($b[1] & 0x3F) << 6) | ($b[2] & 0x3F),
            default => (($b[0] & 0x07) << 18) | (($b[1] & 0x3F) << 12) | (($b[2] & 0x3F) << 6) | ($b[3] & 0x3F),
        };
    }

    private static function codepointToUtf16be(int $cp): string
    {
        if ($cp < 0x10000) {
            return pack('n', $cp);
        }
        $cp -= 0x10000;

        return pack('n', 0xD800 | ($cp >> 10)) . pack('n', 0xDC00 | ($cp & 0x3FF));
    }
}
