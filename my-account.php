<?php
declare(strict_types=1);

/* A customer sees their own balance, bills and payments with the account number and phone number. */
require __DIR__ . '/_public.php';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['op'] ?? '') === 'out') {
        unset($_SESSION['customer']);
        redirect('my-account.php');
    }
    if (too_many_tries()) {
        $err = 'Too many wrong tries. Please wait 15 minutes.';
    } else {
        $c = q_row('SELECT id, phone FROM customers WHERE account_no = ?', [strtoupper(post('account', 20))]);
        $phone = digits(post('phone', 40));
        if ($c && strlen($phone) >= 7 && digits($c['phone']) === $phone) {
            session_regenerate_id(true);
            $_SESSION['customer'] = ['id' => (int)$c['id'], 'until' => time() + 1800];
            redirect('my-account.php');
        }
        wrong_try();
        $err = 'The account number and phone number do not match.';
    }
}
$s = $_SESSION['customer'] ?? null;
$c = $s && $s['until'] > time() ? q_row('SELECT c.*, b.city area FROM customers c LEFT JOIN branches b ON b.id = c.area_id WHERE c.id = ?', [$s['id']]) : null;
public_header('My account');
if (!$c): ?>
<div class="narrow"><h1>My account</h1><p class="lead">See what you owe, your bills and your payments.</p>
<form class="form" method="post"><?= csrf_field() ?><?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
<label>Account number<input name="account" required maxlength="20" placeholder="HC-00001" value="<?= h($_POST['account'] ?? '') ?>"></label><label>Phone number on the account<input name="phone" required maxlength="40" inputmode="tel"></label><button class="btn btn-dark" style="justify-self:start">Show my account</button></form>
<?php if ($x = q_row('SELECT account_no, phone FROM customers WHERE is_demo = 1 ORDER BY id LIMIT 1')): ?><p class="hint">To try it, use the example customer <strong><?= h($x['account_no']) ?></strong> with phone <strong><?= h($x['phone']) ?></strong>.</p><?php endif; ?></div>
<?php else:
    $id = (int)$c['id'];
    $bal = balance($id);
    $bills = q_all('SELECT b.*, m.meter_no, ' . BILL_PAID . ' paid FROM bills b JOIN meters m ON m.id = b.meter_id WHERE b.customer_id = ? AND b.live = 1 ORDER BY b.period DESC, b.id DESC LIMIT 24', [$id]);
    $pays = q_all('SELECT * FROM payments WHERE customer_id = ? AND live = 1 ORDER BY paid_on DESC, id DESC LIMIT 24', [$id]);
    $state = customer_statuses()[$c['status']];
?>
<div class="acc-head"><div><h1><?= h($c['full_name']) ?></h1><p class="lead"><?= h($c['account_no']) ?> · <?= h($c['area'] ?: 'Burco') ?> · <?= h($state[0]) ?></p></div><form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="out"><button class="btn btn-ghost">Log out</button></form></div>
<div class="due <?= $bal > 0 ? 'owe' : '' ?>"><span><?= $bal > 0 ? 'Amount to pay' : ($bal < 0 ? 'Your credit' : 'Nothing to pay') ?></span><b><?= money(abs($bal)) ?></b></div>
<div class="two"><section class="panel"><h2>Bills</h2><div class="tbl"><table><thead><tr><th>Month</th><th class="r">Used</th><th class="r">Amount</th><th>Status</th></tr></thead><tbody><?php foreach ($bills as $b): $st = bill_state($b); ?><tr><td><?= h(period_name($b['period'])) ?><small><?= h($b['bill_no']) ?>, pay before <?= d($b['due_on']) ?></small></td><td class="r"><?= units($b['units']) ?> kWh</td><td class="r"><strong><?= money($b['amount']) ?></strong></td><td class="s-<?= h($st[1]) ?>"><?= h($st[0]) ?></td></tr><?php endforeach; ?><?php if (!$bills): ?><tr><td colspan="4">No bills yet.</td></tr><?php endif; ?></tbody></table></div></section>
<section class="panel"><h2>Payments</h2><div class="tbl"><table><thead><tr><th>Date</th><th>Method</th><th class="r">Amount</th></tr></thead><tbody><?php foreach ($pays as $p): ?><tr><td><?= d($p['paid_on']) ?><small><?= h($p['receipt_no']) ?></small></td><td><?= h(paid_methods()[$p['method']]) ?></td><td class="r"><strong><?= money($p['amount']) ?></strong></td></tr><?php endforeach; ?><?php if (!$pays): ?><tr><td colspan="3">No payments yet.</td></tr><?php endif; ?></tbody></table></div></section></div>
<p style="margin-top:24px"><a class="btn btn-dark" href="request.php">Report a problem</a></p>
<?php endif;
public_footer();
