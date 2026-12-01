<?php

declare(strict_types=1);

namespace A4\WopiHost\Storage;

use Psr\Http\Message\StreamInterface;
use A4\WopiHost\Adapter\Exception\StorageFullException;

/**
 * Helper for filesystem-backed adapters: write → verify → swap.
 *
 * 1. check free space for the whole file plus a reserve;
 * 2. write to a temp file in the SAME directory (rename must not cross devices);
 * 3. fflush + fsync, compare the size with what was expected;
 * 4. rename() over the target — atomic on POSIX; the reader sees old or new, never half.
 * Any failure removes the temp file and leaves the target untouched.
 */
final class AtomicFileWriter
{
    public function __construct(private readonly int $reserveBytes = 1048576)
    {
    }

    public function write(string $target, StreamInterface $source, int $expectedSize): void
    {
        $dir = dirname($target);
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new \RuntimeException('Target directory is not writable');
        }
        $free = @disk_free_space($dir);
        if ($free !== false && $free < $expectedSize + $this->reserveBytes) {
            throw new StorageFullException('Not enough free space for the new version');
        }
        $tmp = $dir . DIRECTORY_SEPARATOR . '.' . basename($target) . '.' . bin2hex(random_bytes(6)) . '.wopi-tmp';
        $out = @fopen($tmp, 'xb');
        if ($out === false) {
            throw new \RuntimeException('Cannot create a temporary file');
        }
        $ok = false;
        try {
            if ($source->isSeekable()) {
                $source->rewind();
            }
            $written = 0;
            while (!$source->eof()) {
                $chunk = $source->read(65536);
                if ($chunk === '') {
                    continue;
                }
                $n = fwrite($out, $chunk);
                if ($n === false || $n !== strlen($chunk)) {
                    throw new StorageFullException('Short write (disk full or quota)');
                }
                $written += $n;
            }
            if (!fflush($out) || (function_exists('fsync') && !fsync($out))) {
                throw new StorageFullException('Flush failed');
            }
            if ($written !== $expectedSize) {
                throw new \RuntimeException('Size mismatch after write');
            }
            fclose($out);
            $out = null;
            if (!@rename($tmp, $target)) {
                throw new \RuntimeException('Atomic replace failed');
            }
            $ok = true;
        } finally {
            if ($out !== null) {
                fclose($out);
            }
            if (!$ok) {
                @unlink($tmp);
            }
        }
    }
}
