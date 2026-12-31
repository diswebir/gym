<?php
declare(strict_types=1);

/** Return the application's shared PDO connection. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = $GLOBALS['app_config']['db'] ?? [];
    $driver = $config['driver'] ?? 'mysql';

    if ($driver === 'sqlite') {
        $path = $config['sqlite_path'] ?? 'storage/gym.sqlite';
        if ($path !== ':memory:' && !str_starts_with($path, '/')) {
            $path = ROOT_DIR . '/' . ltrim($path, '/');
        }
        $directory = dirname($path);
        if ($path !== ':memory:' && !is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $dsn = 'sqlite:' . $path;
        $pdo = new PDO($dsn, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    } else {
        $host = $config['host'] ?? 'localhost';
        $port = $config['port'] ?? 3306;
        $database = $config['database'] ?? '';
        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
        $pdo = new PDO($dsn, $config['username'] ?? '', $config['password'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    return $pdo;
}

/** Test a database connection without changing the active application config. */
function test_database_connection(array $config): PDO
{
    $driver = $config['driver'] ?? 'mysql';
    if ($driver === 'sqlite') {
        $path = $config['sqlite_path'] ?? 'storage/gym.sqlite';
        if ($path !== ':memory:' && !str_starts_with($path, '/')) {
            $path = ROOT_DIR . '/' . ltrim($path, '/');
        }
        if ($path !== ':memory:') {
            $directory = dirname($path);
            if (!is_dir($directory)) {
                mkdir($directory, 0775, true);
            }
        }
        return new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    $host = $config['host'] ?? 'localhost';
    $port = $config['port'] ?? 3306;
    $database = $config['database'] ?? '';
    $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
    $pdo = new PDO($dsn, $config['username'] ?? '', $config['password'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // cPanel normally creates the database for you. If the user has permission,
    // create a missing database to make the wizard genuinely one-click friendly.
    if ($database !== '') {
        try {
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $database) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (Throwable $e) {
            // The database may already exist or the user may only have rights on it.
        }
    }
    $pdo->exec("USE `" . str_replace('`', '``', $database) . "`");
    return $pdo;
}
