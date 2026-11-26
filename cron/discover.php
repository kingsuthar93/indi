<?php
// Finds real products with the Flipkart search API (and any fixed Product IDs) listed in data/catalog.json,
// saves them with their current prices, then finds the same product on Amazon when the Amazon API is set up.
// Used by the automatic GitHub build; can also run from cron.
// Usage: php cron/discover.php [path/to/catalog.json]
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run this from the command line.'); }
require __DIR__ . '/../app/boot.php';
require __DIR__ . '/../app/fetch.php';

$log = [];
$file = $argv[1] ?? __DIR__ . '/../data/catalog.json';
$catalog = json_decode((string)@file_get_contents($file), true);
if (!is_array($catalog)) { fwrite(STDERR, "Could not read $file. Check that it is valid JSON.\n"); exit(1); }
if (!cfg('flipkart.enabled') || cfg('flipkart.affiliate_id') === '' || cfg('flipkart.affiliate_token') === '') {
    fwrite(STDERR, "Flipkart API is not set up: fill affiliate_id and affiliate_token and set enabled to true.\n"); exit(1);
}

$cats = cfg('categories', []);
$per = max(1, min(10, (int)($catalog['per_query'] ?? 4)));
$now = date('Y-m-d H:i:s');
$found = [];       // pid => ['fk' => Flipkart item, 'asin' => fixed ASIN or '']

$keep = function (array $x, string $cat, string $asin = '') use (&$found, $now) {
    if (isset($found[$x['pid']]) || $x['price'] === null || $x['url'] === '') return false;
    $name = mb_strlen($x['title']) > 90 ? rtrim(mb_substr($x['title'], 0, 88)) . '…' : $x['title'];
    $spec = mb_strlen($x['spec']) > 120 ? rtrim(mb_substr($x['spec'], 0, 118)) . '…' : $x['spec'];
    $row = q('SELECT id FROM products WHERE flipkart_pid=?', [$x['pid']])->fetch();
    if ($row) {
        q('UPDATE products SET cat=?, name=?, spec=?, image=?, flipkart_url=?, flipkart_price=?, flipkart_checked_at=?, checked_at=?, active=1 WHERE id=?',
            [$cat, $name, $spec, $x['image'], $x['url'], $x['price'], $now, $now, $row['id']]);
        $id = (int)$row['id'];
    } else {
        $base = slugify($name); $slug = $base; $n = 2;
        while (q('SELECT id FROM products WHERE slug=?', [$slug])->fetch()) $slug = $base . '-' . $n++;
        q('INSERT INTO products (slug,cat,name,spec,image,flipkart_pid,flipkart_url,flipkart_price,flipkart_checked_at,checked_at,created_at,active,is_sample) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,0)',
            [$slug, $cat, $name, $spec, $x['image'], $x['pid'], $x['url'], $x['price'], $now, $now, $now]);
        $id = (int)db()->lastInsertId();
    }
    $found[$x['pid']] = ['id' => $id, 'fk' => $x, 'asin' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $asin))];
    return true;
};

/* ---- Flipkart ---- */
foreach ((array)($catalog['categories'] ?? []) as $cat => $rule) {
    if (!isset($cats[$cat])) { $log[] = "Skipped \"$cat\": it is not in the categories list in config."; continue; }
    $match = array_map('mb_strtolower', (array)($rule['match'] ?? []));
    $exclude = array_map('mb_strtolower', (array)($rule['exclude'] ?? []));
    $min = (int)($rule['min_price'] ?? 0);
    // Fixed products: "MOBXXXX" or {"pid": "MOBXXXX", "asin": "B0XXXXXXXX"} to pair it with an exact Amazon listing.
    foreach ((array)($rule['pids'] ?? []) as $entry) {
        $pid = is_array($entry) ? (string)($entry['pid'] ?? '') : (string)$entry;
        if ($pid === '') continue;
        $x = flipkart_get_product($pid, $log);
        if ($x) $keep($x, $cat, is_array($entry) ? (string)($entry['asin'] ?? '') : '');
        usleep(100000);
    }
    foreach ((array)($rule['queries'] ?? []) as $query) {
        $kept = 0;
        foreach (flipkart_search((string)$query, $log) as $x) {
            if ($kept >= $per) break;
            $hay = mb_strtolower($x['title'] . ' ' . $x['cat']);
            $ok = $x['price'] !== null && $x['price'] >= $min
                && (!$match || array_filter($match, fn($w) => str_contains($hay, $w)))
                && !array_filter($exclude, fn($w) => str_contains(mb_strtolower($x['title']), $w));
            if ($ok && $keep($x, $cat)) $kept++;
        }
        $log[] = "Flipkart \"$query\": kept $kept.";
        usleep(150000);
    }
}
$log[] = 'Saved ' . count($found) . ' products from Flipkart.';

/* ---- Amazon: the same product, matched strictly, or left out ---- */
$amazonOn = cfg('amazon.enabled') && cfg('amazon.credential_id') !== '' && cfg('amazon.credential_secret') !== '' && cfg('amazon.partner_tag') !== '';
if (!$amazonOn) {
    $log[] = 'Amazon API is not set up, so products are listed with Flipkart only.';
} elseif ($found) {
    $set = function (int $id, array $a) use ($now) {
        q('UPDATE products SET amazon_asin=?, amazon_url=?, amazon_price=?, amazon_checked_at=? WHERE id=?',
            [$a['asin'], $a['url'], $a['price'], $a['price'] !== null ? $now : null, $id]);
    };
    $matched = 0;
    // Your own pairs first: exact, no guessing.
    $pairs = array_filter($found, fn($f) => $f['asin'] !== '');
    foreach (array_chunk($pairs, 10, true) as $chunk) {
        $items = amazon_get_items(array_column($chunk, 'asin'), $log);
        foreach ($chunk as $f) if (isset($items[$f['asin']]) && $items[$f['asin']]['url'] !== '') { $set($f['id'], $items[$f['asin']]); $matched++; }
        usleep(1100000);
    }
    // Everything else: search Amazon by name and accept only a confident match.
    $failures = 0;
    foreach ($found as $f) {
        if ($f['asin'] !== '') continue;
        $before = count($log);
        $results = amazon_search(trim(preg_replace('/\(.*$/', '', $f['fk']['title'])), $log);
        if (!$results && count($log) > $before) {
            if (++$failures >= 2) { $log[] = 'Amazon: stopped after repeated errors. Products are listed with Flipkart only this time.'; break; }
        } else {
            $failures = 0;
        }
        if ($a = amazon_match($f['fk'], $results)) { $set($f['id'], $a); $matched++; }
        usleep(1100000); // stay inside Amazon's request rate
    }
    $log[] = "Amazon: matched $matched of " . count($found) . ' products. The rest are shown with Flipkart only.';
}

foreach ($log as $line) echo $line, PHP_EOL;
exit($found ? 0 : 1);
