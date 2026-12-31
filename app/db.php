<?php
/**
 * لایه دسترسی به داده‌ها (PDO)
 * پشتیبانی از MySQL / MariaDB و SQLite
 */

class Database
{
    /** @var PDO|null */
    private static $pdo = null;
    /** @var string */
    private static $driver = 'mysql';
    /** @var array|null */
    private static $settings = null;
    /** @var array */
    private static $config = array();

    public static function config()
    {
        if (empty(self::$config)) {
            $file = (defined('CONFIG_PATH') ? CONFIG_PATH : APP_ROOT . '/app/config.php');
            if (is_file($file)) {
                self::$config = require $file;
            } else {
                self::$config = array(
                    'driver' => 'sqlite',
                    'host' => 'localhost',
                    'port' => 3306,
                    'database' => '',
                    'username' => '',
                    'password' => '',
                    'charset' => 'utf8mb4',
                    'sqlite_path' => (defined('STORAGE_PATH') ? STORAGE_PATH : APP_ROOT . '/storage') . '/gym.sqlite',
                );
            }
        }
        return self::$config;
    }

    public static function driver()
    {
        if (self::$pdo === null) {
            self::connect();
        }
        return self::$driver;
    }

    public static function connect()
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $config = self::config();
        self::$driver = isset($config['driver']) ? $config['driver'] : 'mysql';
        $options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        );

        if (self::$driver === 'sqlite') {
            $path = isset($config['sqlite_path']) ? $config['sqlite_path'] : (defined('STORAGE_PATH') ? STORAGE_PATH : APP_ROOT . '/storage') . '/gym.sqlite';
            self::$pdo = new PDO('sqlite:' . $path, null, null, $options);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $host = isset($config['host']) ? $config['host'] : 'localhost';
            $port = isset($config['port']) ? $config['port'] : 3306;
            $dbname = isset($config['database']) ? $config['database'] : '';
            $charset = isset($config['charset']) ? $config['charset'] : 'utf8mb4';
            $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname . ';charset=' . $charset;
            self::$pdo = new PDO($dsn, isset($config['username']) ? $config['username'] : '', isset($config['password']) ? $config['password'] : '', $options);
        }
        return self::$pdo;
    }

    public static function pdo()
    {
        return self::connect();
    }

    /** بازنشانی اتصال و حافظه موقت (برای تست‌ها یا تغییر پیکربندی) */
    public static function reset()
    {
        self::$pdo = null;
        self::$settings = null;
        self::$config = array();
    }

    /** تست اتصال با پارامترهای دلخواه (برای نصب) */
    public static function testConnection($driver, array $params)
    {
        $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC);
        if ($driver === 'sqlite') {
            $path = isset($params['sqlite_path']) ? $params['sqlite_path'] : '';
            if ($path === '') {
                throw new Exception('مسیر فایل پایگاه داده مشخص نشده است.');
            }
            $pdo = new PDO('sqlite:' . $path, null, null, $options);
            return $pdo;
        }
        $host = isset($params['host']) ? $params['host'] : 'localhost';
        $port = isset($params['port']) ? $params['port'] : 3306;
        $dbname = isset($params['database']) ? $params['database'] : '';
        $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname . ';charset=utf8mb4';
        $pdo = new PDO($dsn, isset($params['username']) ? $params['username'] : '', isset($params['password']) ? $params['password'] : '', $options);
        $pdo->query('SELECT 1');
        return $pdo;
    }

    /* ------------------------- کمکی‌های پرس‌وجو ------------------------- */

    public static function run($sql, array $params = array())
    {
        $stmt = self::connect()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function all($sql, array $params = array())
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one($sql, array $params = array())
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function val($sql, array $params = array(), $default = null)
    {
        $stmt = self::run($sql, $params);
        $v = $stmt->fetchColumn();
        return $v === false ? $default : $v;
    }

    public static function insert($table, array $data)
    {
        $cols = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . $placeholders . ')';
        self::run($sql, array_values($data));
        return (int) self::connect()->lastInsertId();
    }

    public static function update($table, array $data, $where, array $whereParams = array())
    {
        $sets = array();
        foreach (array_keys($data) as $col) {
            $sets[] = $col . ' = ?';
        }
        $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        return self::run($sql, array_merge(array_values($data), $whereParams))->rowCount();
    }

    public static function delete($table, $where, array $params = array())
    {
        return self::run('DELETE FROM ' . $table . ' WHERE ' . $where, $params)->rowCount();
    }

    /* ------------------------- تنظیمات ------------------------- */

    public static function settings($refresh = false)
    {
        if (self::$settings === null || $refresh) {
            self::$settings = array();
            try {
                foreach (self::all('SELECT setting_key, setting_value FROM settings') as $row) {
                    self::$settings[$row['setting_key']] = $row['setting_value'];
                }
            } catch (Exception $ex) {
                self::$settings = array();
            }
        }
        return self::$settings;
    }

    public static function setting($key, $default = null)
    {
        $all = self::settings();
        return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function setSetting($key, $value)
    {
        $exists = self::val('SELECT COUNT(*) FROM settings WHERE setting_key = ?', array($key), 0);
        if ((int) $exists > 0) {
            self::run('UPDATE settings SET setting_value = ? WHERE setting_key = ?', array($value, $key));
        } else {
            self::run('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)', array($key, $value));
        }
        self::$settings = null;
    }
}

/* ------------------------- توابع میان‌بر ------------------------- */

function db()
{
    return Database::connect();
}

function db_all($sql, array $params = array())
{
    return Database::all($sql, $params);
}

function db_one($sql, array $params = array())
{
    return Database::one($sql, $params);
}

function db_val($sql, array $params = array(), $default = null)
{
    return Database::val($sql, $params, $default);
}

function db_insert($table, array $data)
{
    return Database::insert($table, $data);
}

function db_update($table, array $data, $where, array $params = array())
{
    return Database::update($table, $data, $where, $params);
}

function db_delete($table, $where, array $params = array())
{
    return Database::delete($table, $where, $params);
}

function setting($key, $default = null)
{
    return Database::setting($key, $default);
}

function set_setting($key, $value)
{
    Database::setSetting($key, $value);
}

/** عبارت جستجوی LIKE با پشتیبانی هر دو دیتابیس */
function like_param($text)
{
    return '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $text) . '%';
}

/**
 * عبارت SQL برای چسباندن نام و نام خانوادگی یک جدول دارای alias
 * MySQL از CONCAT استفاده می‌کند و SQLite از عملگر ||.
 */
function sql_full_name($alias, $first = 'first_name', $last = 'last_name')
{
    $a = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias);
    if (Database::driver() === 'mysql') {
        return "CONCAT(COALESCE(" . $a . "." . $first . ", ''), ' ', COALESCE(" . $a . "." . $last . ", ''))";
    }
    return "(" . $a . "." . $first . " || ' ' || " . $a . "." . $last . ")";
}
