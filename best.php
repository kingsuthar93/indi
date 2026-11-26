<?php
require __DIR__ . '/app/boot.php';
$cats = cfg('categories', []);
$cat = (string)($_GET['cat'] ?? '');
$under = (int)($_GET['under'] ?? 0);
if (!isset($cats[$cat]) || $under < 100) not_found();

$list = array_values(array_filter(load_products(), fn($p) => $p['cat'] === $cat && $p['best'] !== null && $p['best'] <= $under));
usort($list, tracking()
    ? fn($x, $y) => [($y['score'] ?? 0), $x['best']] <=> [($x['score'] ?? 0), $y['best']]
    : fn($x, $y) => [$y['save'], $x['best']] <=> [$x['save'], $y['best']]);
$name = strtolower($cats[$cat]);
$month = date('F Y');
page_head("Best $name under " . money($under) . " ($month)", "The best $name under " . money($under) . ' with Amazon and Flipkart prices compared side by side.',
    ['canonical' => url('best', ['cat' => $cat, 'under' => $under]), 'back' => ['Deals', url('home') . '#deals'], 'tab' => 'deals']);
?>
<main><section class="sec"><div class="wrap">
  <p class="crumbs"><a href="<?= e(url('home')) ?>">Home</a> / <?= e($cats[$cat]) ?></p>
  <div class="head"><h1 class="h-page">Best <?= e($name) ?> under <?= money($under) ?></h1>
    <p class="sub"><?= tracking() ? 'Best deals first: we compare today\'s lower price on Amazon or Flipkart with each product\'s usual price.' : 'Biggest savings first: the gap between Amazon and Flipkart for the same product.' ?> Updated <?= e($month) ?>.</p></div>
  <?php if (!$list): ?>
    <div class="empty">We don't list any <?= e($name) ?> under <?= money($under) ?> yet. Check back soon or try a higher budget.</div>
  <?php else: ?>
  <div class="list">
    <?php foreach ($list as $i => $p): $go = $p['win'] === 'a' ? $p['goA'] : $p['goF']; ?>
    <article class="list-row tall">
      <span class="rank"><?= $i + 1 ?></span>
      <div><h2 class="h-row"><a href="<?= e($p['url']) ?>"><?= e($p['name']) ?></a></h2><small><?= e($p['spec']) ?></small>
        <small class="js-price">Amazon <?= $p['a'] !== null ? money($p['a']) . ' ' . e($p['asOfA']) : 'check price' ?> · Flipkart <?= $p['f'] !== null ? money($p['f']) . ' ' . e($p['asOfF']) : 'check price' ?></small>
        <?= seal($p) ?></div>
      <div class="right"><div class="js-price"><span class="num big-price"><?= money($p['best']) ?></span><small>on <?= store_name($p['win']) ?></small></div>
        <?php if ($go): ?><a class="btn btn-rani" href="<?= e($go) ?>" target="_blank" rel="nofollow sponsored noopener">Buy on <?= store_name($p['win']) ?></a><?php endif; ?></div>
    </article>
    <?php endforeach; ?>
  </div>
  <p class="price-note"><?= e(PRICE_DISCLAIMER) ?></p>
  <?php endif; ?>
  <div class="budget-links"><h3>More budgets</h3><div class="chips scroller">
    <?php foreach ((cfg('budgets', [])[$cat] ?? []) as $u): if ($u === $under) continue; ?><a class="chip" href="<?= e(url('best', ['cat' => $cat, 'under' => $u])) ?>"><?= e($cats[$cat]) ?> under <?= money($u) ?></a><?php endforeach; ?>
  </div></div>
</div></section></main>
<?php page_foot(['page' => 'best']);
