<?php
declare(strict_types=1);

/* Monthly electricity bills: list, print one or many, cancel a wrong one. */
require __DIR__ . '/_layout.php';
require_can('billing');
$areas = area_list();
$full = 'SELECT b.*, c.account_no, c.full_name, c.phone, c.address, c.type, m.meter_no, br.city area, ' . BILL_PAID . ' paid
         FROM bills b JOIN customers c ON c.id = b.customer_id JOIN meters m ON m.id = b.meter_id LEFT JOIN branches br ON br.id = c.area_id';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $why = post('reason', 200);
    if (($_POST['op'] ?? '') === 'void' && is_admin()) {
        try {
            if ($why === '') {
                throw new RuntimeException('Write why the bill is cancelled.');
            }
            $owner = (int)q_val('SELECT customer_id FROM bills WHERE id = ?', [$id]);
            $no = tx(function () use ($id, $why, $owner) {
                lock_customer($owner);
                $b = q_row('SELECT * FROM bills WHERE id = ? AND live = 1', [$id]) ?? throw new RuntimeException('This bill is already cancelled.');
                if (last_reading((int)$b['meter_id'])[1] !== $b['period']) {
                    throw new RuntimeException('Only the newest bill of a meter can be cancelled, because later bills start from its reading.');
                }
                q('UPDATE bills SET live = NULL, void_reason = ? WHERE id = ?', [$why, $id]);
                reallocate((int)$b['customer_id']);
                return $b['bill_no'];
            });
            log_action('Bill cancelled', "$no: $why");
            flash("Bill $no cancelled. Money already paid for it stays on the customer's account.");
        } catch (RuntimeException $e) {
            if ($e instanceof PDOException) { throw $e; }
            flash($e->getMessage(), 'err');
        }
    }
    redirect('bills.php?view=' . $id);
}

function bill_sheet(array $b): void
{
    $left = $b['live'] ? max(0, round((float)$b['amount'] - (float)$b['paid'], 2)) : 0;
    $total = balance((int)$b['customer_id']);
    ?>
    <div class="card invoice sheet">
        <div class="inv-head"><div><img class="inv-logo" src="../img/heco-logo.png" alt="HECO"><div class="muted">Electricity bill · Student project</div><div class="muted"><?= h(setting('address')) ?></div></div>
            <dl class="dl"><dt>Bill no.</dt><dd><?= h($b['bill_no']) ?></dd><dt>Month</dt><dd><?= h(period_name($b['period'])) ?></dd><dt>Issued</dt><dd><?= d($b['issued_on']) ?></dd><dt>Pay before</dt><dd><?= d($b['due_on']) ?></dd></dl></div>
        <dl class="dl" style="margin-bottom:16px"><dt>Customer</dt><dd><?= h($b['full_name']) ?></dd><dt>Account</dt><dd><?= h($b['account_no']) ?></dd><dt>Area</dt><dd><?= h(trim(($b['area'] ?? '') . ', ' . ($b['address'] ?? ''), ', ') ?: '—') ?></dd><dt>Meter</dt><dd><?= h($b['meter_no']) ?></dd></dl>
        <table><thead><tr><th>Last reading</th><th>New reading</th><th class="num">Used</th><th class="num">Price per kWh</th><th class="num">Total</th></tr></thead>
            <tbody><tr><td><?= units($b['prev_reading']) ?></td><td><?= units($b['reading']) ?></td><td class="num"><?= units($b['units']) ?> kWh</td><td class="num">$<?= h(rtrim(rtrim(number_format((float)$b['rate'], 4), '0'), '.')) ?></td><td class="num"><?= money((float)$b['amount'] - (float)$b['fixed_fee']) ?></td></tr></tbody>
            <tfoot><?php if ((float)$b['fixed_fee'] > 0): ?><tr><td colspan="4" class="num">Fixed monthly fee</td><td class="num"><?= money($b['fixed_fee']) ?></td></tr><?php endif; ?>
                <tr><td colspan="4" class="num">This bill</td><td class="num"><?= money($b['amount']) ?></td></tr>
                <?php if ((float)$b['paid'] > 0): ?><tr><td colspan="4" class="num">Already paid</td><td class="num">−<?= money($b['paid']) ?></td></tr><?php endif; ?>
                <tr><td colspan="4" class="num">LEFT TO PAY</td><td class="num" style="font-size:18px"><?= money($left) ?></td></tr></tfoot></table>
        <?php if (!$b['live']): ?><p class="flash err">Cancelled: <?= h($b['void_reason']) ?></p><?php elseif (round($total - $left, 2) > 0): ?><p><strong>Whole account:</strong> <?= money($total) ?> to pay, including other bills.</p><?php endif; ?>
    </div>
    <?php
}

