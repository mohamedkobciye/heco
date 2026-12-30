<?php
declare(strict_types=1);

/*
 | One page that lists, adds, edits and deletes rows for:
 | services, divisions, areas, departments, challenges, history, news, sources.
 | Each table is described in $TABLES (fields, list columns, order).
 */
require __DIR__ . '/_layout.php';
require_admin();

$divisionOptions = fn() => array_column(q_all('SELECT id, name FROM divisions ORDER BY id'), 'name', 'id');

$TABLES = [
    'products' => [
        'title' => 'Services', 'one' => 'service', 'order' => 'sort, id',
        'list' => ['image' => 'Photo', 'name' => 'Name', 'division_id' => 'Division', 'category' => 'Category', 'price' => 'Price', 'active' => 'Visible'],
        'search' => ['name', 'note', 'category'],
        'fields' => [
            'division_id' => ['Division', 'select', 'options' => $divisionOptions, 'required' => true],
            'name' => ['Service name', 'text', 'max' => 120, 'required' => true],
            'note' => ['Short description', 'text', 'max' => 255, 'full' => true, 'hint' => 'example: A line from the pole to a new house'],
            'category' => ['Category', 'text', 'max' => 60, 'hint' => 'Supply, Connection, Renewable…'],
            'price' => ['Selling price ($)', 'money', 'hint' => 'Price per unit — an example value'],
            'unit' => ['Unit', 'text', 'max' => 30, 'hint' => 'kWh, meter, connection…'],
            'image' => ['Photo', 'image', 'full' => true],
            'sort' => ['Order', 'number', 'hint' => 'smaller number = first'],
            'active' => ['Show on the website', 'checkbox', 'default' => 1],
        ],
    ],
    'divisions' => [
        'title' => 'Divisions', 'one' => 'division', 'order' => 'id', 'no_add' => true, 'no_delete' => true,
        'list' => ['image' => 'Photo', 'name' => 'Name', 'title' => 'Title', 'founded' => 'Founded'],
        'fields' => [
            'name' => ['Name', 'text', 'max' => 100, 'required' => true],
            'title' => ['Short title', 'text', 'max' => 120, 'required' => true],
            'founded' => ['Year founded', 'number', 'required' => true],
            'icon' => ['Icon (emoji)', 'text', 'max' => 10],
            'description' => ['Description', 'textarea', 'full' => true],
            'image' => ['Photo', 'image', 'full' => true],
        ],
    ],
    'branches' => [
        'title' => 'Areas', 'one' => 'area', 'order' => 'division_id, sort, city',
        'list' => ['city' => 'Area or office', 'division_id' => 'Division', 'country' => 'City'],
        'search' => ['city', 'country'],
        'fields' => [
            'division_id' => ['Division', 'select', 'options' => $divisionOptions, 'required' => true],
            'city' => ['Area or office', 'text', 'max' => 80, 'required' => true],
            'country' => ['City', 'text', 'max' => 80],
            'sort' => ['Order', 'number'],
        ],
    ],
    'departments' => [
        'title' => 'Departments', 'one' => 'department', 'order' => 'sort, id',
        'list' => ['icon' => '', 'name' => 'Name', 'sort' => 'Order'],
        'fields' => [
            'name' => ['Department name', 'text', 'max' => 100, 'required' => true],
            'icon' => ['Icon (emoji)', 'text', 'max' => 10],
            'sort' => ['Order', 'number'],
        ],
    ],
    'challenges' => [
        'title' => 'Challenges', 'one' => 'challenge', 'order' => 'sort, id',
        'list' => ['icon' => '', 'title' => 'Title', 'body' => 'Details'],
        'fields' => [
            'title' => ['Title', 'text', 'max' => 150, 'required' => true],
            'icon' => ['Icon (emoji)', 'text', 'max' => 10],
            'body' => ['Details', 'textarea', 'full' => true],
            'sort' => ['Order', 'number'],
        ],
    ],
    'milestones' => [
        'title' => 'History', 'one' => 'event', 'order' => 'sort, id',
        'list' => ['year' => 'Year', 'title' => 'Title', 'body' => 'Details'],
        'fields' => [
            'year' => ['Year', 'text', 'max' => 20, 'required' => true],
            'title' => ['Title', 'text', 'max' => 150, 'required' => true],
            'body' => ['Details', 'textarea', 'max' => 500, 'full' => true],
            'sort' => ['Order', 'number'],
        ],
    ],
    'news' => [
        'title' => 'News', 'one' => 'news item', 'order' => 'news_date DESC, id DESC',
        'list' => ['news_date' => 'Date', 'title' => 'Title', 'body' => 'Details'],
        'search' => ['title', 'body'],
        'fields' => [
            'title' => ['Title', 'text', 'max' => 200, 'required' => true],
            'news_date' => ['Date', 'date'],
            'body' => ['Details', 'textarea', 'max' => 600, 'full' => true],
            'link' => ['Link (https://…)', 'link', 'max' => 255, 'full' => true],
        ],
    ],
    'sources' => [
        'title' => 'Sources', 'one' => 'source', 'order' => 'sort, id',
        'list' => ['title' => 'Title', 'used_for' => 'Used for', 'link' => 'Link'],
        'fields' => [
            'title' => ['Title', 'text', 'max' => 200, 'required' => true],
            'used_for' => ['Used for', 'text', 'max' => 255],
            'link' => ['Link (https://…)', 'link', 'max' => 500, 'full' => true, 'required' => true],
            'sort' => ['Order', 'number'],
        ],
    ],
    'expenses' => [
        'title' => 'Expenses', 'one' => 'expense', 'order' => 'spent_on DESC, id DESC', 'limit' => 300,
        'list' => ['spent_on' => 'Date', 'category' => 'Category', 'description' => 'Description', 'paid_to' => 'Paid to', 'amount' => 'Amount'],
        'search' => ['category', 'description', 'paid_to'],
        'fields' => [
            'spent_on' => ['Date', 'date', 'required' => true, 'default' => date('Y-m-d')],
            'category' => ['Category', 'select', 'required' => true, 'options' => fn() => array_combine($x = ['Fuel', 'Repairs and parts', 'Salaries', 'Transport', 'Office', 'Taxes', 'Other'], $x)],
            'description' => ['Description', 'text', 'max' => 255, 'required' => true],
            'paid_to' => ['Paid to', 'text', 'max' => 120],
            'amount' => ['Amount ($)', 'money', 'required' => true],
        ],
    ],
    'power_log' => [
        'title' => 'Power log', 'one' => 'entry', 'order' => 'log_date DESC, source', 'limit' => 200,
        'list' => ['log_date' => 'Date', 'source' => 'Source', 'kwh' => 'kWh made', 'fuel_litres' => 'Fuel (litres)', 'notes' => 'Notes'],
        'search' => ['log_date', 'source'],
        'fields' => [
            'log_date' => ['Date', 'date', 'required' => true, 'default' => date('Y-m-d')],
            'source' => ['Source', 'select', 'required' => true, 'options' => fn() => array_combine($x = ['Diesel', 'Solar', 'Wind', 'Other'], $x)],
            'kwh' => ['Electricity made (kWh)', 'money', 'required' => true],
            'fuel_litres' => ['Fuel used (litres)', 'money', 'hint' => 'Only for diesel'],
            'notes' => ['Notes', 'text', 'max' => 255, 'full' => true],
        ],
    ],
];

