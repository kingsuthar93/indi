<?php
require __DIR__ . '/app/boot.php';
$a = find_product((string)($_GET['a'] ?? ''));
$b = find_product((string)($_GET['b'] ?? ''));
if (!$a || !$b || $a['id'] === $b['id']) not_found();

$sa = $a['score'] ?? 0; $sb = $b['score'] ?? 0;
$w = $sa !== $sb ? ($sa > $sb ? $a : $b) : (($a['best'] ?? PHP_INT_MAX) <= ($b['best'] ?? PHP_INT_MAX) ? $a : $b);
$cell = fn($val, bool $better) => '<td' . ($better ? ' class="better"' : '') . '>' . $val . '</td>';
$lower = fn($x, $y) => ($x !== null && $y !== null && $x !== $y) ? ($x < $y ? 'a' : 'b') : '';
$higher = fn($x, $y) => ($x !== null && $y !== null && $x !== $y) ? ($x > $y ? 'a' : 'b') : '';
$row = function (string $label, string $va, string $vb, string $better = '') use ($cell) {
    echo '<tr><th scope="row">' . e($label) . '</th>' . $cell($va, $better === 'a') . $cell($vb, $better === 'b') . '</tr>';
};
page_head($a['name'] . ' vs ' . $b['name'], 'Side-by-side prices, deal scores and price lows for ' . $a['name'] . ' and ' . $b['name'] . '.',
    ['canonical' => url('compare', ['a' => $a['slug'], 'b' => $b['slug']]), 'back' => ['Deals', url('home') . '#deals'], 'tab' => 'deals']);
?>
<main><section class="sec"><div class="wrap">
  <p class="crumbs"><a href="<?= e(url('home')) ?>">Home</a> / Compare</p>
  <div class="head"><h1 class="h-page"><?= e($a['name']) ?> <span class="vs-word">vs</span> <?= e($b['name']) ?></h1></div>
  <div class="panel"><div class="cmp"><table>
    <thead><tr><td></td><th scope="col"><a href="<?= e($a['url']) ?>"><?= e($a['name']) ?></a></th><th scope="col"><a href="<?= e($b['url']) ?>"><?= e($b['name']) ?></a></th></tr></thead>
    <tbody>
    <?php
    $row('Key specs', e($a['spec']), e($b['spec']));
    $row('Best price', money($a['best']), money($b['best']), $lower($a['best'], $b['best']));
    $row('Cheaper on', store_name($a['win']), store_name($b['win']));
    $row('Amazon', $a['a'] !== null ? money($a['a']) . ' <small class="asof">' . e($a['asOfA']) . '</small>' : 'Check price', $b['a'] !== null ? money($b['a']) . ' <small class="asof">' . e($b['asOfA']) . '</small>' : 'Check price');
    $row('Flipkart', $a['f'] !== null ? money($a['f']) . ' <small class="asof">' . e($a['asOfF']) . '</small>' : 'Check price', $b['f'] !== null ? money($b['f']) . ' <small class="asof">' . e($b['asOfF']) . '</small>' : 'Check price');
    if (tracking()) {
        $row('Recent low', money($a['low']), money($b['low']));
        $row('Deal score', $a['score'] !== null ? $a['score'] . '/10' : 'Soon', $b['score'] !== null ? $b['score'] . '/10' : 'Soon', $higher($a['score'], $b['score']));
    }
    ?>
    </tbody></table></div>
    <p class="verdict hi">Better deal today: <?= e($w['name']) ?>.</p>
    <p class="tally">This compares today's prices, not which product suits you better. Check the specs against what you need.</p>
    <p class="price-note"><?= e(PRICE_DISCLAIMER) ?></p>
    <div class="row">
      <?php foreach ([$a, $b] as $p): $go = $p['win'] === 'a' ? $p['goA'] : $p['goF']; if ($go): ?>
      <a class="btn <?= $p['id'] === $w['id'] ? 'btn-rani' : 'btn-ghost' ?>" href="<?= e($go) ?>" target="_blank" rel="nofollow sponsored noopener"><?= e($p['name']) ?> on <?= store_name($p['win']) ?></a>
      <?php endif; endforeach; ?>
    </div>
  </div>
</div></section></main>
<?php page_foot(['page' => 'compare']);
