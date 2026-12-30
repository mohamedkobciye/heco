<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
require_login();
$today = date('Y-m-d');
$month = date('Y-m-01');
$billing = can('billing');
$requests = can('requests');
$active = (int)q_val("SELECT COUNT(*) FROM customers WHERE status = 'active'");
$tickets = q_row("SELECT COALESCE(SUM(status = 'new'), 0) new_n, COALESCE(SUM(status = 'working'), 0) work, COALESCE(SUM(status IN ('new', 'working') AND priority = 'urgent'), 0) urgent FROM tickets");

admin_header('Dashboard', 'index');
?>
<div class="bar no-print"><span class="muted">Welcome, <?= h(current_user()['name'] ?? '') ?> · <?= h(date('l, d M Y')) ?></span><span class="sp"></span>
    <?php if ($billing): ?><a class="btn" href="payments.php">＋ Payment</a><a class="btn light" href="readings.php">＋ Readings</a><?php endif; ?>
    <?php if (can('customers')): ?><a class="btn light" href="customers.php?add=1">＋ Customer</a><?php endif; ?><?php if ($requests): ?><a class="btn light" href="tickets.php?add=1">＋ Request</a><?php endif; ?></div>
<?php if ($billing):
    $billed = q_row('SELECT COALESCE(SUM(amount), 0) t, COUNT(*) n FROM bills WHERE live = 1 AND issued_on >= ?', [$month]);
    $got = q_row('SELECT COALESCE(SUM(amount), 0) t, COUNT(*) n, COALESCE(SUM(IF(paid_on = ?, amount, 0)), 0) today FROM payments WHERE live = 1 AND paid_on >= ?', [$today, $month]);
    $owed = arrears();
    $late = array_filter($owed, fn($r) => $r['late'] > 0);
    $last = date('Y-m', strtotime('first day of last month'));
    $unread = (int)q_val("SELECT COUNT(*) FROM meters m JOIN customers c ON c.id = m.customer_id WHERE m.status = 'active' AND c.status = 'active' AND DATE_FORMAT(m.installed_on, '%Y-%m') <= ? AND NOT EXISTS (SELECT 1 FROM bills x WHERE x.meter_id = m.id AND x.live = 1 AND x.period >= ?)", [$last, $last]);
    $credit = (int)q_val("SELECT COUNT(*) FROM sales WHERE payment_method = 'credit' AND settled_on IS NULL");
    $series = array_column(q_all('SELECT paid_on d, SUM(amount) t FROM payments WHERE live = 1 AND paid_on >= ? GROUP BY paid_on', [date('Y-m-d', strtotime('-29 days'))]), 't', 'd');
    $chart = [];
    for ($i = 29; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-$i days"));
        $chart[] = [date('d M', strtotime($day)), (float)($series[$day] ?? 0), $i % 5 === 0 ? date('j', strtotime($day)) : ''];
    }
    $latest = q_all('SELECT p.id, p.receipt_no, p.paid_on, p.amount, c.full_name FROM payments p JOIN customers c ON c.id = p.customer_id WHERE p.live = 1 ORDER BY p.paid_on DESC, p.id DESC LIMIT 6');
?>
<div class="grid4">
    <div class="kpi navy"><span>Billed this month</span><b><?= money($billed['t']) ?></b><small><?= (int)$billed['n'] ?> bills</small></div>
    <div class="kpi aqua"><span>Collected this month</span><b><?= money($got['t']) ?></b><small><?= money($got['today']) ?> today</small></div>
    <div class="kpi amber"><span>Customers owe</span><b><?= money(array_sum(array_column($owed, 'total'))) ?></b><small><?= count($late) ?> customers are late</small></div>
    <div class="kpi violet"><span>Active customers</span><b><?= number_format($active) ?></b><small><?= (int)$tickets['new_n'] ?> new requests</small></div>
</div>
<div class="grid3">
    <div class="card"><h2>Money collected in the last 30 days</h2><?= column_chart($chart) ?></div>
    <div class="card"><h2>To do</h2><div class="todo">
        <a href="readings.php?period=<?= $last ?>"><span>Meters to read for <?= date('F', strtotime($last . '-01')) ?></span><b><?= $unread ?></b></a>
        <a href="arrears.php?days=1"><span>Customers who are late</span><b><?= count($late) ?></b></a>
        <a href="sales.php"><span>Service sales not paid</span><b><?= $credit ?></b></a>
        <?php if ($requests): ?><a href="tickets.php"><span>Open requests<?= $tickets['urgent'] ? ', ' . (int)$tickets['urgent'] . ' urgent' : '' ?></span><b><?= $tickets['new_n'] + $tickets['work'] ?></b></a><?php endif; ?></div></div>
</div>
<div class="grid2">
    <div class="card"><h2>Latest payments</h2><table><tbody><?php foreach ($latest as $p): ?><tr><td><a href="payments.php?view=<?= (int)$p['id'] ?>"><strong><?= h($p['receipt_no']) ?></strong></a><div class="muted" style="font-size:12px"><?= d($p['paid_on']) ?></div></td><td><?= h($p['full_name']) ?></td><td class="num"><strong><?= money($p['amount']) ?></strong></td></tr><?php endforeach; ?><?php if (!$latest): ?><tr><td class="muted">No payments yet.</td></tr><?php endif; ?></tbody></table></div>
    <div class="card"><h2>Largest unpaid accounts</h2><table><tbody><?php foreach (array_slice($owed, 0, 6) as $r): ?><tr><td><a href="customers.php?view=<?= (int)$r['id'] ?>"><strong><?= h($r['full_name']) ?></strong></a><div class="muted" style="font-size:12px"><?= h($r['area'] ?: '—') ?></div></td><td><?= $r['late'] > 0 ? (int)$r['late'] . ' days late' : 'Not due yet' ?></td><td class="num"><strong><?= money($r['total']) ?></strong></td></tr><?php endforeach; ?><?php if (!$owed): ?><tr><td class="muted">Nobody owes money.</td></tr><?php endif; ?></tbody></table></div>
</div>
<?php endif; ?>
<?php if ($requests): $rows = q_all("SELECT * FROM tickets WHERE status IN ('new', 'working') ORDER BY priority = 'urgent' DESC, id DESC LIMIT 8"); ?>
<div class="card"><div class="bar" style="margin:0 0 6px"><h2 style="margin:0">Open requests</h2><span class="sp"></span><a class="btn light sm no-print" href="tickets.php">All requests</a></div><table><tbody><?php foreach ($rows as $t): ?><tr><td><a href="tickets.php?view=<?= (int)$t['id'] ?>"><strong><?= h($t['ticket_no']) ?></strong></a></td><td><?= h(ticket_kinds()[$t['kind']]) ?> <?= $t['priority'] === 'urgent' ? '<span class="badge red">Urgent</span>' : '' ?></td><td class="muted"><?= h(mb_strimwidth($t['message'], 0, 90, '…')) ?></td><td><?= badge(ticket_statuses()[$t['status']]) ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td class="muted">No open requests.</td></tr><?php endif; ?></tbody></table></div>
<?php endif; ?>
<?php admin_footer();
