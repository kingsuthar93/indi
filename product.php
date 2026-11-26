<?php
require __DIR__ . '/app/boot.php';
$p = find_product((string)($_GET['slug'] ?? ''));
if (!$p) not_found();
$cats = cfg('categories', []);
$T = tracking();
$others = array_slice(array_values(array_filter(load_products(), fn($o) => $o['cat'] === $p['cat'] && $o['id'] !== $p['id'] && $o['best'] !== null)), 0, 4);
$title = $p['name'] . ' price: Amazon vs Flipkart';
$desc = $p['best'] !== null
    ? 'Compare ' . $p['name'] . ' prices on Amazon and Flipkart and see which store is cheaper right now.'
    : 'Compare ' . $p['name'] . ' prices on Amazon and Flipkart.';
$go = ($p['best'] !== null) ? ($p['win'] === 'a' ? $p['goA'] : $p['goF']) : null;
page_head($title, $desc, ['canonical' => $p['url'], 'body' => $go ? 'has-buybar' : '', 'back' => ['Deals', url('home') . '#deals'], 'tab' => 'deals']);
?>
<main><section class="sec"><div class="wrap">
  <p class="crumbs"><a href="<?= e(url('home')) ?>">Home</a> / <?= e($cats[$p['cat']] ?? $p['cat']) ?></p>
  <div class="prod">
    <div class="prod-main">
      <div class="prod-top"><?= thumb($p) ?><div><h1 class="h-page"><?= e($p['name']) ?></h1><p class="sub"><?= e($p['spec']) ?></p></div></div>

      <?php if ($T): ?>
      <div class="panel prod-verdict">
        <div class="row" style="margin-top:0;justify-content:space-between"><span class="eyebrow">Our verdict today</span><?= seal($p, true) ?></div>
        <p class="why"><?= e(advice($p)) ?></p>
        <?= meter($p) ?>
      </div>
      <?php endif; ?>

      <div class="panel prod-verdict">
        <h2 class="h-sub">Where to buy</h2>
        <?php if (!$T): ?><p class="why"><?= e(advice($p)) ?></p><?php endif; ?>
        <?= store_rows($p, true) ?>
        <p class="price-note"><?= e(PRICE_DISCLAIMER) ?></p>
      </div>

      <?php if ($T): ?>
      <div class="panel">
        <h2 class="h-sub">Price history</h2>
        <?= price_chart($p) ?>
        <div class="stats">
          <div><small>Today's best</small><strong><?= money($p['best']) ?></strong></div>
          <div><small>Usual price</small><strong><?= money($p['avg']) ?></strong></div>
          <div><small>Lowest seen</small><strong><?= money($p['low']) ?></strong></div>
          <div><small>Deal score</small><strong><?= $p['score'] !== null ? $p['score'] . '/10' : 'Soon' ?></strong></div>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <aside class="prod-side">
      <?php if ($T && $p['best'] !== null): ?>
      <form class="panel" id="alertForm" data-id="<?= $p['id'] ?>" novalidate>
        <h2 class="h-sub">Tell me when it drops</h2>
        <p class="tally" style="margin-top:4px">One email when the price reaches your number. Nothing else.</p>
        <div class="field"><label for="alTarget">Email me at or below (₹)</label><input class="inp num" id="alTarget" type="number" inputmode="numeric" min="1" value="<?= (int)(round($p['best'] * 0.9 / 10) * 10) ?>" required></div>
        <div class="field"><label for="alEmail">Your email</label><input class="inp" id="alEmail" type="email" autocomplete="email" placeholder="you@example.com" required></div>
        <div class="row"><button class="btn btn-rani wide" type="submit">Set price alert</button></div>
        <p class="note" id="alMsg" hidden></p>
      </form>
      <?php endif; ?>
      <button class="btn btn-ghost wide" id="saveBtn" data-save="<?= $p['id'] ?>" data-name="<?= e($p['name']) ?>" data-url="<?= e($p['url']) ?>">Save to my bucket</button>
    </aside>
  </div>

  <?php if ($others): ?>
  <div class="related">
    <h2 class="h-sub">Compare with other <?= e(strtolower($cats[$p['cat']] ?? 'products')) ?></h2>
    <div class="list">
      <?php foreach ($others as $o): ?>
      <div class="list-row"><?= thumb($o) ?><div><a href="<?= e($o['url']) ?>"><strong><?= e($o['name']) ?></strong></a><small class="js-price"><?= money($o['best']) ?> on <?= store_name($o['win']) ?> · <?= e($o['win'] === 'a' ? $o['asOfA'] : $o['asOfF']) ?></small></div>
        <a class="btn btn-ghost" href="<?= e(url('compare', ['a' => $p['slug'], 'b' => $o['slug']])) ?>">Compare</a></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div></section></main>

<?php if ($go): ?>
<div class="buybar">
  <div><small>Cheapest on <?= store_name($p['win']) ?>, <?= e($p['win'] === 'a' ? $p['asOfA'] : $p['asOfF']) ?></small><span class="bb-price"><?= money($p['best']) ?></span></div>
  <a class="btn btn-rani" href="<?= e($go) ?>" target="_blank" rel="nofollow sponsored noopener">Buy on <?= store_name($p['win']) ?></a>
</div>
<?php endif; ?>
<?php page_foot(['page' => 'product']);
