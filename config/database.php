<?php
date_default_timezone_set('Asia/Manila');
$local = is_file(__DIR__ . '/local.php') ? require __DIR__ . '/local.php' : [];
function envValue(string $key, string $default = ''): string
{
    global $local;
    return getenv($key) !== false ? getenv($key) : $local[$key] ?? $default;
}

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $dsn =
            'mysql:host=' .
            envValue('DB_HOST', '127.0.0.1') .
            ';port=' .
            envValue('DB_PORT', '3306') .
            ';dbname=' .
            envValue('DB_NAME', 'hotel_reservation_system') .
            ';charset=utf8mb4';
        $pdo = new PDO($dsn, envValue('DB_USER', 'aurelia'), envValue('DB_PASS'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PHP_VERSION_ID >= 80400
                ? Pdo\Mysql::ATTR_MULTI_STATEMENTS
                : PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }
    return $pdo;
}

function run(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function one(string $sql, array $params = []): ?array
{
    return run($sql, $params)->fetch() ?: null;
}

function rows(string $sql, array $params = []): array
{
    return run($sql, $params)->fetchAll();
}

function val(string $sql, array $params = []): mixed
{
    return run($sql, $params)->fetchColumn();
}

function transaction(callable $fn): mixed
{
    db()->beginTransaction();
    try {
        $value = $fn();
        db()->commit();
        return $value;
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}
