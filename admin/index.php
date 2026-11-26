<?php
// Admin panel: products, blog posts, sales, poll and the manual "fetch prices now" button.
require __DIR__ . '/../app/boot.php';
require __DIR__ . '/../app/fetch.php';
header('X-Robots-Tag: noindex, nofollow');
if (!installed()) { header('Location: ' . rtrim((string)cfg('base_url', ''), '/') . '/install.php'); exit; }

$a = (string)($_GET['a'] ?? 'dash');
$id = (int)($_GET['id'] ?? 0);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$cats = cfg('categories', []);
$now = date('Y-m-d H:i:s');
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$err = '';

function go(string $a, string $msg = ''): void { if ($msg !== '') $_SESSION['flash'] = $msg; header('Location: ' . url('admin', ['a' => $a])); exit; }
function int_or_null($v): ?int { $v = preg_replace('/[^0-9]/', '', (string)$v); return $v === '' ? null : (int)$v; }
function https_or_blank(string $v): string { $v = trim($v); return preg_match('#^https://#i', $v) ? $v : ''; }
function unique_slug(string $table, string $base, int $skipId): string
{
    $slug = $base; $n = 2;
    while (($r = q("SELECT id FROM $table WHERE slug=?", [$slug])->fetch()) && (int)$r['id'] !== $skipId) $slug = $base . '-' . $n++;
    return $slug;
}

