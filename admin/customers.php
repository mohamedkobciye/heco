<?php
declare(strict_types=1);

/* Customers: accounts, meters, connection status and the full account statement. */
require __DIR__ . '/_layout.php';
require_can('customers');
$types = customer_types();
$areas = area_list();
$states = customer_statuses();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = (string)($_POST['op'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $c = $id ? q_row('SELECT * FROM customers WHERE id = ?', [$id]) : null;
    if ($id && !$c) {
        redirect('customers.php');
    }
    $back = $id ? 'customers.php?view=' . $id : 'customers.php';

    if ($op === 'save') {
        $v = [
            'full_name' => post('full_name', 120),
            'type' => isset($types[$_POST['type'] ?? '']) ? $_POST['type'] : 'home',
            'phone' => post('phone', 40) ?: null,
            'email' => post('email', 150) ?: null,
            'area_id' => isset($areas[(int)($_POST['area_id'] ?? 0)]) ? (int)$_POST['area_id'] : null,
            'address' => post('address', 200) ?: null,
            'joined_on' => valid_date(post('joined_on', 10)) ?: date('Y-m-d'),
            'notes' => post('notes', 2000) ?: null,
        ];
        $form = 'customers.php?' . ($id ? 'edit=' . $id : 'add=1');
        if ($v['full_name'] === '') {
            flash('The customer name is required.', 'err');
            redirect($form);
        }
        if ($v['email'] && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            flash('The email address is not valid.', 'err');
            redirect($form);
        }
        if ($id) {
            q('UPDATE customers SET ' . implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($v))) . ' WHERE id = ?', [...array_values($v), $id]);
            log_action('Customer changed', $c['account_no'] . ' ' . $v['full_name']);
            flash('Customer saved.');
            redirect($back);
        }
        $meterNo = post('meter_no', 40);
        $start = post_amount('start_reading') ?? 0.0;
        try {
            $new = tx(function (PDO $pdo) use ($v, $meterNo, $start) {
                q('INSERT INTO customers (account_no, ' . implode(', ', array_keys($v)) . ') VALUES (?' . str_repeat(', ?', count($v)) . ')', [uniqid('T'), ...array_values($v)]);
                $cid = (int)$pdo->lastInsertId();
                q('UPDATE customers SET account_no = ? WHERE id = ?', [sprintf('HC-%05d', $cid), $cid]);
                if ($meterNo !== '') {
                    q('INSERT INTO meters (meter_no, customer_id, installed_on, start_reading) VALUES (?, ?, ?, ?)', [$meterNo, $cid, $v['joined_on'], $start]);
                }
                return $cid;
            });
        } catch (PDOException $e) {
            flash((int)($e->errorInfo[1] ?? 0) === 1062 ? 'That meter number is already used by another customer.' : 'Could not save the customer.', 'err');
            redirect($form);
        }
        log_action('Customer added', sprintf('HC-%05d ', $new) . $v['full_name']);
        flash('Customer registered. Account number: ' . sprintf('HC-%05d', $new));
        redirect('customers.php?view=' . $new);
    }

    if ($op === 'status' && $c && isset($states[$_POST['status'] ?? ''])) {
        $to = $_POST['status'];
        if ($to === 'closed' && abs(balance($id)) >= 0.01) {
            flash('This account still has a balance. Settle it before closing.', 'err');
        } else {
            q('UPDATE customers SET status = ? WHERE id = ?', [$to, $id]);
            log_action('Status: ' . $states[$to][0], $c['account_no'] . ' ' . $c['full_name']);
            flash('Status changed to ' . strtolower($states[$to][0]) . '.');
        }
    } elseif ($op === 'meter_add' && $c) {
        $no = post('meter_no', 40);
        if ($no === '' || post_amount('start_reading') === null) {
            flash('Enter the meter number and its first reading.', 'err');
        } else {
            try {
                q('INSERT INTO meters (meter_no, customer_id, installed_on, start_reading) VALUES (?, ?, ?, ?)', [$no, $id, valid_date(post('installed_on', 10)) ?: date('Y-m-d'), post_amount('start_reading')]);
                log_action('Meter added', $no . ' for ' . $c['account_no']);
                flash('Meter ' . $no . ' added.');
            } catch (PDOException $e) {
                flash((int)($e->errorInfo[1] ?? 0) === 1062 ? 'That meter number already exists.' : 'Could not add the meter.', 'err');
            }
        }
    } elseif ($op === 'meter_remove' && $c) {
        $n = q("UPDATE meters SET status = 'removed', removed_on = ? WHERE id = ? AND customer_id = ? AND status = 'active'", [date('Y-m-d'), (int)($_POST['meter_id'] ?? 0), $id])->rowCount();
        if ($n) {
            log_action('Meter removed', $c['account_no']);
            flash('The meter is marked as removed. Its old bills stay in the account.');
        }
    }
    redirect($back);
}

