<?php
declare(strict_types=1);

/**
 * Full database backup / restore in pure PHP (v3, ADR-013). No mysqldump, no shell.
 *
 * Format: plain SQL, ONE statement per line (CREATE TABLE collapsed to one line; string values
 * go through PDO::quote, which escapes newlines), framed by a header and an "-- end" trailer so
 * a truncated upload is detected before anything is touched. Only this app's tables (known
 * names with the install's prefix) are dumped, so a shared database is never leaked or clobbered.
 * Restore accepts only statements of the shapes this class writes, for this app's tables.
 */
final class Backup
{
    public const MAGIC = '-- gym-backup v1';
    /** Parent tables first, so the file also imports cleanly by hand (FK checks are off anyway). */
    public const TABLES = ['settings', 'sports', 'coaches', 'coach_sports', 'users', 'login_attempts', 'classes', 'athletes',
        'athlete_sports', 'enrollments', 'attendance', 'assessments', 'plans', 'memberships', 'charges', 'payments', 'payment_allocations',
        'activity_log', 'athlete_accounts', 'sms_log', 'session_cancellations',
        'checkins', 'gateway_transactions', 'password_resets', 'notifications'];
    /** Tables whose rows are transient (or one-time secrets) and are not worth restoring. */
    private const NO_DATA = ['login_attempts', 'password_resets'];
    private const BATCH = 200;

    /** This install's existing tables, in TABLES order. @return string[] bare names */
    public static function existingTables(): array
    {
        $p = DB::prefix();
        $have = array_column(DB::all(
            'SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()'
        ), 't');
        $have = array_flip($have);
        return array_values(array_filter(self::TABLES, static fn($t) => isset($have[$p . $t])));
    }

    public static function gzipAvailable(): bool
    {
        return function_exists('gzopen') && function_exists('gzencode');
    }

    /** Write a dump to $path (gzip when the name ends in .gz). Returns the number of rows written. */
    public static function toFile(string $path): int
    {
        $gz = substr($path, -3) === '.gz';
        $fh = $gz ? gzopen($path, 'wb6') : fopen($path, 'wb');
        if (!$fh) {
            throw new RuntimeException('Cannot write backup file');
        }
        $w = $gz ? static function (string $s) use ($fh): void { gzwrite($fh, $s); } : static function (string $s) use ($fh): void { fwrite($fh, $s); };
        try {
            return self::dump($w);
        } finally {
            $gz ? gzclose($fh) : fclose($fh);
        }
    }

