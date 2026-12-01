<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/**
 * File-name rules shared by PutRelativeFile and RenameFile.
 * Conservative on purpose: a name must be valid on Windows, macOS and Linux
 * so a later download does not break.
 */
final class FileName
{
    public const MAX_STEM_LENGTH = 250; // CheckFileInfo FileNameMaxLength default

    private const RESERVED = ['CON', 'PRN', 'AUX', 'NUL', 'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9',
        'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9'];

    /** "Report.final.xlsx" -> ["Report.final", ".xlsx"]; no extension -> [name, ""]. */
    public static function split(string $name): array
    {
        $dot = strrpos($name, '.');
        if ($dot === false || $dot === 0) {
            return [$name, ''];
        }

        return [substr($name, 0, $dot), substr($name, $dot)];
    }

    public static function isValidStem(string $stem): bool
    {
        return $stem !== '' && self::sanitizeStem($stem) === $stem;
    }

    public static function isValid(string $name): bool
    {
        [$stem, $ext] = self::split($name);

        return self::isValidStem($stem) && ($ext === '' || preg_match('/^\.[A-Za-z0-9]{1,16}$/D', $ext) === 1);
    }

    /** Removes what cannot be in a name; returns "" when nothing usable is left. */
    public static function sanitizeStem(string $stem): string
    {
        if (preg_match('//u', $stem) !== 1) {
            return '';
        }
        $clean = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]/u', '', $stem) ?? '';
        $clean = rtrim(trim($clean), '.');
        $clean = trim($clean);
        if ($clean === '' || in_array(strtoupper($clean), self::RESERVED, true)) {
            return '';
        }
        if (self::length($clean) > self::MAX_STEM_LENGTH) {
            $clean = implode('', array_slice(preg_split('//u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_STEM_LENGTH));
            $clean = rtrim($clean, ' .');
        }

        return $clean;
    }

    private static function length(string $utf8): int
    {
        return preg_match_all('/./us', $utf8);
    }
}
