<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/**
 * The one and only formatter for WOPI timestamps.
 *
 * CheckFileInfo.LastModifiedTime, the PutFile response body and the
 * X-COOL-WOPI-Timestamp comparison all go through format(). Collabora and
 * Nextcloud compare the value as a string, so two formatters mean a false
 * 1010 ("document changed in storage") on the next save.
 *
 * Output: ISO 8601 round-trip form with seven fractional digits in UTC,
 * e.g. 2009-06-15T13:45:30.1234560Z (the .NET "o" format MS documents).
 * Microseconds are kept, so two writes within one second stay distinct.
 */
final class WopiTime
{
    public static function format(\DateTimeInterface $time): string
    {
        $utc = \DateTimeImmutable::createFromInterface($time)->setTimezone(new \DateTimeZone('UTC'));

        return $utc->format('Y-m-d\TH:i:s.u') . '0Z';
    }

    /** Milliseconds since the Unix epoch, as access_token_ttl wants it. */
    public static function epochMillis(\DateTimeInterface $time): int
    {
        return (int) $time->format('U') * 1000 + intdiv((int) $time->format('u'), 1000);
    }

    public static function fromEpochMillis(int $millis): \DateTimeImmutable
    {
        $seconds = intdiv($millis, 1000);
        $micro = ($millis % 1000) * 1000;
        $time = \DateTimeImmutable::createFromFormat('U u', sprintf('%d %06d', $seconds, $micro), new \DateTimeZone('UTC'));
        if ($time === false) {
            throw new \InvalidArgumentException('Bad epoch millis: ' . $millis);
        }

        return $time;
    }
}
