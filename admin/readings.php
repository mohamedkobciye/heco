<?php
declare(strict_types=1);

/* Meter readings: enter this month's numbers for an area, and the bills are made from them. */
require __DIR__ . '/_layout.php';
require_can('billing');
$areas = area_list();
$cid = (int)($_REQUEST['customer'] ?? 0);
$area = (int)($_REQUEST['area'] ?? 0);
$period = valid_period((string)($_REQUEST['period'] ?? '')) ?: date('Y-m', strtotime('first day of last month'));
$self = 'readings.php?' . http_build_query(array_filter(['period' => $period, 'area' => $area, 'customer' => $cid]));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    once_check($self);
    $ok = 0;
    $errors = [];
    foreach ((array)($_POST['reading'] ?? []) as $mid => $val) {
        $val = str_replace(',', '', trim((string)$val));
        if ($val === '') {
            continue;
        }
        if (!is_numeric($val) || (float)$val < 0 || (float)$val >= 1e9) {
            $errors[] = 'A reading is not a valid number.';
            continue;
        }
        try {
            make_bill((int)$mid, $period, round((float)$val, 2));
            $ok++;
        } catch (RuntimeException $e) {
            if ($e instanceof PDOException) { throw $e; }
            $errors[] = q_val('SELECT meter_no FROM meters WHERE id = ?', [(int)$mid]) . ': ' . $e->getMessage();
        }
    }
    if ($ok) {
        log_action('Bills made', "$ok for " . period_name($period));
    }
    flash(($ok ? "$ok bill" . ($ok === 1 ? '' : 's') . ' made for ' . period_name($period) . '. ' : ($errors ? '' : 'No readings were entered. ')) . implode(' ', array_slice($errors, 0, 6)), $errors || !$ok ? 'err' : 'ok');
    redirect($ok && $cid ? 'customers.php?view=' . $cid : $self);
}

$w = "m.status = 'active' AND NOT EXISTS (SELECT 1 FROM bills x WHERE x.meter_id = m.id AND x.live = 1 AND x.period >= ?)";
$p = [$period];
if ($cid) {
    $w .= ' AND c.id = ?';
    $p[] = $cid;
} else {
    $w .= " AND c.status = 'active' AND DATE_FORMAT(m.installed_on, '%Y-%m') <= ?";
    $p[] = $period;
    if ($area) { $w .= ' AND c.area_id = ?'; $p[] = $area; }
}
$total = (int)q_val("SELECT COUNT(*) FROM meters m JOIN customers c ON c.id = m.customer_id WHERE $w", $p);
$rows = q_all("SELECT m.id, m.meter_no, c.id cid, c.full_name, c.account_no, b.city area, t.rate, t.fixed_fee,
    COALESCE((SELECT x.reading FROM bills x WHERE x.meter_id = m.id AND x.live = 1 ORDER BY x.period DESC LIMIT 1), m.start_reading) prev,
    (SELECT AVG(x.units) FROM bills x WHERE x.meter_id = m.id AND x.live = 1) avg_units
    FROM meters m JOIN customers c ON c.id = m.customer_id JOIN tariffs t ON t.type = c.type LEFT JOIN branches b ON b.id = c.area_id WHERE $w ORDER BY b.sort, c.id LIMIT 100", $p);
admin_header('Meter readings', 'readings');
?>
<div class="card no-print"><form class="filters" method="get"><?php if ($cid): ?><input type="hidden" name="customer" value="<?= $cid ?>"><?php endif; ?>
    <label>Month<input type="month" name="period" value="<?= h($period) ?>" max="<?= date('Y-m') ?>" required></label>
    <?php if (!$cid): ?><label>Area<select name="area"><?= options($areas, $area ?: '', 'All') ?></select></label><?php endif; ?>
    <button class="btn light">Show</button><?php if ($cid): ?><a class="btn light" href="readings.php">All customers</a><?php endif; ?></form></div>
<form method="post" class="card" id="rd"><?= csrf_field() ?><?= once_field() ?><input type="hidden" name="period" value="<?= h($period) ?>"><input type="hidden" name="area" value="<?= $area ?>"><input type="hidden" name="customer" value="<?= $cid ?>">
    <h2><?= h(period_name($period)) ?>: <?= $total ?> meter<?= $total === 1 ? '' : 's' ?> to read</h2>
    <p class="muted" style="margin-top:-6px">Type the number shown on each meter now. Leave a line empty to do it later. Each line becomes a bill.<?= $total > 100 ? ' The first 100 are shown. The next ones appear after you save.' : '' ?></p>
    <div class="scroll"><table><thead><tr><th>Meter</th><th>Customer</th><th class="hide-sm">Area</th><th class="num">Last reading</th><th class="num">New reading</th><th class="num">Used</th><th class="num">Bill</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr data-prev="<?= h($r['prev']) ?>" data-rate="<?= h($r['rate']) ?>" data-fee="<?= h($r['fixed_fee']) ?>" data-avg="<?= h($r['avg_units'] ?? 0) ?>">
        <td><strong><?= h($r['meter_no']) ?></strong></td><td><a href="customers.php?view=<?= (int)$r['cid'] ?>"><?= h($r['full_name']) ?></a><div class="muted" style="font-size:12.5px"><?= h($r['account_no']) ?></div></td><td class="hide-sm"><?= h($r['area'] ?: '—') ?></td>
        <td class="num"><?= units($r['prev']) ?></td><td class="num"><input type="number" name="reading[<?= (int)$r['id'] ?>]" min="<?= h($r['prev']) ?>" step="0.01" inputmode="decimal" aria-label="New reading for meter <?= h($r['meter_no']) ?>" style="width:130px;text-align:right"></td><td class="num u">—</td><td class="num a">—</td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="empty">Every meter has a bill for <?= h(period_name($period)) ?>.</td></tr><?php endif; ?></tbody></table></div>
    <?php if ($rows): ?><div class="bar" style="margin:16px 0 0"><button class="btn">Make the bills</button><span class="muted" id="sum"></span></div><?php endif; ?>
</form>
<script>
(() => {
    const f = document.getElementById('rd'), m = n => '$' + n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    f.addEventListener('input', () => {
        let n = 0, t = 0;
        f.querySelectorAll('tbody tr[data-prev]').forEach(r => {
            const i = r.querySelector('input'), u = +i.value - +r.dataset.prev, on = i.value !== '' && u >= 0;
            const a = on ? Math.round((u * +r.dataset.rate + +r.dataset.fee) * 100) / 100 : 0, odd = on && +r.dataset.avg > 0 && u > 3 * +r.dataset.avg;
            r.querySelector('.u').textContent = on ? u.toLocaleString('en-US', {maximumFractionDigits: 2}) + (odd ? ' ⚠ high' : '') : i.value === '' ? '—' : 'Too low';
            r.querySelector('.a').textContent = on ? m(a) : '—'; r.classList.toggle('odd', odd || (i.value !== '' && u < 0));
            if (on) { n++; t += a; }
        });
        document.getElementById('sum').textContent = n ? n + ' bills, ' + m(t) : '';
    });
    f.addEventListener('submit', e => { const k = f.querySelectorAll('tr.odd').length; if (k && !confirm(k + ' reading(s) look unusual. Make the bills anyway?')) e.preventDefault(); });
})();
</script>
<?php admin_footer();
