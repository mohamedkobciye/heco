<?php
declare(strict_types=1);

/* Payments: receive money for an account, print the receipt, cancel a mistake. */
require __DIR__ . '/_layout.php';
$me = require_can('billing');
$methods = paid_methods();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['op'] ?? '') === 'void') {
        $id = (int)($_POST['id'] ?? 0);
        $why = post('reason', 200);
        $p = q_row('SELECT * FROM payments WHERE id = ? AND live = 1', [$id]);
        if (!is_admin() || !$p || $why === '') {
            flash('Only an admin can cancel a payment, and a reason is needed.', 'err');
        } else {
            tx(function () use ($p, $why) {
                lock_customer((int)$p['customer_id']);
                q('UPDATE payments SET live = NULL, void_reason = ? WHERE id = ? AND live = 1', [$why, $p['id']]);
                reallocate((int)$p['customer_id']);
            });
            log_action('Payment cancelled', $p['receipt_no'] . ' ' . money($p['amount']) . ': ' . $why);
            flash('Payment ' . $p['receipt_no'] . ' cancelled. The bills are open again.');
        }
        redirect('payments.php?view=' . $id);
    }
    $cid = (int)($_POST['customer_id'] ?? 0);
    $back = 'payments.php?customer=' . $cid;
    once_check($back);
    $amount = post_amount('amount');
    $on = valid_date(post('paid_on', 10));
    $method = isset($methods[$_POST['method'] ?? '']) ? $_POST['method'] : '';
    if (!$amount || !$on || $on > date('Y-m-d') || !$method || !q_val('SELECT id FROM customers WHERE id = ?', [$cid])) {
        flash('Enter an amount above zero, a payment method and a date that is not in the future.', 'err');
        redirect($back);
    }
    $id = tx(function (PDO $pdo) use ($cid, $on, $amount, $method, $me) {
        lock_customer($cid);
        q('INSERT INTO payments (receipt_no, customer_id, paid_on, amount, method, reference, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [uniqid('T'), $cid, $on, $amount, $method, post('reference', 80) ?: null, $me['id']]);
        $id = (int)$pdo->lastInsertId();
        q('UPDATE payments SET receipt_no = ? WHERE id = ?', [sprintf('RCP-%06d', $id), $id]);
        reallocate($cid);
        return $id;
    });
    log_action('Payment received', sprintf('RCP-%06d ', $id) . money($amount));
    flash('Payment of ' . money($amount) . ' saved.');
    redirect('payments.php?view=' . $id);
}

