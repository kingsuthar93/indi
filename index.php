<?php
require __DIR__ . '/app/boot.php';
if (!installed()) { header('Location: ' . rtrim((string)cfg('base_url', ''), '/') . '/install.php'); exit; }

$P = load_products();
$T = tracking();
$cats = cfg('categories', []);
$priced = array_values(array_filter($P, fn($p) => $p['best'] !== null));
$loot = null;
if ($priced) {
    $sorted = $priced;
    usort($sorted, $T
        ? fn($x, $y) => [($y['score'] ?? 0), $y['save']] <=> [($x['score'] ?? 0), $x['save']]
        : fn($x, $y) => [$y['save'], $x['best']] <=> [$x['save'], $y['best']]);
    $loot = $sorted[0];
}
$sales = q('SELECT * FROM sales WHERE sale_date >= ? ORDER BY sale_date', [date('Y-m-d', strtotime('-6 days'))])->fetchAll();
$posts = q('SELECT slug,title,tag,excerpt,read_min FROM posts WHERE published=1 ORDER BY id DESC LIMIT 4')->fetchAll();
$poll = q('SELECT * FROM polls WHERE active=1 ORDER BY id DESC LIMIT 1')->fetch();
$pollData = null;
if ($poll) {
    $pollData = ['id' => (int)$poll['id'], 'question' => $poll['question'], 'voted' => $_SESSION['poll_' . $poll['id']] ?? null,
        'options' => array_map(fn($o) => ['id' => (int)$o['id'], 'label' => $o['label'], 'votes' => (int)$o['votes']],
            q('SELECT * FROM poll_options WHERE poll_id=? ORDER BY id', [$poll['id']])->fetchAll())];
}
$lastCheck = $P ? max(array_map(fn($p) => (string)$p['checked'], $P)) : null;
$social = array_filter((array)cfg('social', []), fn($u) => is_string($u) && preg_match('#^https://#', $u));
$days = $loot ? $loot['days'] : 30;

page_head('', 'Compare Amazon and Flipkart prices for the same product and see which store is cheaper right now.', ['canonical' => url('home'), 'tab' => 'deals']);
?>
<main>
<div class="hero" id="top"><div class="wrap">
  <div>
    <span class="pill">Jahan sasta, wahin se lo</span>
    <h1>Amazon or Flipkart? <em>We show you where it's cheaper.</em></h1>
    <p class="lead"><?= $T ? 'Same product, two stores. We check both prices every few hours and stamp every deal with one word: buy now, okay, or wait.' : 'Same product, two stores. We check both prices every few hours, put the cheaper one on top, and you tap to buy there.' ?></p>
    <div class="hero-cta"><a class="btn btn-rani" href="#deals">See today's deals</a><a class="btn btn-ghost" href="#finder">Find my product</a></div>
  </div>
  <?php if ($loot): $off = ($loot['avg'] && $loot['best'] < $loot['avg']) ? (int)round((1 - $loot['best'] / $loot['avg']) * 100) : 0; $go = $loot['win'] === 'a' ? $loot['goA'] : $loot['goF']; ?>
  <div class="loot">
    <p class="eyebrow">Deal of the day</p>
    <h2 class="loot-name"><a href="<?= e($loot['url']) ?>"><?= e($loot['name']) ?></a></h2>
    <div class="loot-price"><span class="price"><?= money($loot['best']) ?></span><?= seal($loot) ?></div>
    <p class="was">On <?= store_name($loot['win']) ?> <span class="asof-l">(<?= e($loot['win'] === 'a' ? $loot['asOfA'] : $loot['asOfF']) ?>)</span><?= $loot['save'] > 0 ? ', ' . money($loot['save']) . ' less than ' . store_name($loot['win'] === 'a' ? 'f' : 'a') : '' ?>.<?= $off > 0 && $loot['score'] !== null ? ' ' . $off . '% below its usual price.' : '' ?></p>
    <div class="loot-row">
      <a class="btn" href="<?= e($go ?: $loot['url']) ?>"<?= $go ? ' target="_blank" rel="nofollow sponsored noopener"' : '' ?>>Buy on <?= store_name($loot['win']) ?></a>
      <span>Next deal in <span class="timer" id="timer">--:--:--</span></span>
    </div>
    <p class="stamp"><a href="#price-note" style="color:inherit">About these prices</a></p>
  </div>
  <?php else: ?>
  <div class="loot"><p class="eyebrow">Deal of the day</p><h2 class="loot-name">Coming soon</h2><p>The best deal of the day appears here once products are added.</p></div>
  <?php endif; ?>
</div></div>

