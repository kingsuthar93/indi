<?php
declare(strict_types=1);

$__cfg = __DIR__ . '/config.php';
if (!is_file($__cfg)) {
    http_response_code(503);
    exit('Setup needed: copy app/config.sample.php to app/config.php and fill it in.');
}
$CFG = require $__cfg;
date_default_timezone_set('Asia/Kolkata');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

function cfg(string $key, $default = null)
{
    global $CFG;
    $v = $CFG;
    foreach (explode('.', $key) as $part) {
        if (!is_array($v) || !array_key_exists($part, $v)) return $default;
        $v = $v[$part];
    }
    return $v;
}

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $c = cfg('db');
        $pdo = new PDO($c['dsn'], $c['user'] ?? null, $c['pass'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function is_mysql(): bool { return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }

function q(string $sql, array $args = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}

function installed(): bool
{
    try { q('SELECT 1 FROM admins LIMIT 1'); return true; } catch (Throwable $e) { return false; }
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Rupees with Indian digit grouping: 123456 -> ₹1,23,456 */
function money($n): string
{
    if ($n === null || $n === '') return '—';
    $n = (string)(int)round((float)$n);
    $last = substr($n, -3);
    $rest = substr($n, 0, -3);
    if ($rest !== '' && $rest !== false) $last = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' . $last;
    return '₹' . $last;
}

function slugify(string $s): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? substr($s, 0, 150) : 'item';
}

function url(string $name, array $p = []): string
{
    $b = rtrim((string)cfg('base_url', ''), '/');
    $pretty = (bool)cfg('pretty_urls', true);
    $u = fn($v) => rawurlencode((string)$v);
    switch ($name) {
        case 'home':    return $b . '/';
        case 'product': return $b . ($pretty ? '/p/' . $u($p['slug']) : '/product.php?slug=' . $u($p['slug']));
        case 'best':    return $b . ($pretty ? '/best/' . $u($p['cat']) . '/under-' . (int)$p['under'] : '/best.php?cat=' . $u($p['cat']) . '&under=' . (int)$p['under']);
        case 'compare': return $b . ($pretty ? '/compare/' . $u($p['a']) . '/' . $u($p['b']) : '/compare.php?a=' . $u($p['a']) . '&b=' . $u($p['b']));
        case 'blog':    return $b . (isset($p['slug']) ? ($pretty ? '/blog/' . $u($p['slug']) : '/blog.php?slug=' . $u($p['slug'])) : ($pretty ? '/blog' : '/blog.php'));
        case 'go':      return $b . ($pretty ? '/go/' . (int)$p['id'] . '/' . $u($p['s']) : '/go.php?id=' . (int)$p['id'] . '&s=' . $u($p['s']));
        case 'page':    return $b . '/page.php?p=' . $u($p['p']);
        case 'api':     return $b . '/api.php';
        case 'asset':   return $b . '/assets/' . $p['f'];
        case 'admin':   return $b . '/admin/' . (isset($p['a']) ? '?a=' . $u($p['a']) . (isset($p['id']) ? '&id=' . (int)$p['id'] : '') : '');
    }
    return $b . '/';
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_ok(): bool
{
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf'] ?? '', $sent);
}

/* ---------- products ---------- */

/**
 * Price tracking, price history and price alerts. Amazon.in's Associates rules (Participation Requirements, item 31)
 * forbid these on any site in the programme unless Amazon agrees in writing. Leave this off unless you have that approval.
 */
function tracking(): bool { return (bool)cfg('price_tracking', false); }

/** Both programmes only allow prices that came from their own API, and Amazon allows keeping them for 24 hours at most. */
function fresh_price($price, $checkedAt): ?int
{
    if ($price === null || (int)$price <= 0 || !$checkedAt) return null;
    return strtotime((string)$checkedAt) >= time() - 86400 ? (int)$price : null;
}

/** "as of 4:10 pm" for today, "as of 25 Nov, 4:10 pm" otherwise. Amazon requires this next to every price. */
function as_of(?string $ts): string
{
    if (!$ts) return '';
    $t = strtotime($ts);
    // A built (static) page is read on later days, so it always shows the date too.
    $sameDay = !cfg('static') && date('Y-m-d', $t) === date('Y-m-d');
    return 'as of ' . ($sameDay ? date('g:i a', $t) : date('j M, g:i a', $t));
}

const PRICE_DISCLAIMER = 'Product prices and availability are accurate as of the date/time indicated and are subject to change.';

function shape_product(array $r, array $hist): array
{
    $a = fresh_price($r['amazon_price'], $r['amazon_checked_at'] ?? null);
    $f = fresh_price($r['flipkart_price'], $r['flipkart_checked_at'] ?? null);
    $prices = array_filter([$a, $f], fn($v) => $v !== null);
    $best = $prices ? min($prices) : null;
    $win = null;
    if ($a !== null && $f !== null) $win = $a <= $f ? 'a' : 'f';
    elseif ($a !== null) $win = 'a';
    elseif ($f !== null) $win = 'f';
    $save = ($a !== null && $f !== null) ? abs($a - $f) : 0;
    if (!tracking()) $hist = [];
    elseif ($best !== null && !$hist) $hist = [$best];
    $avg = $hist ? array_sum($hist) / count($hist) : null;
    $low = $hist ? min($hist) : null;
    // A deal score needs at least a week of tracked prices to mean anything.
    $score = null;
    if ($best !== null && count($hist) >= 7 && $avg > 0) {
        $score = max(1, min(10, (int)round(5 + (($avg - $best) / $avg) * 45)));
    }
    return [
        'id' => (int)$r['id'], 'slug' => $r['slug'], 'cat' => $r['cat'], 'name' => $r['name'], 'spec' => (string)$r['spec'],
        'img' => (string)$r['image'], 'a' => $a, 'f' => $f, 'best' => $best, 'win' => $win, 'save' => $save,
        'hist' => array_values($hist), 'days' => count($hist), 'avg' => $avg !== null ? (int)round($avg) : null, 'low' => $low,
        'score' => $score, 'up' => (int)$r['upvotes'], 'checked' => max((string)($a !== null ? $r['amazon_checked_at'] : ''), (string)($f !== null ? $r['flipkart_checked_at'] : '')) ?: null,
        'asOfA' => $a !== null ? as_of($r['amazon_checked_at']) : '', 'asOfF' => $f !== null ? as_of($r['flipkart_checked_at']) : '',
        'asin' => (string)$r['amazon_asin'], 'pid' => (string)$r['flipkart_pid'],
        'goA' => $r['amazon_url'] ? url('go', ['id' => $r['id'], 's' => 'a']) : null,
        'goF' => $r['flipkart_url'] ? url('go', ['id' => $r['id'], 's' => 'f']) : null,
        'url' => url('product', ['slug' => $r['slug']]),
    ];
}

function load_products(bool $activeOnly = true): array
{
    $rows = q('SELECT * FROM products' . ($activeOnly ? ' WHERE active=1' : '') . ' ORDER BY id')->fetchAll();
    if (!$rows) return [];
    $h = [];
    if (tracking()) {
        $since = date('Y-m-d', strtotime('-29 days'));
        foreach (q('SELECT product_id, best_price FROM price_history WHERE day >= ? ORDER BY day', [$since]) as $r) {
            $h[$r['product_id']][] = (int)$r['best_price'];
        }
    }
    return array_map(fn($r) => shape_product($r, $h[$r['id']] ?? []), $rows);
}

function find_product(string $slug): ?array
{
    foreach (load_products() as $p) if ($p['slug'] === $slug) return $p;
    return null;
}

/** One stamped word per deal: [css key, label]. */
function verdict(?int $score): array
{
    if ($score === null) return ['new', 'New'];
    if ($score >= 8) return ['buy', 'Buy now'];
    if ($score >= 5) return ['ok', 'Okay price'];
    return ['wait', 'Wait'];
}

function seal(array $p, bool $big = false): string
{
    if (!tracking()) return '';
    [$k, $label] = verdict($p['score']);
    $title = $p['score'] === null ? 'We need 7 days of prices before we can judge this one' : 'Deal score ' . $p['score'] . ' out of 10';
    return '<span class="seal seal-' . $k . ($big ? ' big' : '') . '" title="' . e($title) . '">' . e($label) . '</span>';
}

/** Where today's price sits between its recent low and high. Left is cheaper. */
function meter(array $p): string
{
    $h = $p['hist'];
    if (count($h) < 2 || $p['best'] === null) return '';
    $lo = min($h); $hi = max($h);
    $pos = $hi === $lo ? 50 : ($p['best'] - $lo) / ($hi - $lo) * 100;
    $pos = round(max(3, min(97, $pos)), 1);
    $label = "Today's price " . money($p['best']) . ". Lowest in {$p['days']} days " . money($lo) . ', highest ' . money($hi) . '.';
    return '<div class="meter" role="img" aria-label="' . e($label) . '"><div class="meter-cap"><span>Today vs last ' . (int)$p['days'] . ' days</span><span>Left is cheaper</span></div>'
        . '<div class="meter-track"><span class="meter-dot" style="left:' . $pos . '%"></span></div>'
        . '<div class="meter-ends"><span>Low ' . money($lo) . '</span><span>High ' . money($hi) . '</span></div></div>';
}

/** Store rows, cheaper store first. Each listed store links out through the affiliate redirect. */
function store_rows(array $p, bool $big = false): string
{
    $order = $p['win'] === 'f' ? ['f', 'a'] : ['a', 'f'];
    $out = '<div class="stores' . ($big ? ' big' : '') . '">';
    foreach ($order as $k) {
        $price = $p[$k];
        $go = $k === 'a' ? $p['goA'] : $p['goF'];
        $won = $p['a'] !== null && $p['f'] !== null && $p['win'] === $k;
        if ($price === null && !$go) continue;
        $cls = 'store-row' . ($won ? ' win' : '') . ($price === null ? ' off' : '');
        $asOf = $k === 'a' ? $p['asOfA'] : $p['asOfF'];
        $inner = '<span class="sn"><span>' . store_name($k) . ($asOf !== '' ? ' <small class="asof">' . e($asOf) . '</small>' : '') . '</span>'
            . ($won && $p['save'] > 0 ? '<em class="cheaper">Cheaper by ' . money($p['save']) . '</em>' : '') . '</span>'
            . '<span class="sp">' . ($price !== null ? money($price) : 'Check price') . '</span>';
        $label = $price !== null ? 'Buy on ' . store_name($k) . ' for ' . money($price) : 'Check the price on ' . store_name($k);
        $out .= $go
            ? '<a class="' . $cls . '" href="' . e($go) . '" target="_blank" rel="nofollow sponsored noopener" aria-label="' . e($label) . '">' . $inner . '</a>'
            : '<div class="' . $cls . '">' . $inner . '</div>';
    }
    return $out . '</div>';
}

function advice(array $p): string
{
    if (!tracking()) {
        if ($p['a'] !== null && $p['f'] !== null) {
            return $p['save'] > 0 ? 'Cheaper on ' . store_name($p['win']) . ' by ' . money($p['save']) . ' right now.' : 'The same price on both stores right now.';
        }
        if ($p['best'] !== null) {
            $other = $p['win'] === 'a' ? 'f' : 'a';
            return ($other === 'a' ? $p['goA'] : $p['goF'])
                ? 'We have a current price from ' . store_name($p['win']) . '. Tap ' . store_name($other) . ' to see its price there.'
                : 'Available on ' . store_name($p['win']) . '.';
        }
        return 'Tap a store to see today\'s price.';
    }
    if ($p['score'] === null) return 'We started tracking this recently. We can judge the price after 7 days.';
    $pc = $p['avg'] ? (int)round(abs(1 - $p['best'] / $p['avg']) * 100) : 0;
    if ($p['score'] >= 8) return "Today's price is {$pc}% below its usual price over the last {$p['days']} days. A good time to buy.";
    if ($p['score'] >= 5) return 'About its usual price. Buy if you need it now, or set an alert if you can wait.';
    return "Today's price is {$pc}% above its usual price over the last {$p['days']} days. Set an alert and wait for a drop.";
}

function store_name(?string $k): string { return $k === 'a' ? 'Amazon' : ($k === 'f' ? 'Flipkart' : ''); }

/** Save today's prices for a product (one row per product per day). */
function record_price(int $id, ?int $a, ?int $f): void
{
    if (!tracking()) return;
    $vals = array_filter([$a, $f], fn($v) => $v !== null && $v > 0);
    if (!$vals) return;
    $best = min($vals);
    $day = date('Y-m-d');
    $row = q('SELECT id FROM price_history WHERE product_id=? AND day=?', [$id, $day])->fetch();
    if ($row) q('UPDATE price_history SET best_price=?, amazon_price=?, flipkart_price=? WHERE id=?', [$best, $a, $f, $row['id']]);
    else q('INSERT INTO price_history (product_id, day, best_price, amazon_price, flipkart_price) VALUES (?,?,?,?,?)', [$id, $day, $best, $a, $f]);
}

/* ---------- small SVG helpers used by server-rendered pages ---------- */

function cat_icon(string $cat): string
{
    $paths = [
        'phones'  => '<rect x="7" y="2" width="10" height="20" rx="2" fill="none"/><path d="M11 18h2" fill="none"/>',
        'earbuds' => '<circle cx="7" cy="8" r="3" fill="none"/><path d="M7 11v7M17 11v7" fill="none"/><circle cx="17" cy="8" r="3" fill="none"/>',
        'watches' => '<rect x="7" y="7" width="10" height="10" rx="3" fill="none"/><path d="M9 7l1-4h4l1 4M9 17l1 4h4l1-4" fill="none"/>',
        'power'   => '<rect x="3" y="8" width="16" height="8" rx="2" fill="none"/><path d="M21 11v2M11.5 9.5l-2 2.5h3l-2 2.5" fill="none"/>',
    ];
    $d = $paths[$cat] ?? '<path d="M3 12V4h8l10 10-8 8z" fill="none"/><circle cx="7.5" cy="8.5" r="1.5" fill="none"/>';
    return '<svg viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

function thumb(array $p): string
{
    if ($p['img'] !== '') return '<span class="ico pic"><img src="' . e($p['img']) . '" alt="" loading="lazy" width="48" height="48"></span>';
    return '<span class="ico">' . cat_icon($p['cat']) . '</span>';
}

function price_chart(array $p): string
{
    $h = $p['hist'];
    if (count($h) < 2) return '<p class="note">The price chart appears once we have tracked this product for two days.</p>';
    $W = 400; $H = 180; $L = 6; $R = 6; $T = 22; $B = 26;
    $mn = min($h); $mx = max($h); $sp = max(1, $mx - $mn); $n = count($h) - 1;
    $X = fn($i) => round($L + $i * ($W - $L - $R) / $n, 1);
    $Y = fn($v) => round($T + ($H - $T - $B) * (1 - ($v - $mn) / $sp), 1);
    $pts = [];
    foreach ($h as $i => $v) $pts[] = $X($i) . ',' . $Y($v);
    $pts = implode(' ', $pts);
    $ya = $Y($p['avg']);
    $label = "{$p['days']}-day price history. High " . money($mx) . ', low ' . money($mn) . ', average ' . money($p['avg']) . ', today ' . money($p['best']) . '.';
    return '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e($label) . '">'
        . '<polygon class="area" points="' . $L . ',' . ($H - $B) . ' ' . $pts . ' ' . ($W - $R) . ',' . ($H - $B) . '"/>'
        . '<line class="avg" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $ya . '" y2="' . $ya . '"/>'
        . '<polyline class="line" points="' . $pts . '"/>'
        . '<circle cx="' . $X($n) . '" cy="' . $Y($p['best']) . '" r="4"/>'
        . '<text x="' . $L . '" y="13">High ' . money($mx) . '</text>'
        . '<text x="' . ($W - $R) . '" y="13" text-anchor="end">Low ' . money($mn) . '</text>'
        . '<text x="' . $L . '" y="' . ($H - 6) . '">' . $p['days'] . ' days ago</text>'
        . '<text x="' . ($W / 2) . '" y="' . ($H - 6) . '" text-anchor="middle">- - avg ' . money($p['avg']) . '</text>'
        . '<text x="' . ($W - $R) . '" y="' . ($H - 6) . '" text-anchor="end">Today</text></svg>';
}

function checked_text(?string $ts): string
{
    return $ts ? 'Price checked ' . date('j M, g:i a', strtotime($ts)) : 'Price not checked yet';
}

/* ---------- layout ---------- */

function svg_icon(string $name): string
{
    $d = [
        'deals'  => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
        'find'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'tools'  => '<path d="M4 4v16h16"/><path d="M8 15l3.5-4 3 3L20 7"/>',
        'guides' => '<path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3z"/><path d="M5 17a3 3 0 0 1 3-3h11"/>',
        'saved'  => '<path d="M7 9a5 5 0 0 1 10 0"/><path class="fillme" d="M4.5 9h15l-2 11h-11z"/>',
        'back'   => '<path d="M15 5l-7 7 7 7"/>',
    ][$name] ?? '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

function page_head(string $title, string $desc = '', array $opt = []): void
{
    $site = cfg('site_name', 'IndiBucket');
    $full = $title === '' ? $site . ' — ' . cfg('tagline', '') : $title . ' | ' . $site;
    $home = url('home');
    $nav = [
        "Today's deals" => $home . '#deals', 'Find my product' => $home . '#finder', 'Price tools' => $home . '#tools',
        'Sales' => $home . '#sales', 'Play' => $home . '#play', 'Guides' => url('blog'),
    ];
    $tabs = [
        'deals' => ['Deals', $home . '#deals'], 'find' => ['Find', $home . '#finder'], 'tools' => ['Tools', $home . '#tools'],
        'guides' => ['Guides', url('blog')], 'saved' => ['Saved', $home . '#bucket'],
    ];
    $active = $opt['tab'] ?? '';
    $body = trim(($opt['body'] ?? '') . (($opt['tabbar'] ?? true) ? '' : ' no-tabbar'));
    ?><!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($full) ?></title>
<?php if ($desc !== ''): ?><meta name="description" content="<?= e($desc) ?>"><?php endif; ?>
<?php if (!empty($opt['canonical'])): ?><link rel="canonical" href="<?= e($opt['canonical']) ?>"><?php endif; ?>
<meta property="og:title" content="<?= e($full) ?>"><meta property="og:site_name" content="<?= e($site) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=Hind:wght@400;500;600&family=DM+Mono:wght@500&display=swap">
<link rel="stylesheet" href="<?= e(url('asset', ['f' => 'style.css'])) ?>?v=2">
</head>
<body<?= $body !== '' ? ' class="' . e($body) . '"' : '' ?>>
<header class="top"><div class="wrap">
  <?php if (!empty($opt['back'])): ?><a class="back" href="<?= e($opt['back'][1]) ?>"><?= svg_icon('back') ?><?= e($opt['back'][0]) ?></a><?php endif; ?>
  <a class="logo" href="<?= e($home) ?>"><span class="logo-mark" aria-hidden="true"></span><span>Indi<b>Bucket</b></span></a>
  <span class="streak" id="streak" hidden></span>
  <nav class="topnav" aria-label="Main">
    <?php foreach ($nav as $label => $href): ?><a href="<?= e($href) ?>"><?= e($label) ?></a><?php endforeach; ?>
    <a href="<?= e($home) ?>#bucket">Saved <span class="num js-count">0</span></a>
  </nav>
</div></header>
<?php if ($opt['tabbar'] ?? true): ?>
<nav class="tabbar" aria-label="Sections">
  <?php foreach ($tabs as $k => [$label, $href]): ?>
  <a href="<?= e($href) ?>" data-tab="<?= $k ?>" aria-current="<?= $active === $k ? 'true' : 'false' ?>"><?= svg_icon($k) ?><span><?= $label ?></span><?php if ($k === 'saved'): ?><span class="tab-badge js-count" data-n="0"></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php
}

function page_foot(array $data = []): void
{
    $data += ['csrf' => csrf(), 'api' => url('api'), 'tracking' => tracking()];
    if (cfg('static')) $data += ['static' => true, 'builtAt' => time()];
    ?>
<footer><div class="wrap">
  <p><strong>Affiliate disclosure.</strong> <?= e(cfg('site_name')) ?> earns a commission from qualifying purchases made through links to Amazon and Flipkart, at no extra cost to you. As an Amazon Associate we earn from qualifying purchases.</p>
  <p id="price-note"><?= e(PRICE_DISCLAIMER) ?> Prices come from the Amazon and Flipkart affiliate programmes. The price on the store's page at the time of purchase applies. <?= e(cfg('site_name')) ?> is not run by or connected to Amazon or Flipkart.</p>
  <p class="foot-links"><a href="<?= e(url('page', ['p' => 'about'])) ?>">About</a><a href="<?= e(url('page', ['p' => 'disclosure'])) ?>">Affiliate disclosure</a><a href="<?= e(url('page', ['p' => 'privacy'])) ?>">Privacy</a><a href="<?= e(url('blog')) ?>">Blog</a></p>
</div></footer>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<canvas id="fx" aria-hidden="true"></canvas>
<script>window.IB = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= e(url('asset', ['f' => 'app.js'])) ?>?v=2" defer></script>
</body>
</html>
<?php
}

function not_found(): void
{
    http_response_code(404);
    page_head('Page not found');
    echo '<main><section class="sec"><div class="wrap"><div class="head"><h1 class="h-page">We could not find that page</h1><p class="sub">The link may be old or the product may have been removed.</p></div><a class="btn btn-rani" href="' . e(url('home')) . '#deals">See today\'s deals</a></div></section></main>';
    page_foot();
    exit;
}

/** Turns simple post text into HTML: "## Heading" lines become headings, blank lines split paragraphs. */
function render_body(string $text): string
{
    $out = '';
    foreach (preg_split('/\R{2,}/', trim($text)) as $block) {
        $block = trim($block);
        if ($block === '') continue;
        if (str_starts_with($block, '## ')) $out .= '<h2>' . e(substr($block, 3)) . '</h2>';
        else $out .= '<p>' . nl2br(e($block)) . '</p>';
    }
    return $out;
}
