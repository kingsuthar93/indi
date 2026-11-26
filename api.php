<?php
// Small JSON endpoints used by the site's JavaScript: upvotes, poll votes, price alerts and the link checker.
require __DIR__ . '/app/boot.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

function out(array $d, int $code = 200): void { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Use POST.'], 405);
if (!csrf_ok()) out(['error' => 'Your session expired. Reload the page and try again.'], 403);

switch ($_POST['action'] ?? '') {
    case 'vote':
        $id = (int)($_POST['id'] ?? 0);
        if (!q('SELECT id FROM products WHERE id=? AND active=1', [$id])->fetch()) out(['error' => 'Product not found.'], 404);
        $_SESSION['votes'] ??= [];
        if (isset($_SESSION['votes'][$id])) {
            unset($_SESSION['votes'][$id]);
            q('UPDATE products SET upvotes = CASE WHEN upvotes > 0 THEN upvotes - 1 ELSE 0 END WHERE id=?', [$id]);
            $on = false;
        } else {
            $_SESSION['votes'][$id] = 1;
            q('UPDATE products SET upvotes = upvotes + 1 WHERE id=?', [$id]);
            $on = true;
        }
        out(['on' => $on, 'count' => (int)q('SELECT upvotes FROM products WHERE id=?', [$id])->fetch()['upvotes']]);

    case 'poll':
        $opt = q('SELECT o.id, o.poll_id FROM poll_options o JOIN polls p ON p.id=o.poll_id WHERE o.id=? AND p.active=1', [(int)($_POST['option'] ?? 0)])->fetch();
        if (!$opt) out(['error' => 'That option is no longer available.'], 404);
        $key = 'poll_' . $opt['poll_id'];
        if (!isset($_SESSION[$key])) {
            q('UPDATE poll_options SET votes = votes + 1 WHERE id=?', [$opt['id']]);
            $_SESSION[$key] = (int)$opt['id'];
        }
        $rows = q('SELECT id, label, votes FROM poll_options WHERE poll_id=? ORDER BY id', [$opt['poll_id']])->fetchAll();
        out(['voted' => $_SESSION[$key], 'options' => array_map(fn($o) => ['id' => (int)$o['id'], 'label' => $o['label'], 'votes' => (int)$o['votes']], $rows)]);

    case 'alert':
        if (!tracking()) out(['error' => 'Price alerts are not available.'], 404);
        $id = (int)($_POST['id'] ?? 0);
        $email = trim((string)($_POST['email'] ?? ''));
        $target = (int)($_POST['target'] ?? 0);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) out(['error' => 'Enter a valid email address.'], 422);
        if ($target < 1) out(['error' => 'Enter a target price above zero.'], 422);
        if (!q('SELECT id FROM products WHERE id=? AND active=1', [$id])->fetch()) out(['error' => 'Product not found.'], 404);
        $_SESSION['alerts_made'] = ($_SESSION['alerts_made'] ?? 0) + 1;
        if ($_SESSION['alerts_made'] > 20) out(['error' => 'You have set many alerts in this visit. Try again later.'], 429);
        $old = q('SELECT id FROM alerts WHERE product_id=? AND email=? AND sent_at IS NULL', [$id, $email])->fetch();
        if ($old) q('UPDATE alerts SET target=? WHERE id=?', [$target, $old['id']]);
        else q('INSERT INTO alerts (product_id, email, target, created_at) VALUES (?,?,?,?)', [$id, $email, $target, date('Y-m-d H:i:s')]);
        out(['ok' => true, 'message' => 'Alert set. We will email you once when the price reaches ' . money($target) . '.']);

    case 'check':
        if (!tracking()) out(['error' => 'The price checker is not available.'], 404);
        $u = trim((string)($_POST['url'] ?? ''));
        if (!preg_match('#^https?://[^/]*(amazon\.|amzn\.|flipkart\.|fkrt\.)#i', $u)) out(['error' => 'That is not an Amazon or Flipkart link. Check the link and try again.'], 422);
        $row = null;
        if (preg_match('#/(?:dp|gp/product|gp/aw/d)/([A-Z0-9]{10})#i', $u, $m)) {
            $row = q('SELECT slug FROM products WHERE amazon_asin=? AND active=1', [strtoupper($m[1])])->fetch();
        } elseif (preg_match('#[?&]pid=([A-Z0-9]{10,20})#i', $u, $m)) {
            $row = q('SELECT slug FROM products WHERE flipkart_pid=? AND active=1', [strtoupper($m[1])])->fetch();
        }
        if (!$row) out(['found' => false, 'message' => 'We are not tracking that product yet. Short links (amzn.in, fkrt.it) cannot be read; paste the full product page link, or pick a product from the list.']);
        out(['found' => true, 'slug' => $row['slug']]);
}
out(['error' => 'Unknown action.'], 400);
