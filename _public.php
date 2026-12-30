<?php
declare(strict_types=1);

/* Shared top and bottom of the customer pages (my-account.php and request.php). */
require __DIR__ . '/config/config.php';

function public_header(string $title): void
{
    header('Cache-Control: no-store');
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($title) ?> · HECO student project</title>
<link rel="icon" type="image/png" href="img/heco-icon.png">
<link rel="stylesheet" href="assets/site.css?v=6">
</head>
<body>
<div class="notice">🎓 Student project about Horn Electricity Company. <strong>This is not the official website.</strong> Do not enter real account details here.</div>
<nav class="scrolled"><div class="wrap nav-in"><a href="index.php" class="brand"><img class="brand-logo" src="img/heco-logo.png" alt=""><span>HECO<small>Student project</small></span></a>
<div class="nav-links open-always"><a href="my-account.php">My account</a><a href="request.php">Requests</a><a href="index.php">Website</a></div></div></nav>
<main class="wrap page">
    <?php
}

function public_footer(): void
{
    echo '</main></body></html>';
}

/** Limits guessing: at most 8 wrong tries from one address in 15 minutes. */
function too_many_tries(): bool
{
    q('DELETE FROM lookup_fails WHERE tried_at < ?', [date('Y-m-d H:i:s', time() - 900)]);
    return (int)q_val('SELECT COUNT(*) FROM lookup_fails WHERE ip = ?', [$_SERVER['REMOTE_ADDR'] ?? '']) >= 8;
}

function wrong_try(): void
{
    q('INSERT INTO lookup_fails (ip, tried_at) VALUES (?, ?)', [$_SERVER['REMOTE_ADDR'] ?? '', date('Y-m-d H:i:s')]);
}
