<?php
declare(strict_types=1);

function h(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/** All settings as [key => value] (cached per request). */
function settings(bool $fresh = false): array
{
    static $s = null;
    if ($s === null || $fresh) {
        $s = [];
        foreach (q_all('SELECT skey, svalue FROM settings') as $r) {
            $s[$r['skey']] = (string)$r['svalue'];
        }
    }
    return $s;
}

function setting(string $key, string $default = ''): string
{
    $v = settings()[$key] ?? '';
    return $v !== '' ? $v : $default;
}

/** Image path or URL usable in <img src>: uploads/…, img/… or https://… (admin pages pass $prefix '../'). */
function img_src(?string $path, string $prefix = ''): string
{
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }
    return preg_match('~^https?://~i', $path) ? $path : $prefix . ltrim($path, '/');
}

/* ---------- forms & security ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('The form expired. Go back, refresh the page and try again.');
    }
}

function post(string $key, int $max = 255): string
{
    return mb_substr(trim((string)($_POST[$key] ?? '')), 0, $max);
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/* ---------- admin login ---------- */

function login_key(string $passwordHash): string
{
    return substr(hash('sha256', $passwordHash), 0, 24);
}

function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $id = (int)($_SESSION['user']['id'] ?? 0);
        $u = $id ? q_row('SELECT id, name, username, role, password_hash FROM users WHERE id = ? AND active = 1', [$id]) : null;
        // A blocked user, or one whose password was changed, is logged out at once
        if ($u && !hash_equals(login_key($u['password_hash']), (string)($_SESSION['user']['key'] ?? ''))) {
            $u = null;
        }
        if ($u) {
            unset($u['password_hash']);
        } else {
            unset($_SESSION['user']);
        }
    }
    return $u;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    return $u;
}

/**
 * Saves an uploaded image (jpg, png, webp, gif ≤ 3 MB) into uploads/ and returns "uploads/<file>".
 * Returns null when no file was chosen; throws RuntimeException with a message for bad files.
 */
function save_upload(string $field): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The photo could not be uploaded (error ' . (int)$f['error'] . ').');
    }
    if ($f['size'] > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('The photo is larger than 3 MB.');
    }
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($types[$info[2]])) {
        throw new RuntimeException('Choose a JPG, PNG, WEBP or GIF photo.');
    }
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    $name = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('Could not save the photo on the server.');
    }
    return 'uploads/' . $name;
}

/** Deletes an old uploaded photo (only files inside uploads/). */
function delete_upload(?string $path): void
{
    if ($path && str_starts_with($path, 'uploads/') && !str_contains($path, '..')) {
        @unlink(APP_ROOT . '/' . $path);
    }
}

/* ---------- money, roles, labels ---------- */