<section class="sec tint" aria-labelledby="how-h"><div class="wrap">
  <div class="head"><h2 id="how-h">How it works</h2></div>
  <ol class="steps">
    <li class="step"><span class="step-n">1</span><div><strong>We check both stores</strong><p>Amazon and Flipkart prices for the same product, straight from each store, refreshed every few hours.</p></div></li>
    <?php if ($T): ?>
    <li class="step"><span class="step-n">2</span><div><strong>We look at the last <?= (int)max(7, $days) ?> days</strong><p>A big "70% off" means nothing if the price is always that low. The meter shows where today's price sits.</p></div></li>
    <li class="step"><span class="step-n">3</span><div><strong>You get one word</strong><p>Every deal gets a stamp, so you know what to do.</p>
      <div class="legend"><span class="seal seal-buy">Buy now</span><span class="seal seal-ok">Okay price</span><span class="seal seal-wait">Wait</span></div></div></li>
    <?php else: ?>
    <li class="step"><span class="step-n">2</span><div><strong>The cheaper one goes on top</strong><p>It turns green and shows how much you save, like <em class="cheaper">Cheaper by ₹1,000</em></p></div></li>
    <li class="step"><span class="step-n">3</span><div><strong>Tap to buy there</strong><p>You go straight to that store's page. You pay the store's price; nothing extra.</p></div></li>
    <?php endif; ?>
  </ol>
</div></section>

<section class="sec" id="deals" aria-labelledby="deals-h"><div class="wrap">
  <div class="head"><h2 id="deals-h">Today's deals</h2><p class="sub">Tap a store to buy there. Each price shows when we last checked it.</p></div>
  <div class="toolbar">
    <div class="chips scroller" id="filters" role="group" aria-label="Filter by category"></div>
    <div class="sortline"><span id="dealCount"></span><label>Sort <select id="sort"><?php if ($T): ?><option value="score">Best deals first</option><?php endif; ?><option value="save">Biggest saving</option><option value="price">Lowest price</option><option value="votes">Most liked</option></select></label></div>
  </div>
  <div class="grid" id="grid"></div>
  <div class="budget-links">
    <h3>Shop by budget</h3>
    <div class="chips scroller">
      <?php foreach (cfg('budgets', []) as $cat => $list): if (!isset($cats[$cat])) continue; foreach ($list as $u): ?>
        <a class="chip" href="<?= e(url('best', ['cat' => $cat, 'under' => $u])) ?>"><?= e($cats[$cat]) ?> under <?= money($u) ?></a>
      <?php endforeach; endforeach; ?>
    </div>
  </div>
</div></section>

<section class="sec tint" id="finder" aria-labelledby="finder-h"><div class="wrap">
  <div class="head"><h2 id="finder-h">Find my product</h2><p class="sub">Answer three quick questions. Your top three update as you tap.</p></div>
  <div class="quiz">
    <form id="quizForm">
      <fieldset><legend><span class="qn">1</span>What are you buying?</legend><div class="chips" id="qCat"></div></fieldset>
      <fieldset><legend><span class="qn">2</span><label for="qBudget">How much can you spend?</label></legend>
        <input type="range" id="qBudget">
        <div class="range-out"><span class="num" id="qMin"></span><strong class="num" id="qVal"></strong><span class="num" id="qMax"></span></div>
      </fieldset>
      <fieldset><legend><span class="qn">3</span>What matters most?</legend><div class="chips" id="qPri"></div></fieldset>
    </form>
    <div class="matches" id="matches" aria-live="polite"></div>
  </div>
</div></section>

<section class="sec" id="tools" aria-labelledby="tools-h"><div class="wrap">
  <div class="head"><h2 id="tools-h"><?= $T ? 'Price tools' : 'Compare two products' ?></h2><p class="sub"><?= $T ? 'Check if a price is really low, or put two products side by side.' : 'Put two products side by side to see which is the better buy today.' ?></p></div>
  <div class="tools">
    <?php if ($T): ?>
    <div class="panel">
      <h3>Is this a good price?</h3>
      <form id="chkForm" novalidate>
        <div class="field"><label for="chkUrl">Paste an Amazon or Flipkart link</label>
          <div class="inline"><input class="inp" type="url" id="chkUrl" placeholder="https://www.amazon.in/..." autocomplete="off"><button class="btn btn-rani" type="submit">Check</button></div></div>
        <div class="field"><label for="chkPick">Or pick a product</label><select class="inp" id="chkPick"></select></div>
      </form>
      <div id="chkOut" aria-live="polite"></div>
    </div>
    <?php endif; ?>
    <div class="panel">
      <h3>Compare two products</h3>
      <div class="field"><label for="cmpA">First product</label><select class="inp" id="cmpA"></select></div>
      <div class="field"><label for="cmpB">Second product</label><select class="inp" id="cmpB"></select></div>
      <div id="cmpOut" aria-live="polite"></div>
    </div>
  </div>
