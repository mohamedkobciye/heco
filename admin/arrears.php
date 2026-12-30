<?php
declare(strict_types=1);

/* Unpaid accounts: who owes money, for how long, and who may be disconnected. */
require __DIR__ . '/_layout.php';
require_can('billing');
$areas = area_list();
$fa = (int)($_GET['area'] ?? 0);
$min = max(0, (int)($_GET['days'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
    $n = 0;
    foreach ($ids as $id) {
        if (balance($id) > 0) {
            $n += q("UPDATE customers SET status = 'disconnected' WHERE id = ? AND status = 'active'", [$id])->rowCount();
        }
    }
    if ($n) { log_action('Status: Disconnected', "$n customers from the unpaid list"); }
    flash($n ? "$n customers marked as disconnected." : 'Choose at least one active customer.', $n ? 'ok' : 'err');
    redirect('arrears.php?' . http_build_query(array_filter(['area' => $fa, 'days' => $min])));
}
$rows = arrears($fa, $min);
$states = customer_statuses();
if (isset($_GET['csv'])) {
    csv_out('unpaid-accounts', ['Account', 'Customer', 'Phone', 'Area', 'Status', 'Not due yet', '1-30 days', '31-60 days', '61-90 days', 'Over 90 days', 'Total', 'Days late'],
        array_map(fn($r) => [$r['account_no'], $r['full_name'], $r['phone'], $r['area'], $states[$r['status']][0], $r['b0'], $r['b1'], $r['b2'], $r['b3'], $r['b4'], $r['total'], max(0, (int)$r['late'])], $rows));
}
$sum = fn($k) => array_sum(array_column($rows, $k));
admin_header('Unpaid accounts', 'arrears');
?>
<div class="grid4"><div class="kpi amber"><span>Total to collect</span><b><?= money($sum('total')) ?></b><small><?= count($rows) ?> customers</small></div><div class="kpi aqua"><span>Not due yet</span><b><?= money($sum('b0')) ?></b></div><div class="kpi navy"><span>1 to 60 days late</span><b><?= money($sum('b1') + $sum('b2')) ?></b></div><div class="kpi violet"><span>More than 60 days late</span><b><?= money($sum('b3') + $sum('b4')) ?></b></div></div>
<div class="card"><form class="filters no-print" method="get" style="margin-bottom:14px"><label>Area<select name="area"><?= options($areas, $fa ?: '', 'All') ?></select></label><label>At least<select name="days"><?= options([0 => 'All unpaid', 1 => '1 day late', 30 => '30 days late', 60 => '60 days late', 90 => '90 days late'], $min) ?></select></label><button class="btn light">Filter</button><button class="btn light" name="csv" value="1">⬇ Excel (CSV)</button><button type="button" class="btn light" onclick="print()">🖨 Print</button></form>
<form method="post" action="arrears.php?<?= h(http_build_query(array_filter(['area' => $fa, 'days' => $min]))) ?>" data-confirm="Mark the chosen customers as disconnected?"><?= csrf_field() ?>
    <div class="scroll"><table><thead><tr><th class="no-print"></th><th>Customer</th><th class="hide-sm">Area</th><th class="num hide-sm">Not due</th><th class="num">1–30</th><th class="num">31–60</th><th class="num">61–90</th><th class="num">90+</th><th class="num">Total</th><th>Late</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td class="no-print"><?php if ($r['status'] === 'active' && $r['late'] > 0): ?><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Choose <?= h($r['full_name']) ?>"><?php endif; ?></td><td><a href="customers.php?view=<?= (int)$r['id'] ?>"><strong><?= h($r['full_name']) ?></strong></a><div class="muted" style="font-size:12.5px"><?= h($r['account_no'] . ($r['phone'] ? ' · ' . $r['phone'] : '')) ?></div></td><td class="hide-sm"><?= h($r['area'] ?: '—') ?></td>
        <?php foreach (['b0', 'b1', 'b2', 'b3', 'b4'] as $k): ?><td class="num<?= $k === 'b0' ? ' hide-sm' : '' ?>"><?= (float)$r[$k] ? money($r[$k]) : '' ?></td><?php endforeach; ?><td class="num"><strong><?= money($r['total']) ?></strong></td><td><?= $r['late'] > 0 ? (int)$r['late'] . ' days' : '—' ?></td><td><?= badge($states[$r['status']]) ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="11" class="empty">Nobody owes money here.</td></tr><?php endif; ?></tbody></table></div>
    <?php if ($rows): ?><button class="btn danger no-print" style="margin-top:14px">Mark chosen as disconnected</button><?php endif; ?></form></div>
<?php admin_footer();
