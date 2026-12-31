<?php
/**
 * لایه اتصال و کوئری‌های امن PDO (MySQL / SQLite)
 */

function db_connect(array $cfg): PDO
{
    $driver = $cfg['db_driver'] ?? 'mysql';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if ($driver === 'sqlite') {
        $path = $cfg['db_sqlite_path'] ?? 'storage/gym.sqlite';
        if ($path !== '' && $path[0] !== '/' && !preg_match('/^[A-Za-z]:/', $path)) {
            $path = dirname(__DIR__) . '/' . ltrim($path, '/');
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('امکان ایجاد پوشه دیتابیس SQLite وجود ندارد.');
        }
        $pdo = new PDO('sqlite:' . $path, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    $host = $cfg['db_host'] ?? 'localhost';
    $port = $cfg['db_port'] ?? '3306';
    $dsn = 'mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4';
    if (!empty($cfg['db_name'])) {
        $dsn .= ';dbname=' . $cfg['db_name'];
    }
    return new PDO($dsn, $cfg['db_user'] ?? '', $cfg['db_pass'] ?? '', $options);
}

function db(): PDO
{
    global $__db;
    if ($__db instanceof PDO) {
        return $__db;
    }
    if (!defined('APP_CONFIG') || !is_array(APP_CONFIG)) {
        throw new RuntimeException('تنظیمات دیتابیس بارگذاری نشده است. ابتدا سامانه را نصب کنید.');
    }
    $__db = db_connect(APP_CONFIG);
    return $__db;
}

function db_prefix(): string
{
    if (isset($GLOBALS['DB_PREFIX_OVERRIDE'])) {
        return (string) $GLOBALS['DB_PREFIX_OVERRIDE'];
    }
    return defined('DB_PREFIX') ? DB_PREFIX : '';
}

/**
 * اجرای کوئری با جایگزینی امن پیشوند جداول ({prefix})
 */
function q(string $sql, array $params = []): PDOStatement
{
    $sql = str_replace('{prefix}', db_prefix(), $sql);
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function fetch_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function fetch_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function fetch_column(string $sql, array $params = [])
{
    return q($sql, $params)->fetchColumn();
}

function exec_sql(string $sql, array $params = []): int
{
    return q($sql, $params)->rowCount();
}

function table_name(string $table): string
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        throw new InvalidArgumentException('نام جدول نامعتبر است.');
    }
    return '{prefix}' . $table;
}

function db_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    foreach ($cols as $c) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $c)) {
            throw new InvalidArgumentException('نام ستون نامعتبر است.');
        }
    }
    $sql = 'INSERT INTO ' . table_name($table) . ' (' . implode(', ', $cols) . ') VALUES ('
        . implode(', ', array_map(fn($c) => ':' . $c, $cols)) . ')';
    q($sql, $data);
    return (int) db()->lastInsertId();
}

function db_update(string $table, array $data, string $where, array $whereParams = []): int
{
    $sets = [];
    $params = [];
    foreach ($data as $col => $val) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $col)) {
            throw new InvalidArgumentException('نام ستون نامعتبر است.');
        }
        $sets[] = $col . ' = :set_' . $col;
        $params['set_' . $col] = $val;
    }
    if (!$sets) {
        return 0;
    }
    $sql = 'UPDATE ' . table_name($table) . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
    return q($sql, array_merge($params, $whereParams))->rowCount();
}

function db_delete(string $table, string $where, array $params = []): int
{
    return q('DELETE FROM ' . table_name($table) . ' WHERE ' . $where, $params)->rowCount();
}

function db_transaction(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
