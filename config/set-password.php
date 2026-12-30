<?php
/* Sets the admin password from the terminal:  php config/set-password.php [username] */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/config.php';
$user = strtolower($argv[1] ?? 'admin');
if (!q_val('SELECT id FROM users WHERE username = ?', [$user])) {
    exit("There is no user called $user.\n");
}
$ask = function (string $label): string {
    echo $label;
    @shell_exec('stty -echo 2>/dev/null');
    $v = rtrim((string)fgets(STDIN), "\r\n");
    @shell_exec('stty echo 2>/dev/null');
    echo "\n";
    return $v;
};
$p = $ask("New password for $user (8 or more characters, it stays hidden): ");
if (strlen($p) < 8) {
    exit("Too short. Nothing was changed.\n");
}
if ($p !== $ask('Type it again: ')) {
    exit("The two passwords are different. Nothing was changed.\n");
}
q('UPDATE users SET password_hash = ?, active = 1 WHERE username = ?', [password_hash($p, PASSWORD_DEFAULT), $user]);
echo "Done. Log in at /admin/ as $user.\n";
