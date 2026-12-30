<?php
declare(strict_types=1);

/**
 * PDO connection. On first use it creates the database (when allowed, e.g. XAMPP root)
 * and the tables + sample data from database.sql, and a default admin user.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $opts);
    } catch (PDOException $e) {
        // Unknown database (1049): try to create it (works on XAMPP)
        if ((int)($e->errorInfo[1] ?? 0) !== 1049) {
            db_fail('Could not connect to MySQL. Is MySQL running in XAMPP? Check config/db_config.php.');
        }
        try {
            $tmp = new PDO($dsn, DB_USER, DB_PASS, $opts);
            $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = new PDO($dsn . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $opts);
        } catch (PDOException $e2) {
            db_fail('The database "' . DB_NAME . '" does not exist and could not be created. Create it in phpMyAdmin and import database.sql.');
        }
    }
    db_install($pdo);
    require_once __DIR__ . '/migrate.php';
    db_migrate($pdo);
    return $pdo;
}

function db_fail(string $msg): void
{
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Database</title><div style="font:16px system-ui;max-width:560px;margin:80px auto;padding:24px;border:1px solid #f3c4c4;background:#fff5f5;border-radius:12px;color:#7a1d1d"><strong>Database error</strong><p>' . htmlspecialchars($msg) . '</p></div>';
    exit;
}

/** True only when the site is opened on the computer that runs it. */
function is_local(): bool
{
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

/** Creates the tables and sample data the first time (when the settings table is missing). */
function db_install(PDO $pdo): void
{
    if ($pdo->query("SHOW TABLES LIKE 'settings'")->fetch()) {
        return;
    }
    $sql = (string)file_get_contents(APP_ROOT . '/database.sql');
    // Remove comment lines, then run statement by statement
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $stmt) {
        if (trim($stmt) !== '') {
            $pdo->exec($stmt);
        }
    }
    require_once __DIR__ . '/migrate.php';
    seed_demo($pdo);
    // On your own computer: admin / heco12345 (change it after the first login).
    // Online nobody knows the first password. Set it with: php config/set-password.php
    $first = is_local() ? 'heco12345' : bin2hex(random_bytes(24));
    $pdo->prepare('INSERT IGNORE INTO users (name, username, password_hash) VALUES (?, ?, ?)')
        ->execute(['Administrator', 'admin', password_hash($first, PASSWORD_DEFAULT)]);
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r ?: null;
}

function q_val(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}
