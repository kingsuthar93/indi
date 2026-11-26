<?php
// Finds real products with the Flipkart search API (and any fixed Product IDs) listed in data/catalog.json,
// and saves them with their current prices. Used by the automatic GitHub build; can also run from cron.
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
$saved = 0;
$seen = [];

$save = function (array $x, string $cat) use (&$saved, &$seen, $now) {
    if (isset($seen[$x['pid']]) || $x['price'] === null || $x['url'] === '') return false;
    $seen[$x['pid']] = true;
    $name = mb_strlen($x['title']) > 90 ? rtrim(mb_substr($x['title'], 0, 88)) . '…' : $x['title'];
    $spec = mb_strlen($x['spec']) > 120 ? rtrim(mb_substr($x['spec'], 0, 118)) . '…' : $x['spec'];
    $row = q('SELECT id FROM products WHERE flipkart_pid=?', [$x['pid']])->fetch();
    if ($row) {
        q('UPDATE products SET cat=?, name=?, spec=?, image=?, flipkart_url=?, flipkart_price=?, flipkart_checked_at=?, checked_at=?, active=1 WHERE id=?',
            [$cat, $name, $spec, $x['image'], $x['url'], $x['price'], $now, $now, $row['id']]);
    } else {
        $base = slugify($name); $slug = $base; $n = 2;
        while (q('SELECT id FROM products WHERE slug=?', [$slug])->fetch()) $slug = $base . '-' . $n++;
        q('INSERT INTO products (slug,cat,name,spec,image,flipkart_pid,flipkart_url,flipkart_price,flipkart_checked_at,checked_at,created_at,active,is_sample) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,0)',
            [$slug, $cat, $name, $spec, $x['image'], $x['pid'], $x['url'], $x['price'], $now, $now, $now]);
    }
    $saved++;
    return true;
};

foreach ((array)($catalog['categories'] ?? []) as $cat => $rule) {
    if (!isset($cats[$cat])) { $log[] = "Skipped \"$cat\": it is not in the categories list in config."; continue; }
    $match = array_map('mb_strtolower', (array)($rule['match'] ?? []));
    $exclude = array_map('mb_strtolower', (array)($rule['exclude'] ?? []));
    $min = (int)($rule['min_price'] ?? 0);
    foreach ((array)($rule['pids'] ?? []) as $pid) {
        $x = flipkart_get_product((string)$pid, $log);
        if ($x) $save($x, $cat);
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
            if ($ok && $save($x, $cat)) $kept++;
        }
        $log[] = "\"$query\": kept $kept.";
        usleep(150000);
    }
}
$log[] = "Saved $saved real products from Flipkart.";
foreach ($log as $line) echo $line, PHP_EOL;
exit($saved > 0 ? 0 : 1);
