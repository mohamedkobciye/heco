<?php
declare(strict_types=1);

/* Requests: power faults, new connections, complaints and questions, from the website or the office. */
require __DIR__ . '/_layout.php';
$me = require_can('requests');
$kinds = ticket_kinds();
$states = ticket_statuses();
$areas = area_list();
$staff = array_column(q_all("SELECT id, full_name FROM staff WHERE status <> 'left' ORDER BY full_name"), 'full_name', 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['op'] ?? '') === 'add') {
        once_check('tickets.php');
        $c = q_row('SELECT * FROM customers WHERE id = ?', [(int)($_POST['customer_id'] ?? 0)]);
        $name = $c['full_name'] ?? post('name', 120);
        $msg = post('message', 3000);
        if ($name === '' || $msg === '') {
            flash('A name and a description are needed.', 'err');
            redirect('tickets.php?add=1');
        }
        $no = make_ticket(['kind' => isset($kinds[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'fault', 'customer_id' => $c['id'] ?? null, 'name' => $name, 'phone' => post('phone', 40) ?: ($c['phone'] ?? null),
            'area_id' => isset($areas[(int)($_POST['area_id'] ?? 0)]) ? (int)$_POST['area_id'] : ($c['area_id'] ?? null), 'address' => post('address', 200) ?: null, 'message' => $msg, 'priority' => ($_POST['priority'] ?? '') === 'urgent' ? 'urgent' : 'normal']);
        log_action('Request added', $no);
        flash("Request $no saved.");
        redirect('tickets.php');
    }
    $id = (int)($_POST['id'] ?? 0);
    $t = q_row('SELECT * FROM tickets WHERE id = ?', [$id]);
    if ($t) {
        $st = isset($states[$_POST['status'] ?? '']) ? $_POST['status'] : $t['status'];
        $who = isset($staff[(int)($_POST['staff_id'] ?? 0)]) ? (int)$_POST['staff_id'] : null;
        $closed = in_array($st, ['done', 'rejected'], true) ? ($t['closed_at'] ?: date('Y-m-d H:i:s')) : null;
        q('UPDATE tickets SET status = ?, staff_id = ?, priority = ?, closed_at = ? WHERE id = ?', [$st, $who, ($_POST['priority'] ?? '') === 'urgent' ? 'urgent' : 'normal', $closed, $id]);
        $note = post('note', 1000);
        if ($st !== $t['status']) {
            $note = trim($states[$st][0] . '. ' . $note);
        }
        if ($note !== '') {
            q('INSERT INTO ticket_notes (ticket_id, user_name, body) VALUES (?, ?, ?)', [$id, $me['name'], $note]);
        }
        log_action('Request changed', $t['ticket_no'] . ': ' . $states[$st][0]);
        flash('Request saved.');
    }
    redirect('tickets.php?view=' . $id);
}

if ($view = (int)($_GET['view'] ?? 0)) {
    $t = q_row('SELECT t.*, b.city area, c.account_no FROM tickets t LEFT JOIN branches b ON b.id = t.area_id LEFT JOIN customers c ON c.id = t.customer_id WHERE t.id = ?', [$view]);
    if (!$t) {
        redirect('tickets.php');
    }
    $notes = q_all('SELECT * FROM ticket_notes WHERE ticket_id = ? ORDER BY id', [$view]);
    admin_header($t['ticket_no'] . ' · ' . $kinds[$t['kind']], 'tickets');
    ?>
    <div class="bar no-print"><a class="btn light sm" href="tickets.php">← Requests</a><?= badge($states[$t['status']]) ?><?= $t['priority'] === 'urgent' ? '<span class="badge red">Urgent</span>' : '' ?><span class="sp"></span>
        <?php if ($t['customer_id']): ?><a class="btn light sm" href="customers.php?view=<?= (int)$t['customer_id'] ?>">Customer <?= h($t['account_no']) ?></a><?php elseif ($t['kind'] === 'connection'): ?><a class="btn sm" href="customers.php?add=1&ticket=<?= $view ?>">＋ Register as customer</a><?php endif; ?></div>
    <div class="grid2"><div class="card"><h2>Request</h2><p style="white-space:pre-wrap;font-size:16px"><?= h($t['message']) ?></p>
        <dl class="dl"><dt>Name</dt><dd><?= h($t['name']) ?></dd><dt>Phone</dt><dd><?= h($t['phone'] ?: '—') ?></dd><dt>Area</dt><dd><?= h(trim(($t['area'] ?? '') . ', ' . ($t['address'] ?? ''), ', ') ?: '—') ?></dd><dt>Received</dt><dd><?= h(date('d M Y, H:i', strtotime($t['created_at']))) ?> (<?= $t['source'] === 'web' ? 'website' : 'office' ?>)</dd><?php if ($t['closed_at']): ?><dt>Closed</dt><dd><?= h(date('d M Y, H:i', strtotime($t['closed_at']))) ?></dd><?php endif; ?></dl>
        <?php if ($notes): ?><h2 style="margin-top:20px">What was done</h2><?php foreach ($notes as $n): ?><div class="msg" style="padding:6px 12px;margin-bottom:10px"><?= nl2br(h($n['body'])) ?><div class="muted" style="font-size:12.5px"><?= h($n['user_name']) ?> · <?= h(date('d M Y, H:i', strtotime($n['created_at']))) ?></div></div><?php endforeach; endif; ?></div>
    <form method="post" class="card" style="display:grid;gap:14px;align-content:start"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $view ?>"><h2 style="margin:0">Work on it</h2>
        <label class="field">Status<select name="status"><?= options(array_map(fn($s) => $s[0], $states), $t['status']) ?></select></label><label class="field">Given to<select name="staff_id"><?= options($staff, $t['staff_id'], '— Nobody yet —') ?></select></label><label class="field">Priority<select name="priority"><?= options(['normal' => 'Normal', 'urgent' => 'Urgent'], $t['priority']) ?></select></label>
        <label class="field">Note<textarea name="note" rows="4" maxlength="1000" placeholder="What was found or done"></textarea></label><button class="btn" style="justify-self:start">💾 Save</button></form></div>
    <?php
    admin_footer();
    exit;
}

if (isset($_GET['add'])) {
    $c = q_row('SELECT * FROM customers WHERE id = ?', [(int)($_GET['customer'] ?? 0)]);
    admin_header('New request', 'tickets');
    ?>
    <form method="post" action="tickets.php" class="card form"><?= csrf_field() ?><?= once_field() ?><input type="hidden" name="op" value="add"><input type="hidden" name="customer_id" value="<?= (int)($c['id'] ?? 0) ?>">
        <label class="field">Kind<select name="kind"><?= options($kinds) ?></select></label><label class="field">Priority<select name="priority"><?= options(['normal' => 'Normal', 'urgent' => 'Urgent']) ?></select></label>
        <label class="field">Name *<input name="name" maxlength="120" required <?= $c ? 'readonly' : '' ?> value="<?= h($c['full_name'] ?? '') ?>"></label><label class="field">Phone<input name="phone" maxlength="40" value="<?= h($c['phone'] ?? '') ?>"></label>
        <label class="field">Area<select name="area_id"><?= options($areas, $c['area_id'] ?? '', '— Choose —') ?></select></label><label class="field">Address<input name="address" maxlength="200" value="<?= h($c['address'] ?? '') ?>"></label>
        <label class="field full">Description *<textarea name="message" rows="4" required maxlength="3000"></textarea></label><div class="full" style="display:flex;gap:10px"><button class="btn">💾 Save</button><a class="btn light" href="tickets.php">Cancel</a></div></form>
    <?php
    admin_footer();
    exit;
}

$w = ['1 = 1'];
$p = [];
$st = (string)($_GET['status'] ?? 'open');
if ($st === 'open') { $w[] = "t.status IN ('new', 'working')"; } elseif (isset($states[$st])) { $w[] = 't.status = ?'; $p[] = $st; }
if (isset($kinds[$_GET['kind'] ?? ''])) { $w[] = 't.kind = ?'; $p[] = $_GET['kind']; }
if ($fa = (int)($_GET['area'] ?? 0)) { $w[] = 't.area_id = ?'; $p[] = $fa; }
$term = trim((string)($_GET['q'] ?? ''));
if ($term !== '') { $w[] = '(t.ticket_no LIKE ? OR t.name LIKE ? OR t.phone LIKE ?)'; array_push($p, "%$term%", "%$term%", "%$term%"); }
$w = implode(' AND ', $w);
[$limit, $pages] = pager((int)q_val("SELECT COUNT(*) FROM tickets t WHERE $w", $p));
$rows = q_all("SELECT t.*, b.city area, s.full_name staff FROM tickets t LEFT JOIN branches b ON b.id = t.area_id LEFT JOIN staff s ON s.id = t.staff_id WHERE $w ORDER BY FIELD(t.status, 'new', 'working', 'done', 'rejected'), t.priority = 'urgent' DESC, t.id DESC$limit", $p);
admin_header('Requests', 'tickets');
?>
<div class="card"><form class="filters no-print" method="get" style="margin-bottom:14px"><label>Search<input type="search" name="q" value="<?= h($term) ?>" placeholder="Number, name, phone"></label><label>Status<select name="status"><?= options(['open' => 'Open', 'all' => 'All'] + array_map(fn($s) => $s[0], $states), $st) ?></select></label><label>Kind<select name="kind"><?= options($kinds, $_GET['kind'] ?? '', 'All') ?></select></label><label>Area<select name="area"><?= options($areas, $fa ?: '', 'All') ?></select></label><button class="btn light">Filter</button><span style="flex:1"></span><a class="btn" href="tickets.php?add=1">＋ New request</a></form>
<div class="scroll"><table><thead><tr><th>Request</th><th>From</th><th>Description</th><th class="hide-sm">Area</th><th class="hide-sm">Given to</th><th>Status</th></tr></thead><tbody><?php foreach ($rows as $t): ?><tr><td><a href="tickets.php?view=<?= (int)$t['id'] ?>"><strong><?= h($t['ticket_no']) ?></strong></a><div class="muted" style="font-size:12.5px"><?= h(date('d M, H:i', strtotime($t['created_at']))) ?></div></td><td><?= h($t['name']) ?></td><td><strong><?= h($kinds[$t['kind']]) ?></strong> <?= $t['priority'] === 'urgent' ? '<span class="badge red">Urgent</span>' : '' ?><div class="muted"><?= h(mb_strimwidth($t['message'], 0, 90, '…')) ?></div></td><td class="hide-sm"><?= h($t['area'] ?: '—') ?></td><td class="hide-sm"><?= h($t['staff'] ?: '—') ?></td><td><?= badge($states[$t['status']]) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="empty">No requests here.</td></tr><?php endif; ?></tbody></table></div><?= $pages ?></div>
<?php admin_footer();
