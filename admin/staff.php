<?php
declare(strict_types=1);

/* Staff — register, edit, view and list staff. */
require __DIR__ . '/_layout.php';
require_admin();

$departments = array_column(q_all('SELECT id, name FROM departments ORDER BY sort, name'), 'name', 'id');
$branchRows = q_all('SELECT b.id, b.city, d.name AS division FROM branches b JOIN divisions d ON d.id = b.division_id ORDER BY d.id, b.sort, b.city');
$branches = [];
foreach ($branchRows as $b) {
    $branches[$b['id']] = $b['city'] . ' — ' . $b['division'];
}
$statuses = staff_statuses();

// ---------- save / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['op'] ?? '') === 'delete') {
        $row = q_row('SELECT * FROM staff WHERE id = ?', [$id]);
        if ($row) {
            q('DELETE FROM staff WHERE id = ?', [$id]);
            delete_upload($row['photo']);
            flash($row['full_name'] . ' deleted. (Their past sales are kept.)');
        }
        redirect('staff.php');
    }
    $old = $id ? q_row('SELECT * FROM staff WHERE id = ?', [$id]) : null;
    $v = [
        'full_name' => post('full_name', 120),
        'gender' => ($_POST['gender'] ?? 'M') === 'F' ? 'F' : 'M',
        'phone' => post('phone', 40) ?: null,
        'email' => post('email', 150) ?: null,
        'department_id' => isset($departments[(int)($_POST['department_id'] ?? 0)]) ? (int)$_POST['department_id'] : null,
        'branch_id' => isset($branches[(int)($_POST['branch_id'] ?? 0)]) ? (int)$_POST['branch_id'] : null,
        'position' => post('position', 100) ?: null,
        'hire_date' => valid_date(post('hire_date', 10)) ?: null,
        'salary' => ($_POST['salary'] ?? '') === '' ? null : round(max(0, (float)$_POST['salary']), 2),
        'status' => isset($statuses[$_POST['status'] ?? '']) ? $_POST['status'] : 'active',
        'address' => post('address', 200) ?: null,
        'notes' => post('notes', 2000) ?: null,
    ];
    $back = 'staff.php?' . ($id ? 'edit=' . $id : 'add=1');
    if ($v['full_name'] === '') {
        flash('The staff name is required.', 'err');
        redirect($back);
    }
    if ($v['email'] && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        flash('The email address is not valid.', 'err');
        redirect($back);
    }
    try {
        $photo = save_upload('photo');
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        redirect($back);
    }
    $v['photo'] = $photo ?? (isset($_POST['photo_remove']) ? null : ($old['photo'] ?? null));
    if ($old && $old['photo'] && $old['photo'] !== $v['photo']) {
        delete_upload($old['photo']);
    }
    $cols = array_keys($v);
    if ($id) {
        q('UPDATE staff SET ' . implode(', ', array_map(fn($c) => "`$c` = ?", $cols)) . ' WHERE id = ?', [...array_values($v), $id]);
        flash($v['full_name'] . ' saved.');
        redirect('staff.php?view=' . $id);
    }
    // Next staff number: HEC-001, HEC-002…
    $last = (string)q_val("SELECT staff_no FROM staff WHERE staff_no LIKE 'HEC-%' ORDER BY CAST(SUBSTRING(staff_no, 5) AS UNSIGNED) DESC LIMIT 1");
    $v['staff_no'] = sprintf('HEC-%03d', (int)substr($last, 4) + 1);
    $cols = array_keys($v);
    q('INSERT INTO staff (' . implode(', ', array_map(fn($c) => "`$c`", $cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($v));
    $newId = (int)db()->lastInsertId();
    flash($v['full_name'] . ' registered — ' . $v['staff_no'] . '.');
    redirect('staff.php?view=' . $newId);
}

function avatar(array $s, string $cls = ''): string
{
    if ($s['photo']) {
        return '<img class="avatar ' . $cls . '" src="' . h(img_src($s['photo'], '../')) . '" alt="">';
    }
    $ini = implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($s['full_name'])), 0, 2)));
    return '<span class="avatar ' . $cls . '">' . h(mb_strtoupper($ini)) . '</span>';
}