function money(float|int|string|null $v): string
{
    return '$' . number_format((float)$v, 2);
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function roles(): array
{
    return ['admin' => 'Admin', 'sales' => 'Billing', 'care' => 'Customer care'];
}

/** What each role may do. Admin may do everything. */
function can(string $what): bool
{
    $role = current_user()['role'] ?? '';
    $allowed = ['sales' => ['customers', 'billing', 'reports'], 'care' => ['customers', 'requests']];
    return $role === 'admin' || in_array($what, $allowed[$role] ?? [], true);
}

function require_can(string $what): array
{
    $u = require_login();
    if (!can($what)) {
        flash('Your account cannot open that page.', 'err');
        redirect('index.php');
    }
    return $u;
}

/** Admin-only page: sales users are sent back to the dashboard. */
function require_admin(): array
{
    $u = require_login();
    if (!is_admin()) {
        flash('Only an admin can open that page.', 'err');
        redirect('index.php');
    }
    return $u;
}

function payment_methods(): array
{
    return ['cash' => 'Cash', 'zaad' => 'ZAAD', 'edahab' => 'eDahab', 'bank' => 'Bank', 'credit' => 'Unpaid (credit)'];
}

/** The ways money can really be received (no credit). */
function paid_methods(): array
{
    return array_diff_key(payment_methods(), ['credit' => 1]);
}

function customer_types(): array
{
    return ['home' => 'Home', 'shop' => 'Shop', 'company' => 'Company', 'public' => 'Public building'];
}

function staff_statuses(): array
{
    return ['active' => ['Active', 'green'], 'leave' => ['On leave', 'amber'], 'left' => ['Left', 'red']];
}

function valid_date(string $d): string
{
    $t = DateTime::createFromFormat('Y-m-d', $d);
    return $t && $t->format('Y-m-d') === $d ? $d : '';
}

/** Simple horizontal bar list: [[label, value, sub?], ...] — no chart library needed. */
function bar_list(array $rows, string $fmt = 'money', string $tone = 'aqua'): string
{
    if (!$rows) {
        return '<p class="muted">No data found.</p>';
    }
    $max = max(array_map(fn($r) => (float)$r[1], $rows)) ?: 1;
    $out = '<div class="bars">';
    foreach ($rows as $r) {
        $pct = max(2, round((float)$r[1] / $max * 100, 1));
        $val = $fmt === 'money' ? money($r[1]) : number_format((float)$r[1], $fmt === 'int' ? 0 : 2);
        $out .= '<div class="bar-row"><span class="bar-label" title="' . h($r[0]) . '">' . h($r[0]) . (isset($r[2]) ? ' <small>' . h($r[2]) . '</small>' : '') . '</span>'
            . '<span class="bar-track"><i class="' . h($tone) . '" style="width:' . $pct . '%"></i></span><span class="bar-val">' . h($val) . '</span></div>';
    }
    return $out . '</div>';
}

/** Vertical column chart for a time series: [[label, value], ...] */
function column_chart(array $rows, string $unit = '$'): string
{
    if (!$rows) {
        return '<p class="muted">No data found.</p>';
    }
    $max = max(array_map(fn($r) => (float)$r[1], $rows)) ?: 1;
    $out = '<div class="cols">';
    foreach ($rows as $r) {
        $pct = round((float)$r[1] / $max * 100, 1);
        $out .= '<div class="col" title="' . h($r[0] . ': ' . ($unit === '$' ? money($r[1]) : number_format((float)$r[1]) . ' ' . $unit)) . '"><i style="height:' . max(1, $pct) . '%"></i><span>' . h($r[2] ?? $r[0]) . '</span></div>';
    }
    return $out . '</div>';
}

/* ---------- forms ---------- */

/** A form that must be saved only once (payments, bills, sales), even after a double click or refresh. */
function once_field(): string
{
    $t = bin2hex(random_bytes(12));
    $_SESSION['once'] = array_slice(($_SESSION['once'] ?? []) + [$t => 1], -40, null, true);
    return '<input type="hidden" name="once" value="' . $t . '">';
}

function once_check(string $back): void
{
    $t = (string)($_POST['once'] ?? '');
    if (!isset($_SESSION['once'][$t])) {
        flash('This form was already sent. Check the list before trying again.', 'err');
        redirect($back);
    }
    unset($_SESSION['once'][$t]);
}

/** <option> list. $all adds an empty first choice. */
function options(array $opts, mixed $cur = '', ?string $all = null): string
{
    $o = $all === null ? '' : '<option value="">' . h($all) . '</option>';
    foreach ($opts as $k => $v) {
        $o .= '<option value="' . h($k) . '"' . ((string)$k === (string)$cur ? ' selected' : '') . '>' . h($v) . '</option>';
    }
    return $o;
}

function area_list(): array
{
    return array_column(q_all('SELECT id, city FROM branches ORDER BY division_id, sort, city'), 'city', 'id');
}

/** A positive amount of money from a form, or null. */
function post_amount(string $key): ?float
{
    $v = str_replace(',', '', trim((string)($_POST[$key] ?? '')));
    return is_numeric($v) && (float)$v >= 0 && (float)$v < 1e9 ? round((float)$v, 2) : null;
}

function valid_period(string $p): string
{
    return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $p) ? $p : '';
}

function period_name(string $p): string
{
    return date('F Y', strtotime($p . '-01'));
}

function d(?string $date): string
{
    return $date ? date('d M Y', strtotime($date)) : '—';
}

function units(mixed $n): string
{
    return rtrim(rtrim(number_format((float)$n, 2), '0'), '.');
}

function digits(?string $s): string
{
    return preg_replace('/\D/', '', (string)$s);
}

/** Page numbers for long lists. Returns [LIMIT sql, html]. */
function pager(int $total, int $per = 50): array
{
    $pages = max(1, (int)ceil($total / $per));
    $p = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    $html = '';
    if ($pages > 1) {
        $url = fn($n) => '?' . h(http_build_query(['page' => $n] + $_GET));
        $html = '<div class="bar no-print" style="margin:14px 0 0">' . ($p > 1 ? '<a class="btn light sm" href="' . $url($p - 1) . '">← Previous</a>' : '')
            . '<span class="muted">Page ' . $p . ' of ' . $pages . ' (' . $total . ' rows)</span>' . ($p < $pages ? '<a class="btn light sm" href="' . $url($p + 1) . '">Next →</a>' : '') . '</div>';
    }
    return [' LIMIT ' . $per . ' OFFSET ' . (($p - 1) * $per), $html];
}

