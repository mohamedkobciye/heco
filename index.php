<?php
declare(strict_types=1);

/* HECO student project — public website (data from MySQL). */
require __DIR__ . '/config/config.php';

// ---------- contact form ----------
$sent = null;
$formErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'contact') {
    csrf_check();
    $name = post('name', 120);
    $phone = post('phone', 50);
    $email = post('email', 150);
    $msg = post('message', 3000);
    if (post('website') !== '') {            // spam trap (hidden field)
        redirect('index.php#contact');
    }
    if ($name === '' || $msg === '') {
        $formErr = 'Please enter your name and message.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $formErr = 'The email address is not valid.';
    } elseif (($_SESSION['last_msg'] ?? 0) > time() - 30) {
        $formErr = 'Please wait a few seconds before sending another message.';
    } else {
        q('INSERT INTO messages (name, phone, email, message, ip) VALUES (?, ?, ?, ?, ?)',
            [$name, $phone ?: null, $email ?: null, $msg, $_SERVER['REMOTE_ADDR'] ?? null]);
        $_SESSION['last_msg'] = time();
        flash('Thank you! Your message has been received.');
        redirect('index.php#contact');
    }
}
$flash = flash();

// ---------- data ----------
$divisions = q_all('SELECT * FROM divisions ORDER BY id');
$areas = [];
foreach (q_all('SELECT * FROM branches ORDER BY division_id, sort, city') as $b) {
    $areas[(int)$b['division_id']][] = $b;
}
$products = q_all('SELECT p.*, d.slug FROM products p JOIN divisions d ON d.id = p.division_id WHERE p.active = 1 ORDER BY p.sort, p.id');
$services = array_values(array_filter($products, fn($p) => $p['slug'] === 'supply'));
$energy = array_values(array_filter($products, fn($p) => $p['slug'] === 'power'));
$departments = q_all('SELECT * FROM departments ORDER BY sort, id');
$challenges = q_all('SELECT * FROM challenges ORDER BY sort, id');
$milestones = q_all('SELECT * FROM milestones ORDER BY sort, id');
$news = q_all('SELECT * FROM news ORDER BY news_date DESC, id DESC LIMIT 3');
$sources = q_all('SELECT * FROM sources ORDER BY sort, id');
$facebook = setting('facebook');
$name = setting('site_name', 'HECO');
$cats = array_values(array_unique(array_filter(array_column($services, 'category'))));
$num = fn(string $k) => (float)str_replace(',', '', setting($k, '0'));
$dec = fn(float $n) => floor($n) === $n ? 0 : 1;
$safe = fn(?string $u) => preg_match('~^https?://~i', (string)$u) ? $u : '#';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= h($name) ?>, Horn Electricity Company — Student Project</title>
<meta name="description" content="A student presentation about HECO, the electricity company in Burco: how power is made, delivered and billed. Not the official website.">
<link rel="icon" type="image/png" href="img/heco-icon.png">
<link rel="stylesheet" href="assets/site.css?v=6">
<script>document.documentElement.classList.add('js')</script>
</head>
<body>

<div class="notice">🎓 Student project about Horn Electricity Company. <strong>This is not the official website.</strong><?php if ($facebook): ?> The company's own page is on <a href="<?= h($safe($facebook)) ?>" target="_blank" rel="noopener">Facebook</a>.<?php endif; ?></div>

<nav id="nav">
  <div class="wrap nav-in">
    <a href="#top" class="brand"><img class="brand-logo" src="img/heco-logo.png" alt=""><span><?= h($name) ?><small>Student project</small></span></a>
    <div class="nav-links" id="links">
      <a href="#company">Company</a>
      <a href="#energy">Energy</a>
      <a href="#services">Services</a>
      <a href="#network">Network</a>
      <a href="#history">History</a>
      <a href="#news">News</a>
      <a href="#challenges">Challenges</a>
      <a href="#contact">Contact</a>
      <a href="my-account.php" class="only-menu">My account</a>
    </div>
    <a href="my-account.php" class="btn btn-dark nav-cta">My account</a>
    <button class="menu-btn" aria-label="Menu" onclick="document.getElementById('links').classList.toggle('open')">☰</button>
  </div>
</nav>