$editId = (int)($_GET['edit'] ?? 0);
$viewId = (int)($_GET['view'] ?? 0);
$adding = isset($_GET['add']);
$staffSql = "SELECT s.*, d.name AS department, CONCAT(b.city, ' — ', dv.name) AS branch
             FROM staff s LEFT JOIN departments d ON d.id = s.department_id
             LEFT JOIN branches b ON b.id = s.branch_id LEFT JOIN divisions dv ON dv.id = b.division_id";

// ---------- one staff member ----------
if ($viewId && ($s = q_row($staffSql . ' WHERE s.id = ?', [$viewId]))) {
    $stats = q_row('SELECT COUNT(*) n, COALESCE(SUM(total), 0) total, MAX(sale_date) last FROM sales WHERE staff_id = ?', [$viewId]);
    $month = (float)q_val("SELECT COALESCE(SUM(total), 0) FROM sales WHERE staff_id = ? AND sale_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')", [$viewId]);
    $recent = q_all('SELECT * FROM sales WHERE staff_id = ? ORDER BY sale_date DESC, id DESC LIMIT 8', [$viewId]);
    admin_header($s['full_name'], 'staff');
    [$stLabel, $stTone] = $statuses[$s['status']];
    ?>
    <div class="bar no-print"><a class="btn light sm" href="staff.php">← Staff</a><span class="sp"></span>
        <a class="btn light sm" href="staff.php?edit=<?= (int)$s['id'] ?>">✏️ Edit</a>
        <button class="btn light sm" onclick="print()">🖨 Print</button></div>
    <div class="grid3">
        <div class="card">
            <div class="person" style="gap:18px;margin-bottom:18px">
                <?= avatar($s, 'lg') ?>
                <div><h2 style="margin:0;font-size:22px"><?= h($s['full_name']) ?></h2>
                    <div class="muted"><?= h($s['position'] ?: '—') ?> · <?= h($s['staff_no']) ?></div>
                    <div style="margin-top:6px"><span class="badge <?= $stTone ?>"><?= h($stLabel) ?></span><?= $s['is_demo'] ? ' <span class="badge">Demo</span>' : '' ?></div></div>
            </div>
            <dl class="dl">
                <dt>Department</dt><dd><?= h($s['department'] ?: '—') ?></dd>
                <dt>Area</dt><dd><?= h($s['branch'] ?: '—') ?></dd>
                <dt>Gender</dt><dd><?= $s['gender'] === 'F' ? 'Female' : 'Male' ?></dd>
                <dt>Phone</dt><dd><?= $s['phone'] ? '<a href="tel:' . h($s['phone']) . '">' . h($s['phone']) . '</a>' : '—' ?></dd>
                <dt>Email</dt><dd><?= $s['email'] ? '<a href="mailto:' . h($s['email']) . '">' . h($s['email']) . '</a>' : '—' ?></dd>
                <dt>Hired</dt><dd><?= $s['hire_date'] ? h(date('d M Y', strtotime($s['hire_date']))) : '—' ?></dd>
                <dt>Salary</dt><dd><?= $s['salary'] !== null ? money($s['salary']) . ' / month' : '—' ?></dd>
                <dt>Address</dt><dd><?= h($s['address'] ?: '—') ?></dd>
            </dl>
            <?php if ($s['notes']): ?><p style="margin-top:14px;white-space:pre-wrap"><?= h($s['notes']) ?></p><?php endif; ?>
        </div>
        <div class="card">
            <h2>Their service sales</h2>
            <div class="kpi aqua" style="margin-bottom:10px"><span>All-time total</span><b><?= money($stats['total']) ?></b><small><?= (int)$stats['n'] ?> invoices</small></div>
            <div class="kpi amber"><span>This month</span><b><?= money($month) ?></b><small><?= $stats['last'] ? 'Last sale: ' . h(date('d M', strtotime($stats['last']))) : 'No sales yet' ?></small></div>
        </div>
    </div>
    <div class="card">
        <h2>Latest invoices</h2>
        <table><thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="num">Total</th></tr></thead><tbody>
        <?php foreach ($recent as $r): ?>
            <tr><td><a href="sales.php?view=<?= (int)$r['id'] ?>"><?= h($r['invoice_no']) ?></a></td><td><?= h(date('d M Y', strtotime($r['sale_date']))) ?></td><td><?= h($r['customer_name'] ?: '—') ?></td><td class="num"><?= money($r['total']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="4" class="muted">No sales recorded yet.</td></tr><?php endif; ?>
        </tbody></table>
    </div>
    <?php
    admin_footer();
    exit;
}

// ---------- add / edit form ----------
if ($adding || $editId) {
    $s = $editId ? q_row('SELECT * FROM staff WHERE id = ?', [$editId]) : null;
    if ($editId && !$s) {
        redirect('staff.php');
    }
    $s ??= ['id' => 0, 'full_name' => '', 'gender' => 'M', 'phone' => '', 'email' => '', 'department_id' => null, 'branch_id' => null, 'position' => '',
        'hire_date' => date('Y-m-d'), 'salary' => '', 'status' => 'active', 'address' => '', 'notes' => '', 'photo' => null];
    admin_header($s['id'] ? 'Edit: ' . $s['full_name'] : 'Register new staff', 'staff');
    ?>
    <div class="card">
        <form method="post" action="staff.php" enctype="multipart/form-data" class="form">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <label class="field">Full name *<input name="full_name" required maxlength="120" value="<?= h($s['full_name']) ?>"></label>
            <label class="field">Gender<select name="gender"><option value="M" <?= $s['gender'] === 'M' ? 'selected' : '' ?>>Male</option><option value="F" <?= $s['gender'] === 'F' ? 'selected' : '' ?>>Female</option></select></label>
            <label class="field">Phone<input name="phone" maxlength="40" value="<?= h($s['phone']) ?>" placeholder="063…"></label>
            <label class="field">Email<input type="email" name="email" maxlength="150" value="<?= h($s['email']) ?>"></label>
            <label class="field">Department<select name="department_id"><option value="">— Choose —</option><?php foreach ($departments as $k => $n): ?><option value="<?= $k ?>" <?= (int)$s['department_id'] === (int)$k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
            <label class="field">Area<select name="branch_id"><option value="">— Choose —</option><?php foreach ($branches as $k => $n): ?><option value="<?= $k ?>" <?= (int)$s['branch_id'] === (int)$k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
            <label class="field">Position<input name="position" maxlength="100" value="<?= h($s['position']) ?>" placeholder="Meter Reader, Electrician…"></label>
            <label class="field">Hire date<input type="date" name="hire_date" value="<?= h($s['hire_date']) ?>"></label>
            <label class="field">Monthly salary ($)<input type="number" min="0" step="0.01" name="salary" value="<?= h($s['salary']) ?>"></label>
            <label class="field">Status<select name="status"><?php foreach ($statuses as $k => [$l]): ?><option value="<?= $k ?>" <?= $s['status'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
            <label class="field full">Address<input name="address" maxlength="200" value="<?= h($s['address']) ?>"></label>
            <div class="field full">Photo
                <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
                    <?php if ($s['photo']): ?><img class="avatar lg" src="<?= h(img_src($s['photo'], '../')) ?>" alt=""><?php endif; ?>
                    <div style="display:grid;gap:6px"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"><small>JPG / PNG / WEBP · max 3 MB</small>
                    <?php if ($s['photo']): ?><label class="check" style="font-weight:600"><input type="checkbox" name="photo_remove" value="1"> Remove the photo</label><?php endif; ?></div>
                </div>
            </div>
            <label class="field full">Extra notes<textarea name="notes" rows="3"><?= h($s['notes']) ?></textarea></label>
            <div class="full" style="display:flex;gap:10px"><button class="btn">💾 Save</button><a class="btn light" href="<?= $s['id'] ? 'staff.php?view=' . (int)$s['id'] : 'staff.php' ?>">Cancel</a></div>
        </form>
    </div>
    <?php
    admin_footer();
    exit;
}

// ---------- list ----------
$term = trim((string)($_GET['q'] ?? ''));
$fDept = (int)($_GET['dept'] ?? 0);
$fBranch = (int)($_GET['branch'] ?? 0);
$fStatus = (string)($_GET['status'] ?? '');
$where = [];
$p = [];
if ($term !== '') {
    $where[] = '(s.full_name LIKE ? OR s.phone LIKE ? OR s.staff_no LIKE ? OR s.position LIKE ?)';
    array_push($p, "%$term%", "%$term%", "%$term%", "%$term%");
}
if ($fDept) { $where[] = 's.department_id = ?'; $p[] = $fDept; }
if ($fBranch) { $where[] = 's.branch_id = ?'; $p[] = $fBranch; }
if (isset($statuses[$fStatus])) { $where[] = 's.status = ?'; $p[] = $fStatus; }
$rows = q_all($staffSql . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY s.status, s.full_name', $p);
$all = q_row("SELECT COUNT(*) n, SUM(status = 'active') active, SUM(status = 'leave') leave_n, SUM(gender = 'F') women, COALESCE(SUM(CASE WHEN status <> 'left' THEN salary END), 0) payroll FROM staff");
$byDept = q_all("SELECT COALESCE(d.name, '—') name, COUNT(*) n FROM staff s LEFT JOIN departments d ON d.id = s.department_id WHERE s.status <> 'left' GROUP BY d.name ORDER BY n DESC");
$byBranch = q_all("SELECT COALESCE(b.city, '—') name, COUNT(*) n FROM staff s LEFT JOIN branches b ON b.id = s.branch_id WHERE s.status <> 'left' GROUP BY b.city ORDER BY n DESC");

admin_header('Staff', 'staff');
?>
<div class="grid4">
    <div class="kpi aqua"><span>All staff</span><b><?= (int)$all['n'] ?></b><small><?= (int)$all['active'] ?> active · <?= (int)$all['leave_n'] ?> on leave</small></div>
    <div class="kpi violet"><span>Women</span><b><?= (int)$all['women'] ?></b><small><?= $all['n'] ? round($all['women'] / $all['n'] * 100) : 0 ?>% of staff</small></div>
    <div class="kpi amber"><span>Monthly payroll</span><b><?= money($all['payroll']) ?></b><small>Current staff</small></div>
    <div class="kpi navy"><span>Departments</span><b><?= count($byDept) ?></b><small><?= count($byBranch) ?> areas</small></div>
</div>
<div class="grid2">
    <div class="card"><h2>Departments</h2><?= bar_list(array_map(fn($r) => [$r['name'], $r['n']], $byDept), 'int', 'violet') ?></div>
    <div class="card"><h2>Areas</h2><?= bar_list(array_map(fn($r) => [$r['name'], $r['n']], $byBranch), 'int', 'navy') ?></div>
</div>
<div class="card">
    <form class="filters" method="get" style="margin-bottom:14px">
        <label>Search<input type="search" name="q" value="<?= h($term) ?>" placeholder="Name, phone, HEC-…"></label>
        <label>Department<select name="dept" onchange="this.form.submit()"><option value="">All</option><?php foreach ($departments as $k => $n): ?><option value="<?= $k ?>" <?= $fDept === (int)$k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
        <label>Area<select name="branch" onchange="this.form.submit()"><option value="">All</option><?php foreach ($branches as $k => $n): ?><option value="<?= $k ?>" <?= $fBranch === (int)$k ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
        <label>Status<select name="status" onchange="this.form.submit()"><option value="">All</option><?php foreach ($statuses as $k => [$l]): ?><option value="<?= $k ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></label>
        <button class="btn light">Search</button>
        <span style="flex:1"></span>
        <a class="btn" href="staff.php?add=1">＋ Register staff</a>
    </form>
    <div style="overflow-x:auto">
    <table>
        <thead><tr><th>Staff</th><th>Position</th><th class="hide-sm">Department</th><th class="hide-sm">Area</th><th>Phone</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $s): [$l, $t] = $statuses[$s['status']]; ?>
            <tr>
                <td><a class="person" href="staff.php?view=<?= (int)$s['id'] ?>" style="text-decoration:none"><?= avatar($s) ?><span><strong><?= h($s['full_name']) ?></strong><div class="muted" style="font-size:12px"><?= h($s['staff_no']) ?></div></span></a></td>
                <td><?= h($s['position'] ?: '—') ?></td>
                <td class="hide-sm"><?= h($s['department'] ?: '—') ?></td>
                <td class="hide-sm"><?= h($s['branch'] ?: '—') ?></td>
                <td><?= h($s['phone'] ?: '—') ?></td>
                <td><span class="badge <?= $t ?>"><?= h($l) ?></span></td>
                <td class="actions">
                    <a class="btn light sm" href="staff.php?edit=<?= (int)$s['id'] ?>">✏️</a>
                    <form method="post" data-confirm="Delete <?= h($s['full_name']) ?>?"><?= csrf_field() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn danger sm">🗑</button></form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:30px">No staff found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
<?php admin_footer();
