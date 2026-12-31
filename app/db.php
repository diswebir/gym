<?php
/**
 * لایه ارتباط با پایگاه داده (PDO)
 * پشتیبانی از MySQL / MariaDB و SQLite
 */

class DB
{
    /** @var PDO|null */
    public static $pdo = null;

    public static function init(array $db): void
    {
        $driver = $db['driver'] ?? 'mysql';
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($driver === 'sqlite') {
            $path = $db['path'] ?? (APP_ROOT . '/storage/database.sqlite');
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            self::$pdo = new PDO('sqlite:' . $path, null, null, $options);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
            self::$pdo->exec('PRAGMA journal_mode = WAL');
            self::$pdo->exec('PRAGMA busy_timeout = 5000');
            return;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $db['host'] ?? 'localhost',
            (int) ($db['port'] ?? 3306),
            $db['database'] ?? ''
        );
        self::$pdo = new PDO($dsn, $db['username'] ?? '', $db['password'] ?? '', $options);
        self::$pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public static function connect(array $db): PDO
    {
        $previous = self::$pdo;
        self::init($db);
        $pdo = self::$pdo;
        self::$pdo = $previous;
        return $pdo;
    }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::$pdo->prepare($sql);
        $stmt->execute(array_values($params));
        return $stmt;
    }

    public static function lastId(): int
    {
        return (int) self::$pdo->lastInsertId();
    }

    public static function driver(): string
    {
        return self::$pdo ? self::$pdo->getAttribute(PDO::ATTR_DRIVER_NAME) : 'mysql';
    }

    public static function tx(callable $callback)
    {
        $started = !self::$pdo->inTransaction();
        if ($started) {
            self::$pdo->beginTransaction();
        }
        try {
            $result = $callback();
            if ($started) {
                self::$pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($started && self::$pdo->inTransaction()) {
                self::$pdo->rollBack();
            }
            throw $e;
        }
    }
}

function db(): PDO
{
    return DB::$pdo;
}

function db_all(string $sql, array $params = []): array
{
    return DB::q($sql, $params)->fetchAll();
}

function db_one(string $sql, array $params = [])
{
    $row = DB::q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_val(string $sql, array $params = [])
{
    $value = DB::q($sql, $params)->fetchColumn();
    return $value === false ? null : $value;
}

function db_exec(string $sql, array $params = []): int
{
    return DB::q($sql, $params)->rowCount();
}

function db_insert(string $table, array $data): int
{
    $columns = array_keys($data);
    $placeholders = array_fill(0, count($columns), '?');
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', $placeholders) . ')';
    DB::q($sql, array_values($data));
    return DB::lastId();
}

function db_update(string $table, array $data, string $where, array $params = []): int
{
    $sets = [];
    foreach (array_keys($data) as $column) {
        $sets[] = '`' . $column . '` = ?';
    }
    $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . $where;
    return db_exec($sql, array_merge(array_values($data), $params));
}

function db_delete(string $table, string $where, array $params = []): int
{
    return db_exec('DELETE FROM `' . $table . '` WHERE ' . $where, $params);
}

function db_count(string $table, string $where = '1', array $params = []): int
{
    return (int) db_val('SELECT COUNT(*) FROM `' . $table . '` WHERE ' . $where, $params);
}

function db_exists(string $table): bool
{
    try {
        if (DB::driver() === 'sqlite') {
            return (bool) db_val("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name = ?", [$table]);
        }
        return (bool) db_val(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * ساخت جداول پایگاه داده. خروجی: تعداد جداول ساخته‌شده
 */
function db_create_schema(string $driver): int
{
    $statements = schema_statements($driver);
    foreach ($statements as $sql) {
        DB::q($sql);
    }
    return count($statements);
}

function db_drop_schema(string $driver): void
{
    $tables = ['payments', 'progress', 'attendance', 'enrollments', 'athlete_sports', 'athletes', 'classes', 'coaches', 'sports', 'users', 'settings'];
    foreach ($tables as $table) {
        try {
            if ($driver === 'sqlite') {
                DB::q('DROP TABLE IF EXISTS `' . $table . '`');
            } else {
                DB::q('DROP TABLE IF EXISTS `' . $table . '`');
            }
        } catch (Throwable $e) {
            // نادیده گرفتن خطا هنگام پاک‌سازی
        }
    }
}

require_once __DIR__ . '/schema.php';
