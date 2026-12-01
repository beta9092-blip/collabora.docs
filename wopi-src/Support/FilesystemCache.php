<?php

declare(strict_types=1);

namespace A4\WopiHost\Support;

/**
 * Cache in a private directory of the platform (e.g. its var/cache).
 * One file per key, written atomically. Good enough for discovery.
 */
final class FilesystemCache implements KeyValueCache
{
    public function __construct(
        private readonly string $directory,
        private readonly Clock $clock = new SystemClock(),
    ) {
    }

    public function get(string $key): ?string
    {
        if (!$this->directoryIsPrivate()) {
            return null;
        }
        $raw = @file_get_contents($this->path($key));
        if ($raw === false || strlen($raw) < 21 || $raw[20] !== "\n") {
            return null;
        }
        $expires = (int) substr($raw, 0, 20);
        if ($expires <= $this->clock->now()->getTimestamp()) {
            return null;
        }

        return substr($raw, 21);
    }

    public function set(string $key, string $value, int $ttlSeconds): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Cannot create cache directory');
        }
        if (!$this->directoryIsPrivate()) {
            throw new \RuntimeException('Cache directory is not private (foreign owner or group/world-writable)');
        }
        $expires = $this->clock->now()->getTimestamp() + max(1, $ttlSeconds);
        $target = $this->path($key);
        $tmp = $target . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $written = @file_put_contents($tmp, sprintf('%020d', $expires) . "\n" . $value, LOCK_EX);
        if ($written !== false) {
            @chmod($tmp, 0600);
        }
        if ($written === false || !@rename($tmp, $target)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot write cache entry');
        }
    }

    public function delete(string $key): void
    {
        @unlink($this->path($key));
    }

    /**
     * Каталог принадлежит процессу и закрыт для записи группе и остальным.
     * Чужой или общедоступный на запись каталог не используется: его содержимое
     * мог подложить другой пользователь сервера.
     */
    private function directoryIsPrivate(): bool
    {
        if (!is_dir($this->directory) || is_link($this->directory)) {
            return false;
        }
        $perms = @fileperms($this->directory);
        if ($perms === false || ($perms & 0022) !== 0) {
            return false;
        }
        if (function_exists('posix_geteuid')) {
            $owner = @fileowner($this->directory);
            if ($owner === false || $owner !== posix_geteuid()) {
                return false;
            }
        }

        return true;
    }

    private function path(string $key): string
    {
        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . 'wopi-' . hash('sha256', $key) . '.cache';
    }
}
