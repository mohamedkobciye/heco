<?php
declare(strict_types=1);

/*
 | Reports. Each report returns: boxes (label, value, note), charts and tables.
 | A table is [title, columns, rows, footer]. Columns: name => type (text, money, int, num, pct).
 | The Excel button exports the main (first) table.
 */
require __DIR__ . '/_layout.php';
require_can('reports');
$REPORTS = ['summary' => 'Summary', 'billing' => 'Billing', 'collections' => 'Collections', 'unpaid' => 'Unpaid', 'sales' => 'Service sales', 'expenses' => 'Expenses', 'energy' => 'Energy and losses', 'customers' => 'Customers', 'requests' => 'Requests'];
$r = isset($REPORTS[$_GET['r'] ?? '']) ? $_GET['r'] : 'summary';
$presets = [
    'today' => ['Today', date('Y-m-d'), date('Y-m-d')],
    'month' => ['This month', date('Y-m-01'), date('Y-m-d')],
    'last' => ['Last month', date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    '3m' => ['3 months', date('Y-m-01', strtotime('first day of -2 months')), date('Y-m-d')],
    '6m' => ['6 months', date('Y-m-01', strtotime('first day of -5 months')), date('Y-m-d')],
    'year' => ['This year', date('Y-01-01'), date('Y-m-d')],
];
$preset = (string)($_GET['p'] ?? '');
if (isset($presets[$preset])) {
    [, $from, $to] = $presets[$preset];
} else {
    $from = valid_date((string)($_GET['from'] ?? ''));
    $to = valid_date((string)($_GET['to'] ?? ''));
    if (!$from || !$to) {
        [, $from, $to] = $presets[$preset = '6m'];
    }
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$areas = area_list();
$fa = isset($areas[(int)($_GET['area'] ?? 0)]) ? (int)$_GET['area'] : 0;
$noArea = in_array($r, ['expenses', 'energy'], true);
if ($noArea) { $fa = 0; }
$aC = $fa ? ' AND c.area_id = ' . $fa : '';
$in = [$from, $to];
$methods = paid_methods();

/** Fills every month between the two dates, so months without data are shown as 0. */
$perMonth = function (array ...$maps) use ($from, $to): array {
    $rows = [];
    for ($m = date('Y-m', strtotime($from)); $m <= date('Y-m', strtotime($to)); $m = date('Y-m', strtotime($m . '-01 +1 month'))) {
        $rows[] = [date('M Y', strtotime($m . '-01')), ...array_map(fn($map) => (float)($map[$m] ?? 0), $maps)];
    }
    return $rows;
};
$map = fn(string $sql, array $p) => array_column(q_all($sql, $p), 't', 'm');
$ym = fn(string $col) => "DATE_FORMAT($col, '%Y-%m')";
$total = fn(array $rows, int $i) => array_sum(array_column($rows, $i));

$billM = $map('SELECT ' . $ym('b.issued_on') . " m, SUM(b.amount) t FROM bills b JOIN customers c ON c.id = b.customer_id WHERE b.live = 1 AND b.issued_on BETWEEN ? AND ?$aC GROUP BY m", $in);
$payM = $map('SELECT ' . $ym('p.paid_on') . " m, SUM(p.amount) t FROM payments p JOIN customers c ON c.id = p.customer_id WHERE p.live = 1 AND p.paid_on BETWEEN ? AND ?$aC GROUP BY m", $in);
$aS = $fa ? ' AND s.branch_id = ' . $fa : '';
$cashDay = "IF(s.payment_method = 'credit', s.settled_on, s.sale_date)"; // the day the money came in
$saleM = $map('SELECT ' . $ym($cashDay) . " m, SUM(s.total) t FROM sales s WHERE $cashDay BETWEEN ? AND ?$aS GROUP BY m", $in);
$expM = $map('SELECT ' . $ym('spent_on') . ' m, SUM(amount) t FROM expenses WHERE spent_on BETWEEN ? AND ? GROUP BY m', $in);

$boxes = $charts = $tables = [];
$note = '';
switch ($r) {
    case 'summary':
        $rows = array_map(fn($x) => [...$x, round($x[2] + $x[3] - $x[4], 2)], $perMonth($billM, $payM, $saleM, $fa ? [] : $expM));
        $b = $total($rows, 1); $p = $total($rows, 2); $s = $total($rows, 3); $e = $total($rows, 4);
        $boxes = [['Billed for electricity', money($b), ''], ['Money received', money($p + $s), money($p) . ' bills, ' . money($s) . ' sales'], ['Expenses', $fa ? '—' : money($e), $fa ? 'Not kept by area' : ''], ['Left after expenses', $fa ? '—' : money($p + $s - $e), 'Money in minus money out']];
        $charts[] = ['Money received each month', array_map(fn($x) => [$x[0], $x[2] + $x[3], substr($x[0], 0, 3)], $rows)];
        $cols = ['Month' => 'text', 'Billed' => 'money', 'Bills paid' => 'money', 'Service sales' => 'money'] + ($fa ? [] : ['Expenses' => 'money', 'Left' => 'money']);
        $tables[] = ['Month by month', $cols, $fa ? array_map(fn($x) => array_slice($x, 0, 4), $rows) : $rows, true];
        $note = 'Money received counts the day it came in. A bill issued in one month is often paid in the next.';
        break;
    case 'billing':
        $kwhM = $map('SELECT ' . $ym('b.issued_on') . " m, SUM(b.units) t FROM bills b JOIN customers c ON c.id = b.customer_id WHERE b.live = 1 AND b.issued_on BETWEEN ? AND ?$aC GROUP BY m", $in);
        $nM = $map('SELECT ' . $ym('b.issued_on') . " m, COUNT(*) t FROM bills b JOIN customers c ON c.id = b.customer_id WHERE b.live = 1 AND b.issued_on BETWEEN ? AND ?$aC GROUP BY m", $in);
        $rows = $perMonth($nM, $kwhM, $billM);
        $paid = (float)q_val('SELECT COALESCE(SUM(' . BILL_PAID . "), 0) FROM bills b JOIN customers c ON c.id = b.customer_id WHERE b.live = 1 AND b.issued_on BETWEEN ? AND ?$aC", $in);
        $sum = $total($rows, 3);
        $boxes = [['Bills', number_format($total($rows, 1)), ''], ['Electricity billed', number_format($total($rows, 2)) . ' kWh', ''], ['Amount billed', money($sum), ''], ['Paid so far', $sum > 0 ? round($paid / $sum * 100, 1) . '%' : '—', money($paid) . ' of these bills']];
        $charts[] = ['Billed each month', array_map(fn($x) => [$x[0], $x[3], substr($x[0], 0, 3)], $rows)];
        $tables[] = ['By month of issue', ['Month' => 'text', 'Bills' => 'int', 'kWh' => 'num', 'Amount' => 'money'], $rows, true];
        foreach (['By area' => "COALESCE(br.city, 'No area')", 'By customer type' => 'c.type'] as $t => $g) {
            $rows = array_map(fn($x) => [$g === 'c.type' ? customer_types()[$x['g']] : $x['g'], $x['n'], $x['u'], $x['a'], $x['p'], $x['a'] - $x['p']],
                q_all("SELECT $g g, COUNT(*) n, SUM(b.units) u, SUM(b.amount) a, SUM(" . BILL_PAID . ") p FROM bills b JOIN customers c ON c.id = b.customer_id LEFT JOIN branches br ON br.id = c.area_id WHERE b.live = 1 AND b.issued_on BETWEEN ? AND ?$aC GROUP BY g ORDER BY a DESC", $in));
            $tables[] = [$t, [substr($t, 3) === 'area' ? 'Area' : 'Type' => 'text', 'Bills' => 'int', 'kWh' => 'num', 'Amount' => 'money', 'Paid' => 'money', 'Left' => 'money'], $rows, true];
        }
        break;
    case 'collections':
        $base = "FROM payments p JOIN customers c ON c.id = p.customer_id LEFT JOIN branches br ON br.id = c.area_id LEFT JOIN users u ON u.id = p.user_id WHERE p.live = 1 AND p.paid_on BETWEEN ? AND ?$aC";
        $day = array_map(fn($x) => [d($x['g']), $x['n'], $x['t']], q_all("SELECT p.paid_on g, COUNT(*) n, SUM(p.amount) t $base GROUP BY g ORDER BY g", $in));
        $by = fn(string $g) => q_all("SELECT $g g, COUNT(*) n, SUM(p.amount) t $base GROUP BY g ORDER BY t DESC", $in);
        $sum = $total($day, 2); $n = $total($day, 1);
        $void = q_row("SELECT COUNT(*) n, COALESCE(SUM(p.amount), 0) t FROM payments p JOIN customers c ON c.id = p.customer_id WHERE p.live IS NULL AND p.paid_on BETWEEN ? AND ?$aC", $in);
        $boxes = [['Collected', money($sum), ''], ['Payments', number_format($n), ''], ['Average payment', money($n ? $sum / $n : 0), ''], ['Cancelled', (string)$void['n'], money($void['t']) . ', not counted']];
        $charts[] = ['Collected each month', array_map(fn($x) => [$x[0], $x[1], substr($x[0], 0, 3)], $perMonth($payM))];
        $tables[] = ['Day by day', ['Date' => 'text', 'Payments' => 'int', 'Amount' => 'money'], $day, true];
        $tables[] = ['By payment method', ['Method' => 'text', 'Payments' => 'int', 'Amount' => 'money'], array_map(fn($x) => [$methods[$x['g']], $x['n'], $x['t']], $by('p.method')), true];
        $tables[] = ['By area', ['Area' => 'text', 'Payments' => 'int', 'Amount' => 'money'], array_map('array_values', $by("COALESCE(br.city, 'No area')")), true];
        $tables[] = ['By person who received it', ['Person' => 'text', 'Payments' => 'int', 'Amount' => 'money'], array_map('array_values', $by("COALESCE(u.name, 'Not recorded')")), true];
        break;
    case 'unpaid':
        $list = arrears($fa);
        $sum = fn($k) => (float)array_sum(array_column($list, $k));
        $all = $sum('total');
        $boxes = [['Total to collect', money($all), count($list) . ' customers'], ['Not due yet', money($sum('b0')), ''], ['Late', money($all - $sum('b0')), count(array_filter($list, fn($x) => $x['late'] > 0)) . ' customers'], ['Over 90 days late', money($sum('b4')), '']];
        $age = [];
        foreach (['b0' => 'Not due yet', 'b1' => '1 to 30 days late', 'b2' => '31 to 60 days late', 'b3' => '61 to 90 days late', 'b4' => 'More than 90 days late'] as $k => $l) {
            $age[] = [$l, count(array_filter($list, fn($x) => (float)$x[$k] > 0)), $sum($k), $all > 0 ? $sum($k) / $all * 100 : 0];
        }
        $tables[] = ['Customers who owe money', ['Account' => 'text', 'Customer' => 'text', 'Area' => 'text', 'Not due' => 'money', '1–30' => 'money', '31–60' => 'money', '61–90' => 'money', '90+' => 'money', 'Total' => 'money'],
            array_map(fn($x) => [$x['account_no'], $x['full_name'], $x['area'] ?: '—', $x['b0'], $x['b1'], $x['b2'], $x['b3'], $x['b4'], $x['total']], $list), true];
        $tables[] = ['How late', ['Age' => 'text', 'Customers' => 'int', 'Amount' => 'money', 'Share' => 'pct'], $age, false];
        $note = 'This report always shows today. The dates above do not change it.';
        break;
    case 'sales':
        $w = "s.sale_date BETWEEN ? AND ?$aS";
        $k = q_row("SELECT COUNT(*) n, COALESCE(SUM(total), 0) t, COALESCE(SUM(discount), 0) d, COALESCE(SUM(IF(payment_method = 'credit' AND settled_on IS NULL, total, 0)), 0) u FROM sales s WHERE $w", $in);
        $boxes = [['Sales', money($k['t']), (int)$k['n'] . ' invoices'], ['Paid', money($k['t'] - $k['u']), ''], ['Not paid yet', money($k['u']), ''], ['Discounts', money($k['d']), '']];
        $m = $map('SELECT ' . $ym('s.sale_date') . " m, SUM(s.total) t FROM sales s WHERE $w GROUP BY m", $in);
        $charts[] = ['Sales each month', array_map(fn($x) => [$x[0], $x[1], substr($x[0], 0, 3)], $perMonth($m))];
        $tables[] = ['Every sale', ['Invoice' => 'text', 'Date' => 'text', 'Customer' => 'text', 'Seller' => 'text', 'Payment' => 'text', 'Total' => 'money'], array_map(fn($x) => [$x['invoice_no'], d($x['sale_date']), $x['customer_name'] ?: '—', $x['staff'] ?: '—', $x['settled_on'] ? $methods[$x['settled_method']] : payment_methods()[$x['payment_method']], $x['total']],
            q_all("SELECT s.*, st.full_name staff FROM sales s LEFT JOIN staff st ON st.id = s.staff_id WHERE $w ORDER BY s.sale_date, s.id", $in)), true];
        $tables[] = ['By service (before discounts)', ['Service' => 'text', 'Quantity' => 'num', 'Amount' => 'money'], array_map('array_values', q_all("SELECT i.product_name, SUM(i.qty) q, SUM(i.line_total) t FROM sales s JOIN sale_items i ON i.sale_id = s.id WHERE $w GROUP BY i.product_name ORDER BY t DESC", $in)), true];
        $tables[] = ['By seller', ['Seller' => 'text', 'Sales' => 'int', 'Amount' => 'money'], array_map('array_values', q_all("SELECT COALESCE(st.full_name, 'Not recorded') g, COUNT(*) n, SUM(s.total) t FROM sales s LEFT JOIN staff st ON st.id = s.staff_id WHERE $w GROUP BY g ORDER BY t DESC", $in)), true];
        break;
    case 'expenses':
        $list = q_all('SELECT * FROM expenses WHERE spent_on BETWEEN ? AND ? ORDER BY spent_on, id', $in);
        $sum = array_sum(array_column($list, 'amount'));
        $cat = q_all('SELECT category, COUNT(*) n, SUM(amount) t FROM expenses WHERE spent_on BETWEEN ? AND ? GROUP BY category ORDER BY t DESC', $in);
        $boxes = [['Expenses', money($sum), count($list) . ' entries'], ['Largest', $cat[0]['category'] ?? '—', isset($cat[0]) ? money($cat[0]['t']) : '']];
        $charts[] = ['Expenses each month', array_map(fn($x) => [$x[0], $x[1], substr($x[0], 0, 3)], $perMonth($expM))];
        $tables[] = ['Every expense', ['Date' => 'text', 'Category' => 'text', 'Description' => 'text', 'Paid to' => 'text', 'Amount' => 'money'], array_map(fn($x) => [d($x['spent_on']), $x['category'], $x['description'], $x['paid_to'] ?: '—', $x['amount']], $list), true];
        $tables[] = ['By category', ['Category' => 'text', 'Entries' => 'int', 'Amount' => 'money', 'Share' => 'pct'], array_map(fn($x) => [$x['category'], $x['n'], $x['t'], $sum > 0 ? $x['t'] / $sum * 100 : 0], $cat), false];
        break;
    case 'energy':
        $log = fn(string $c, string $w = '') => $map('SELECT ' . $ym('log_date') . " m, SUM($c) t FROM power_log WHERE log_date BETWEEN ? AND ? $w GROUP BY m", $in);
        // Compare with the bills FOR those months, not the bills issued in them
        $used = $map('SELECT period m, SUM(units) t FROM bills WHERE live = 1 AND period BETWEEN ? AND ? GROUP BY period', [substr($from, 0, 7), substr($to, 0, 7)]);
        $rows = array_map(fn($x) => [$x[0], $x[1], $x[2], $x[3], $x[1] - $x[3], $x[1] > 0 && $x[3] > 0 ? ($x[1] - $x[3]) / $x[1] * 100 : null, $x[4]], $perMonth($log('kwh'), $log('kwh', "AND source <> 'Diesel'"), $used, $log('COALESCE(fuel_litres, 0)')));
        $full = array_filter($rows, fn($x) => $x[1] > 0 && $x[3] > 0); // only months with both numbers
        $made = $total($full, 1); $sold = $total($full, 3); $allMade = $total($rows, 1);
        $boxes = [['Electricity made', number_format($allMade) . ' kWh', ''], ['Without diesel', $allMade > 0 ? round($total($rows, 2) / $allMade * 100, 1) . '%' : '—', 'Solar, wind and other'], ['Lost or not billed', $made > 0 ? round(($made - $sold) / $made * 100, 1) . '%' : '—', number_format($made - $sold) . ' kWh in billed months'], ['Fuel used', number_format($total($rows, 6)) . ' litres', '']];
        $charts[] = ['Electricity made each month (kWh)', array_map(fn($x) => [$x[0], $x[1], substr($x[0], 0, 3)], $rows), 'kWh'];
        $tables[] = ['Made and billed', ['Month' => 'text', 'Made (kWh)' => 'num', 'Without diesel' => 'num', 'Billed (kWh)' => 'num', 'Difference' => 'num', 'Lost' => 'pct', 'Fuel (litres)' => 'num'], $rows, false];
        $note = 'The difference is electricity lost in the lines, used without a meter, or not billed yet. Choose whole months for a fair comparison.';
        break;
    case 'customers':
        $st = array_column(q_all('SELECT status, COUNT(*) n FROM customers c WHERE 1 = 1' . $aC . ' GROUP BY status'), 'n', 'status');
        $new = (int)q_val("SELECT COUNT(*) FROM customers c WHERE c.joined_on BETWEEN ? AND ?$aC", $in);
        $boxes = [['Active customers', number_format((int)($st['active'] ?? 0)), ''], ['Disconnected', number_format((int)($st['disconnected'] ?? 0)), ''], ['Closed', number_format((int)($st['closed'] ?? 0)), ''], ['New in this period', number_format($new), '']];
        $tables[] = ['Customers who used the most', ['Account' => 'text', 'Customer' => 'text', 'Type' => 'text', 'Area' => 'text', 'kWh' => 'num', 'Billed' => 'money'], array_map(fn($x) => [$x['account_no'], $x['full_name'], customer_types()[$x['type']], $x['city'] ?: '—', $x['u'], $x['a']],
            q_all("SELECT c.account_no, c.full_name, c.type, br.city, SUM(b.units) u, SUM(b.amount) a FROM bills b JOIN customers c ON c.id = b.customer_id LEFT JOIN branches br ON br.id = c.area_id WHERE b.live = 1 AND b.issued_on BETWEEN ? AND ?$aC GROUP BY c.id, c.account_no, c.full_name, c.type, br.city ORDER BY u DESC LIMIT 50", $in)), false];
        $tables[] = ['By area', ['Area' => 'text', 'Active' => 'int', 'Disconnected' => 'int', 'All' => 'int'], array_map('array_values', q_all("SELECT COALESCE(br.city, 'No area') g, SUM(c.status = 'active') a, SUM(c.status = 'disconnected') x, COUNT(*) n FROM customers c LEFT JOIN branches br ON br.id = c.area_id WHERE 1 = 1$aC GROUP BY g ORDER BY n DESC")), true];
        break;
    case 'requests':
        $w = 'DATE(t.created_at) BETWEEN ? AND ?' . ($fa ? ' AND t.area_id = ' . $fa : '');
        $k = q_row("SELECT COUNT(*) n, COALESCE(SUM(t.status = 'done'), 0) d, COALESCE(SUM(t.status IN ('new', 'working')), 0) o, AVG(IF(t.status = 'done', TIMESTAMPDIFF(MINUTE, t.created_at, t.closed_at), NULL)) m FROM tickets t WHERE $w", $in);
        $boxes = [['Requests', (string)$k['n'], ''], ['Done', (string)$k['d'], ''], ['Still open', (string)$k['o'], ''], ['Average time to finish', $k['m'] === null ? '—' : round($k['m'] / 60, 1) . ' hours', '']];
        $tables[] = ['By kind', ['Kind' => 'text', 'All' => 'int', 'Done' => 'int', 'Open' => 'int', 'Average hours' => 'num'], array_map(fn($x) => [ticket_kinds()[$x['kind']], $x['n'], $x['d'], $x['o'], $x['h']], q_all("SELECT t.kind, COUNT(*) n, SUM(t.status = 'done') d, SUM(t.status IN ('new', 'working')) o, ROUND(AVG(IF(t.status = 'done', TIMESTAMPDIFF(MINUTE, t.created_at, t.closed_at), NULL)) / 60, 1) h FROM tickets t WHERE $w GROUP BY t.kind ORDER BY n DESC", $in)), false];
        $tables[] = ['By area', ['Area' => 'text', 'All' => 'int', 'Power faults' => 'int', 'Open' => 'int'], array_map('array_values', q_all("SELECT COALESCE(b.city, 'No area') g, COUNT(*) n, SUM(t.kind = 'fault') f, SUM(t.status IN ('new', 'working')) o FROM tickets t LEFT JOIN branches b ON b.id = t.area_id WHERE $w GROUP BY g ORDER BY n DESC", $in)), true];
        break;
}

if (isset($_GET['csv'])) {
    [, $cols, $rows] = $tables[0];
    csv_out('report-' . $r . '-' . $from . '-' . $to, array_keys($cols), array_map(fn($x) => array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $x), $rows));
}
$cell = fn($v, string $type) => $v === null ? '—' : match ($type) {
    'money' => money($v), 'int' => number_format((float)$v), 'num' => units(round((float)$v, 1)), 'pct' => number_format((float)$v, 1) . '%', default => h($v),
};
$link = fn(array $x) => '?' . h(http_build_query(array_filter($x + ['r' => $r, 'p' => $preset, 'from' => $preset ? null : $from, 'to' => $preset ? null : $to, 'area' => $fa])));
admin_header('Reports', 'reports');
?>
<div class="tabs no-print"><?php foreach ($REPORTS as $k => $l): ?><a class="chip <?= $k === $r ? 'on' : '' ?>" href="<?= $link(['r' => $k]) ?>"><?= h($l) ?></a><?php endforeach; ?></div>
<div class="card no-print"><?php if ($r !== 'unpaid'): ?><div class="chips" style="margin-bottom:12px"><?php foreach ($presets as $k => [$l]): ?><a class="chip <?= $preset === $k ? 'on' : '' ?>" href="<?= $link(['p' => $k, 'from' => null, 'to' => null]) ?>"><?= h($l) ?></a><?php endforeach; ?></div><?php endif; ?>
    <form class="filters" method="get"><input type="hidden" name="r" value="<?= h($r) ?>"><?php if ($r !== 'unpaid'): ?><label>From<input type="date" name="from" value="<?= h($from) ?>"></label><label>To<input type="date" name="to" value="<?= h($to) ?>"></label><?php endif; ?>
        <?php if (!$noArea): ?><label>Area<select name="area"><?= options($areas, $fa ?: '', 'All') ?></select></label><?php endif; ?><button class="btn light">Show</button><span style="flex:1"></span><button class="btn light" name="csv" value="1">⬇ Excel (CSV)</button><button type="button" class="btn" onclick="print()">🖨 Print</button></form></div>
<h2 style="margin:6px 0 12px"><?= h($REPORTS[$r]) ?>: <?= $r === 'unpaid' ? date('d M Y') : d($from) . ' – ' . d($to) ?><?= $fa ? ' · ' . h($areas[$fa]) : '' ?></h2>
<div class="grid4"><?php foreach ($boxes as $i => [$l, $v, $n]): ?><div class="kpi <?= ['navy', 'aqua', 'amber', 'violet'][$i % 4] ?>"><span><?= h($l) ?></span><b><?= h($v) ?></b><small><?= h($n) ?></small></div><?php endforeach; ?></div>
<?php if ($note): ?><p class="muted"><?= h($note) ?></p><?php endif; ?>
<?php foreach ($charts as $c): ?><div class="card"><h2><?= h($c[0]) ?></h2><?= column_chart($c[1], $c[2] ?? '$') ?></div><?php endforeach; ?>
<?php foreach ($tables as [$title, $cols, $rows, $foot]): $types = array_values($cols); ?>
<div class="card"><h2><?= h($title) ?></h2><div class="scroll"><table><thead><tr><?php foreach ($cols as $l => $t): ?><th<?= $t === 'text' ? '' : ' class="num"' ?>><?= h($l) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><?php foreach (array_values($x) as $i => $v): ?><td<?= $types[$i] === 'text' ? '' : ' class="num"' ?>><?= $cell($v, $types[$i]) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="<?= count($cols) ?>" class="empty">Nothing in this period.</td></tr><?php endif; ?></tbody>
<?php if ($foot && $rows): ?><tfoot><tr><?php foreach ($types as $i => $t): ?><td<?= $t === 'text' ? '' : ' class="num"' ?>><?= $i === 0 ? 'Total' : ($t === 'text' ? '' : $cell(array_sum(array_map(fn($x) => (float)array_values($x)[$i], $rows)), $t)) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?></table></div></div>
<?php endforeach; ?>
<?php admin_footer();
