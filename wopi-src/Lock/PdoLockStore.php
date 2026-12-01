<?php

declare(strict_types=1);

namespace A4\WopiHost\Lock;

/**
 * Default lock store: one SQL table in the platform database.
 *
 *   wopi_lock(file_id PK, lock_id VARCHAR(1024) case-sensitive, expires_at BIGINT ms)
 *
 * Every operation is ONE statement, so it is atomic without explicit
 * transactions: take-if-free is an upsert whose update branch only fires when
 * the old row has expired; compare-and-set is UPDATE … WHERE lock_id = ?.
 * Drivers: sqlite (≥ 3.24), mysql/mariadb, pgsql.
 *
 * Time comes from the core Clock (one clock for all decisions). Several PHP
 * nodes need synchronised clocks (NTP) — the same requirement as token expiry.
 */
final class PdoLockStore implements LockStoreInterface
{
    private readonly string $driver;

    public function __construct(
        private readonly \PDO $pdo,
        private readonly string $table = 'wopi_lock',
    ) {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/D', $table) !== 1) {
            throw new \InvalidArgumentException('Bad table name');
        }
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $driver = (string) $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new \InvalidArgumentException('Unsupported PDO driver: ' . $driver);
        }
        $this->driver = $driver;
        if ($driver === 'sqlite') {
            $this->pdo->exec('PRAGMA busy_timeout = 10000');
        }
    }

    /** DDL for the platform's migration/installer. */
    public function schemaSql(): string
    {
        $t = $this->table;

        return match ($this->driver) {
            'mysql' => "CREATE TABLE IF NOT EXISTS {$t} (file_id VARBINARY(255) NOT NULL PRIMARY KEY, "
                . 'lock_id VARCHAR(1024) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, expires_at BIGINT NOT NULL) ENGINE=InnoDB',
            'pgsql' => "CREATE TABLE IF NOT EXISTS {$t} (file_id VARCHAR(255) NOT NULL PRIMARY KEY, lock_id VARCHAR(1024) NOT NULL, expires_at BIGINT NOT NULL)",
            default => "CREATE TABLE IF NOT EXISTS {$t} (file_id TEXT NOT NULL PRIMARY KEY, lock_id TEXT NOT NULL, expires_at INTEGER NOT NULL)",
        };
    }

    public function createSchema(): void
    {
        $this->pdo->exec($this->schemaSql());
    }

    public function get(string $fileId, \DateTimeImmutable $now): ?Lock
    {
        $stmt = $this->pdo->prepare("SELECT lock_id, expires_at FROM {$this->table} WHERE file_id = ? AND expires_at > ?");
        $stmt->execute([$fileId, self::ms($now)]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return new Lock((string) $row['lock_id'], self::time((int) $row['expires_at']));
    }

    public function compareAndSet(string $fileId, ?string $expected, string $new, \DateTimeImmutable $expiresAt, \DateTimeImmutable $now): bool
    {
        $exp = self::ms($expiresAt);
        $nowMs = self::ms($now);
        if ($expected === null) {
            $t = $this->table;
            $sql = match ($this->driver) {
                'mysql' => "INSERT INTO {$t} (file_id, lock_id, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE "
                    . 'lock_id = IF(expires_at <= ?, VALUES(lock_id), lock_id), expires_at = IF(expires_at <= ?, VALUES(expires_at), expires_at)',
                default => "INSERT INTO {$t} (file_id, lock_id, expires_at) VALUES (?, ?, ?) ON CONFLICT (file_id) DO UPDATE "
                    . "SET lock_id = excluded.lock_id, expires_at = excluded.expires_at WHERE {$t}.expires_at <= ?",
            };
            $params = $this->driver === 'mysql' ? [$fileId, $new, $exp, $nowMs, $nowMs] : [$fileId, $new, $exp, $nowMs];
        } else {
            $sql = "UPDATE {$this->table} SET lock_id = ?, expires_at = ? WHERE file_id = ? AND lock_id = ? AND expires_at > ?";
            $params = [$new, $exp, $fileId, $expected, $nowMs];
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        // MySQL reports 0 rows when the new values equal the old ones (same-millisecond
        // refresh). Confirm by reading back: success iff the row now holds exactly our write.
        $check = $this->pdo->prepare("SELECT lock_id, expires_at FROM {$this->table} WHERE file_id = ?");
        $check->execute([$fileId]);
        $row = $check->fetch(\PDO::FETCH_ASSOC);

        return $row !== false && (string) $row['lock_id'] === $new && (int) $row['expires_at'] === $exp
            && ($expected !== null || $this->driver === 'mysql');
    }

    public function release(string $fileId, string $expected, \DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM {$this->table} WHERE file_id = ? AND lock_id = ? AND expires_at > ?");
        $stmt->execute([$fileId, $expected, self::ms($now)]);

        return $stmt->rowCount() > 0;
    }

    /** Background cleanup of expired rows (optional; expired rows are already "free"). */
    public function purgeExpired(\DateTimeImmutable $now): int
    {
        $stmt = $this->pdo->prepare("DELETE FROM {$this->table} WHERE expires_at <= ?");
        $stmt->execute([self::ms($now)]);

        return $stmt->rowCount();
    }

    private static function ms(\DateTimeImmutable $t): int
    {
        return (int) $t->format('U') * 1000 + intdiv((int) $t->format('u'), 1000);
    }

    private static function time(int $ms): \DateTimeImmutable
    {
        return \A4\WopiHost\Support\WopiTime::fromEpochMillis($ms);
    }
}