// ---------- one customer ----------
$viewId = (int)($_GET['view'] ?? 0);
if ($viewId && ($c = q_row('SELECT c.*, b.city AS area FROM customers c LEFT JOIN branches b ON b.id = c.area_id WHERE c.id = ?', [$viewId]))) {
    $bal = balance($viewId);
    $money = can('billing');
    $bills = q_all('SELECT b.*, m.meter_no, ' . BILL_PAID . ' paid FROM bills b JOIN meters m ON m.id = b.meter_id WHERE b.customer_id = ? ORDER BY b.period DESC, b.id DESC', [$viewId]);
    $pays = q_all('SELECT * FROM payments WHERE customer_id = ? ORDER BY paid_on DESC, id DESC', [$viewId]);
    // Statement: every valid bill and payment in date order, with the running balance
    $lines = [];
    foreach ($bills as $b) {
        if ($b['live']) {
            $lines[] = [$b['issued_on'], 0, (int)$b['id'], 'Bill ' . $b['bill_no'] . ', ' . period_name($b['period']) . ' (' . units($b['units']) . ' kWh)', (float)$b['amount'], 0.0];
        }
    }
    foreach ($pays as $p) {
        if ($p['live']) {
            $lines[] = [$p['paid_on'], 1, (int)$p['id'], 'Payment ' . $p['receipt_no'] . ', ' . (paid_methods()[$p['method']] ?? ''), 0.0, (float)$p['amount']];
        }
    }
    sort($lines);

    if (isset($_GET['statement'])) {
        require_can('billing');
        admin_header('Statement ' . $c['account_no'], 'customers');
        ?>
        <div class="bar no-print"><a class="btn light sm" href="customers.php?view=<?= $viewId ?>">← Customer</a><span class="sp"></span><button class="btn sm" onclick="print()">🖨 Print</button></div>
        <div class="card invoice">
            <div class="inv-head"><div><img class="inv-logo" src="../img/heco-logo.png" alt="HECO"><div class="muted">Account statement · Student project</div></div>
                <dl class="dl"><dt>Account</dt><dd><?= h($c['account_no']) ?></dd><dt>Customer</dt><dd><?= h($c['full_name']) ?></dd><dt>Area</dt><dd><?= h($c['area'] ?: '—') ?></dd><dt>Date</dt><dd><?= date('d M Y') ?></dd></dl></div>
            <table><thead><tr><th>Date</th><th>Details</th><th class="num">Billed</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead><tbody>
            <?php $run = 0.0; foreach ($lines as [$date, , , $text, $in, $out]): $run = round($run + $in - $out, 2); ?>
                <tr><td><?= d($date) ?></td><td><?= h($text) ?></td><td class="num"><?= $in ? money($in) : '' ?></td><td class="num"><?= $out ? money($out) : '' ?></td><td class="num"><?= money($run) ?></td></tr>
            <?php endforeach; ?>
            </tbody><tfoot><tr><td colspan="4"><?= $bal < 0 ? 'Credit with HECO' : 'Amount to pay' ?></td><td class="num" style="font-size:18px"><?= money(abs($bal)) ?></td></tr></tfoot></table>
        </div>
        <?php
        admin_footer();
        exit;
    }

    $meters = q_all('SELECT * FROM meters WHERE customer_id = ? ORDER BY status, id DESC', [$viewId]);
    $tickets = q_all('SELECT * FROM tickets WHERE customer_id = ? ORDER BY id DESC LIMIT 6', [$viewId]);
    $activeMeters = array_filter($meters, fn($m) => $m['status'] === 'active');
    admin_header($c['full_name'], 'customers');
    ?>
    <div class="bar no-print"><a class="btn light sm" href="customers.php">← Customers</a><span class="sp"></span>
        <?php if ($money): ?><a class="btn sm" href="payments.php?customer=<?= $viewId ?>">＋ Payment</a>
        <?php if ($activeMeters): ?><a class="btn light sm" href="readings.php?customer=<?= $viewId ?>">＋ Reading</a><?php endif; ?>
        <a class="btn light sm" href="customers.php?view=<?= $viewId ?>&statement=1">📄 Statement</a><?php endif; ?>
        <?php if (can('requests')): ?><a class="btn light sm" href="tickets.php?add=1&customer=<?= $viewId ?>">＋ Request</a><?php endif; ?>
        <a class="btn light sm" href="customers.php?edit=<?= $viewId ?>">✏️ Edit</a></div>
    <div class="grid4">
        <div class="kpi <?= $bal > 0 ? 'amber' : 'aqua' ?>"><span><?= $bal < 0 ? 'Credit' : 'Balance to pay' ?></span><b><?= money(abs($bal)) ?></b><small><?= count(array_filter($bills, fn($b) => bill_state($b)[0] === 'Overdue')) ?> overdue bills</small></div>
        <div class="kpi navy"><span>Total billed</span><b><?= money(array_sum(array_column($lines, 4))) ?></b><small><?= count(array_filter($bills, fn($b) => $b['live'])) ?> bills</small></div>
        <div class="kpi aqua"><span>Total paid</span><b><?= money(array_sum(array_column($lines, 5))) ?></b><small><?= count(array_filter($pays, fn($p) => $p['live'])) ?> payments</small></div>
        <div class="kpi violet"><span>Average use</span><b><?php $live = array_filter($bills, fn($b) => $b['live']); echo $live ? units(round(array_sum(array_column($live, 'units')) / count($live))) : '0'; ?></b><small>kWh per bill</small></div>
    </div>
    <div class="grid2">
        <div class="card"><h2>Account</h2>
            <dl class="dl"><dt>Account no.</dt><dd><?= h($c['account_no']) ?> <?= $c['is_demo'] ? '<span class="badge">Example</span>' : '' ?></dd><dt>Status</dt><dd><?= badge($states[$c['status']]) ?></dd><dt>Type</dt><dd><?= h($types[$c['type']]) ?></dd>
                <dt>Phone</dt><dd><?= h($c['phone'] ?: '—') ?></dd><dt>Email</dt><dd><?= h($c['email'] ?: '—') ?></dd><dt>Area</dt><dd><?= h($c['area'] ?: '—') ?></dd><dt>Address</dt><dd><?= h($c['address'] ?: '—') ?></dd><dt>Customer since</dt><dd><?= d($c['joined_on']) ?></dd></dl>
            <?php if ($c['notes']): ?><p style="white-space:pre-wrap"><?= h($c['notes']) ?></p><?php endif; ?>
            <div class="bar no-print" style="margin:16px 0 0">
                <?php foreach (['active' => 'Reconnect', 'disconnected' => 'Disconnect', 'closed' => 'Close account'] as $k => $l): if ($k === $c['status']) continue; ?>
                <form method="post" data-confirm="<?= $l ?>: <?= h($c['full_name']) ?>?"><?= csrf_field() ?><input type="hidden" name="op" value="status"><input type="hidden" name="id" value="<?= $viewId ?>"><input type="hidden" name="status" value="<?= $k ?>"><button class="btn <?= $k === 'active' ? '' : 'danger' ?> sm"><?= $l ?></button></form>
                <?php endforeach; ?>
            </div></div>
        <div class="card"><h2>Meters</h2>
            <table><tbody><?php foreach ($meters as $m): [$r] = last_reading((int)$m['id']); ?>
                <tr><td><strong><?= h($m['meter_no']) ?></strong><div class="muted" style="font-size:12.5px">Installed <?= d($m['installed_on']) ?><?= $m['removed_on'] ? ', removed ' . d($m['removed_on']) : '' ?></div></td><td class="num"><?= units($r) ?> kWh</td>
                    <td class="actions"><?php if ($m['status'] === 'active'): ?><form method="post" data-confirm="Mark this meter as removed? Bill its last reading first."><?= csrf_field() ?><input type="hidden" name="op" value="meter_remove"><input type="hidden" name="id" value="<?= $viewId ?>"><input type="hidden" name="meter_id" value="<?= (int)$m['id'] ?>"><button class="btn danger sm">Remove</button></form><?php else: ?><span class="badge">Removed</span><?php endif; ?></td></tr>
            <?php endforeach; ?><?php if (!$meters): ?><tr><td class="muted">No meter yet.</td></tr><?php endif; ?></tbody></table>
            <form method="post" class="filters no-print" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="op" value="meter_add"><input type="hidden" name="id" value="<?= $viewId ?>">
                <label>Meter number<input name="meter_no" required maxlength="40" size="12"></label><label>First reading<input type="number" name="start_reading" min="0" step="0.01" value="0" required style="width:110px"></label>
                <label>Installed<input type="date" name="installed_on" value="<?= date('Y-m-d') ?>"></label><button class="btn light">Add meter</button></form></div>
    </div>
    <div class="grid2">
        <div class="card"><h2>Bills</h2><div class="scroll"><table><thead><tr><th>Bill</th><th>Month</th><th class="num">kWh</th><th class="num">Amount</th><th></th></tr></thead><tbody>
            <?php foreach (array_slice($bills, 0, 12) as $b): ?><tr><td><?php if ($money): ?><a href="bills.php?view=<?= (int)$b['id'] ?>"><?= h($b['bill_no']) ?></a><?php else: ?><?= h($b['bill_no']) ?><?php endif; ?></td><td><?= h(date('M Y', strtotime($b['period'] . '-01'))) ?></td><td class="num"><?= units($b['units']) ?></td><td class="num"><?= money($b['amount']) ?></td><td><?= badge(bill_state($b)) ?></td></tr><?php endforeach; ?>
            <?php if (!$bills): ?><tr><td colspan="5" class="muted">No bills yet.</td></tr><?php endif; ?></tbody></table></div></div>
        <div class="card"><h2>Payments</h2><div class="scroll"><table><thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th class="num">Amount</th></tr></thead><tbody>
            <?php foreach (array_slice($pays, 0, 12) as $p): ?><tr<?= $p['live'] ? '' : ' class="void"' ?>><td><?php if ($money): ?><a href="payments.php?view=<?= (int)$p['id'] ?>"><?= h($p['receipt_no']) ?></a><?php else: ?><?= h($p['receipt_no']) ?><?php endif; ?></td><td><?= d($p['paid_on']) ?></td><td><?= h(paid_methods()[$p['method']] ?? '') ?></td><td class="num"><?= money($p['amount']) ?></td></tr><?php endforeach; ?>
            <?php if (!$pays): ?><tr><td colspan="4" class="muted">No payments yet.</td></tr><?php endif; ?></tbody></table></div></div>
    </div>
    <?php if ($tickets): ?><div class="card"><h2>Requests</h2><table><tbody><?php foreach ($tickets as $t): ?><tr><td><?php if (can('requests')): ?><a href="tickets.php?view=<?= (int)$t['id'] ?>"><?= h($t['ticket_no']) ?></a><?php else: ?><?= h($t['ticket_no']) ?><?php endif; ?></td><td><?= h(ticket_kinds()[$t['kind']]) ?></td><td><?= h(mb_strimwidth($t['message'], 0, 80, '…')) ?></td><td><?= badge(ticket_statuses()[$t['status']]) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php
    admin_footer();
    exit;
}