$t = (string)($_GET['t'] ?? '');
if (!isset($TABLES[$t])) {
    redirect('index.php');
}
$cfg = $TABLES[$t];
$self = 'crud.php?t=' . $t;
$divNames = $divisionOptions();

// ---------- save / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);

    if (($_POST['op'] ?? '') === 'delete') {
        if (!empty($cfg['no_delete'])) {
            redirect($self);
        }
        $row = q_row("SELECT * FROM `$t` WHERE id = ?", [$id]);
        if ($row) {
            try {
                q("DELETE FROM `$t` WHERE id = ?", [$id]);
            } catch (PDOException) {
                flash('This cannot be deleted because other records use it.', 'err');
                redirect($self);
            }
            log_action(ucfirst($cfg['one']) . ' deleted', (string)($row['name'] ?? $row['title'] ?? $row['city'] ?? $row['description'] ?? $row['log_date'] ?? $id));
            if (isset($row['image'])) {
                delete_upload($row['image']);
            }
            flash(ucfirst($cfg['one']) . ' deleted.');
        }
        redirect($self);
    }

    $old = $id ? q_row("SELECT * FROM `$t` WHERE id = ?", [$id]) : null;
    if ($id && !$old) {
        redirect($self);
    }
    $vals = [];
    $errors = [];
    $newUpload = null;
    foreach ($cfg['fields'] as $name => $f) {
        [$label, $type] = $f;
        switch ($type) {
            case 'checkbox':
                $vals[$name] = isset($_POST[$name]) ? 1 : 0;
                break;
            case 'number':
                $v = trim((string)($_POST[$name] ?? ''));
                $vals[$name] = $v === '' ? ($name === 'sort' ? 0 : null) : (int)$v;
                break;
            case 'decimal':
                $v = trim((string)($_POST[$name] ?? ''));
                $vals[$name] = $v === '' ? null : max(0, min(100, (float)$v));
                break;
            case 'money':
                $v = trim((string)($_POST[$name] ?? ''));
                $vals[$name] = $v === '' ? null : round(max(0, (float)$v), 2);
                break;
            case 'select':
                $v = (string)($_POST[$name] ?? '');
                $opts = ($f['options'])();
                $vals[$name] = $v === '' || !array_key_exists($v, $opts) ? null : $v;
                break;
            case 'image':
                $url = trim((string)($_POST[$name . '_url'] ?? ''));
                try {
                    $newUpload = save_upload($name . '_file');
                } catch (RuntimeException $e) {
                    $errors[] = $e->getMessage();
                }
                if ($newUpload) {
                    $vals[$name] = $newUpload;
                } elseif (isset($_POST[$name . '_remove'])) {
                    $vals[$name] = null;
                } elseif ($url !== '' && ($old[$name] ?? '') !== $url) {
                    if (!preg_match('~^(https?://|img/|uploads/)~i', $url)) {
                        $errors[] = 'The photo link must start with https://';
                    }
                    $vals[$name] = mb_substr($url, 0, 255);
                } else {
                    $vals[$name] = $old[$name] ?? null;
                }
                break;
            case 'date':
                $vals[$name] = valid_date(trim((string)($_POST[$name] ?? ''))) ?: null;
                break;
            case 'link':
                $v = mb_substr(trim((string)($_POST[$name] ?? '')), 0, $f['max'] ?? 255);
                if ($v !== '' && !preg_match('~^https?://~i', $v)) {
                    $errors[] = 'The link must start with https://';
                }
                $vals[$name] = $v === '' ? null : $v;
                break;
            default: // text, textarea
                $vals[$name] = mb_substr(trim((string)($_POST[$name] ?? '')), 0, $f['max'] ?? 5000);
                if ($vals[$name] === '' && empty($f['required'])) {
                    $vals[$name] = null;
                }
        }
        if (!empty($f['required']) && ($vals[$name] === null || $vals[$name] === '')) {
            $errors[] = $label . ' is required.';
        }
    }
    if ($errors) {
        if ($newUpload) {
            delete_upload($newUpload);
        }
        flash(implode(' ', $errors), 'err');
        redirect($self . '&' . ($id ? 'edit=' . $id : 'add=1'));
    }
    try {
        if ($id) {
            $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($vals)));
            q("UPDATE `$t` SET $set WHERE id = ?", [...array_values($vals), $id]);
            if (isset($old['image']) && $old['image'] !== ($vals['image'] ?? null)) {
                delete_upload($old['image']);
            }
            log_action(ucfirst($cfg['one']) . ' changed', (string)($vals['name'] ?? $vals['title'] ?? $vals['city'] ?? $vals['description'] ?? $vals['log_date'] ?? ''));
            flash(ucfirst($cfg['one']) . ' saved.');
        } else {
            $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($vals)));
            q("INSERT INTO `$t` ($cols) VALUES (" . implode(', ', array_fill(0, count($vals), '?')) . ')', array_values($vals));
            log_action('New ' . $cfg['one'], (string)($vals['name'] ?? $vals['title'] ?? $vals['city'] ?? $vals['description'] ?? $vals['log_date'] ?? ''));
            flash('New ' . $cfg['one'] . ' added.');
        }
    } catch (PDOException $e) {
        if ($newUpload) {
            delete_upload($newUpload);
        }
        flash((int)($e->errorInfo[1] ?? 0) === 1062 ? 'This already exists.' : 'Could not save: ' . $e->getMessage(), 'err');
        redirect($self . '&' . ($id ? 'edit=' . $id : 'add=1'));
    }
    redirect($self);
}