<header class="hero" id="top">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap hero-grid">
    <div class="rv">
      <span class="eyebrow"><?= h(setting('hero_eyebrow')) ?></span>
      <h1><?= h(setting('hero_title')) ?> <em><?= h(setting('hero_title_accent')) ?></em></h1>
      <p><?= h(setting('hero_text')) ?></p>
      <div class="hero-actions">
        <a href="#network" class="btn btn-dark">See how it works</a>
        <a href="#energy" class="btn btn-ghost">Where the power comes from</a>
      </div>
    </div>
    <div class="hero-visual rv">
      <div class="ph ph-a"><img src="img/burco-night.svg" alt="Illustration of a city at night with lit windows and power lines"></div>
      <div class="ph ph-b"><img src="img/meter.svg" alt="Illustration of an electricity meter"></div>
      <div class="float f1"><span class="dot">🏠</span><div><strong><?= number_format($num('stat_customers')) ?></strong>customers (2016)</div></div>
      <div class="float f2"><span class="dot">⚡</span><div><strong><?= (int)min(array_column($divisions, 'founded') ?: [2014]) ?></strong>year founded</div></div>
    </div>
  </div>
</header>

<div class="wrap">
  <div class="stats rv">
    <?php foreach ([['stat_capacity', 'MW', 'Power capacity'], ['stat_customers', '', 'Customers'], ['stat_employees', '', 'Employees'], ['stat_solar', 'MW', 'Solar power']] as [$k, $unit, $label]): $n = $num($k); ?>
    <div class="stat"><b><span data-count="<?= $n ?>" data-dec="<?= $dec($n) ?>" style="color:inherit;font-size:inherit"><?= number_format($n, $dec($n)) ?></span><?= $unit ? '<small>' . $unit . '</small>' : '' ?></b><span><?= $label ?></span></div>
    <?php endforeach; ?>
  </div>
  <p class="stat-note"><?= h(setting('stat_note')) ?></p>
</div>

<div class="brands rv" aria-hidden="true">
  <div class="brands-track">
    <?php foreach ([0, 1] as $copy): foreach ($products as $p): if ($p['image']): ?>
      <img src="<?= h(img_src($p['image'])) ?>" alt="" loading="lazy">
    <?php endif; endforeach; endforeach; ?>
  </div>
</div>

<!-- COMPANY -->
<section id="company">
  <div class="wrap">
    <div class="sec-head rv">
      <div><span class="eyebrow">The company</span><h2>Two jobs, one network</h2></div>
      <p class="lead">One side makes the electricity. The other brings it to customers and looks after them.</p>
    </div>
    <div class="div-grid">
      <?php foreach ($divisions as $d): ?>
        <article class="division <?= h($d['slug']) ?> rv">
          <div class="img">
            <?php if ($d['image']): ?><img src="<?= h(img_src($d['image'])) ?>" alt="<?= h($d['name']) ?>"><?php endif; ?>
            <span class="tag"><?= h($d['icon'] . ' ' . $d['name']) ?></span>
          </div>
          <div class="body">
            <h3><?= h($d['title']) ?></h3>
            <p><?= h($d['description']) ?></p>
            <div class="chips"><?php foreach ($d['slug'] === 'power' ? array_column($energy, 'name') : array_column($services, 'name') as $n): ?><span class="chip"><?= h($n) ?></span><?php endforeach; ?></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ENERGY -->
<section id="energy" style="background:#fff">
  <div class="wrap">
    <div class="sec-head rv">
      <div><span class="eyebrow">Energy</span><h2>Where the power comes from</h2></div>
      <p class="lead">HECO runs a hybrid system: diesel generators and solar panels working together.</p>
    </div>
    <div class="sources3">
      <?php foreach ($energy as $p): ?>
        <article class="pod rv"><?php if ($p['image']): ?><img src="<?= h(img_src($p['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
          <div><?php if ($p['category']): ?><span class="cat"><?= h($p['category']) ?></span><?php endif; ?><h3><?= h($p['name']) ?></h3><p><?= h($p['note']) ?></p></div></article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- SERVICES -->
<section id="services">
  <div class="wrap">
    <div class="sec-head rv">
      <div><span class="eyebrow">Services</span><h2>What customers get</h2></div>
      <div class="filters" id="filters">
        <button class="on" data-f="all">All</button>
        <?php foreach ($cats as $c): ?><button data-f="<?= h($c) ?>"><?= h($c) ?></button><?php endforeach; ?>
      </div>
    </div>
    <div class="p-grid">
      <?php foreach ($services as $p): $src = img_src($p['image']); ?>
        <article class="prod<?= $src ? '' : ' noimg' ?>" data-g="<?= h($p['category']) ?>">
          <div class="pi">
            <?php if ($src): ?><img loading="lazy" src="<?= h($src) ?>" alt=""><?php endif; ?>
            <div class="fb" style="background:linear-gradient(135deg,#3F56A8,#17204A)"><?= h($p['name']) ?></div>
          </div>
          <div class="pb"><h4><?= h($p['name']) ?></h4><small><?= h($p['note']) ?></small></div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- NETWORK -->
