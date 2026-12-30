<?php
declare(strict_types=1);

/* Users: the people who can log in. Only an admin can open this page. */
require __DIR__ . '/_layout.php';
$me = require_admin();
$roles = roles();
$does = [
    'admin' => 'Everything: billing, cancelling bills and payments, prices, expenses, staff, website and users',
    'sales' => 'Customers, meter readings, bills, payments, service sales and reports',
    'care' => 'Customers and requests',
];
/** Payments, bills and sales keep the name of the person, so such a user is blocked instead of deleted. */
$used = fn(int $id) => (int)q_val('SELECT (SELECT COUNT(*) FROM payments WHERE user_id = ?) + (SELECT COUNT(*) FROM bills WHERE user_id = ?) + (SELECT COUNT(*) FROM sales WHERE user_id = ?)', [$id, $id, $id]) > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = (string)($_POST['op'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $u = $id ? q_row('SELECT * FROM users WHERE id = ?', [$id]) : null;
    $self = $u && $id === (int)$me['id'];
    if ($id && !$u) {
        redirect('users.php');
    }

    if ($op === 'save') {
        $name = post('name', 100);
        $username = strtolower(post('username', 50));
        $pass = (string)($_POST['password'] ?? '');
        $role = isset($roles[$_POST['role'] ?? '']) ? $_POST['role'] : ($u['role'] ?? 'sales');
        if ($self) {
            $role = $u['role']; // so there is always an admin left
        }
        $err = match (true) {
            $name === '' => 'Enter a name.',
            !preg_match('/^[a-z0-9_.]{3,50}$/', $username) => 'The username needs 3 or more lowercase letters, numbers, _ or .',
            (bool)q_val('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $id]) => 'That username is already taken.',
            (!$u || $pass !== '') && strlen($pass) < 8 => 'The password must be at least 8 characters.',
            default => '',
        };
        if ($err) {
            flash($err, 'err');
            redirect('users.php?' . ($id ? 'edit=' . $id : 'add=1'));
        }
        if ($u) {
            q('UPDATE users SET name = ?, username = ?, role = ? WHERE id = ?', [$name, $username, $role, $id]);
            if ($pass !== '') {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                q('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $id]);
                if ($self) {
                    $_SESSION['user']['key'] = login_key($hash);
                }
            }
            log_action('User changed', $username . ' (' . $roles[$role] . ')' . ($pass !== '' ? ', new password' : ''));
            flash($name . ' saved.' . ($pass !== '' ? ' The new password works from now on.' : ''));
        } else {
            q('INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, ?)', [$name, $username, password_hash($pass, PASSWORD_DEFAULT), $role]);
            log_action('User added', $username . ' (' . $roles[$role] . ')');
            flash($name . ' can now log in as ' . $username . '.');
        }
    } elseif ($self) {
        flash('You cannot block or delete yourself.', 'err');
    } elseif ($op === 'active' && $u) {
        $on = $u['active'] ? 0 : 1;
        q('UPDATE users SET active = ? WHERE id = ?', [$on, $id]);
        log_action($on ? 'User unblocked' : 'User blocked', $u['username']);
        flash($u['name'] . ($on ? ' can log in again.' : ' is blocked and logged out.'));
    } elseif ($op === 'delete' && $u) {
        if ($used($id)) {
            flash($u['name'] . ' has saved bills, payments or sales, so the account is kept. Block it instead.', 'err');
        } else {
            q('DELETE FROM users WHERE id = ?', [$id]);
            log_action('User deleted', $u['username']);
            flash($u['name'] . ' deleted.');
        }
    }
    redirect('users.php');
}

if (isset($_GET['add']) || isset($_GET['edit'])) {
    $id = (int)($_GET['edit'] ?? 0);
    $u = $id ? q_row('SELECT * FROM users WHERE id = ?', [$id]) : null;
    if ($id && !$u) {
        redirect('users.php');
    }
    $self = $id === (int)$me['id'];
    $cur = $u['role'] ?? 'sales';
    admin_header($u ? 'Edit: ' . $u['name'] : 'New user', 'users');
    ?>
    <form method="post" action="users.php" class="card form" style="max-width:760px" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="op" value="save"><input type="hidden" name="id" value="<?= $id ?>">
        <label class="field">Name *<input name="name" required maxlength="100" value="<?= h($u['name'] ?? '') ?>"></label>
        <label class="field">Username *<input name="username" required maxlength="50" pattern="[A-Za-z0-9_.]{3,50}" autocomplete="off" value="<?= h($u['username'] ?? '') ?>"></label>
        <label class="field full"><?= $u ? 'New password' : 'Password *' ?><input type="password" name="password" minlength="8" autocomplete="new-password" <?= $u ? '' : 'required' ?>><small><?= $u ? 'Leave empty to keep the old password.' : 'At least 8 characters.' ?></small></label>
        <fieldset class="full roles"><legend>Role</legend><?php foreach ($roles as $k => $l): ?><label><input type="radio" name="role" value="<?= $k ?>" <?= $k === $cur ? 'checked' : '' ?> <?= $self ? 'disabled' : '' ?>><span><strong><?= h($l) ?></strong><small><?= h($does[$k]) ?></small></span></label><?php endforeach; ?><?php if ($self): ?><small class="muted">You cannot change your own role.</small><?php endif; ?></fieldset>
        <div class="full" style="display:flex;gap:10px"><button class="btn">💾 Save</button><a class="btn light" href="users.php">Cancel</a></div></form>
    <?php
    admin_footer();
    exit;
}

$rows = q_all('SELECT * FROM users ORDER BY active DESC, role, name');
admin_header('Users', 'users');
?>
<div class="card"><div class="bar" style="margin:0 0 12px"><span class="muted"><?= count($rows) ?> user<?= count($rows) === 1 ? '' : 's' ?></span><span class="sp"></span><a class="btn" href="users.php?add=1">＋ New user</a></div>
<div class="scroll"><table><thead><tr><th>User</th><th>Role</th><th>Last login</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $u): $self = (int)$u['id'] === (int)$me['id']; ?><tr><td><strong><?= h($u['name']) ?></strong><div class="muted" style="font-size:12.5px"><?= h($u['username']) ?></div></td><td><?= h($roles[$u['role']] ?? '') ?></td><td><?= $u['last_login'] ? h(date('d M Y, H:i', strtotime($u['last_login']))) : '—' ?></td><td><span class="badge <?= $u['active'] ? 'green' : 'red' ?>"><?= $u['active'] ? 'Active' : 'Blocked' ?></span><?= $self ? ' <span class="badge">You</span>' : '' ?></td>
    <td class="actions"><a class="btn light sm" href="users.php?edit=<?= (int)$u['id'] ?>">✏️ Edit</a><?php if (!$self): ?>
        <form method="post" data-confirm="<?= $u['active'] ? 'Block' : 'Unblock' ?> <?= h($u['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="op" value="active"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn light sm"><?= $u['active'] ? 'Block' : 'Unblock' ?></button></form>
        <form method="post" data-confirm="Delete <?= h($u['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn danger sm">Delete</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php admin_footer();
