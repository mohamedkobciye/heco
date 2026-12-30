<?php
declare(strict_types=1);

/* Anyone can report a fault, ask for a connection or complain, then follow the request by its number. */
require __DIR__ . '/_public.php';
$kinds = ticket_kinds();
$areas = area_list();
$err = '';
$track = null;
$s = $_SESSION['customer'] ?? null;
$me = $s && $s['until'] > time() ? q_row('SELECT * FROM customers WHERE id = ?', [$s['id']]) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['op'] ?? '') === 'track') {
        if (too_many_tries()) {
            $err = 'Too many wrong tries. Please wait 15 minutes.';
        } else {
            $t = q_row('SELECT * FROM tickets WHERE ticket_no = ?', [strtoupper(post('ticket', 20))]);
            $phone = digits(post('phone', 40));
            if ($t && strlen($phone) >= 7 && digits($t['phone']) === $phone) {
                $track = $t;
            } else {
                wrong_try();
                $err = 'No request matches this number and phone.';
            }
        }
    } else {
        if (post('website') !== '') { // spam trap (hidden field)
            redirect('request.php');
        }
        $name = $me['full_name'] ?? post('name', 120);
        $phone = post('phone', 40);
        $msg = post('message', 3000);
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        if ($name === '' || strlen(digits($phone)) < 7 || $msg === '') {
            $err = 'Please enter your name, a phone number and what happened.';
        } elseif ((int)q_val("SELECT COUNT(*) FROM tickets WHERE ip = ? AND source = 'web' AND created_at > NOW() - INTERVAL 1 HOUR", [$ip]) >= 5) {
            $err = 'You already sent several requests. Please wait an hour.';
        } else {
            $no = make_ticket(['kind' => isset($kinds[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'fault', 'customer_id' => $me['id'] ?? null, 'name' => $name, 'phone' => $phone, 'area_id' => isset($areas[(int)($_POST['area_id'] ?? 0)]) ? (int)$_POST['area_id'] : null,
                'address' => post('address', 200) ?: null, 'message' => $msg, 'source' => 'web', 'ip' => $ip]);
            flash("Thank you. Your request number is $no. Keep it to follow the request.");
            redirect('request.php');
        }
    }
}
$f = flash();
$old = fn(string $k) => h($err && ($_POST['op'] ?? '') !== 'track' ? ($_POST[$k] ?? '') : '');
public_header('Requests');
?>
<h1>How can we help?</h1><p class="lead">Report a power fault, ask for a new connection, or send a complaint.</p>
<p class="hint" style="margin-bottom:20px">This is a demo. HECO does not receive these requests. For a real fault or emergency, contact HECO directly.</p>
<?php if ($f): ?><div class="alert ok"><?= h($f['msg']) ?></div><?php endif; ?><?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
<?php if ($track): $st = ticket_statuses()[$track['status']]; ?><div class="due"><span><?= h($track['ticket_no']) ?>, <?= h($kinds[$track['kind']]) ?>, sent <?= d($track['created_at']) ?></span><b><?= h($st[0]) ?></b></div><?php endif; ?>
<div class="contact" style="margin-top:24px"><form class="form" method="post"><h2>New request</h2><?= csrf_field() ?><input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
    <label>What is it about?<select name="kind"><?= options($kinds, $_GET['kind'] ?? $_POST['kind'] ?? '') ?></select></label>
    <div class="row"><label>Name<input name="name" required maxlength="120" <?= $me ? 'readonly' : '' ?> value="<?= $me ? h($me['full_name']) : $old('name') ?>"></label><label>Phone<input name="phone" required maxlength="40" inputmode="tel" value="<?= $old('phone') ?: h($me['phone'] ?? '') ?>"></label></div>
    <div class="row"><label>Area<select name="area_id"><?= options($areas, $_POST['area_id'] ?? $me['area_id'] ?? '', '— Choose —') ?></select></label><label>Address<input name="address" maxlength="200" value="<?= $old('address') ?: h($me['address'] ?? '') ?>"></label></div>
    <label>What happened?<textarea name="message" rows="5" required maxlength="3000"><?= $old('message') ?></textarea></label><button class="btn btn-dark" style="justify-self:start">Send request</button></form>
<form class="form" method="post"><h2>Follow a request</h2><?= csrf_field() ?><input type="hidden" name="op" value="track"><label>Request number<input name="ticket" required maxlength="20" placeholder="REQ-00001"></label><label>Phone<input name="phone" required maxlength="40" inputmode="tel"></label><button class="btn btn-ghost" style="justify-self:start">Check status</button></form></div>
<?php public_footer();