<section id="network" style="background:#fff">
  <div class="wrap">
    <div class="sec-head rv">
      <div><span class="eyebrow">Network</span><h2>From the generator to your lamp</h2></div>
      <p class="lead"><?= h(setting('network_text')) ?></p>
    </div>
    <div class="flow">
      <div class="step rv"><h4>Make it</h4><p>Generators and solar panels produce the electricity.</p></div>
      <div class="step rv"><h4>Move it</h4><p>Main lines carry it across the city at high voltage.</p></div>
      <div class="step rv"><h4>Lower it</h4><p>Transformers on the poles bring the voltage down to a safe level.</p></div>
      <div class="step rv"><h4>Measure it</h4><p>A meter counts the units, and the bill is made from them.</p></div>
    </div>
    <div class="day rv">
      <div><span class="eyebrow" style="color:#FFC94A">One day in Burco</span><h2>The busiest hours come after sunset</h2><p><?= h(setting('peak_text')) ?></p></div>
      <div>
        <div class="hours" role="img" aria-label="24 hours of a day. Solar panels work roughly from 7 am to 5 pm. Demand is highest from 7 to 9 pm."><?php for ($i = 0; $i < 24; $i++): ?><i class="<?= $i === 19 || $i === 20 ? 'peak' : ($i >= 7 && $i < 17 ? 'sun' : '') ?>"></i><?php endfor; ?></div>
        <div class="hours-l"><span>Midnight</span><span>6 am</span><span>Noon</span><span>6 pm</span><span>Midnight</span></div>
        <div class="key"><span><i style="background:#FFC94A"></i>Useful sunlight, roughly</span><span><i style="background:#E4343B"></i>Highest demand</span></div>
      </div>
    </div>
    <div class="two" style="margin-top:24px">
      <div class="panel rv" style="background:var(--bg)">
        <h3>Areas of work</h3><p>The main jobs in an electricity company.</p>
        <div class="dept-grid"><?php foreach ($departments as $d): ?><div class="dept" style="background:#fff"><span class="ic"><?= h($d['icon']) ?></span><?= h($d['name']) ?></div><?php endforeach; ?></div>
      </div>
      <div class="panel rv" style="background:var(--bg)">
        <h3>Where it works</h3><p>HECO serves the city of <?= h(setting('hq', 'Burco')) ?>. These areas were named in a recent notice, together with the head office.</p>
        <div class="chips supply" style="margin-top:18px"><?php foreach ($areas[1] ?? [] as $a): ?><span class="chip" style="background:#fff"><?= h($a['city']) ?></span><?php endforeach; ?></div>
      </div>
    </div>
  </div>
</section>

<!-- HISTORY -->
<section id="history">
  <div class="wrap story">
    <div class="rv">
      <span class="eyebrow">History</span>
      <h2 style="margin-bottom:28px">From many small suppliers to one company</h2>
      <div class="ph" style="border-radius:24px;overflow:hidden;box-shadow:var(--shadow)"><img src="img/street-light.svg" alt="Illustration of street lights beside a mosque"></div>
    </div>
    <div class="timeline rv">
      <?php foreach ($milestones as $i => $m): ?>
        <div class="tl<?= $i % 2 ? ' am' : '' ?>"><b><?= h($m['year']) ?></b><p><strong><?= h($m['title']) ?>.</strong> <?= h($m['body']) ?></p></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($news): ?>
<!-- NEWS -->
<section id="news" style="background:#fff">
  <div class="wrap">
    <div class="sec-head rv"><div><span class="eyebrow">News</span><h2>Latest from the company</h2></div><p class="lead">Short English summaries of HECO's own Facebook posts.</p></div>
    <div class="news-grid">
      <?php foreach ($news as $n): ?>
        <article class="news rv"><?php if ($n['news_date']): ?><time datetime="<?= h($n['news_date']) ?>"><?= h(date('j F Y', strtotime($n['news_date']))) ?></time><?php endif; ?>
          <h3><?= h($n['title']) ?></h3><p><?= h($n['body']) ?></p><?php if ($n['link']): ?><a href="<?= h($safe($n['link'])) ?>" target="_blank" rel="noopener">HECO on Facebook</a><?php endif; ?></article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- CHALLENGES -->
<section id="challenges">
  <div class="wrap">
    <div class="challenge rv">
      <div>
        <span class="eyebrow" style="color:#FFC94A">Challenges</span>
        <h2 style="margin:10px 0 14px">What makes it difficult</h2>
        <p><?= h(setting('challenge_intro')) ?></p>
      </div>
      <div>
        <?php foreach ($challenges as $c): ?>
          <div class="ch-item"><span class="ic"><?= h($c['icon']) ?></span><div><b><?= h($c['title']) ?></b><span><?= h($c['body']) ?></span></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- CONTACT -->
