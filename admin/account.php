<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = $_POST['op'] ?? '';
    if ($op === 'password') {
        $u = q_row('SELECT * FROM users WHERE id = ?', [$me['id']]);
        $new = (string)($_POST['new'] ?? '');
        if (!$u || !password_verify((string)($_POST['current'] ?? ''), $u['password_hash'])) {
            flash('The current password is wrong.', 'err');
        } elseif (strlen($new) < 8) {
            flash('The new password must be at least 8 characters.', 'err');
        } elseif ($new !== (string)($_POST['confirm'] ?? '')) {
            flash('The two new passwords do not match.', 'err');
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            q('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $me['id']]);
            $_SESSION['user']['key'] = login_key($hash);
            log_action('Password changed', $me['username']);
            flash('The password has been changed.');
        }
    }
    redirect('account.php');
}
admin_header('My password', 'account');
?>
<div class="card" style="max-width:520px">
        <h2>Change password</h2>
        <form method="post" style="display:grid;gap:12px">
            <?= csrf_field() ?><input type="hidden" name="op" value="password">
            <label class="field">Current password<input type="password" name="current" required autocomplete="current-password"></label>
            <label class="field">New password (8+ characters)<input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
            <label class="field">Repeat the new password<input type="password" name="confirm" required minlength="8" autocomplete="new-password"></label>
            <button class="btn" style="justify-self:start">Change</button>
        </form>
</div>
<?php admin_footer();