/** Sends a CSV file that Excel opens correctly, and stops. */
function csv_out(string $file, array $head, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="heco-' . $file . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $head, ',', '"', '');
    foreach ($rows as $r) {
        // Text that starts like a formula must not run in Excel
        fputcsv($out, array_map(fn($v) => is_string($v) && $v !== '' && !is_numeric($v) && strpbrk($v[0], "=+-@\t\r") ? "'" . $v : $v, array_values($r)), ',', '"', '');
    }
    exit;
}

function log_action(string $action, string $detail = ''): void
{
    q('INSERT INTO activity (user_name, action, detail) VALUES (?, ?, ?)', [current_user()['name'] ?? 'Website', $action, mb_substr($detail, 0, 255)]);
}

/* ---------- billing ---------- */

/** Runs $fn inside a transaction. */
function tx(callable $fn): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn($pdo);
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Locks the customer row, so two people cannot change the same account at once. */
function lock_customer(int $id): array
{
    return q_row('SELECT * FROM customers WHERE id = ? FOR UPDATE', [$id]) ?? throw new RuntimeException('Customer not found.');
}

/** What the customer owes. A negative number is credit from paying too much. */
function balance(int $customerId): float
{
    return (float)q_val('SELECT (SELECT COALESCE(SUM(amount), 0) FROM bills WHERE customer_id = ? AND live = 1) - (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE customer_id = ? AND live = 1)', [$customerId, $customerId]);
}

/** Matches all payments of a customer to their bills again, oldest bill first. Works in cents. */
function reallocate(int $customerId, ?PDO $pdo = null): void
{
    $pdo ??= db();
    $get = function (string $sql) use ($pdo, $customerId) {
        $st = $pdo->prepare($sql);
        $st->execute([$customerId]);
        return $st->fetchAll();
    };
    $pdo->prepare('DELETE a FROM allocations a JOIN payments p ON p.id = a.payment_id WHERE p.customer_id = ?')->execute([$customerId]);
    $bills = $get('SELECT id, amount FROM bills WHERE customer_id = ? AND live = 1 AND amount > 0 ORDER BY period, id');
    $ins = $pdo->prepare('INSERT INTO allocations (payment_id, bill_id, amount) VALUES (?, ?, ?)');
    $i = 0;
    $need = $bills ? (int)round($bills[0]['amount'] * 100) : 0;
    foreach ($get('SELECT id, amount FROM payments WHERE customer_id = ? AND live = 1 ORDER BY paid_on, id') as $p) {
        $left = (int)round($p['amount'] * 100);
        while ($left > 0 && isset($bills[$i])) {
            $use = min($left, $need);
            $ins->execute([$p['id'], $bills[$i]['id'], $use / 100]);
            $left -= $use;
            $need -= $use;
            if ($need === 0) {
                $i++;
                $need = isset($bills[$i]) ? (int)round($bills[$i]['amount'] * 100) : 0;
            }
        }
    }
}

/** Last reading of a meter: [reading, period of the last valid bill or '']. */
function last_reading(int $meterId): array
{
    $b = q_row('SELECT reading, period FROM bills WHERE meter_id = ? AND live = 1 ORDER BY period DESC LIMIT 1', [$meterId]);
    return $b ? [(float)$b['reading'], $b['period']] : [(float)q_val('SELECT start_reading FROM meters WHERE id = ?', [$meterId]), ''];
}