if ($view = (int)($_GET['view'] ?? 0)) {
    $b = q_row("$full WHERE b.id = ?", [$view]);
    if (!$b) {
        redirect('bills.php');
    }
    $paid = q_all('SELECT p.id, p.receipt_no, p.paid_on, a.amount FROM allocations a JOIN payments p ON p.id = a.payment_id WHERE a.bill_id = ? ORDER BY p.paid_on, p.id', [$view]);
    admin_header('Bill ' . $b['bill_no'], 'bills');
    ?>
    <div class="bar no-print"><a class="btn light sm" href="bills.php">← Bills</a><?= badge(bill_state($b)) ?><span class="sp"></span><a class="btn light sm" href="customers.php?view=<?= (int)$b['customer_id'] ?>">Customer</a><?php if ($b['live'] && (float)$b['paid'] < (float)$b['amount']): ?><a class="btn light sm" href="payments.php?customer=<?= (int)$b['customer_id'] ?>">＋ Payment</a><?php endif; ?><button class="btn sm" onclick="print()">🖨 Print</button></div>
    <?php bill_sheet($b); ?>
    <?php if ($paid): ?><div class="card no-print invoice"><h2>Payments for this bill</h2><table><tbody><?php foreach ($paid as $p): ?><tr><td><a href="payments.php?view=<?= (int)$p['id'] ?>"><?= h($p['receipt_no']) ?></a></td><td><?= d($p['paid_on']) ?></td><td class="num"><?= money($p['amount']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php if ($b['live'] && is_admin()): ?><details class="card no-print invoice"><summary>Cancel this bill</summary><form method="post" class="filters" style="margin-top:12px" data-confirm="Cancel this bill?"><?= csrf_field() ?><input type="hidden" name="op" value="void"><input type="hidden" name="id" value="<?= $view ?>"><label>Reason<input name="reason" required maxlength="200" size="40" placeholder="Wrong reading"></label><button class="btn danger">Cancel the bill</button></form></details><?php endif; ?>
    <?php
    admin_footer();
    exit;
}

$w = ['1 = 1'];
$p = [];
$term = trim((string)($_GET['q'] ?? ''));
$period = valid_period((string)($_GET['period'] ?? ''));
$state = (string)($_GET['state'] ?? '');
if ($term !== '') { $w[] = '(b.bill_no LIKE ? OR c.account_no LIKE ? OR c.full_name LIKE ? OR m.meter_no LIKE ?)'; array_push($p, "%$term%", "%$term%", "%$term%", "%$term%"); }
if ($period) { $w[] = 'b.period = ?'; $p[] = $period; }
if ($fa = (int)($_GET['area'] ?? 0)) { $w[] = 'c.area_id = ?'; $p[] = $fa; }
$states = ['open' => 'Not fully paid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'void' => 'Cancelled'];
$w[] = $state === 'void' ? 'b.live IS NULL' : 'b.live = 1';
if ($state === 'open' || $state === 'overdue') { $w[] = 'b.amount > ' . BILL_PAID; }
if ($state === 'overdue') { $w[] = 'b.due_on < ?'; $p[] = date('Y-m-d'); }
if ($state === 'paid') { $w[] = 'b.amount <= ' . BILL_PAID; }
$w = implode(' AND ', $w);
$from = 'FROM bills b JOIN customers c ON c.id = b.customer_id JOIN meters m ON m.id = b.meter_id';
$sum = q_row("SELECT COUNT(*) n, COALESCE(SUM(b.amount), 0) amount, COALESCE(SUM(b.units), 0) units, COALESCE(SUM(" . BILL_PAID . "), 0) paid $from WHERE $w", $p);
if (isset($_GET['csv'])) {
    csv_out('bills', ['Bill', 'Month', 'Account', 'Customer', 'Area', 'Meter', 'Last reading', 'New reading', 'kWh', 'Price', 'Fixed fee', 'Amount', 'Paid', 'Issued', 'Due', 'Status'],
        array_map(fn($b) => [$b['bill_no'], $b['period'], $b['account_no'], $b['full_name'], $b['area'], $b['meter_no'], $b['prev_reading'], $b['reading'], $b['units'], $b['rate'], $b['fixed_fee'], $b['amount'], $b['paid'], $b['issued_on'], $b['due_on'], bill_state($b)[0]], q_all("$full WHERE $w ORDER BY b.id", $p)));
}
if (isset($_GET['print'])) {
    $all = q_all("$full WHERE $w ORDER BY br.sort, c.id LIMIT 300", $p);
    admin_header('Print bills', 'bills');
    echo '<div class="bar no-print"><a class="btn light sm" href="bills.php">← Bills</a><span class="muted">' . count($all) . ' bills, one on each page' . ($sum['n'] > 300 ? ' (first 300; choose an area for the rest)' : '') . '</span><span class="sp"></span><button class="btn sm" onclick="print()">🖨 Print all</button></div>';
    array_map('bill_sheet', $all);
    admin_footer();
    exit;
}
[$limit, $pages] = pager((int)$sum['n']);
$rows = q_all("$full WHERE $w ORDER BY b.id DESC$limit", $p);
admin_header('Bills', 'bills');
?>
<div class="grid4"><div class="kpi navy"><span>Bills</span><b><?= number_format((int)$sum['n']) ?></b></div><div class="kpi violet"><span>Electricity</span><b><?= number_format((float)$sum['units']) ?></b><small>kWh</small></div><div class="kpi aqua"><span>Billed</span><b><?= money($sum['amount']) ?></b></div><div class="kpi amber"><span>Left to pay</span><b><?= money($sum['amount'] - $sum['paid']) ?></b></div></div>
<div class="card">
    <form class="filters no-print" method="get" style="margin-bottom:14px"><label>Search<input type="search" name="q" value="<?= h($term) ?>" placeholder="Bill, name, account, meter"></label><label>Month<input type="month" name="period" value="<?= h($period) ?>"></label><label>Area<select name="area"><?= options($areas, $fa ?: '', 'All') ?></select></label><label>Status<select name="state"><?= options($states, $state, 'All') ?></select></label>
        <button class="btn light">Filter</button><button class="btn light" name="csv" value="1">⬇ Excel (CSV)</button><button class="btn light" name="print" value="1">🖨 Print these</button><span style="flex:1"></span><a class="btn" href="readings.php">＋ Enter readings</a></form>
    <div class="scroll"><table><thead><tr><th>Bill</th><th>Month</th><th>Customer</th><th class="hide-sm">Area</th><th class="num hide-sm">kWh</th><th class="num">Amount</th><th class="num hide-sm">Paid</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($rows as $b): ?><tr><td><a href="bills.php?view=<?= (int)$b['id'] ?>"><strong><?= h($b['bill_no']) ?></strong></a></td><td><?= h(date('M Y', strtotime($b['period'] . '-01'))) ?></td><td><a href="customers.php?view=<?= (int)$b['customer_id'] ?>"><?= h($b['full_name']) ?></a><div class="muted" style="font-size:12.5px"><?= h($b['account_no']) ?></div></td><td class="hide-sm"><?= h($b['area'] ?: '—') ?></td><td class="num hide-sm"><?= units($b['units']) ?></td><td class="num"><strong><?= money($b['amount']) ?></strong></td><td class="num hide-sm"><?= money($b['paid']) ?></td><td><?= badge(bill_state($b)) ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="empty">No bills found.</td></tr><?php endif; ?></tbody></table></div><?= $pages ?>
</div>
<?php admin_footer();