// ---------- form ----------
if (isset($_GET['add']) || isset($_GET['edit'])) {
    $id = (int)($_GET['edit'] ?? 0);
    $c = $id ? q_row('SELECT * FROM customers WHERE id = ?', [$id]) : null;
    if ($id && !$c) {
        redirect('customers.php');
    }
    // A new customer can be started from a connection request
    $t = !$id && can('requests') ? q_row('SELECT * FROM tickets WHERE id = ?', [(int)($_GET['ticket'] ?? 0)]) : null;
    $c ??= ['id' => 0, 'full_name' => $t['name'] ?? '', 'type' => 'home', 'phone' => $t['phone'] ?? '', 'email' => '', 'area_id' => $t['area_id'] ?? '', 'address' => $t['address'] ?? '', 'joined_on' => date('Y-m-d'), 'notes' => $t ? 'From request ' . $t['ticket_no'] : ''];
    admin_header($id ? 'Edit: ' . $c['full_name'] : 'New customer', 'customers');
    ?>
    <div class="card"><form method="post" action="customers.php" class="form"><?= csrf_field() ?><input type="hidden" name="op" value="save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <label class="field">Full name or business *<input name="full_name" required maxlength="120" value="<?= h($c['full_name']) ?>"></label>
        <label class="field">Type<select name="type"><?= options($types, $c['type']) ?></select><small>The price per kWh depends on the type.</small></label>
        <label class="field">Phone<input name="phone" maxlength="40" value="<?= h($c['phone']) ?>" placeholder="063…"><small>The customer needs it to see the account online.</small></label>
        <label class="field">Email<input type="email" name="email" maxlength="150" value="<?= h($c['email']) ?>"></label>
        <label class="field">Area<select name="area_id"><?= options($areas, $c['area_id'], '— Choose —') ?></select></label>
        <label class="field">Customer since<input type="date" name="joined_on" value="<?= h($c['joined_on']) ?>"></label>
        <label class="field full">Address<input name="address" maxlength="200" value="<?= h($c['address']) ?>"></label>
        <?php if (!$id): ?><label class="field">Meter number<input name="meter_no" maxlength="40"><small>You can also add it later.</small></label><label class="field">First reading (kWh)<input type="number" name="start_reading" min="0" step="0.01" value="0"></label><?php endif; ?>
        <label class="field full">Notes<textarea name="notes" rows="3"><?= h($c['notes']) ?></textarea></label>
        <div class="full" style="display:flex;gap:10px"><button class="btn">💾 Save</button><a class="btn light" href="customers.php<?= $id ? '?view=' . $id : '' ?>">Cancel</a></div></form></div>
    <?php
    admin_footer();
    exit;
}