/* ---- sign in / out ---- */
if ($a === 'logout') { unset($_SESSION['admin']); go('login', 'You are signed out.'); }
if (empty($_SESSION['admin'])) {
    if ($post) {
        $_SESSION['tries'] = ($_SESSION['tries'] ?? 0) + 1;
        $u = q('SELECT * FROM admins WHERE username=?', [trim((string)($_POST['username'] ?? ''))])->fetch();
        if (!csrf_ok()) $err = 'The form expired. Try again.';
        elseif ($_SESSION['tries'] > 8) $err = 'Too many attempts. Close the browser and try again later.';
        elseif ($u && password_verify((string)($_POST['password'] ?? ''), $u['pass_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin'] = $u['username']; $_SESSION['tries'] = 0;
            go('dash');
        } else { sleep(1); $err = 'Wrong username or password.'; }
    }
    page_head('Admin sign in', '', ['tabbar' => false]);
    ?><main><section class="sec"><div class="wrap narrow"><div class="head"><h1 class="h-page">Admin sign in</h1></div>
    <?php if ($flash): ?><p class="note ok"><?= e($flash) ?></p><?php endif; if ($err): ?><p class="note warn"><?= e($err) ?></p><?php endif; ?>
    <form method="post" class="panel form"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
      <div class="field"><label for="username">Username</label><input class="inp" id="username" name="username" required autocomplete="username"></div>
      <div class="field"><label for="password">Password</label><input class="inp" id="password" name="password" type="password" required autocomplete="current-password"></div>
      <div class="row"><button class="btn btn-rani" type="submit">Sign in</button></div></form></div></section></main><?php
    page_foot(['page' => 'admin']);
    exit;
}
if ($post && !csrf_ok()) { $err = 'The form expired. Reload the page and try again.'; $post = false; }

/* ---- actions ---- */
$fetchLog = null;
if ($post) {
    switch ($a) {
        case 'fetch':
            $fetchLog = run_fetch(); $a = 'dash'; break;
        case 'samples_delete':
            foreach (q('SELECT id FROM products WHERE is_sample=1')->fetchAll() as $r) q('DELETE FROM price_history WHERE product_id=?', [$r['id']]);
            q('DELETE FROM products WHERE is_sample=1'); go('products', 'Sample products deleted.');
        case 'product_delete':
            q('DELETE FROM price_history WHERE product_id=?', [$id]); q('DELETE FROM alerts WHERE product_id=?', [$id]); q('DELETE FROM products WHERE id=?', [$id]);
            go('products', 'Product deleted.');
        case 'product':
            $d = ['name' => trim((string)($_POST['name'] ?? '')), 'cat' => (string)($_POST['cat'] ?? ''), 'spec' => trim((string)($_POST['spec'] ?? '')),
                'image' => https_or_blank((string)($_POST['image'] ?? '')), 'amazon_asin' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['amazon_asin'] ?? ''))),
                'amazon_url' => https_or_blank((string)($_POST['amazon_url'] ?? '')),
                'flipkart_pid' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['flipkart_pid'] ?? ''))),
                'flipkart_url' => https_or_blank((string)($_POST['flipkart_url'] ?? '')),
                'active' => empty($_POST['active']) ? 0 : 1];
            if ($d['amazon_url'] === '' && $d['amazon_asin'] !== '' && cfg('amazon.partner_tag')) {
                $d['amazon_url'] = 'https://' . cfg('amazon.marketplace', 'www.amazon.in') . '/dp/' . $d['amazon_asin'] . '?tag=' . rawurlencode((string)cfg('amazon.partner_tag'));
            }
            if ($d['name'] === '') $err = 'Enter the product name.';
            elseif (!isset($cats[$d['cat']])) $err = 'Choose a category.';
            elseif ($d['amazon_url'] === '' && $d['flipkart_url'] === '' && $d['flipkart_pid'] === '') $err = 'Add at least one store: your Amazon affiliate link (or an ASIN with partner_tag set in config), or a Flipkart Product ID or affiliate link.';
            else {
                $d['slug'] = unique_slug('products', slugify($d['name']), $id);
                $d['checked_at'] = $now;
                if ($id) {
                    q('UPDATE products SET ' . implode(', ', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE id=?', [...array_values($d), $id]);
                } else {
                    $d['created_at'] = $now;
                    q('INSERT INTO products (' . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
                    $id = (int)db()->lastInsertId();
                }
                go('products', 'Product saved.');
            }
            break;
        case 'post_delete':
            q('DELETE FROM posts WHERE id=?', [$id]); go('posts', 'Post deleted.');
        case 'post':
            $d = ['title' => trim((string)($_POST['title'] ?? '')), 'tag' => trim((string)($_POST['tag'] ?? '')), 'cat' => isset($cats[$_POST['cat'] ?? '']) ? $_POST['cat'] : '',
                'excerpt' => trim((string)($_POST['excerpt'] ?? '')), 'body' => trim((string)($_POST['body'] ?? '')),
                'read_min' => max(1, (int)($_POST['read_min'] ?? 3)), 'published' => empty($_POST['published']) ? 0 : 1];
            if ($d['title'] === '' || $d['body'] === '') $err = 'Enter a title and the post text.';
            else {
                if ($id) q('UPDATE posts SET ' . implode(', ', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE id=?', [...array_values($d), $id]);
                else {
                    $d['slug'] = unique_slug('posts', slugify($d['title']), 0); $d['created_at'] = $now;
                    q('INSERT INTO posts (' . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
                }
                go('posts', 'Post saved.');
            }
            break;
        case 'sales':
            if (!empty($_POST['delete'])) { q('DELETE FROM sales WHERE id=?', [(int)$_POST['delete']]); go('sales', 'Sale removed.'); }
            $name = trim((string)($_POST['name'] ?? '')); $date = (string)($_POST['sale_date'] ?? '');
            if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $err = 'Enter the sale name and date.';
            else { q('INSERT INTO sales (name, sale_date, note) VALUES (?,?,?)', [$name, $date, trim((string)($_POST['note'] ?? ''))]); go('sales', 'Sale added.'); }
            break;
        case 'poll':
            $question = trim((string)($_POST['question'] ?? ''));
            $opts = array_values(array_filter(array_map('trim', (array)($_POST['options'] ?? [])), fn($o) => $o !== ''));
            if ($question === '' || count($opts) < 2) $err = 'Enter a question and at least two options.';
            else {
                q('UPDATE polls SET active=0');
                q('INSERT INTO polls (question, active) VALUES (?,1)', [$question]);
                $pid = (int)db()->lastInsertId();
                foreach ($opts as $o) q('INSERT INTO poll_options (poll_id, label) VALUES (?,?)', [$pid, $o]);
                go('poll', 'New poll is live. Votes start from zero.');
            }
            break;
    }
}

page_head('Admin', '', ['tabbar' => false]);
$tabs = ['dash' => 'Dashboard', 'products' => 'Products', 'posts' => 'Blog posts', 'sales' => 'Sales', 'poll' => 'Poll'];
$tabOf = ['product' => 'products', 'post' => 'posts'][$a] ?? $a;
$form = fn(string $action, int $rid = 0) => '<form method="post" action="' . e(url('admin', ['a' => $action] + ($rid ? ['id' => $rid] : []))) . '" style="display:inline"><input type="hidden" name="csrf" value="' . e(csrf()) . '">';
?>
<main><section class="sec"><div class="wrap">
  <div class="admin-nav">
    <?php foreach ($tabs as $k => $label): ?><a class="chip" aria-pressed="<?= $tabOf === $k ? 'true' : 'false' ?>" href="<?= e(url('admin', ['a' => $k])) ?>"><?= $label ?></a><?php endforeach; ?>
    <a class="chip" href="<?= e(url('home')) ?>" target="_blank" rel="noopener">View site</a><a class="chip" href="<?= e(url('admin', ['a' => 'logout'])) ?>">Sign out</a>
  </div>
  <?php if ($flash): ?><p class="note ok"><?= e($flash) ?></p><?php endif; if ($err): ?><p class="note warn"><?= e($err) ?></p><?php endif; ?>

<?php if ($a === 'products'): $rows = load_products(false); $hasSample = (bool)q('SELECT id FROM products WHERE is_sample=1 LIMIT 1')->fetch(); ?>
  <div class="toolbar"><h1 class="h-page">Products</h1><a class="btn btn-rani" href="<?= e(url('admin', ['a' => 'product'])) ?>">Add product</a></div>
  <?php if ($hasSample): ?><p class="note warn">Sample products with made-up prices are on the site. Delete them before launch. <?= $form('samples_delete') ?><button class="linkbtn" type="submit">Delete sample products</button></form></p><?php endif; ?>
  <?php if (!$rows): ?><div class="empty">No products yet. Add your first product to start tracking its price.</div><?php else: ?>
  <div class="panel tbl-wrap"><table class="tbl"><thead><tr><th>Product</th><th>Amazon</th><th>Flipkart</th><?php if (tracking()): ?><th>Score</th><th>Days tracked</th><?php endif; ?><th></th></tr></thead><tbody>
    <?php foreach ($rows as $p): ?><tr><td><a href="<?= e(url('admin', ['a' => 'product', 'id' => $p['id']])) ?>"><?= e($p['name']) ?></a><br><small class="tally"><?= e($cats[$p['cat']] ?? $p['cat']) ?></small></td>
      <td><?= money($p['a']) ?></td><td><?= money($p['f']) ?></td><?php if (tracking()): ?><td><?= $p['score'] !== null ? $p['score'] . '/10' : '—' ?></td><td><?= (int)$p['days'] ?></td><?php endif; ?>
      <td><?= $form('product_delete', $p['id']) ?><button class="linkbtn" type="submit">Delete</button></form></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>

<?php elseif ($a === 'product'):
    $r = $id ? q('SELECT * FROM products WHERE id=?', [$id])->fetch() : null;
    $v = fn(string $k, $def = '') => e($post ? ($_POST[$k] ?? '') : ($r[$k] ?? $def)); ?>
  <h1 class="h-page"><?= $r ? 'Edit product' : 'Add product' ?></h1>
  <form method="post" class="panel form" style="margin-top:16px"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <div class="cols">
      <div class="field"><label for="name">Product name</label><input class="inp" id="name" name="name" required value="<?= $v('name') ?>"></div>
      <div class="field"><label for="cat">Category</label><select class="inp" id="cat" name="cat"><?php foreach ($cats as $k => $label): ?><option value="<?= e($k) ?>"<?= ($post ? ($_POST['cat'] ?? '') : ($r['cat'] ?? '')) === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="spec">Key specs (one short line)</label><input class="inp" id="spec" name="spec" value="<?= $v('spec') ?>" placeholder="AMOLED · 5000mAh · 45W"></div>
      <div class="field"><label for="image">Image link (optional; the API fills this if left blank)</label><input class="inp" id="image" name="image" type="url" value="<?= $v('image') ?>" placeholder="https://..."></div>
    </div>
    <h2 class="h-sub" style="margin-top:22px">Amazon</h2>
    <div class="cols">
      <div class="field"><label for="amazon_asin">ASIN (the 10-character code after /dp/ in the product link)</label><input class="inp" id="amazon_asin" name="amazon_asin" value="<?= $v('amazon_asin') ?>" placeholder="B0XXXXXXXX"></div>
      <div class="field"><label for="amazon_url">Your Amazon affiliate link</label><input class="inp" id="amazon_url" name="amazon_url" type="url" value="<?= $v('amazon_url') ?>" placeholder="https://www.amazon.in/dp/...?tag=yourtag-21"></div>
    </div>
    <h2 class="h-sub" style="margin-top:22px">Flipkart</h2>
    <div class="cols">
      <div class="field"><label for="flipkart_pid">Product ID (the code after pid= in the product link)</label><input class="inp" id="flipkart_pid" name="flipkart_pid" value="<?= $v('flipkart_pid') ?>" placeholder="MOBXXXXXXXXXXXXX"></div>
      <div class="field"><label for="flipkart_url">Your Flipkart affiliate link</label><input class="inp" id="flipkart_url" name="flipkart_url" type="url" value="<?= $v('flipkart_url') ?>" placeholder="https://www.flipkart.com/...&affid=yourid"></div>
    </div>
    <p class="note">Prices are never typed in by hand. Amazon and Flipkart only allow prices that come from their own APIs, so the site fetches them from the ASIN and Product ID and hides any price older than 24 hours. Until an API is switched on, that store shows a "Check price" link instead.</p>
    <label class="check"><input type="checkbox" name="active" value="1"<?= ($post ? !empty($_POST['active']) : (!$r || $r['active'])) ? ' checked' : '' ?>> Show this product on the site</label>
    <div class="row"><button class="btn btn-rani" type="submit">Save product</button><a class="btn btn-ghost" href="<?= e(url('admin', ['a' => 'products'])) ?>">Cancel</a></div>
  </form>

<?php elseif ($a === 'posts'): $rows = q('SELECT id,title,tag,published FROM posts ORDER BY id DESC')->fetchAll(); ?>
  <div class="toolbar"><h1 class="h-page">Blog posts</h1><a class="btn btn-rani" href="<?= e(url('admin', ['a' => 'post'])) ?>">Write a post</a></div>
  <?php if (!$rows): ?><div class="empty">No posts yet. Write your first buying guide.</div><?php else: ?>
  <div class="panel tbl-wrap"><table class="tbl"><thead><tr><th>Title</th><th>Tag</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><a href="<?= e(url('admin', ['a' => 'post', 'id' => $r['id']])) ?>"><?= e($r['title']) ?></a></td><td><?= e($r['tag']) ?></td><td><?= $r['published'] ? 'Published' : 'Draft' ?></td>
      <td><?= $form('post_delete', (int)$r['id']) ?><button class="linkbtn" type="submit">Delete</button></form></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>

<?php elseif ($a === 'post'):
    $r = $id ? q('SELECT * FROM posts WHERE id=?', [$id])->fetch() : null;
    $v = fn(string $k, $def = '') => e($post ? ($_POST[$k] ?? '') : ($r[$k] ?? $def)); ?>
  <h1 class="h-page"><?= $r ? 'Edit post' : 'Write a post' ?></h1>
  <form method="post" class="panel form" style="margin-top:16px"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <div class="field"><label for="title">Title</label><input class="inp" id="title" name="title" required value="<?= $v('title') ?>"></div>
    <div class="cols">
      <div class="field"><label for="tag">Tag (for example Buying guide, Deal tips, Versus)</label><input class="inp" id="tag" name="tag" value="<?= $v('tag') ?>"></div>
      <div class="field"><label for="pcat">Show today's best deals from</label><select class="inp" id="pcat" name="cat"><option value="">No category</option><?php foreach ($cats as $k => $label): ?><option value="<?= e($k) ?>"<?= ($post ? ($_POST['cat'] ?? '') : ($r['cat'] ?? '')) === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="read_min">Reading time (minutes)</label><input class="inp num" id="read_min" name="read_min" type="number" min="1" value="<?= $v('read_min', 3) ?>"></div>
    </div>
    <div class="field"><label for="excerpt">Short summary (shown on cards and in search results)</label><input class="inp" id="excerpt" name="excerpt" maxlength="300" value="<?= $v('excerpt') ?>"></div>
    <div class="field"><label for="body">Post text. Start a line with ## for a heading; leave a blank line between paragraphs.</label><textarea class="inp" id="body" name="body" required><?= $v('body') ?></textarea></div>
    <label class="check"><input type="checkbox" name="published" value="1"<?= ($post ? !empty($_POST['published']) : (!$r || $r['published'])) ? ' checked' : '' ?>> Published</label>
    <div class="row"><button class="btn btn-rani" type="submit">Save post</button><a class="btn btn-ghost" href="<?= e(url('admin', ['a' => 'posts'])) ?>">Cancel</a></div>
  </form>

<?php elseif ($a === 'sales'): $rows = q('SELECT * FROM sales ORDER BY sale_date')->fetchAll(); ?>
  <h1 class="h-page">Sales</h1>
  <div class="panel tbl-wrap" style="margin-top:16px"><table class="tbl"><thead><tr><th>Sale</th><th>Date</th><th>Note</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e(date('j M Y', strtotime($r['sale_date']))) ?></td><td><?= e($r['note']) ?></td>
      <td><?= $form('sales') ?><input type="hidden" name="delete" value="<?= (int)$r['id'] ?>"><button class="linkbtn" type="submit">Remove</button></form></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4">No sales listed. Add the next one below.</td></tr><?php endif; ?>
  </tbody></table></div>
  <form method="post" class="panel form" style="margin-top:16px"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <h2 class="h-sub">Add a sale</h2>
    <div class="cols"><div class="field"><label for="sname">Sale name</label><input class="inp" id="sname" name="name" required></div>
      <div class="field"><label for="sdate">Start date</label><input class="inp" id="sdate" name="sale_date" type="date" required></div></div>
    <div class="field"><label for="snote">Short note</label><input class="inp" id="snote" name="note" maxlength="300"></div>
    <div class="row"><button class="btn btn-rani" type="submit">Add sale</button></div>
  </form>

<?php elseif ($a === 'poll'):
    $poll = q('SELECT * FROM polls WHERE active=1 ORDER BY id DESC LIMIT 1')->fetch();
    $opts = $poll ? q('SELECT * FROM poll_options WHERE poll_id=? ORDER BY id', [$poll['id']])->fetchAll() : []; ?>
  <h1 class="h-page">Poll</h1>
  <?php if ($poll): ?><div class="panel" style="margin-top:16px"><h2 class="h-sub">Live now: <?= e($poll['question']) ?></h2>
    <?php foreach ($opts as $o): ?><p><?= e($o['label']) ?>: <strong class="num"><?= (int)$o['votes'] ?></strong> votes</p><?php endforeach; ?></div><?php endif; ?>
  <form method="post" class="panel form" style="margin-top:16px"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <h2 class="h-sub">Start a new poll</h2>
    <div class="field"><label for="question">Question</label><input class="inp" id="question" name="question" required></div>
    <?php for ($i = 1; $i <= 4; $i++): ?><div class="field"><label for="opt<?= $i ?>">Option <?= $i ?><?= $i > 2 ? ' (optional)' : '' ?></label><input class="inp" id="opt<?= $i ?>" name="options[]"></div><?php endfor; ?>
    <div class="row"><button class="btn btn-rani" type="submit">Replace the live poll</button></div>
  </form>

<?php else:
    $c = fn(string $sql, array $args = []) => (int)q($sql, $args)->fetch()['c'];
    $week = date('Y-m-d H:i:s', strtotime('-7 days'));
    $top = q('SELECT p.name, COUNT(*) c FROM clicks k JOIN products p ON p.id=k.product_id WHERE k.created_at >= ? GROUP BY p.id, p.name ORDER BY c DESC LIMIT 5', [$week])->fetchAll(); ?>
  <h1 class="h-page">Dashboard</h1>
  <div class="kpis" style="margin-top:16px">
    <div><strong><?= $c('SELECT COUNT(*) c FROM products WHERE active=1') ?></strong><small>Products live</small></div>
    <div><strong><?= $c("SELECT COUNT(*) c FROM clicks WHERE created_at >= ? AND store='a'", [$week]) ?></strong><small>Amazon clicks, 7 days</small></div>
    <div><strong><?= $c("SELECT COUNT(*) c FROM clicks WHERE created_at >= ? AND store='f'", [$week]) ?></strong><small>Flipkart clicks, 7 days</small></div>
    <?php if (tracking()): ?><div><strong><?= $c('SELECT COUNT(*) c FROM alerts WHERE sent_at IS NULL') ?></strong><small>Price alerts waiting</small></div><?php endif; ?>
    <div><strong><?= $c('SELECT COUNT(*) c FROM posts WHERE published=1') ?></strong><small>Posts published</small></div>
  </div>
  <div class="panel">
    <h2 class="h-sub">Price fetch</h2>
    <p class="sub">Amazon API: <strong><?= cfg('amazon.enabled') ? 'on' : 'off' ?></strong>. Flipkart API: <strong><?= cfg('flipkart.enabled') ? 'on' : 'off' ?></strong>. Price tracking: <strong><?= tracking() ? 'on' : 'off' ?></strong>. Change these in <code>app/config.php</code>.</p>
    <div class="row"><?= $form('fetch') ?><button class="btn btn-rani" type="submit">Fetch prices now</button></form></div>
    <?php if ($fetchLog !== null): ?><pre class="log"><?= e(implode("\n", $fetchLog)) ?></pre><?php endif; ?>
  </div>
  <?php if ($top): ?><div class="panel" style="margin-top:16px"><h2 class="h-sub">Most clicked this week</h2>
    <?php foreach ($top as $t): ?><p><?= e($t['name']) ?>: <strong class="num"><?= (int)$t['c'] ?></strong> clicks</p><?php endforeach; ?></div><?php endif; ?>
<?php endif; ?>
</div></section></main>
<?php page_foot(['page' => 'admin']);
