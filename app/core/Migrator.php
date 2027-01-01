<?php
declare(strict_types=1);

/**
 * Schema migration runner for installs that are upgraded by uploading new files.
 *
 * - The installed schema version lives in {settings}.schema_version (v1 installs have "1").
 * - Each step is database/migrations/NNN_name.php returning `function (Migrator $m): void`.
 * - Every step is written to be idempotent (checks information_schema before each change),
 *   because MySQL DDL auto-commits: a step interrupted half-way can simply be run again.
 * - A named MySQL lock stops two admins from running the upgrade at the same time.
 * - The version is bumped after each step succeeds, so progress is never lost.
 */
final class Migrator
{
    public const LATEST = 4;

    private static ?int $current = null;

    public static function current(): int
    {
        if (self::$current === null) {
            try {
                self::$current = (int)(DB::value("SELECT v FROM {settings} WHERE k = 'schema_version'") ?? 1);
            } catch (Throwable $e) {
                self::$current = 1;
            }
        }
        return self::$current;
    }

    public static function pending(): bool
    {
        return self::current() < self::LATEST;
    }

    /** @return array<int, string> [version => file] of steps still to run */
    public static function steps(): array
    {
        $out = [];
        foreach (glob(ROOT_PATH . '/database/migrations/[0-9][0-9][0-9]_*.php') ?: [] as $f) {
            $v = (int)substr(basename($f), 0, 3);
            if ($v > self::current() && $v <= self::LATEST) {
                $out[$v] = $f;
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * Run all pending steps. Returns the versions applied.
     * @throws RuntimeException when the lock is held or a step fails (earlier steps stay applied)
     */
    public static function run(): array
    {
        $lockName = 'gym_migrate_' . DB::prefix();
        if ((int)DB::value('SELECT GET_LOCK(?, 5)', [$lockName]) !== 1) {
            throw new RuntimeException('به‌روزرسانی دیگری در حال اجراست؛ چند لحظه بعد دوباره امتحان کنید.');
        }
        $applied = [];
        try {
            self::$current = null; // re-read under the lock
            $m = new self();
            foreach (self::steps() as $v => $file) {
                $fn = require $file;
                if (!is_callable($fn)) {
                    throw new RuntimeException('Invalid migration file ' . basename($file));
                }
                $fn($m);
                DB::run("INSERT INTO {settings} (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [(string)$v]);
                self::$current = $v;
                $applied[] = $v;
            }
            DB::run("INSERT INTO {settings} (k, v) VALUES ('schema_upgraded_at', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [now_sql()]);
        } finally {
            DB::value('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
        return $applied;
    }

    // ---- helpers for migration files ----

    /** Execute DDL/DML; write table names as {p}name. */
    public function exec(string $sql, array $params = []): void
    {
        $sql = str_replace('{p}', DB::prefix(), $sql);
        if ($params) {
            DB::pdo()->prepare($sql)->execute($params);
        } else {
            DB::pdo()->exec($sql);
        }
    }

    public function hasTable(string $table): bool
    {
        return (int)DB::value(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [DB::prefix() . $table]
        ) > 0;
    }

    public function hasColumn(string $table, string $column): bool
    {
        return $this->columnType($table, $column) !== null;
    }

    public function columnType(string $table, string $column): ?string
    {
        $t = DB::value(
            'SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
            [DB::prefix() . $table, $column]
        );
        return $t === null ? null : (string)$t;
    }

    public function hasIndex(string $table, string $index): bool
    {
        return (int)DB::value(
            'SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
            [DB::prefix() . $table, $index]
        ) > 0;
    }

    public function setting(string $k, string $v, bool $overwrite = false): void
    {
        $sql = $overwrite
            ? 'INSERT INTO {settings} (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)'
            : 'INSERT IGNORE INTO {settings} (k, v) VALUES (?, ?)';
        DB::run($sql, [$k, $v]);
    }
}