// ---------- page ----------
$editId = (int)($_GET['edit'] ?? 0);
$adding = isset($_GET['add']) && empty($cfg['no_add']);
$row = $editId ? q_row("SELECT * FROM `$t` WHERE id = ?", [$editId]) : null;
$term = trim((string)($_GET['q'] ?? ''));
$where = '';
$params = [];
if ($term !== '' && !empty($cfg['search'])) {
    $where = ' WHERE ' . implode(' OR ', array_map(fn($c) => "`$c` LIKE ?", $cfg['search']));
    $params = array_fill(0, count($cfg['search']), '%' . $term . '%');
}
$rows = q_all("SELECT * FROM `$t`$where ORDER BY {$cfg['order']}" . (isset($cfg['limit']) ? ' LIMIT ' . $cfg['limit'] : ''), $params);

admin_header($cfg['title'], $t);

if ($row || $adding):
    $r = $row ?? [];
    ?>
    <div class="card">
        <h2><?= $row ? 'Edit: ' . h($row['name'] ?? $row['title'] ?? $row['city'] ?? '') : 'New ' . h($cfg['one']) ?></h2>
        <form method="post" action="<?= h($self) ?>" enctype="multipart/form-data" class="form">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($row['id'] ?? 0) ?>">
            <?php foreach ($cfg['fields'] as $name => $f): [$label, $type] = $f; $val = $r[$name] ?? ($f['default'] ?? ''); $full = !empty($f['full']) ? ' full' : ''; ?>
                <?php if ($type === 'checkbox'): ?>
                    <label class="check<?= $full ?>"><input type="checkbox" name="<?= h($name) ?>" value="1" <?= (int)$val ? 'checked' : '' ?>> <?= h($label) ?></label>
                <?php elseif ($type === 'select'): ?>
                    <label class="field<?= $full ?>"><?= h($label) ?><?= !empty($f['required']) ? ' *' : '' ?>
                        <select name="<?= h($name) ?>"<?= !empty($f['required']) ? ' required' : '' ?>>
                            <?php if (!empty($f['required'])): ?><option value="">— Choose —</option><?php endif; ?>
                            <?php foreach (($f['options'])() as $k => $lbl): ?><option value="<?= h($k) ?>" <?= (string)$k === (string)$val ? 'selected' : '' ?>><?= h($lbl) ?></option><?php endforeach; ?>
                        </select></label>
                <?php elseif ($type === 'textarea'): ?>
                    <label class="field<?= $full ?>"><?= h($label) ?><textarea name="<?= h($name) ?>" rows="4"><?= h($val) ?></textarea></label>
                <?php elseif ($type === 'image'): ?>
                    <div class="field<?= $full ?>"><?= h($label) ?>
                        <div style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap">
                            <?php if ($val): ?><img class="preview" src="<?= h(img_src($val, '../')) ?>" alt=""><?php endif; ?>
                            <div style="display:grid;gap:8px;flex:1;min-width:240px">
                                <input type="file" name="<?= h($name) ?>_file" accept="image/jpeg,image/png,image/webp,image/gif">
                                <small>Upload a photo (JPG, PNG, WEBP · max 3 MB) — or enter a link:</small>
                                <input name="<?= h($name) ?>_url" value="<?= h($val) ?>" placeholder="https://…">
                                <?php if ($val): ?><label class="check" style="font-weight:600"><input type="checkbox" name="<?= h($name) ?>_remove" value="1"> Remove the photo</label><?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <label class="field<?= $full ?>"><?= h($label) ?><?= !empty($f['required']) ? ' *' : '' ?>
                        <input <?= in_array($type, ['number', 'decimal', 'money'], true) ? 'type="number" min="0" step="' . ($type === 'number' ? '1' : '0.01') . '"' : ($type === 'date' ? 'type="date"' : 'type="text"') ?> name="<?= h($name) ?>" value="<?= h($val) ?>"<?= isset($f['max']) ? ' maxlength="' . (int)$f['max'] . '"' : '' ?><?= !empty($f['required']) ? ' required' : '' ?>>
                        <?php if (!empty($f['hint'])): ?><small><?= h($f['hint']) ?></small><?php endif; ?></label>
                <?php endif; ?>
            <?php endforeach; ?>
            <div class="full" style="display:flex;gap:10px"><button class="btn">💾 Save</button><a class="btn light" href="<?= h($self) ?>">Cancel</a></div>
        </form>
    </div>