if ($view = (int)($_GET['view'] ?? 0)) {
    $p = q_row('SELECT p.*, c.account_no, c.full_name, u.name user FROM payments p JOIN customers c ON c.id = p.customer_id LEFT JOIN users u ON u.id = p.user_id WHERE p.id = ?', [$view]);
    if (!$p) {
        redirect('payments.php');
    }
    $for = q_all('SELECT b.id, b.bill_no, b.period, a.amount FROM allocations a JOIN bills b ON b.id = a.bill_id WHERE a.payment_id = ? ORDER BY b.period', [$view]);
    $extra = round((float)$p['amount'] - array_sum(array_column($for, 'amount')), 2);
    $bal = balance((int)$p['customer_id']);
    admin_header('Receipt ' . $p['receipt_no'], 'payments');
    ?>
    <div class="bar no-print"><a class="btn light sm" href="payments.php">← Payments</a><span class="sp"></span><a class="btn light sm" href="customers.php?view=<?= (int)$p['customer_id'] ?>">Customer</a><button class="btn sm" onclick="print()">🖨 Print receipt</button></div>
    <div class="card invoice"><div class="inv-head"><div><img class="inv-logo" src="../img/heco-logo.png" alt="HECO"><div class="muted">Payment receipt · Student project</div></div>
        <dl class="dl"><dt>Receipt</dt><dd><?= h($p['receipt_no']) ?></dd><dt>Date</dt><dd><?= d($p['paid_on']) ?></dd><dt>Method</dt><dd><?= h($methods[$p['method']]) ?><?= $p['reference'] ? ' · ' . h($p['reference']) : '' ?></dd></dl></div>
        <?php if (!$p['live']): ?><p class="flash err">Cancelled: <?= h($p['void_reason']) ?></p><?php endif; ?>
        <dl class="dl" style="margin-bottom:16px"><dt>Received from</dt><dd><?= h($p['full_name']) ?></dd><dt>Account</dt><dd><?= h($p['account_no']) ?></dd></dl>
        <table><thead><tr><th>Used for</th><th>Month</th><th class="num">Amount</th></tr></thead><tbody><?php foreach ($for as $b): ?><tr><td><a href="bills.php?view=<?= (int)$b['id'] ?>"><?= h($b['bill_no']) ?></a></td><td><?= h(period_name($b['period'])) ?></td><td class="num"><?= money($b['amount']) ?></td></tr><?php endforeach; ?>
            <?php if ($extra > 0 && $p['live']): ?><tr><td colspan="2">Credit for the next bill</td><td class="num"><?= money($extra) ?></td></tr><?php endif; ?></tbody>
            <tfoot><tr><td colspan="2" class="num">PAID</td><td class="num" style="font-size:18px"><?= money($p['amount']) ?></td></tr></tfoot></table>
        <p><strong><?= $bal > 0 ? 'Still to pay: ' : ($bal < 0 ? 'Credit on the account: ' : 'Nothing left to pay. ') ?></strong><?= $bal != 0 ? money(abs($bal)) : '' ?></p>
        <p class="muted" style="font-size:12px">Received by: <?= h($p['user'] ?: '—') ?></p></div>
    <?php if ($p['live'] && is_admin()): ?><details class="card no-print invoice"><summary>Cancel this payment</summary><form method="post" class="filters" style="margin-top:12px" data-confirm="Cancel this payment?"><?= csrf_field() ?><input type="hidden" name="op" value="void"><input type="hidden" name="id" value="<?= $view ?>"><label>Reason<input name="reason" required maxlength="200" size="40" placeholder="Entered twice"></label><button class="btn danger">Cancel the payment</button></form></details><?php endif; ?>
    <?php
    admin_footer();
    exit;
}

if ($cid = (int)($_GET['customer'] ?? 0)) {
    $c = q_row('SELECT * FROM customers WHERE id = ?', [$cid]);
    if (!$c) {
        redirect('payments.php');
    }
    $bal = balance($cid);
    $open = q_all('SELECT b.*, ' . BILL_PAID . ' paid FROM bills b WHERE b.customer_id = ? AND b.live = 1 HAVING amount > paid ORDER BY b.period, b.id', [$cid]);
    admin_header('Receive a payment', 'payments');
    ?>
    <div class="grid2"><form method="post" action="payments.php" class="card"><?= csrf_field() ?><?= once_field() ?><input type="hidden" name="customer_id" value="<?= $cid ?>">
        <h2><?= h($c['full_name']) ?> · <?= h($c['account_no']) ?></h2>
        <div class="kpi <?= $bal > 0 ? 'amber' : 'aqua' ?>" style="margin-bottom:16px"><span><?= $bal < 0 ? 'Credit' : 'To pay' ?></span><b><?= money(abs($bal)) ?></b></div>
        <div class="form"><label class="field">Amount ($) *<input type="number" name="amount" min="0.01" step="0.01" required autofocus value="<?= $bal > 0 ? number_format($bal, 2, '.', '') : '' ?>"></label><label class="field">Method *<select name="method"><?= options($methods, 'zaad') ?></select></label>
        <label class="field">Date *<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label><label class="field">Transaction number<input name="reference" maxlength="80"></label></div>
        <div style="display:flex;gap:10px;margin-top:16px"><button class="btn">Save payment</button><a class="btn light" href="customers.php?view=<?= $cid ?>">Cancel</a></div></form>
    <div class="card"><h2>Open bills</h2><p class="muted" style="margin-top:-6px">The oldest bill is paid first. Extra money is kept for the next bill.</p><table><tbody><?php foreach ($open as $b): ?><tr><td><?= h($b['bill_no']) ?></td><td><?= h(period_name($b['period'])) ?></td><td class="num"><?= money($b['amount'] - $b['paid']) ?></td><td><?= badge(bill_state($b)) ?></td></tr><?php endforeach; ?><?php if (!$open): ?><tr><td class="muted">No open bills.</td></tr><?php endif; ?></tbody></table></div></div>
    <?php
    admin_footer();
    exit;
}