</div></section>

<?php if ($sales): ?>
<section class="sec tint" id="sales" aria-labelledby="sales-h"><div class="wrap">
  <div class="head"><h2 id="sales-h">Upcoming sales</h2><p class="sub">Dates are updated as the stores announce them.<?= count($sales) > 1 ? ' <span class="swipe-hint">Swipe for more.</span>' : '' ?></p></div>
  <div class="hscroll">
    <?php foreach ($sales as $s): $n = (int)round((strtotime($s['sale_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
    <article class="sale">
      <div class="days"><?= $n > 0 ? $n . ' <small>' . ($n === 1 ? 'day' : 'days') . ' to go</small>' : '<small>On now</small>' ?></div>
      <h3><?= e($s['name']) ?></h3><p class="num"><?= e(date('j F Y', strtotime($s['sale_date']))) ?></p><p><?= e($s['note']) ?></p>
    </article>
    <?php endforeach; ?>
  </div>
</div></section>
<?php endif; ?>

<section class="sec" id="play" aria-labelledby="play-h"><div class="wrap">
  <div class="head"><h2 id="play-h">Play before you pay</h2><p class="sub">Two minutes, no sign-up.</p></div>
  <div class="play">
    <div class="panel" id="game">
      <h3>Guess the price</h3>
      <div class="guess-prod"><span class="ico" id="gIco"></span><div><strong id="gName"></strong><small class="tally block" id="gSpec"></small></div></div>
      <label for="gSlider" class="tally">Slide to your guess for the cheaper store</label>
      <div class="guess-val num" id="gVal"></div>
      <input type="range" id="gSlider">
      <div class="reveal" id="gReveal" hidden></div>
      <div class="row"><button class="btn btn-rani" id="gLock">Lock my guess</button><button class="btn btn-ghost" id="gNext">Next product</button></div>
      <p class="tally" id="gTally" style="margin-top:10px"></p>
    </div>
    <?php if ($pollData): ?>
    <div class="panel" id="poll"><h3><?= e($pollData['question']) ?></h3><div id="pollOpts"></div><p class="tally" id="pollNote" style="margin-top:12px">Vote to see how others split.</p></div>
    <?php endif; ?>
  </div>
</div></section>

<?php if ($posts): ?>
<section class="sec tint" id="blog" aria-labelledby="blog-h"><div class="wrap">
  <div class="head"><h2 id="blog-h">Read before you buy</h2><p class="sub">Short buying guides in plain words. <span class="swipe-hint">Swipe for more.</span></p></div>
  <div class="hscroll">
    <?php foreach ($posts as $po): ?>
    <a class="post" href="<?= e(url('blog', ['slug' => $po['slug']])) ?>"><?php if ($po['tag']): ?><span class="ptag"><?= e($po['tag']) ?></span><?php endif; ?><h3><?= e($po['title']) ?></h3><p><?= e($po['excerpt']) ?></p><span class="more">Read · <?= (int)$po['read_min'] ?> min</span></a>
    <?php endforeach; ?>
  </div>
  <p class="more-link"><a href="<?= e(url('blog')) ?>">All guides</a></p>
</div></section>
<?php endif; ?>

<section class="sec" id="bucket" aria-labelledby="bucket-h"><div class="wrap">
  <div class="head"><h2 id="bucket-h">Saved</h2><p class="sub">Tap the bucket on any deal to keep it here. Saved items stay on this phone or computer.</p></div>
  <div class="panel" id="bucketList"></div>
  <?php if ($social): ?>
  <div class="band">
    <div><h3 class="band-h">Daily deals in your feed</h3><p>Follow us for the best price gaps between Amazon and Flipkart.</p></div>
    <div class="row" style="margin-top:0"><?php foreach ($social as $net => $u): ?><a class="btn btn-gold" href="<?= e($u) ?>" target="_blank" rel="noopener"><?= e(ucfirst($net)) ?></a><?php endforeach; ?></div>
  </div>
  <?php endif; ?>
</div></section>
</main>
<?php
$strip = fn($p) => array_diff_key($p, ['asin' => 1, 'pid' => 1, 'checked' => 1]);
page_foot(['page' => 'home', 'products' => array_map($strip, $P), 'cats' => $cats, 'poll' => $pollData, 'votes' => array_keys($_SESSION['votes'] ?? [])]);
