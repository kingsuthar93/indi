<?php
require __DIR__ . '/app/boot.php';
$slug = (string)($_GET['slug'] ?? '');
$cats = cfg('categories', []);

if ($slug !== '') {
    $post = q('SELECT * FROM posts WHERE slug=? AND published=1', [$slug])->fetch();
    if (!$post) not_found();
    $rel = [];
    if ($post['cat'] !== '') {
        $rel = array_values(array_filter(load_products(), fn($p) => $p['cat'] === $post['cat'] && $p['best'] !== null));
        usort($rel, fn($x, $y) => ($y['score'] ?? 0) <=> ($x['score'] ?? 0));
        $rel = array_slice($rel, 0, 3);
    }
    page_head($post['title'], $post['excerpt'], ['canonical' => url('blog', ['slug' => $post['slug']]), 'back' => ['Guides', url('blog')], 'tab' => 'guides']);
    ?>
<main><section class="sec"><div class="wrap">
  <article class="article">
    <p class="crumbs"><a href="<?= e(url('blog')) ?>">Blog</a></p>
    <?php if ($post['tag']): ?><span class="ptag"><?= e($post['tag']) ?></span><?php endif; ?>
    <h1 class="h-page"><?= e($post['title']) ?></h1>
    <p class="by"><?= e(cfg('site_name')) ?> team · <?= (int)$post['read_min'] ?> min read · <?= e(date('j F Y', strtotime((string)$post['created_at']))) ?></p>
    <?= render_body($post['body']) ?>
  </article>
  <?php if ($rel): ?>
  <div class="related article">
    <h2 class="h-sub">Today's best <?= e(strtolower($cats[$post['cat']] ?? 'deals')) ?></h2>
    <div class="list">
      <?php foreach ($rel as $p): ?>
      <div class="list-row"><?= thumb($p) ?><div><a href="<?= e($p['url']) ?>"><strong><?= e($p['name']) ?></strong></a><small class="js-price"><?= money($p['best']) ?> on <?= store_name($p['win']) ?><?= $p['score'] !== null ? ' · deal score ' . $p['score'] . '/10' : '' ?></small></div>
        <a class="btn btn-ghost" href="<?= e($p['url']) ?>">See prices</a></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div></section></main>
<?php
    page_foot(['page' => 'post']);
    exit;
}

$posts = q('SELECT slug,title,tag,excerpt,read_min FROM posts WHERE published=1 ORDER BY id DESC')->fetchAll();
page_head('Buying guides and deal tips', 'Plain-language buying guides, deal tips and comparisons for phones and gadgets in India.', ['canonical' => url('blog'), 'tab' => 'guides']);
?>
<main><section class="sec"><div class="wrap">
  <div class="head"><h1 class="h-page">Buying guides and deal tips</h1><p class="sub">Short, straight answers before you spend.</p></div>
  <?php if (!$posts): ?><div class="empty">No guides published yet.</div><?php endif; ?>
  <div class="posts">
    <?php foreach ($posts as $po): ?>
    <a class="post" href="<?= e(url('blog', ['slug' => $po['slug']])) ?>"><?php if ($po['tag']): ?><span class="ptag"><?= e($po['tag']) ?></span><?php endif; ?><h2 class="h-card"><?= e($po['title']) ?></h2><p><?= e($po['excerpt']) ?></p><span class="more">Read · <?= (int)$po['read_min'] ?> min</span></a>
    <?php endforeach; ?>
  </div>
</div></section></main>
<?php page_foot(['page' => 'blog']);