    /** Stream the dump through $write(string). */
    public static function dump(callable $write): int
    {
        $p = DB::prefix();
        $pdo = DB::pdo();
        $tables = self::existingTables();
        $write(self::MAGIC . "\n");
        $write('-- app: ' . APP_VERSION . "\n");
        $write('-- schema: ' . Migrator::current() . "\n");
        $write('-- prefix: ' . $p . "\n");
        $write('-- created: ' . date('c') . "\n");
        $write('-- tables: ' . implode(',', $tables) . "\n");
        $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        $rows = 0;
        foreach ($tables as $t) {
            $name = $p . $t;
            $create = (string)($pdo->query('SHOW CREATE TABLE `' . $name . '`')->fetch(PDO::FETCH_NUM)[1] ?? '');
            $create = preg_replace('/\s*\n\s*/', ' ', $create);
            $create = preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
            $write('DROP TABLE IF EXISTS `' . $name . "`;\n" . $create . ";\n");
            if (in_array($t, self::NO_DATA, true)) {
                continue;
            }
            $cols = array_column($pdo->query('SHOW COLUMNS FROM `' . $name . '`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
            $colList = '(`' . implode('`,`', $cols) . '`)';
            $offset = 0;
            while (true) {
                $st = $pdo->query('SELECT * FROM `' . $name . '` ORDER BY 1 LIMIT ' . self::BATCH . ' OFFSET ' . $offset);
                $batch = $st->fetchAll(PDO::FETCH_NUM);
                if (!$batch) {
                    break;
                }
                $vals = [];
                foreach ($batch as $r) {
                    $vals[] = '(' . implode(',', array_map(static function ($v) use ($pdo) {
                        if ($v === null) {
                            return 'NULL';
                        }
                        if (is_int($v) || is_float($v)) {
                            return (string)$v;
                        }
                        return $pdo->quote((string)$v);
                    }, $r)) . ')';
                }
                $write('INSERT INTO `' . $name . '` ' . $colList . ' VALUES ' . implode(',', $vals) . ";\n");
                $rows += count($batch);
                $offset += self::BATCH;
                if (count($batch) < self::BATCH) {
                    break;
                }
            }
        }
        $write("SET FOREIGN_KEY_CHECKS=1;\n-- end\n");
        return $rows;
    }

    /**
     * Validate an uploaded backup without touching the database.
     * @return array{prefix:string, schema:int, app:string, created:string, statements:int, rows:int}
     */
    public static function inspect(string $path): array
    {
        $info = ['prefix' => null, 'schema' => 0, 'app' => '', 'created' => '', 'statements' => 0, 'rows' => 0];
        $ended = false;
        self::each($path, static function (string $line, int $no) use (&$info, &$ended): void {
            if ($no === 1) {
                if (rtrim($line) !== self::MAGIC) {
                    throw new RuntimeException('این فایل، پشتیبان همین نرم‌افزار نیست.');
                }
                return;
            }
            if (strpos($line, '-- ') === 0) {
                if (preg_match('/^-- (app|schema|prefix|created): ?(.*)$/', rtrim($line), $m)) {
                    $info[$m[1]] = $m[1] === 'schema' ? (int)$m[2] : $m[2];
                }
                if (rtrim($line) === '-- end') {
                    $ended = true;
                }
                return;
            }
            if ($info['prefix'] === null || !preg_match('/^[A-Za-z0-9_]{0,20}$/', (string)$info['prefix'])) {
                throw new RuntimeException('سربرگ فایل پشتیبان ناقص است.');
            }
            self::assertAllowed($line, (string)$info['prefix']);
            $info['statements']++;
            if (strpos($line, 'INSERT INTO') === 0) {
                $info['rows'] += substr_count($line, '),(') + 1;
            }
        });
        if (!$ended) {
            throw new RuntimeException('فایل پشتیبان ناقص است (پایان فایل پیدا نشد). احتمالاً بارگذاری نیمه‌کاره مانده است.');
        }
        if ($info['schema'] < 1 || $info['schema'] > Migrator::LATEST) {
            throw new RuntimeException('نسخه پایگاه داده در فایل پشتیبان (' . fa((string)$info['schema']) . ') با این نسخه نرم‌افزار سازگار نیست.');
        }
        return $info;
    }

    /** Only the statement shapes dump() writes, only for this app's tables under the backup's prefix. */
    private static function assertAllowed(string $line, string $prefix): void
    {
        $line = rtrim($line, "\r\n");
        if ($line === 'SET NAMES utf8mb4;' || $line === 'SET FOREIGN_KEY_CHECKS=0;' || $line === 'SET FOREIGN_KEY_CHECKS=1;') {
            return;
        }
        $names = implode('|', array_map(static fn($t) => preg_quote($prefix . $t, '/'), self::TABLES));
        if (preg_match('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `(' . $names . ')`[ ;]/', $line) && substr($line, -1) === ';') {
            return;
        }
        throw new RuntimeException('فایل پشتیبان شامل دستور غیرمجاز است و بازیابی نمی‌شود.');
    }

    /** Call $fn(line, lineNo) for every line of a plain or gzip file. */
    private static function each(string $path, callable $fn): void
    {
        $fh = function_exists('gzopen') ? gzopen($path, 'rb') : fopen($path, 'rb');
        if (!$fh) {
            throw new RuntimeException('فایل قابل خواندن نیست.');
        }
        $gets = function_exists('gzopen') ? 'gzgets' : 'fgets';
        $close = function_exists('gzopen') ? 'gzclose' : 'fclose';
        try {
            $no = 0;
            while (($line = $gets($fh)) !== false) {
                $no++;
                if ($no === 1 && strncmp($line, "\xEF\xBB\xBF", 3) === 0) {
                    $line = substr($line, 3);
                }
                if (trim($line) === '') {
                    continue;
                }
                $fn($line, $no);
            }
        } finally {
            $close($fh);
        }
    }

    /**
     * Replace this install's data with the backup. Caller must have inspect()ed it and taken a
     * safety backup. Returns the number of statements executed.
     */
    public static function restore(string $path): int
    {
        $info = self::inspect($path);
        $from = (string)$info['prefix'];
        $to = DB::prefix();
        if ($from !== $to && ($from === '' || $to === '')) {
            throw new RuntimeException('پیشوند جدول‌ها در فایل پشتیبان با این نصب فرق دارد و یکی از آن‌ها خالی است؛ بازیابی خودکار ممکن نیست.');
        }
        // Dedicated connection with multi-statements OFF: each line runs as exactly one statement.
        $pdo = DB::singleStatementConnection();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $n = 0;
        try {
            // Drop every table of this app first, so tables newer than the backup do not keep stale rows.
            foreach (array_reverse(self::existingTables()) as $t) {
                $pdo->exec('DROP TABLE IF EXISTS `' . $to . $t . '`');
            }
            self::each($path, static function (string $line) use ($pdo, $from, $to, &$n): void {
                if (strpos($line, '-- ') === 0) {
                    return;
                }
                $sql = rtrim($line, "\r\n");
                if ($from !== $to) {
                    if (strpos($sql, 'CREATE TABLE') === 0) {
                        $sql = str_replace('`' . $from, '`' . $to, $sql); // identifiers + constraint names only
                    } elseif (preg_match('/^(DROP TABLE IF EXISTS|INSERT INTO) `' . preg_quote($from, '/') . '/', $sql)) {
                        $sql = preg_replace('/^(DROP TABLE IF EXISTS|INSERT INTO) `' . preg_quote($from, '/') . '/', '$1 `' . $to, $sql, 1);
                    }
                }
                $pdo->exec(rtrim($sql, ';'));
                $n++;
            });
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        return $n;
    }

    public static function dir(): string
    {
        $d = STORAGE_PATH . '/backups';
        if (!is_dir($d)) {
            @mkdir($d, 0750, true);
        }
        return $d;
    }

    /** Keep the newest $keep automatic safety backups. */
    public static function prune(int $keep = 5): void
    {
        $files = glob(self::dir() . '/pre-restore-*') ?: [];
        rsort($files);
        foreach (array_slice($files, $keep) as $f) {
            @unlink($f);
        }
    }
}
