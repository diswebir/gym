<?php
declare(strict_types=1);

/**
 * Thin PDO wrapper. Table names are written as {name} in SQL and expanded with
 * the configured prefix; values are ALWAYS bound parameters, never interpolated.
 */
final class DB
{
    private static ?PDO $pdo = null;
    private static string $prefix = '';

    private static array $cfg = [];

    /**
     * @param bool $multi false = reject multiple statements per call (used by the backup restore,
     *                    so one line of an uploaded file can never smuggle a second statement)
     */
    public static function connect(array $cfg, bool $multi = true): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $cfg['host'],
            (int)($cfg['port'] ?? 3306),
            $cfg['name']
        );
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ] + ($multi ? [] : [PDO::MYSQL_ATTR_MULTI_STATEMENTS => false]));
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("SET time_zone = '" . date('P') . "'");
        return $pdo;
    }

    public static function init(array $cfg): void
    {
        self::$prefix = (string)($cfg['prefix'] ?? '');
        self::$cfg = $cfg;
        self::$pdo = self::connect($cfg);
    }

    /** A second connection that executes exactly one statement per call. */
    public static function singleStatementConnection(): PDO
    {
        return self::connect(self::$cfg, false);
    }

    public static function prefix(): string
    {
        return self::$prefix;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            throw new RuntimeException('Database not initialised');
        }
        return self::$pdo;
    }

    public static function sql(string $sql): string
    {
        $p = self::$prefix;
        return preg_replace_callback('/\{([a-z_]+)\}/', static function ($m) use ($p) {
            return '`' . $p . $m[1] . '`';
        }, $sql);
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare(self::sql($sql));
        foreach ($params as $k => $v) {
            $key = is_int($k) ? $k + 1 : (strpos($k, ':') === 0 ? $k : ':' . $k);
            if (is_int($v)) {
                $st->bindValue($key, $v, PDO::PARAM_INT);
            } elseif ($v === null) {
                $st->bindValue($key, null, PDO::PARAM_NULL);
            } else {
                $st->bindValue($key, (string)$v, PDO::PARAM_STR);
            }
        }
        $st->execute();
        return $st;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $r = self::run($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    public static function value(string $sql, array $params = [])
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        foreach ($cols as $c) {
            self::assertIdent($c);
        }
        $sql = 'INSERT INTO {' . $table . '} (`' . implode('`,`', $cols) . '`) VALUES (:' . implode(',:', $cols) . ')';
        self::run($sql, $data);
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, int $id): void
    {
        $sets = [];
        foreach (array_keys($data) as $c) {
            self::assertIdent($c);
            $sets[] = "`$c` = :$c";
        }
        $data['__id'] = $id;
        self::run('UPDATE {' . $table . '} SET ' . implode(', ', $sets) . ' WHERE id = :__id', $data);
    }

    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function assertIdent(string $c): void
    {
        if (!preg_match('/^[a-z_]+$/', $c)) {
            throw new InvalidArgumentException('Bad column name');
        }
    }

    /** True when the exception is a FK / duplicate-key constraint violation. */
    public static function isConstraint(Throwable $e): bool
    {
        return $e instanceof PDOException && ($e->getCode() === '23000' || (int)($e->errorInfo[1] ?? 0) === 1451);
    }
}
