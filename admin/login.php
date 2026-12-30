<?php
declare(strict_types=1);

require __DIR__ . '/../config/config.php';

if (current_user()) {
    redirect('index.php');
}
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // simple brute-force brake: 5 wrong tries → wait 5 minutes
    $_SESSION['login_fails'] ??= [];
    $_SESSION['login_fails'] = array_filter($_SESSION['login_fails'], fn($t) => $t > time() - 300);
    if (count($_SESSION['login_fails']) >= 5) {
        $err = 'Too many attempts. Please wait 5 minutes.';
    } else {
        $u = q_row('SELECT * FROM users WHERE username = ? AND active = 1', [post('username', 50)]);
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['name'], 'username' => $u['username'], 'role' => $u['role'] ?? 'admin', 'key' => login_key($u['password_hash'])];
            q('UPDATE users SET last_login = ? WHERE id = ?', [date('Y-m-d H:i:s'), $u['id']]);
            $_SESSION['login_fails'] = [];
            redirect('index.php');
        }
        $_SESSION['login_fails'][] = time();
        $err = 'Wrong username or password.';
    }
}
$isDefault = is_local() && (bool)q_val("SELECT COUNT(*) FROM users WHERE username = 'admin'") && password_verify('heco12345', (string)q_val("SELECT password_hash FROM users WHERE username = 'admin'"));
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Log in · HECO Admin</title>
<link rel="icon" type="image/png" href="../img/heco-icon.png">
<link rel="stylesheet" href="admin.css?v=5"></head>
<body class="login">
<form class="card" method="post" autocomplete="on">
  <?= csrf_field() ?>
  <div class="logo logo-plain"><img src="../img/heco-logo.png" alt="HECO"><small>Admin</small></div>
  <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
  <div style="display:grid;gap:14px">
    <label class="field">Username<input name="username" required autofocus value="<?= h($_POST['username'] ?? '') ?>"></label>
    <label class="field">Password<input type="password" name="password" required></label>
    <button class="btn" style="justify-content:center">Log in →</button>
  </div>
  <?php if ($isDefault): ?><p class="muted" style="font-size:13px;margin:16px 0 0">First time: <b>admin</b> / <b>heco12345</b> — change it afterwards under My password.</p><?php endif; ?>
  <p style="margin:14px 0 0;font-size:13px"><a href="../">← Website</a></p>
</form>
</body></html>
