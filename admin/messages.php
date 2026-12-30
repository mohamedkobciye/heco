<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    switch ($_POST['op'] ?? '') {
        case 'read':
            q('UPDATE messages SET is_read = 1 - is_read WHERE id = ?', [$id]);
            break;
        case 'delete':
            q('DELETE FROM messages WHERE id = ?', [$id]);
            flash('The message has been deleted.');
            break;
        case 'read_all':
            q('UPDATE messages SET is_read = 1');
            flash('All messages marked as read.');
            break;
    }
    redirect('messages.php');
}
$rows = q_all('SELECT * FROM messages ORDER BY is_read, id DESC');

admin_header('Messages', 'messages');
?>
<div class="card">
    <div class="bar">
        <span class="muted"><?= count($rows) ?> messages</span><span class="sp"></span>
        <?php if ($rows): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="read_all"><button class="btn light sm">✔ Mark all as read</button></form><?php endif; ?>
    </div>
    <?php foreach ($rows as $m): ?>
        <div class="card msg <?= $m['is_read'] ? '' : 'new' ?>" style="margin-bottom:12px">
            <div class="bar" style="margin:0 0 6px">
                <strong><?= h($m['name']) ?></strong>
                <?php if (!$m['is_read']): ?><span class="badge green">New</span><?php endif; ?>
                <span class="muted" style="font-size:13px"><?= h(date('d M Y, H:i', strtotime($m['created_at']))) ?></span>
                <span class="sp"></span>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="read"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn light sm"><?= $m['is_read'] ? 'Mark as unread' : '✔ Mark as read' ?></button></form>
                <form method="post" data-confirm="Delete this message?"><?= csrf_field() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn danger sm">🗑</button></form>
            </div>
            <div class="muted" style="font-size:13.5px;margin-bottom:8px">
                <?php if ($m['phone']): ?>📞 <a href="tel:<?= h($m['phone']) ?>"><?= h($m['phone']) ?></a> &nbsp;<?php endif; ?>
                <?php if ($m['email']): ?>✉️ <a href="mailto:<?= h($m['email']) ?>"><?= h($m['email']) ?></a><?php endif; ?>
            </div>
            <div style="white-space:pre-wrap"><?= h($m['message']) ?></div>
        </div>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="muted">No messages yet. Messages are sent from the “Contact” section of the website.</p><?php endif; ?>
</div>
<?php admin_footer();
