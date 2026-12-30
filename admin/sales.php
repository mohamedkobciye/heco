<?php
declare(strict_types=1);

/* Sales — record sales (invoice with product lines), list them and print an invoice. */
require __DIR__ . '/_layout.php';
$me = require_can('billing');
$paidBy = paid_methods();

$branchRows = q_all('SELECT b.id, b.city, b.division_id, d.name AS division FROM branches b JOIN divisions d ON d.id = b.division_id ORDER BY d.id, b.sort, b.city');
$branches = [];
foreach ($branchRows as $b) {
    $branches[$b['id']] = $b['city'] . ' — ' . $b['division'];
}
$staffList = array_column(q_all("SELECT id, full_name FROM staff WHERE status <> 'left' ORDER BY full_name"), 'full_name', 'id');
$pays = payment_methods();
$ctypes = customer_types();

// ---------- save / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['op'] ?? '') === 'delete') {
        if (!is_admin()) {
            redirect('sales.php');
        }
        $inv = q_val('SELECT invoice_no FROM sales WHERE id = ?', [(int)$_POST['id']]);
        q('DELETE FROM sales WHERE id = ?', [(int)$_POST['id']]);
        if ($inv) {
            log_action('Sale deleted', (string)$inv);
        }
        flash($inv ? 'Invoice ' . $inv . ' deleted.' : 'Not found.');
        redirect('sales.php');
    }

    if (($_POST['op'] ?? '') === 'settle') {
        $sid = (int)($_POST['id'] ?? 0);
        $how = isset($paidBy[$_POST['method'] ?? '']) ? $_POST['method'] : 'cash';
        if (q("UPDATE sales SET settled_on = ?, settled_method = ? WHERE id = ? AND payment_method = 'credit' AND settled_on IS NULL", [date('Y-m-d'), $how, $sid])->rowCount()) {
            log_action('Sale paid', (string)q_val('SELECT invoice_no FROM sales WHERE id = ?', [$sid]));
            flash('The sale is marked as paid.');
        }
        redirect('sales.php?view=' . $sid);
    }

    once_check('sales.php');
    $account = post('account_no', 20);
    $cust = $account === '' ? null : q_row('SELECT * FROM customers WHERE account_no = ?', [$account]);
    if ($account !== '' && !$cust) {
        flash('No customer has the account number ' . $account . '.', 'err');
        redirect('sales.php?new=1');
    }
    $date = valid_date(post('sale_date', 10)) ?: date('Y-m-d');
    $branchId = isset($branches[(int)($_POST['branch_id'] ?? 0)]) ? (int)$_POST['branch_id'] : null;
    $staffId = isset($staffList[(int)($_POST['staff_id'] ?? 0)]) ? (int)$_POST['staff_id'] : null;
    $pay = isset($pays[$_POST['payment_method'] ?? '']) ? $_POST['payment_method'] : 'cash';
    $ctype = isset($ctypes[$_POST['customer_type'] ?? '']) ? $_POST['customer_type'] : 'home';
    $products = [];
    foreach (q_all('SELECT id, name, division_id, price FROM products') as $p) {
        $products[(int)$p['id']] = $p;
    }
    $lines = [];
    foreach ((array)($_POST['product_id'] ?? []) as $i => $pid) {
        $pid = (int)$pid;
        $qty = round((float)($_POST['qty'][$i] ?? 0), 2);
        $price = round((float)($_POST['price'][$i] ?? 0), 2);
        if (!$pid || !isset($products[$pid]) || $qty <= 0) {
            continue;
        }
        $lines[] = [$pid, $products[$pid]['name'], $products[$pid]['division_id'], $qty, max(0, $price), round($qty * max(0, $price), 2)];
    }
    if (!$lines) {
        flash('Add at least one service (quantity > 0).', 'err');
        redirect('sales.php?new=1');
    }
    if ($date > date('Y-m-d')) {
        flash('The sale date cannot be in the future.', 'err');
        redirect('sales.php?new=1');
    }
    $sub = round(array_sum(array_column($lines, 5)), 2);
    $disc = min($sub, round(max(0, (float)($_POST['discount'] ?? 0)), 2));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $last = (string)q_val("SELECT invoice_no FROM sales WHERE invoice_no LIKE 'INV-%' ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $invoice = sprintf('INV-%06d', (int)substr($last, 4) + 1);
        q('INSERT INTO sales (invoice_no, sale_date, branch_id, staff_id, customer_id, customer_name, customer_phone, customer_type, payment_method, subtotal, discount, total, notes, user_id)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$invoice, $date, $branchId, $staffId, $cust['id'] ?? null, post('customer_name', 120) ?: ($cust['full_name'] ?? null), post('customer_phone', 40) ?: ($cust['phone'] ?? null), $cust['type'] ?? $ctype, $pay, $sub, $disc, $sub - $disc, post('notes', 500) ?: null, $me['id']]);
        $sid = (int)$pdo->lastInsertId();
        foreach ($lines as [$pid, $name, $div, $qty, $price, $tot]) {
            q('INSERT INTO sale_items (sale_id, product_id, product_name, division_id, qty, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?)', [$sid, $pid, $name, $div, $qty, $price, $tot]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('Could not save the sale: ' . $e->getMessage(), 'err');
        redirect('sales.php?new=1');
    }
    log_action('Sale saved', $invoice . ' ' . money($sub - $disc));
    flash('Sale ' . $invoice . ' saved: ' . money($sub - $disc) . '.');
    redirect('sales.php?view=' . $sid);
}

// ---------- invoice ----------
if ($viewId = (int)($_GET['view'] ?? 0)) {
    $s = q_row("SELECT s.*, CONCAT(b.city, ' — ', d.name) AS branch, st.full_name AS staff, u.name AS user
                FROM sales s LEFT JOIN branches b ON b.id = s.branch_id LEFT JOIN divisions d ON d.id = b.division_id
                LEFT JOIN staff st ON st.id = s.staff_id LEFT JOIN users u ON u.id = s.user_id WHERE s.id = ?", [$viewId]);
    if (!$s) {
        redirect('sales.php');
    }
    $items = q_all('SELECT * FROM sale_items WHERE sale_id = ? ORDER BY id', [$viewId]);
    admin_header('Invoice ' . $s['invoice_no'], 'sales');
    ?>
    <div class="bar no-print"><a class="btn light sm" href="sales.php">← Sales</a><span class="sp"></span>
        <a class="btn light sm" href="sales.php?new=1">＋ New sale</a>
        <button class="btn sm" onclick="print()">🖨 Print invoice</button>
        <?php if ($s['payment_method'] === 'credit' && !$s['settled_on']): ?><form method="post" style="display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="op" value="settle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><select name="method" aria-label="Paid with"><?= options($paidBy, 'zaad') ?></select><button class="btn sm">Mark as paid</button></form><?php endif; ?>
        <?php if (is_admin()): ?><form method="post" data-confirm="Delete this invoice?"><?= csrf_field() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn danger sm">🗑 Delete</button></form><?php endif; ?>
    </div>
    <div class="card invoice">
        <div class="inv-head">
            <div><img class="inv-logo" src="../img/heco-logo.png" alt="HECO"><div class="muted">Sales invoice · Student project</div><div class="muted"><?= h(setting('hq', 'Burco')) ?></div></div>
            <dl class="dl"><dt>Invoice</dt><dd><?= h($s['invoice_no']) ?></dd><dt>Date</dt><dd><?= h(date('d M Y', strtotime($s['sale_date']))) ?></dd>
                <dt>Area</dt><dd><?= h($s['branch'] ?: '—') ?></dd><dt>Seller</dt><dd><?= h($s['staff'] ?: '—') ?></dd></dl>
        </div>
        <dl class="dl" style="margin-bottom:16px"><dt>Customer</dt><dd><?= h($s['customer_name'] ?: '—') ?> <span class="muted">(<?= h($ctypes[$s['customer_type']] ?? '') ?>)</span></dd>
            <dt>Phone</dt><dd><?= h($s['customer_phone'] ?: '—') ?></dd><dt>Payment</dt><dd><?= h($s['settled_on'] ? $paidBy[$s['settled_method']] . ', ' . d($s['settled_on']) : ($pays[$s['payment_method']] ?? '')) ?></dd></dl>
        <table>
            <thead><tr><th>#</th><th>Service</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Total</th></tr></thead>
            <tbody><?php foreach ($items as $i => $it): ?>
                <tr><td><?= $i + 1 ?></td><td><?= h($it['product_name']) ?></td><td class="num"><?= h(rtrim(rtrim(number_format((float)$it['qty'], 2), '0'), '.')) ?></td><td class="num"><?= money($it['unit_price']) ?></td><td class="num"><?= money($it['line_total']) ?></td></tr>
            <?php endforeach; ?></tbody>
            <tfoot>
                <tr><td colspan="4" class="num">Subtotal</td><td class="num"><?= money($s['subtotal']) ?></td></tr>
                <?php if ((float)$s['discount'] > 0): ?><tr><td colspan="4" class="num">Discount</td><td class="num">−<?= money($s['discount']) ?></td></tr><?php endif; ?>
                <tr><td colspan="4" class="num">TOTAL</td><td class="num" style="font-size:18px"><?= money($s['total']) ?></td></tr>
            </tfoot>
        </table>
        <?php if ($s['notes']): ?><p class="muted"><?= h($s['notes']) ?></p><?php endif; ?>
        <p class="muted" style="font-size:12px;margin-top:20px">Recorded by: <?= h($s['user'] ?: '—') ?> · <?= h(date('d M Y H:i', strtotime($s['created_at']))) ?><?= $s['is_demo'] ? ' · demo data' : '' ?></p>
    </div>
    <?php
    admin_footer();
    exit;
}

// ---------- new sale form ----------
if (isset($_GET['new'])) {
    $prodRows = q_all('SELECT p.id, p.name, p.price, p.unit, d.name AS division FROM products p JOIN divisions d ON d.id = p.division_id WHERE p.active = 1 AND (p.unit IS NULL OR p.unit <> \'kWh\') ORDER BY d.id, p.sort, p.name');
    admin_header('New sale', 'sales');
    ?>
    <form method="post" action="sales.php" class="card" id="saleForm">
        <?= csrf_field() ?><?= once_field() ?>
        <div class="form">
            <label class="field">Date<input type="date" name="sale_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label>
            <label class="field">Area<select name="branch_id" required><option value="">— Choose —</option><?php foreach ($branches as $k => $n): ?><option value="<?= $k ?>"><?= h($n) ?></option><?php endforeach; ?></select></label>
            <label class="field">Seller (staff)<select name="staff_id"><option value="">—</option><?php foreach ($staffList as $k => $n): ?><option value="<?= $k ?>"><?= h($n) ?></option><?php endforeach; ?></select></label>
            <label class="field">Payment method<select name="payment_method"><?php foreach ($pays as $k => $n): ?><option value="<?= $k ?>"><?= h($n) ?></option><?php endforeach; ?></select></label>
            <label class="field">Customer account<input name="account_no" maxlength="20" placeholder="HC-00001 (if they have one)"></label>
            <label class="field">Customer name<input name="customer_name" maxlength="120" placeholder="Name"></label>
            <label class="field">Customer phone<input name="customer_phone" maxlength="40"></label>
            <label class="field">Customer type<select name="customer_type"><?php foreach ($ctypes as $k => $n): ?><option value="<?= $k ?>"><?= h($n) ?></option><?php endforeach; ?></select></label>
        </div>
        <h2 style="margin-top:22px">Services</h2>
        <div style="overflow-x:auto">
        <table class="lines">
            <thead><tr><th style="min-width:240px">Service</th><th class="num" style="width:110px">Qty</th><th class="num" style="width:130px">Price ($)</th><th class="num" style="width:120px">Total</th><th style="width:40px"></th></tr></thead>
            <tbody id="lines"></tbody>
        </table>
        </div>
        <button type="button" class="btn light sm" id="addLine" style="margin-top:8px">＋ Add service</button>
        <div class="totals">
            <div>Subtotal: <strong id="sub">$0.00</strong></div>
            <label class="field" style="justify-items:end">Discount ($)<input type="number" min="0" step="0.01" name="discount" value="0" id="disc" style="width:140px;text-align:right"></label>
            <div>TOTAL: <b id="total">$0.00</b></div>
        </div>
        <label class="field" style="margin-top:12px">Notes<input name="notes" maxlength="500"></label>
        <div style="display:flex;gap:10px;margin-top:16px"><button class="btn">💾 Save sale</button><a class="btn light" href="sales.php">Cancel</a></div>
    </form>
    <template id="lineTpl"><tr>
        <td><select name="product_id[]" required><option value="">— Choose a product —</option>
            <?php $grp = null; foreach ($prodRows as $p): if ($p['division'] !== $grp): if ($grp !== null) echo '</optgroup>'; $grp = $p['division']; echo '<optgroup label="' . h($grp) . '">'; endif; ?>
                <option value="<?= (int)$p['id'] ?>" data-price="<?= h($p['price'] ?? '') ?>"><?= h($p['name'] . ($p['unit'] ? ' (' . $p['unit'] . ')' : '')) ?></option>
            <?php endforeach; if ($grp !== null) echo '</optgroup>'; ?></select></td>
        <td class="num"><input type="number" name="qty[]" min="0.01" step="0.01" value="1" required></td>
        <td class="num"><input type="number" name="price[]" min="0" step="0.01" value="0" required></td>
        <td class="num line-total">$0.00</td>
        <td><button type="button" class="btn danger sm del">✕</button></td>
    </tr></template>
    <script>
    (function () {
        const body = document.getElementById('lines'), tpl = document.getElementById('lineTpl');
        const fmt = n => '$' + n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        function recalc() {
            let sub = 0;
            body.querySelectorAll('tr').forEach(tr => {
                const t = (+tr.querySelector('[name="qty[]"]').value || 0) * (+tr.querySelector('[name="price[]"]').value || 0);
                tr.querySelector('.line-total').textContent = fmt(t); sub += t;
            });
            const disc = Math.min(+document.getElementById('disc').value || 0, sub);
            document.getElementById('sub').textContent = fmt(sub);
            document.getElementById('total').textContent = fmt(sub - disc);
        }
        function addLine() {
            const tr = tpl.content.firstElementChild.cloneNode(true);
            tr.querySelector('select').addEventListener('change', e => { const p = e.target.selectedOptions[0].dataset.price; if (p) tr.querySelector('[name="price[]"]').value = p; recalc(); });
            tr.querySelector('.del').addEventListener('click', () => { if (body.children.length > 1) { tr.remove(); recalc(); } });
            body.appendChild(tr);
        }
        document.getElementById('addLine').addEventListener('click', addLine);
        document.getElementById('saleForm').addEventListener('input', recalc);
        addLine();
    })();
    </script>
    <?php
    admin_footer();
    exit;
}

// ---------- list ----------
$from = valid_date((string)($_GET['from'] ?? '')) ?: date('Y-m-01');
$to = valid_date((string)($_GET['to'] ?? '')) ?: date('Y-m-d');
$fBranch = (int)($_GET['branch'] ?? 0);
$fStaff = (int)($_GET['staff'] ?? 0);
$fPay = (string)($_GET['pay'] ?? '');
$term = trim((string)($_GET['q'] ?? ''));
$where = ['s.sale_date BETWEEN ? AND ?'];
$p = [$from, $to];
if ($fBranch) { $where[] = 's.branch_id = ?'; $p[] = $fBranch; }
if ($fStaff) { $where[] = 's.staff_id = ?'; $p[] = $fStaff; }
if (isset($pays[$fPay])) { $where[] = 's.payment_method = ?'; $p[] = $fPay; }
if ($term !== '') { $where[] = '(s.invoice_no LIKE ? OR s.customer_name LIKE ? OR s.customer_phone LIKE ?)'; array_push($p, "%$term%", "%$term%", "%$term%"); }
$w = implode(' AND ', $where);
$sum = q_row("SELECT COUNT(*) n, COALESCE(SUM(total), 0) total, COALESCE(SUM(discount), 0) disc, COALESCE(SUM(CASE WHEN payment_method = 'credit' AND settled_on IS NULL THEN total END), 0) credit FROM sales s WHERE $w", $p);
$rows = q_all("SELECT s.*, b.city, st.full_name AS staff, (SELECT COUNT(*) FROM sale_items i WHERE i.sale_id = s.id) AS lines_n
               FROM sales s LEFT JOIN branches b ON b.id = s.branch_id LEFT JOIN staff st ON st.id = s.staff_id
               WHERE $w ORDER BY s.sale_date DESC, s.id DESC LIMIT 300", $p);

admin_header('Service sales', 'sales');
?>
<div class="grid4">
    <div class="kpi aqua"><span>Total sales</span><b><?= money($sum['total']) ?></b><small><?= h(date('d M', strtotime($from))) ?> – <?= h(date('d M Y', strtotime($to))) ?></small></div>
    <div class="kpi navy"><span>Invoices</span><b><?= (int)$sum['n'] ?></b><small>Average: <?= money($sum['n'] ? $sum['total'] / $sum['n'] : 0) ?></small></div>
    <div class="kpi amber"><span>Not paid yet</span><b><?= money($sum['credit']) ?></b><small>&nbsp;</small></div>
    <div class="kpi violet"><span>Discounts</span><b><?= money($sum['disc']) ?></b><small>Discounts given</small></div>
</div>
<div class="card">
    <form class="filters" method="get" style="margin-bottom:14px">
        <label>From<input type="date" name="from" value="<?= h($from) ?>"></label>
        <label>To<input type="date" name="to" value="<?= h($to) ?>"></label>
        <label>Area<select name="branch"><option value="">All</option><?php foreach ($branches as $k => $n): ?><option value="<?= $k ?>" <?= $fBranch === (int)$k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
        <label>Seller<select name="staff"><option value="">All</option><?php foreach ($staffList as $k => $n): ?><option value="<?= $k ?>" <?= $fStaff === (int)$k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
        <label>Payment<select name="pay"><option value="">All</option><?php foreach ($pays as $k => $n): ?><option value="<?= $k ?>" <?= $fPay === $k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
        <label>Search<input type="search" name="q" value="<?= h($term) ?>" placeholder="INV-, customer…"></label>
        <button class="btn light">Filter</button>
        <span style="flex:1"></span>
        <a class="btn" href="sales.php?new=1">＋ New sale</a>
    </form>
    <div style="overflow-x:auto">
    <table>
        <thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="hide-sm">Area</th><th class="hide-sm">Seller</th><th>Payment</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><a href="sales.php?view=<?= (int)$r['id'] ?>"><strong><?= h($r['invoice_no']) ?></strong></a><div class="muted" style="font-size:12px"><?= (int)$r['lines_n'] ?> <?= (int)$r['lines_n'] === 1 ? 'service' : 'services' ?></div></td>
                <td><?= h(date('d M Y', strtotime($r['sale_date']))) ?></td>
                <td><?= h($r['customer_name'] ?: '—') ?></td>
                <td class="hide-sm"><?= h($r['city'] ?: '—') ?></td>
                <td class="hide-sm"><?= h($r['staff'] ?: '—') ?></td>
                <td><span class="badge <?= $r['payment_method'] === 'credit' && !$r['settled_on'] ? 'amber' : 'green' ?>"><?= h($r['settled_on'] ? $paidBy[$r['settled_method']] : ($pays[$r['payment_method']] ?? '')) ?></span></td>
                <td class="num"><strong><?= money($r['total']) ?></strong></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:30px">No sales found in this period.</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><tr><td colspan="6">Total (<?= (int)$sum['n'] ?> invoices<?= $sum['n'] > 300 ? ', showing the latest 300' : '' ?>)</td><td class="num"><?= money($sum['total']) ?></td></tr></tfoot><?php endif; ?>
    </table>
    </div>
</div>
<?php admin_footer();
