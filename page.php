<?php
require __DIR__ . '/app/boot.php';
$site = cfg('site_name', 'IndiBucket');
$from = cfg('mail_from', '');
$about = tracking()
    ? "## What we do\n\n$site compares prices for the same product on Amazon and Flipkart, tracks how those prices change, and gives each deal a score out of 10 so you can tell a real discount from a fake one.\n\n## How the deal score works\n\nWe compare today's best price with the product's average price over the last 30 days. A score of 8 or more means today's price is well below normal. A score of 4 or less means the price has gone up recently.\n\n## How we earn\n\nWhen you buy through our links, the store may pay us a commission. It never changes the price you pay, and it does not decide which store we show as cheaper."
    : "## What we do\n\n$site shows the price of the same product on Amazon and Flipkart side by side, so you can see which store is cheaper right now.\n\n## Where the prices come from\n\nPrices come straight from the Amazon and Flipkart affiliate programmes and are refreshed every few hours. Each price shows when we last checked it, and we hide any price older than 24 hours.\n\n## How we earn\n\nWhen you buy through our links, the store may pay us a commission. It never changes the price you pay, and it does not decide which store we show as cheaper.";
$collect = tracking()
    ? "If you set a price alert, we store your email address, the product and your target price so we can send that alert. We do not use the address for anything else.\n\n"
    : "We do not ask for your name or email address.\n\n";
$pages = [
    'about' => ['About ' . $site, $about],
    'disclosure' => ['Affiliate disclosure', "$site takes part in the Amazon Associates programme and the Flipkart Affiliate programme. As an Amazon Associate we earn from qualifying purchases.\n\nWhen you click a link to Amazon or Flipkart on this site and buy something, we may earn a commission at no extra cost to you.\n\n" . PRICE_DISCLAIMER . " The price and availability shown on the store's own page at the time of purchase apply to your order.\n\n$site is not run by, sponsored by or connected to Amazon or Flipkart. Product names belong to their owners."],
    'privacy' => ['Privacy', "## What we collect\n\n" . $collect . "We count clicks on store links (which product and which store) to learn which deals are useful. These counts are not linked to you.\n\nProducts you save and your game scores stay in your own browser and are not sent to us.\n\n## Cookies\n\nWe set one session cookie so votes and forms work. When you follow a link to Amazon or Flipkart, those stores set their own cookies under their own policies.\n\n## Contact\n\nFor any question about your data, write to " . ($from ?: 'us') . ".\n\nThis page is a general template. Review it with your own details before launch."],
];
$k = (string)($_GET['p'] ?? '');
if (!isset($pages[$k])) not_found();
page_head($pages[$k][0]);
echo '<main><section class="sec"><div class="wrap"><article class="article"><h1 class="h-page">' . e($pages[$k][0]) . '</h1>' . render_body($pages[$k][1]) . '</article></div></section></main>';
page_foot(['page' => 'static']);
