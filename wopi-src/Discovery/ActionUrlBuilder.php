<?php

declare(strict_types=1);

namespace A4\WopiHost\Discovery;

/**
 * Turns a discovery urlsrc into the action URL for the host-page form.
 *
 * urlsrc placeholders look like <name=PLACEHOLDER[&]>:
 * - WOPI_SOURCE is always filled (WOPISrc, URL-encoded);
 * - a placeholder with a value in $values is filled, keeping its '&';
 * - every other placeholder is removed WITH its angle brackets — new ones
 *   appear at any time, so "unknown" is the normal case.
 * If urlsrc has no WOPI_SOURCE placeholder (some compatible editors end with
 * "...?"), WOPISrc is appended as a query parameter.
 */
final class ActionUrlBuilder
{
    /** @param array<string, string> $values placeholder => value, e.g. ['UI_LLCC' => 'ru-RU'] */
    public function build(string $urlsrc, string $wopiSrc, array $values = []): string
    {
        if (str_contains($wopiSrc, '?') || str_contains($wopiSrc, '#')) {
            // online#16040: a query in WOPISrc breaks access_token parsing in clients.
            throw new \InvalidArgumentException('WOPISrc must not contain a query string');
        }
        if (preg_match('#^https?://#i', $wopiSrc) !== 1) {
            throw new \InvalidArgumentException('WOPISrc must be an absolute http(s) URL');
        }
        $values['WOPI_SOURCE'] = $wopiSrc;
        $sawWopiSource = false;

        // Some young compatible editors publish the placeholder as a literal
        // query value instead of the angle-bracket WOPI discovery form.  It is
        // unambiguous, so accept it without appending a second WOPISrc.
        $urlsrc = preg_replace_callback(
            '/([?&])(WOPISrc)=WOPI_SOURCE(?=&|$)/i',
            static function (array $m) use ($wopiSrc, &$sawWopiSource): string {
                $sawWopiSource = true;

                return $m[1] . $m[2] . '=' . rawurlencode($wopiSrc);
            },
            $urlsrc,
        ) ?? $urlsrc;

        $url = preg_replace_callback(
            '/<([A-Za-z0-9_]+)=([A-Za-z0-9_]+)(&?)>/',
            static function (array $m) use ($values, &$sawWopiSource): string {
                [, $param, $placeholder, $amp] = $m;
                if ($placeholder === 'WOPI_SOURCE') {
                    $sawWopiSource = true;
                }
                if (!array_key_exists($placeholder, $values) || $values[$placeholder] === '') {
                    return '';
                }

                return $param . '=' . rawurlencode($values[$placeholder]) . $amp;
            },
            $urlsrc,
        );
        if ($url === null) {
            throw new \InvalidArgumentException('Bad urlsrc');
        }
        // Anything left in angle brackets is malformed; drop it too.
        $url = preg_replace('/<[^<>]*>/', '', $url) ?? $url;

        if (!$sawWopiSource) {
            $url = rtrim($url, '&');
            $url .= (str_contains($url, '?') ? (str_ends_with($url, '?') ? '' : '&') : '?') . 'WOPISrc=' . rawurlencode($wopiSrc);
        }

        return self::tidy($url);
    }

    private static function tidy(string $url): string
    {
        $url = preg_replace('/&{2,}/', '&', $url) ?? $url;
        $url = str_replace('?&', '?', $url);

        return rtrim($url, '&?');
    }
}
