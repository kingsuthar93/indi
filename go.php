<?php
// Counts the click, then sends the visitor to the store through your affiliate link.
require __DIR__ . '/app/boot.php';
$id = (int)($_GET['id'] ?? 0);
$s = ($_GET['s'] ?? '') === 'f' ? 'f' : 'a';
$r = q('SELECT amazon_url, flipkart_url FROM products WHERE id=? AND active=1', [$id])->fetch();
$to = $r ? ($s === 'a' ? $r['amazon_url'] : $r['flipkart_url']) : '';
if (!$to || !preg_match('#^https://#i', $to)) { header('Location: ' . url('home')); exit; }
q('INSERT INTO clicks (product_id, store, created_at) VALUES (?,?,?)', [$id, $s, date('Y-m-d H:i:s')]);
header('X-Robots-Tag: noindex, nofollow');
header('Location: ' . $to, true, 302);
