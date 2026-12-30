<?php
declare(strict_types=1);

/* Activity: who changed what. Rows cannot be edited or deleted here. */
require __DIR__ . '/_layout.php';
require_admin();
$term = trim((string)($_GET['q'] ?? ''));
$w = $term === '' ? '' : ' WHERE user_name LIKE ? OR action LIKE ? OR detail LIKE ?';
$p = $term === '' ? [] : ["%$term%", "%$term%", "%$term%"];
[$limit, $pages] = pager((int)q_val("SELECT COUNT(*) FROM activity$w", $p));
$rows = q_all("SELECT * FROM activity$w ORDER BY id DESC$limit", $p);
admin_header('Activity', 'activity');
?>
<div class="card"><form class="filters" method="get" style="margin-bottom:14px"><label>Search<input type="search" name="q" value="<?= h($term) ?>" placeholder="Person, action, number"></label><button class="btn light">Search</button></form>
<div class="scroll"><table><thead><tr><th>Time</th><th>Who</th><th>Action</th><th>Details</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><?= h(date('d M Y, H:i', strtotime($r['created_at']))) ?></td><td><?= h($r['user_name']) ?></td><td><strong><?= h($r['action']) ?></strong></td><td><?= h($r['detail']) ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="4" class="empty">Nothing recorded yet.</td></tr><?php endif; ?></tbody></table></div><?= $pages ?></div>
<?php admin_footer();