<?php endif; ?>

<div class="card">
    <div class="bar">
        <?php if (!empty($cfg['search'])): ?>
            <form method="get" style="display:flex;gap:8px"><input type="hidden" name="t" value="<?= h($t) ?>"><input type="search" name="q" value="<?= h($term) ?>" placeholder="Search…"><button class="btn light sm">Search</button></form>
        <?php endif; ?>
        <span class="muted"><?= count($rows) ?> <?= h($cfg['one']) ?><?= count($rows) === 1 ? '' : 's' ?></span>
        <span class="sp"></span>
        <?php if (empty($cfg['no_add'])): ?><a class="btn" href="<?= h($self) ?>&add=1">＋ New <?= h($cfg['one']) ?></a><?php endif; ?>
    </div>
    <div style="overflow-x:auto">
        <table>
            <thead><tr><?php foreach ($cfg['list'] as $label): ?><th><?= h($label) ?></th><?php endforeach; ?><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $x): ?>
                <tr>
                    <?php foreach ($cfg['list'] as $col => $label): $v = $x[$col] ?? null; ?>
                        <td>
                            <?php if ($col === 'image'): ?>
                                <?php if ($v): ?><img class="thumb" src="<?= h(img_src($v, '../')) ?>" alt="" onerror="this.style.visibility='hidden'"><?php else: ?><span class="muted">—</span><?php endif; ?>
                            <?php elseif ($col === 'division_id'): ?>
                                <span class="badge <?= (int)$v === 2 ? 'amber' : 'green' ?>"><?= h($divNames[$v] ?? '—') ?></span>
                            <?php elseif ($col === 'active'): ?>
                                <?= (int)$v ? '<span class="badge green">Yes</span>' : '<span class="badge red">No</span>' ?>
                            <?php elseif ($col === 'amount'): ?>
                                <strong><?= money($v) ?></strong>
                            <?php elseif (in_array($col, ['kwh', 'fuel_litres'], true)): ?>
                                <?= $v === null ? '<span class="muted">—</span>' : units($v) ?>
                            <?php elseif (in_array($col, ['spent_on', 'log_date', 'news_date'], true)): ?>
                                <?= d($v) ?>
                            <?php elseif ($col === 'price'): ?>
                                <?= $v === null ? '<span class="muted">—</span>' : '<strong>' . money($v) . '</strong>' . ($x['unit'] ? '<div class="muted" style="font-size:12px">/ ' . h($x['unit']) . '</div>' : '') ?>
                            <?php elseif (in_array($col, ['name', 'title', 'city'], true)): ?>
                                <strong><?= h($v) ?></strong><?php if ($col === 'name' && !empty($x['note'])): ?><div class="muted" style="font-size:12.5px"><?= h($x['note']) ?></div><?php endif; ?>
                            <?php else: ?>
                                <?= $v === null || $v === '' ? '<span class="muted">—</span>' : h(mb_strimwidth((string)$v, 0, 90, '…')) ?>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                    <td class="actions">
                        <a class="btn light sm" href="<?= h($self) ?>&edit=<?= (int)$x['id'] ?>">✏️ Edit</a>
                        <?php if (empty($cfg['no_delete'])): ?>
                            <form method="post" action="<?= h($self) ?>" data-confirm="Are you sure you want to delete this?">
                                <?= csrf_field() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                                <button class="btn danger sm">🗑</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="<?= count($cfg['list']) + 1 ?>" class="muted" style="text-align:center;padding:30px">Nothing found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php admin_footer();