/** Makes the bill of one meter for one month. Throws RuntimeException with a message when it is not allowed. */
function make_bill(int $meterId, string $period, float $reading): string
{
    if (!valid_period($period) || $period > date('Y-m')) {
        throw new RuntimeException('Choose a month that is not in the future.');
    }
    $owner = (int)q_val('SELECT customer_id FROM meters WHERE id = ?', [$meterId]);
    return tx(function (PDO $pdo) use ($meterId, $period, $reading, $owner) {
        $c = lock_customer($owner); // lock first, then read, so nothing is out of date
        if (q_val('SELECT status FROM meters WHERE id = ?', [$meterId]) !== 'active') {
            throw new RuntimeException('This meter is not in use.');
        }
        [$prev, $last] = last_reading($meterId);
        if ($last !== '' && $period <= $last) {
            throw new RuntimeException('Already billed for ' . period_name($last) . '.');
        }
        if ($reading < $prev) {
            throw new RuntimeException('The new reading (' . units($reading) . ') is lower than the last one (' . units($prev) . ').');
        }
        $t = q_row('SELECT * FROM tariffs WHERE type = ?', [$c['type']]);
        $units = round($reading - $prev, 2);
        $amount = round($units * (float)$t['rate'] + (float)$t['fixed_fee'], 2);
        q('INSERT INTO bills (bill_no, customer_id, meter_id, period, prev_reading, reading, units, rate, fixed_fee, amount, issued_on, due_on, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [uniqid('T'), $c['id'], $meterId, $period, $prev, $reading, $units, $t['rate'], $t['fixed_fee'], $amount, date('Y-m-d'), date('Y-m-d', strtotime('+' . max(0, (int)setting('due_days', '15')) . ' days')), current_user()['id'] ?? null]);
        $id = (int)$pdo->lastInsertId();
        $no = sprintf('BIL-%06d', $id);
        q('UPDATE bills SET bill_no = ? WHERE id = ?', [$no, $id]);
        reallocate((int)$c['id']);
        return $no;
    });
}

/** SQL for a bill's paid amount and state, used by every list. $b is the alias of the bills table. */
const BILL_PAID = '(SELECT COALESCE(SUM(a.amount), 0) FROM allocations a WHERE a.bill_id = b.id)';

function bill_state(array $b): array
{
    if (!$b['live']) {
        return ['Cancelled', ''];
    }
    $left = round((float)$b['amount'] - (float)$b['paid'], 2);
    if ($left <= 0) {
        return ['Paid', 'green'];
    }
    if ($b['due_on'] < date('Y-m-d')) {
        return ['Overdue', 'red'];
    }
    return (float)$b['paid'] > 0 ? ['Part paid', 'amber'] : ['Unpaid', 'amber'];
}

function customer_statuses(): array
{
    return ['active' => ['Active', 'green'], 'disconnected' => ['Disconnected', 'red'], 'closed' => ['Closed', '']];
}

function ticket_kinds(): array
{
    return ['fault' => 'Power fault', 'connection' => 'New connection', 'complaint' => 'Complaint', 'other' => 'Question'];
}

function ticket_statuses(): array
{
    return ['new' => ['New', 'red'], 'working' => ['In progress', 'amber'], 'done' => ['Done', 'green'], 'rejected' => ['Rejected', '']];
}

/** Adds a request and returns its number. */
function make_ticket(array $t): string
{
    return tx(function (PDO $pdo) use ($t) {
        q('INSERT INTO tickets (ticket_no, kind, customer_id, name, phone, area_id, address, message, priority, source, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [uniqid('T'), $t['kind'], $t['customer_id'] ?? null, $t['name'], $t['phone'] ?? null, $t['area_id'] ?? null, $t['address'] ?? null, $t['message'], $t['priority'] ?? 'normal', $t['source'] ?? 'office', $t['ip'] ?? null]);
        $id = (int)$pdo->lastInsertId();
        $no = sprintf('REQ-%05d', $id);
        q('UPDATE tickets SET ticket_no = ? WHERE id = ?', [$no, $id]);
        return $no;
    });
}

function badge(array $s): string
{
    return '<span class="badge ' . $s[1] . '">' . h($s[0]) . '</span>';
}

/** Customers with unpaid bills, with the amount split by how late it is. */
function arrears(int $area = 0, int $minLate = 0): array
{
    $today = date('Y-m-d');
    $left = '(b.amount - ' . BILL_PAID . ')';
    $late = "DATEDIFF('$today', x.due_on)";
    return q_all("SELECT c.id, c.account_no, c.full_name, c.phone, c.status, br.city area, SUM(x.owed) total, MAX($late) late,
            SUM(IF($late <= 0, x.owed, 0)) b0, SUM(IF($late BETWEEN 1 AND 30, x.owed, 0)) b1, SUM(IF($late BETWEEN 31 AND 60, x.owed, 0)) b2,
            SUM(IF($late BETWEEN 61 AND 90, x.owed, 0)) b3, SUM(IF($late > 90, x.owed, 0)) b4
        FROM (SELECT b.customer_id, b.due_on, $left owed FROM bills b WHERE b.live = 1) x
        JOIN customers c ON c.id = x.customer_id LEFT JOIN branches br ON br.id = c.area_id
        WHERE x.owed > 0" . ($area ? ' AND c.area_id = ' . $area : '') . '
        GROUP BY c.id, c.account_no, c.full_name, c.phone, c.status, br.city' . ($minLate ? ' HAVING late >= ' . $minLate : '') . ' ORDER BY total DESC');
}