<section id="contact" style="padding-top:0">
  <div class="wrap contact">
    <div class="rv">
      <span class="eyebrow">Contact</span>
      <h2 style="margin:10px 0 14px">Have a question?</h2>
      <p class="lead">This form goes to the students on this project. The buttons below show how HECO could take requests online. For a real problem, contact HECO directly.</p>
      <div class="hero-actions" style="margin-top:20px"><a class="btn btn-dark" href="request.php">Report a fault</a><a class="btn btn-ghost" href="request.php?kind=connection">New connection</a></div>
      <dl class="find" style="margin-top:22px">
        <dt>HECO office</dt><dd><?= h(setting('address')) ?></dd>
        <?php if (setting('hours')): ?><dt>Hours</dt><dd><?= h(setting('hours')) ?></dd><?php endif; ?>
        <?php if (setting('phone')): ?><dt>Phone</dt><dd><a href="tel:<?= h(preg_replace('/[^\d+]/', '', setting('phone'))) ?>"><?= h(setting('phone')) ?></a></dd><?php endif; ?>
        <?php if (setting('whatsapp')): ?><dt>WhatsApp</dt><dd><a href="https://wa.me/<?= h(preg_replace('/\D/', '', setting('whatsapp'))) ?>" target="_blank" rel="noopener"><?= h(setting('whatsapp')) ?></a></dd><?php endif; ?>
        <?php if ($facebook): ?><dt>Facebook</dt><dd><a href="<?= h($safe($facebook)) ?>" target="_blank" rel="noopener">HornElectricityCompany</a></dd><?php endif; ?>
      </dl>
    </div>
    <form class="form rv" method="post" action="index.php#contact">
      <?= csrf_field() ?><input type="hidden" name="form" value="contact">
      <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
      <?php if ($flash): ?><div class="alert ok"><?= h($flash['msg']) ?></div><?php endif; ?>
      <?php if ($formErr): ?><div class="alert err"><?= h($formErr) ?></div><?php endif; ?>
      <label>Name *<input name="name" maxlength="120" required value="<?= h($formErr ? ($_POST['name'] ?? '') : '') ?>"></label>
      <div class="row">
        <label>Phone<input name="phone" maxlength="50" value="<?= h($formErr ? ($_POST['phone'] ?? '') : '') ?>"></label>
        <label>Email<input type="email" name="email" maxlength="150" value="<?= h($formErr ? ($_POST['email'] ?? '') : '') ?>"></label>
      </div>
      <label>Message *<textarea name="message" rows="4" maxlength="3000" required><?= h($formErr ? ($_POST['message'] ?? '') : '') ?></textarea></label>
      <button class="btn btn-dark" style="justify-self:start">Send message</button>
    </form>
  </div>
</section>

<?php if ($sources): ?>
<!-- SOURCES -->
<section id="sources" style="background:#fff;padding:64px 0">
  <div class="wrap">
    <h2 style="font-size:28px;margin-bottom:22px">Sources</h2>
    <ul class="src"><?php foreach ($sources as $x): ?><li><a href="<?= h($safe($x['link'])) ?>" target="_blank" rel="noopener"><?= h($x['title']) ?></a><small><?= h($x['used_for']) ?></small></li><?php endforeach; ?></ul>
  </div>
</section>
<?php endif; ?>

<footer style="margin-top:0">
  <div class="wrap">
    <div class="foot">
      <div>
        <a href="#top" class="brand brand-tile"><img class="brand-logo" src="img/heco-logo.png" alt=""><span><?= h($name) ?><small>Horn Electricity Company, Burco</small></span></a>
        <div class="disclaimer">🎓 This is a <strong>student education project</strong>, not the official HECO website. The name and logo belong to HECO. The drawings are illustrations, not photos of the company.</div>
      </div>
      <div>
        <h4>Sections</h4>
        <p style="margin:0;line-height:2"><a href="#company">Company</a><br><a href="#energy">Energy</a><br><a href="#services">Services</a><br><a href="#network">Network</a></p>
      </div>
      <div>
        <h4>More</h4>
        <p style="margin:0;line-height:2"><a href="#history">History</a><br><a href="#sources">Sources</a><br><a href="#contact">Contact</a><br><a href="my-account.php">My account</a><br><a href="admin/">Admin</a></p>
      </div>
    </div>
    <div class="foot-bottom"><span>Student presentation · <?= date('Y') ?></span><span>PHP &amp; MySQL</span></div>
  </div>
</footer>

<script src="assets/site.js?v=3"></script>
</body>
</html>
