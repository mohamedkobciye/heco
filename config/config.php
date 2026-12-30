<?php
declare(strict_types=1);

/*
 | HECO student project — settings.
 | XAMPP: leave as is (user root, no password). On hosting: put your
 | database name, user and password in config/db_config.php (see db_config.sample.php).
 */
if (is_file(__DIR__ . '/db_config.php')) {
    require __DIR__ . '/db_config.php';
}
defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'heco_site');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');

define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . '/uploads');
define('MAX_UPLOAD_BYTES', 3 * 1024 * 1024);

date_default_timezone_set('Africa/Nairobi');
error_reporting(E_ALL);
ini_set('display_errors', '0');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name('HECO_SID');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
