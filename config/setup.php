<?php
/*
 | First setup on hosting, from the terminal:
 |   php config/setup.php DATABASE_NAME DATABASE_USER
 | It asks for the database password, saves config/db_config.php and then asks for a new admin password.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
[$name, $user] = [$argv[1] ?? '', $argv[2] ?? ''];
if ($name === '' || $user === '') {
    exit("Use: php config/setup.php DATABASE_NAME DATABASE_USER\n");
}
echo "Database password (paste it and press Enter, it stays hidden): ";
@shell_exec('stty -echo 2>/dev/null');
$line = (string)fgets(STDIN);
// Some web terminals add invisible codes around pasted text
$pass = trim((string)preg_replace('/\e\[[0-9;]*[A-Za-z~]|[\x00-\x1F\x7F]/', '', $line));
@shell_exec('stty echo 2>/dev/null');
echo "\n";
try {
    new PDO("mysql:host=localhost;port=3306;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    $why = match ((int)$e->getCode()) {
        1045 => 'Wrong password or user.',
        1044, 1049 => 'This user cannot open that database. Check the two names.',
        default => 'No connection to MySQL (code ' . $e->getCode() . ').',
    };
    exit("Not accepted: $why I received " . strlen($pass) . " characters. Nothing was changed. Try again.\n");
}
$file = __DIR__ . '/db_config.php';
$code = "<?php\n";
foreach (['DB_HOST' => 'localhost', 'DB_PORT' => 3306, 'DB_NAME' => $name, 'DB_USER' => $user, 'DB_PASS' => $pass] as $k => $v) {
    $code .= "define('$k', " . var_export($v, true) . ");\n";
}
file_put_contents($file, $code);
chmod($file, 0600);
echo "Database connected.\n\n";
$argv = [$argv[0], 'admin'];
require __DIR__ . '/set-password.php';