$from = valid_date((string)($_GET['from'] ?? '')) ?: date('Y-m-01');
$to = valid_date((string)($_GET['to'] ?? '')) ?: date('Y-m-d');
$find = trim((string)($_GET['find'] ?? ''));
$fm = isset($methods[$_GET['method'] ?? '']) ? $_GET['method'] : '';
$w = 'p.paid_on BETWEEN ? AND ?' . ($fm ? ' AND p.method = ?' : '');
$pr = $fm ? [$from, $to, $fm] : [$from, $to];
$base = "FROM payments p JOIN customers c ON c.id = p.customer_id LEFT JOIN users u ON u.id = p.user_id WHERE $w";
if (isset($_GET['csv'])) {
    csv_out('payments', ['Receipt', 'Date', 'Account', 'Customer', 'Method', 'Transaction', 'Amount', 'Received by', 'Status'],
        array_map(fn($r) => [$r['receipt_no'], $r['paid_on'], $r['account_no'], $r['full_name'], $methods[$r['method']], $r['reference'], $r['amount'], $r['user'], $r['live'] ? 'OK' : 'Cancelled'], q_all("SELECT p.*, c.account_no, c.full_name, u.name user $base ORDER BY p.id", $pr)));
}
$sum = q_row("SELECT COUNT(*) n, COALESCE(SUM(IF(p.live = 1, p.amount, 0)), 0) t, COALESCE(SUM(p.live), 0) ok $base", $pr);
[$limit, $pages] = pager((int)$sum['n']);
$rows = q_all("SELECT p.*, c.account_no, c.full_name $base ORDER BY p.paid_on DESC, p.id DESC$limit", $pr);
$found = $find === '' ? [] : q_all('SELECT c.id, c.account_no, c.full_name, c.phone FROM customers c WHERE c.account_no LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ? OR EXISTS (SELECT 1 FROM meters m WHERE m.customer_id = c.id AND m.meter_no LIKE ?) ORDER BY c.id LIMIT 15', array_fill(0, 4, "%$find%"));
admin_header('Payments', 'payments');
?>
<div class="card no-print"><h2>Receive a payment</h2><form class="filters" method="get"><label>Who is paying?<input type="search" name="find" value="<?= h($find) ?>" placeholder="Name, account, phone or meter" size="34" required></label><button class="btn">Find customer</button></form>
    <?php if ($find !== ''): ?><table style="margin-top:12px"><tbody><?php foreach ($found as $c): ?><tr><td><strong><?= h($c['account_no']) ?></strong></td><td><?= h($c['full_name']) ?></td><td><?= h($c['phone']) ?></td><td class="num"><?= money(balance((int)$c['id'])) ?></td><td class="actions"><a class="btn sm" href="payments.php?customer=<?= (int)$c['id'] ?>">Receive payment</a></td></tr><?php endforeach; ?><?php if (!$found): ?><tr><td class="muted">No customer found.</td></tr><?php endif; ?></tbody></table><?php endif; ?></div>
<div class="card"><form class="filters no-print" method="get" style="margin-bottom:14px"><label>From<input type="date" name="from" value="<?= h($from) ?>"></label><label>To<input type="date" name="to" value="<?= h($to) ?>"></label><label>Method<select name="method"><?= options($methods, $fm, 'All') ?></select></label><button class="btn light">Filter</button><button class="btn light" name="csv" value="1">⬇ Excel (CSV)</button></form>
    <h2><?= (int)$sum['ok'] ?> payments, <?= money($sum['t']) ?></h2>
    <div class="scroll"><table><thead><tr><th>Receipt</th><th>Date</th><th>Customer</th><th>Method</th><th class="num">Amount</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr<?= $r['live'] ? '' : ' class="void"' ?>><td><a href="payments.php?view=<?= (int)$r['id'] ?>"><strong><?= h($r['receipt_no']) ?></strong></a></td><td><?= d($r['paid_on']) ?></td><td><?= h($r['full_name']) ?><div class="muted" style="font-size:12.5px"><?= h($r['account_no']) ?></div></td><td><?= h($methods[$r['method']]) ?></td><td class="num"><strong><?= money($r['amount']) ?></strong></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="empty">No payments in this period.</td></tr><?php endif; ?></tbody></table></div><?= $pages ?></div>
<?php admin_footer();
