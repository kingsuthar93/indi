<?php
require __DIR__ . '/app/boot.php';
header('Content-Type: application/xml; charset=utf-8');
$urls = [url('home'), url('blog')];
foreach (load_products() as $p) $urls[] = $p['url'];
$cats = cfg('categories', []);
foreach (cfg('budgets', []) as $cat => $list) {
    if (isset($cats[$cat])) foreach ($list as $u) $urls[] = url('best', ['cat' => $cat, 'under' => $u]);
}
foreach (q('SELECT slug FROM posts WHERE published=1') as $r) $urls[] = url('blog', ['slug' => $r['slug']]);
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) echo '  <url><loc>' . e($u) . '</loc></url>' . "\n";
echo '</urlset>';
