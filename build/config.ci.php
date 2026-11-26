<?php
// Config for the automatic GitHub build (.github/workflows/build-site.yml).
// API keys come from the repository's Actions secrets at build time. Never write keys into this file.
$c = require __DIR__ . '/../app/config.sample.php';
$env = fn(string $k, string $d = '') => (string)(getenv($k) ?: $d);

$c['base_url'] = '';
$c['pretty_urls'] = false;
$c['static'] = true;
$c['db'] = ['dsn' => 'sqlite:' . $env('IB_DB', sys_get_temp_dir() . '/indibucket-build.sqlite'), 'user' => null, 'pass' => null];
$c['flipkart'] = [
    'enabled'         => true,
    'affiliate_id'    => $env('FLIPKART_AFFILIATE_ID'),
    'affiliate_token' => $env('FLIPKART_AFFILIATE_TOKEN'),
    'api_base'        => $env('FLIPKART_API_BASE', 'https://affiliate-api.flipkart.net/affiliate'),
];
// Amazon needs each product's ASIN; the automatic build lists Flipkart products only for now.
$c['amazon']['enabled'] = false;
$c['social'] = ['instagram' => $env('SOCIAL_INSTAGRAM'), 'youtube' => $env('SOCIAL_YOUTUBE'), 'facebook' => $env('SOCIAL_FACEBOOK')];
$c['price_tracking'] = false;
return $c;