// ---------- list ----------
$term = trim((string)($_GET['q'] ?? ''));
$w = ['1 = 1'];
$p = [];
if ($term !== '') {
    $w[] = '(c.account_no LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ? OR EXISTS (SELECT 1 FROM meters m WHERE m.customer_id = c.id AND m.meter_no LIKE ?))';
    array_push($p, "%$term%", "%$term%", "%$term%", "%$term%");
}
foreach (['type' => $types, 'status' => $states] as $k => $list) {
    if (isset($list[$_GET[$k] ?? ''])) { $w[] = "c.$k = ?"; $p[] = $_GET[$k]; }
}
if ($fa = (int)($_GET['area'] ?? 0)) { $w[] = 'c.area_id = ?'; $p[] = $fa; }
$w = implode(' AND ', $w);
$sql = "SELECT c.*, b.city AS area, (SELECT GROUP_CONCAT(m.meter_no SEPARATOR ', ') FROM meters m WHERE m.customer_id = c.id AND m.status = 'active') meter,
        (SELECT COALESCE(SUM(amount), 0) FROM bills WHERE customer_id = c.id AND live = 1) - (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE customer_id = c.id AND live = 1) bal
        FROM customers c LEFT JOIN branches b ON b.id = c.area_id WHERE $w ORDER BY c.id DESC";
