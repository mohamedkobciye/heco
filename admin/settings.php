<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
require_admin();

// key => [label, type, group]
$FIELDS = [
    'site_name' => ['Website name', 'text', 'General'],
    'hero_eyebrow' => ['Small text at the top', 'text', 'Home page'],
    'hero_title' => ['Main heading', 'text', 'Home page'],
    'hero_title_accent' => ['Heading — coloured part', 'text', 'Home page'],
    'hero_text' => ['Text below the heading', 'textarea', 'Home page'],
    'stat_capacity' => ['Capacity (MW)', 'text', 'Numbers'],
    'stat_customers' => ['Customers', 'number', 'Numbers'],
    'stat_employees' => ['Employees', 'number', 'Numbers'],
    'stat_solar' => ['Solar power (MW)', 'text', 'Numbers'],
    'stat_note' => ['Where the numbers come from', 'textarea', 'Numbers'],
    'network_text' => ['How the network works', 'textarea', 'Network'],
    'peak_text' => ['The busiest hours', 'textarea', 'Network'],
    'challenge_intro' => ['Challenges introduction', 'textarea', 'Challenges'],
    'address' => ['Address', 'text', 'Contact'],
    'hours' => ['Opening hours', 'text', 'Contact'],
    'hq' => ['City', 'text', 'Contact'],
    'phone' => ['Phone', 'text', 'Contact'],
    'whatsapp' => ['WhatsApp (number)', 'text', 'Contact'],
    'facebook' => ['Facebook (link)', 'text', 'Contact'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['op'] ?? '') === 'demo_delete') {
    csrf_check();
    tx(function () {
        // Everything that belongs to an example customer goes with it
        $demo = 'customer_id IN (SELECT id FROM customers WHERE is_demo = 1)';
        q("DELETE FROM payments WHERE $demo");
        q("DELETE FROM bills WHERE $demo");
        q("DELETE FROM meters WHERE $demo");
        foreach (['tickets', 'customers', 'sales', 'staff', 'expenses', 'power_log'] as $t) {
            q("DELETE FROM $t WHERE is_demo = 1");
        }
    });
    log_action('Example data deleted');
    flash('The example data has been deleted. The system is empty and ready for real data.');
    redirect('settings.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = db()->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)');
    foreach ($FIELDS as $k => [$label, $type]) {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($type === 'number') {
            $v = (string)max(0, (int)$v);
        }
        if ($k === 'facebook' && $v !== '' && !preg_match('~^https?://~i', $v)) {
            $v = 'https://' . $v;
        }
        $st->execute([$k, mb_substr($v, 0, 2000)]);
    }
    flash('The site content has been saved.');
    redirect('settings.php');
}
$s = settings();

admin_header('Site content', 'settings');
?>
<form method="post">
    <?= csrf_field() ?>
    <?php $group = null; foreach ($FIELDS as $k => [$label, $type, $g]): ?>
        <?php if ($g !== $group): ?>
            <?php if ($group !== null): ?></div></div><?php endif; $group = $g; ?>
            <div class="card"><h2><?= h($g) ?></h2><div class="form">
        <?php endif; ?>
        <label class="field<?= $type === 'textarea' ? ' full' : '' ?>"><?= h($label) ?>
            <?php if ($type === 'textarea'): ?>
                <textarea name="<?= h($k) ?>" rows="3"><?= h($s[$k] ?? '') ?></textarea>
            <?php else: ?>
                <input type="<?= $type === 'number' ? 'number' : 'text' ?>" name="<?= h($k) ?>" value="<?= h($s[$k] ?? '') ?>">
            <?php endif; ?>
        </label>
    <?php endforeach; ?>
    </div></div>
    <button class="btn">💾 Save content</button>
</form>
<?php $n = fn(string $t) => (int)q_val("SELECT COUNT(*) FROM $t WHERE is_demo = 1"); if ($n('customers') || $n('staff') || $n('sales')): ?>
<div class="card" style="margin-top:18px;border-color:#f6c9c4">
    <h2>🧪 Example data</h2>
    <p class="muted"><?= $n('customers') ?> customers with their bills and payments, <?= $n('sales') ?> sales, <?= $n('tickets') ?> requests and <?= $n('staff') ?> staff are invented, so the reports have something to show. Delete them before you enter real data.</p>
    <form method="post" data-confirm="Delete all example data? Bills and payments you added to example customers are deleted too. Your own customers are not touched."><?= csrf_field() ?><input type="hidden" name="op" value="demo_delete"><button class="btn danger">🗑 Delete example data</button></form>
</div>
<?php endif; ?>
<?php admin_footer();
