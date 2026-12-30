<?php
declare(strict_types=1);

/* Electricity prices by customer type. New prices apply to new bills only. */
require __DIR__ . '/_layout.php';
require_admin();
$types = customer_types();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = [];
    foreach ($types as $k => $label) {
        $rate = trim((string)($_POST['rate'][$k] ?? ''));
        $fee = trim((string)($_POST['fee'][$k] ?? ''));
        if (!is_numeric($rate) || !is_numeric($fee) || $rate < 0 || $rate > 100 || $fee < 0 || $fee > 10000) {
            flash("Check the numbers for $label.", 'err');
            redirect('tariffs.php');
        }
        $new[$k] = [round((float)$rate, 4), round((float)$fee, 2)];
    }
    foreach ($new as $k => [$rate, $fee]) {
        q('UPDATE tariffs SET rate = ?, fixed_fee = ? WHERE type = ?', [$rate, $fee, $k]);
    }
    q("INSERT INTO settings (skey, svalue) VALUES ('due_days', ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)", [(string)min(90, max(0, (int)($_POST['due_days'] ?? 15)))]);
    log_action('Prices changed', implode(', ', array_map(fn($k) => $types[$k] . ' $' . $new[$k][0], array_keys($new))));
    flash('Prices saved. They apply to new bills. Old bills keep their price.');
    redirect('tariffs.php');
}
$t = array_column(q_all('SELECT * FROM tariffs'), null, 'type');
admin_header('Electricity prices', 'tariffs');
?>
<form method="post" class="card" style="max-width:720px"><?= csrf_field() ?><p class="muted" style="margin-top:0">These are example prices. Enter the real ones before using the system.</p>
<table class="lines"><thead><tr><th>Customer type</th><th class="num">Price per kWh ($)</th><th class="num">Fixed fee each month ($)</th></tr></thead><tbody>
<?php foreach ($types as $k => $l): ?><tr><td><strong><?= h($l) ?></strong></td><td class="num"><input type="number" name="rate[<?= $k ?>]" min="0" max="100" step="0.0001" required aria-label="Price for <?= h($l) ?>" value="<?= h((float)$t[$k]['rate']) ?>"></td><td class="num"><input type="number" name="fee[<?= $k ?>]" min="0" step="0.01" required aria-label="Fixed fee for <?= h($l) ?>" value="<?= h((float)$t[$k]['fixed_fee']) ?>"></td></tr><?php endforeach; ?></tbody></table>
<label class="field" style="max-width:240px;margin:16px 0">Days to pay a bill<input type="number" name="due_days" min="0" max="90" value="<?= h(setting('due_days', '15')) ?>"></label><button class="btn">💾 Save prices</button></form>
<?php admin_footer();