if (isset($_GET['csv'])) {
    csv_out('customers', ['Account', 'Name', 'Type', 'Phone', 'Area', 'Address', 'Meter', 'Status', 'Since', 'Balance'],
        array_map(fn($r) => [$r['account_no'], $r['full_name'], $types[$r['type']], $r['phone'], $r['area'], $r['address'], $r['meter'], $states[$r['status']][0], $r['joined_on'], $r['bal']], q_all($sql, $p)));
}
$total = (int)q_val("SELECT COUNT(*) FROM customers c WHERE $w", $p);
[$limit, $pages] = pager($total);
$rows = q_all($sql . $limit, $p);
admin_header('Customers', 'customers');
?>
<div class="card">
    <form class="filters no-print" method="get" style="margin-bottom:14px">
        <label>Search<input type="search" name="q" value="<?= h($term) ?>" placeholder="Name, account, phone, meter"></label>
        <label>Area<select name="area"><?= options($areas, $fa ?: '', 'All') ?></select></label>
        <label>Type<select name="type"><?= options($types, $_GET['type'] ?? '', 'All') ?></select></label>
        <label>Status<select name="status"><?= options(array_map(fn($s) => $s[0], $states), $_GET['status'] ?? '', 'All') ?></select></label>
        <button class="btn light">Filter</button><button class="btn light" name="csv" value="1">⬇ Excel (CSV)</button><span style="flex:1"></span><a class="btn" href="customers.php?add=1">＋ New customer</a>
    </form>
    <div class="scroll"><table><thead><tr><th>Account</th><th>Customer</th><th class="hide-sm">Type</th><th class="hide-sm">Area</th><th class="hide-sm">Meter</th><th>Status</th><th class="num">Balance</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><a href="customers.php?view=<?= (int)$r['id'] ?>"><strong><?= h($r['account_no']) ?></strong></a></td><td><?= h($r['full_name']) ?><div class="muted" style="font-size:12.5px"><?= h($r['phone']) ?></div></td><td class="hide-sm"><?= h($types[$r['type']]) ?></td><td class="hide-sm"><?= h($r['area'] ?: '—') ?></td><td class="hide-sm"><?= h($r['meter'] ?: '—') ?></td><td><?= badge($states[$r['status']]) ?></td>
        <td class="num"><strong><?= (float)$r['bal'] < 0 ? money(-$r['bal']) . ' credit' : money($r['bal']) ?></strong></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="empty">No customers found.</td></tr><?php endif; ?></tbody></table></div><?= $pages ?>
</div>
<?php admin_footer();
