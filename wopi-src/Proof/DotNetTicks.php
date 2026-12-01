<?php

declare(strict_types=1);

namespace A4\WopiHost\Proof;

/** X-WOPI-TimeStamp: 100-ns intervals since 0001-01-01T00:00:00Z (.NET DateTime.Ticks). */
final class DotNetTicks
{
    public const UNIX_EPOCH_TICKS = 621355968000000000;

    public static function toDateTime(int $ticks): \DateTimeImmutable
    {
        $micro = intdiv($ticks - self::UNIX_EPOCH_TICKS, 10);
        $seconds = intdiv($micro, 1000000);
        $rest = $micro % 1000000;
        if ($rest < 0) {
            $rest += 1000000;
            --$seconds;
        }
        $time = \DateTimeImmutable::createFromFormat('U u', sprintf('%d %06d', $seconds, $rest), new \DateTimeZone('UTC'));
        if ($time === false) {
            throw new \InvalidArgumentException('Ticks out of range');
        }

        return $time;
    }

    public static function fromDateTime(\DateTimeInterface $time): int
    {
        return self::UNIX_EPOCH_TICKS + ((int) $time->format('U')) * 10000000 + ((int) $time->format('u')) * 10;
    }

    /** Strict parse of the header: digits only, fits in int64. */
    public static function parse(string $header): ?int
    {
        $header = trim($header);
        if ($header === '' || !ctype_digit($header) || strlen($header) > 19) {
            return null;
        }
        $value = (int) $header;

        return (string) $value === ltrim($header, '0') || $header === '0' ? $value : null;
    }
}
