<?php
declare(strict_types=1);

/*
 | First setup on hosting. Works only until config/db_config.php exists, then it is closed for good.
 | Nobody can finish it without the correct database password.
 */
$file = __DIR__ . '/config/db_config.php';
if (is_file($file)) {
    header('Location: admin/');
    exit;
}
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'");
$get = fn(string $k) => is_string($v = $_POST[$k] ?? $_GET[$k] ?? null) ? trim($v) : '';
$name = $get('db');
$user = $get('user');
$err = '';
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = is_string($_POST['db_pass'] ?? null) ? trim($_POST['db_pass']) : '';
    $new = is_string($_POST['new'] ?? null) ? $_POST['new'] : '';
    if (!preg_match('/^\w{1,64}$/', $name) || !preg_match('/^\w{1,32}$/', $user)) {
        $err = 'Check the database name and user.';
    } elseif (strlen($new) < 8) {
        $err = 'The admin password needs 8 or more characters.';
    } elseif ($new !== ($_POST['again'] ?? '')) {
        $err = 'The two admin passwords are different.';
    } else {
        try {
            new PDO("mysql:host=localhost;port=3306;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException) {
            sleep(2);
            $err = 'The database did not accept these details. Copy the database password again.';
        }
        if (!$err) {
            $code = "<?php\n";
            foreach (['DB_HOST' => 'localhost', 'DB_PORT' => 3306, 'DB_NAME' => $name, 'DB_USER' => $user, 'DB_PASS' => $pass] as $k => $v) {
                $code .= "define('$k', " . var_export($v, true) . ");\n";
            }
            if (file_put_contents($file, $code) === false) {
                $err = 'The settings could not be saved. The config folder is not writable.';
            } else {
                chmod($file, 0600);
                clearstatcache();
                require __DIR__ . '/config/config.php';
                q("UPDATE users SET password_hash = ?, active = 1 WHERE username = 'admin'", [password_hash($new, PASSWORD_DEFAULT)]);
                $done = true;
            }
        }
    }
}
$e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES);
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Setup · HECO student project</title><link rel="icon" type="image/png" href="img/heco-icon.png"><link rel="stylesheet" href="admin/admin.css?v=5"></head>
<body class="login">
<div class="card">
  <div class="logo logo-plain"><img src="img/heco-logo.png" alt="HECO"><small>Setup</small></div>
  <?php if ($done): ?>
  <div class="flash ok">Setup is finished. This page is now closed.</div>
  <p>Log in with the username <strong>admin</strong> and the password you just chose.</p>
  <p><a class="btn" href="admin/">Log in</a> <a class="btn light" href="index.php">Website</a></p>
  <?php else: ?>
  <?php if ($err): ?><div class="flash err"><?= $e($err) ?></div><?php endif; ?>
  <form method="post" action="setup.php" style="display:grid;gap:14px" autocomplete="off">
    <label class="field">Database name<input name="db" required value="<?= $e($name) ?>"></label>
    <label class="field">Database user<input name="user" required value="<?= $e($user) ?>"></label>
    <label class="field">Database password<input type="password" name="db_pass" required autocomplete="off"></label>
    <hr style="width:100%;border:0;border-top:1px solid var(--line)">
    <label class="field">New admin password (8 or more characters)<input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <label class="field">New admin password again<input type="password" name="again" required minlength="8" autocomplete="new-password"></label>
    <button class="btn" style="justify-content:center">Finish setup</button>
  </form>
  <?php endif; ?>
</div>
</body></html>
