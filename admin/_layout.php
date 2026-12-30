<?php
declare(strict_types=1);

require __DIR__ . '/../config/config.php';

function admin_header(string $title, string $active): void
{
    $u = current_user();
    $unread = (int)q_val('SELECT COUNT(*) FROM messages WHERE is_read = 0');
    $openT = (int)q_val("SELECT COUNT(*) FROM tickets WHERE status = 'new'");
    // group => key => [href, icon, label, permission]
    $nav = [
        '' => ['index' => ['index.php', '📊', 'Dashboard', '']],
        'Customers and billing' => [
            'customers' => ['customers.php', '👤', 'Customers', 'customers'],
            'readings' => ['readings.php', '🔢', 'Meter readings', 'billing'],
            'bills' => ['bills.php', '🧾', 'Bills', 'billing'],
            'payments' => ['payments.php', '💵', 'Payments', 'billing'],
            'arrears' => ['arrears.php', '⏰', 'Unpaid accounts', 'billing'],
            'sales' => ['sales.php', '🛒', 'Service sales', 'billing'],
            'tickets' => ['tickets.php', '🛠️', 'Requests', 'requests'],
        ],
        'Money and power' => [
            'reports' => ['reports.php', '📈', 'Reports', 'reports'],
            'expenses' => ['crud.php?t=expenses', '📤', 'Expenses', 'admin'],
            'power_log' => ['crud.php?t=power_log', '⚡', 'Power log', 'admin'],
            'tariffs' => ['tariffs.php', '🏷️', 'Prices', 'admin'],
        ],
        'Company' => [
            'staff' => ['staff.php', '👥', 'Staff', 'admin'],
            'departments' => ['crud.php?t=departments', '🏢', 'Departments', 'admin'],
            'branches' => ['crud.php?t=branches', '📍', 'Areas', 'admin'],
            'products' => ['crud.php?t=products', '💡', 'Services', 'admin'],
        ],
        'Website' => [
            'messages' => ['messages.php', '✉️', 'Messages', 'admin'],
            'settings' => ['settings.php', '⚙️', 'Site content', 'admin'],
            'divisions' => ['crud.php?t=divisions', '🔌', 'Divisions', 'admin'],
            'news' => ['crud.php?t=news', '📰', 'News', 'admin'],
            'milestones' => ['crud.php?t=milestones', '🕰️', 'History', 'admin'],
            'challenges' => ['crud.php?t=challenges', '⚠️', 'Challenges', 'admin'],
            'sources' => ['crud.php?t=sources', '🔎', 'Sources', 'admin'],
        ],
        'System' => [
            'activity' => ['activity.php', '📜', 'Activity', 'admin'],
            'users' => ['users.php', '🔐', 'Users', 'admin'],
            'account' => ['account.php', '🔑', 'My password', ''],
        ],
    ];
    $f = flash();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($title) ?> · HECO Admin</title>
<link rel="icon" type="image/png" href="../img/heco-icon.png">
<link rel="stylesheet" href="admin.css?v=5">
</head>
<body>
<aside class="side" id="side">
  <a class="logo" href="index.php"><img src="../img/heco-logo.png" alt="HECO"><small>Admin</small></a>
  <nav>
    <?php foreach ($nav as $group => $items): $items = array_filter($items, fn($i) => $i[3] === '' || can($i[3])); if (!$items) continue; ?>
      <?php if ($group): ?><span class="nav-sep"><?= h($group) ?></span><?php endif; ?>
      <?php foreach ($items as $k => [$href, $ico, $label]): $n = ['messages' => $unread, 'tickets' => $openT][$k] ?? 0; ?>
      <a href="<?= h($href) ?>" class="<?= $k === $active ? 'on' : '' ?>"><span><?= $ico ?></span><?= h($label) ?><?php if ($n): ?><em><?= $n ?></em><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <a class="view" href="../" target="_blank">🌐 View website</a>
</aside>
<main class="main">
  <header class="top">
    <button class="burger" onclick="document.getElementById('side').classList.toggle('open')" aria-label="Menu">☰</button>
    <h1><?= h($title) ?></h1>
    <div class="who">👤 <?= h($u['name'] ?? '') ?> <span class="badge"><?= h(roles()[$u['role'] ?? ''] ?? '') ?></span> · <a href="logout.php">Log out</a></div>
  </header>
  <?php if ($f): ?><div class="flash <?= h($f['type']) ?>"><?= h($f['msg']) ?></div><?php endif; ?>
    <?php
}

function admin_footer(): void
{
    ?>
</main>
<script>
document.querySelector('.side nav a.on')?.scrollIntoView({block: 'center'});
document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
</script>
</body>
</html>
    <?php
}
