<?php
// Fetches fresh prices from the Amazon Creators API and the Flipkart Affiliate API,
// saves the current prices (and, only when price tracking is switched on, price history and alert emails).
// Run by cron/fetch.php on a schedule, or from Admin > "Fetch prices now".

function http_call(string $method, string $url, array $headers = [], $body = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['status' => $status, 'json' => is_string($raw) ? json_decode($raw, true) : null, 'raw' => (string)$raw, 'error' => $err];
}

/* ---------- Amazon Creators API ---------- */

function amazon_token(array &$log): ?string
{
    static $tok = null;
    if ($tok) return $tok;
    $c = cfg('amazon');
    $ver = (string)($c['credential_version'] ?? '3.2');
    $urls = [
        '2.1' => 'https://creatorsapi.auth.us-east-1.amazoncognito.com/oauth2/token',
        '2.2' => 'https://creatorsapi.auth.eu-south-2.amazoncognito.com/oauth2/token',
        '2.3' => 'https://creatorsapi.auth.us-west-2.amazoncognito.com/oauth2/token',
        '3.1' => 'https://api.amazon.com/auth/o2/token',
        '3.2' => 'https://api.amazon.co.uk/auth/o2/token',
        '3.3' => 'https://api.amazon.co.jp/auth/o2/token',
    ];
    if (!isset($urls[$ver])) { $log[] = "Amazon: unknown credential_version '$ver' in config."; return null; }
    if ($ver[0] === '3') {
        $r = http_call('POST', $urls[$ver], ['Content-Type: application/json'], json_encode([
            'grant_type' => 'client_credentials', 'client_id' => $c['credential_id'],
            'client_secret' => $c['credential_secret'], 'scope' => 'creatorsapi::default',
        ]));
    } else {
        $r = http_call('POST', $urls[$ver], [
            'Content-Type: application/x-www-form-urlencoded',
            'Authorization: Basic ' . base64_encode($c['credential_id'] . ':' . $c['credential_secret']),
        ], 'grant_type=client_credentials&scope=creatorsapi/default');
    }
    if ($r['status'] !== 200 || empty($r['json']['access_token'])) {
        $log[] = 'Amazon: could not sign in (HTTP ' . $r['status'] . '). Check credential_id, credential_secret and credential_version. ' . substr($r['raw'] ?: $r['error'], 0, 200);
        return null;
    }
    return $tok = $r['json']['access_token'];
}

/** Returns [ASIN => ['title','image','price','url']] for up to 10 ASINs. */
function amazon_get_items(array $asins, array &$log): array
{
    $tok = amazon_token($log);
    if (!$tok) return [];
    $c = cfg('amazon');
    $ver = (string)($c['credential_version'] ?? '3.2');
    $auth = 'Authorization: Bearer ' . $tok . ($ver[0] === '2' ? ', Version ' . $ver : '');
    $r = http_call('POST', 'https://creatorsapi.amazon/catalog/v1/getItems', [
        $auth, 'Content-Type: application/json', 'x-marketplace: ' . $c['marketplace'],
    ], json_encode([
        'itemIds' => array_values($asins), 'itemIdType' => 'ASIN', 'marketplace' => $c['marketplace'], 'partnerTag' => $c['partner_tag'],
        'resources' => ['offersV2.listings.price', 'offersV2.listings.availability'],
    ]));
    if ($r['status'] !== 200) {
        $log[] = 'Amazon: getItems failed (HTTP ' . $r['status'] . '). ' . substr($r['raw'] ?: $r['error'], 0, 200);
        return [];
    }
    $out = [];
    foreach (($r['json']['itemsResult']['items'] ?? []) as $it) {
        if (empty($it['asin'])) continue;
        $price = $it['offersV2']['listings'][0]['price']['money']['amount'] ?? null;
        $out[$it['asin']] = [
            'title' => $it['itemInfo']['title']['displayValue'] ?? '',
            'image' => $it['images']['primary']['large']['url'] ?? ($it['images']['primary']['medium']['url'] ?? ''),
            'price' => $price !== null ? (int)round((float)$price) : null,
            'url'   => $it['detailPageURL'] ?? '',
        ];
    }
    return $out;
}

/* ---------- Flipkart Affiliate API ---------- */

function flipkart_get_product(string $pid, array &$log): ?array
{
    $c = cfg('flipkart');
    $r = http_call('GET', rtrim((string)cfg('flipkart.api_base', 'https://affiliate-api.flipkart.net/affiliate'), '/') . '/1.0/product.json?id=' . rawurlencode($pid), [
        'Fk-Affiliate-Id: ' . $c['affiliate_id'], 'Fk-Affiliate-Token: ' . $c['affiliate_token'],
    ]);
    if ($r['status'] !== 200 || !is_array($r['json'])) {
        $log[] = "Flipkart: lookup failed for $pid (HTTP " . $r['status'] . '). ' . substr($r['raw'] ?: $r['error'], 0, 160);
        return null;
    }
    $j = $r['json'];
    $item = isset($j['productBaseInfoV1']) ? $j : ($j['productInfoList'][0] ?? ($j['products'][0] ?? null));
    $x = is_array($item) ? flipkart_item($item) : null;
    if (!$x) { $log[] = "Flipkart: no product data returned for $pid."; return null; }
    return $x;
}

/** Turns one Flipkart API product into the fields the site uses. Price is null when out of stock. */
function flipkart_item(array $item): ?array
{
    $b = $item['productBaseInfoV1'] ?? null;
    if (!$b || empty($b['productId'])) return null;
    $price = $b['flipkartSpecialPrice']['amount'] ?? ($b['flipkartSellingPrice']['amount'] ?? null);
    $imgs = is_array($b['imageUrls'] ?? null) ? $b['imageUrls'] : [];
    $specs = array_values(array_filter((array)($item['categorySpecificInfoV1']['keySpecs'] ?? []), 'is_string'));
    $cat = $b['categoryPath'] ?? '';
    return [
        'pid'   => (string)$b['productId'],
        'title' => trim((string)($b['title'] ?? '')),
        'brand' => (string)($b['productBrand'] ?? ''),
        'spec'  => implode(' · ', array_slice($specs, 0, 3)),
        'cat'   => is_string($cat) ? $cat : json_encode($cat),
        'image' => $imgs['400x400'] ?? ($imgs['200x200'] ?? ($imgs ? (string)reset($imgs) : '')),
        'price' => ($price !== null && !empty($b['inStock'])) ? (int)round((float)$price) : null,
        'url'   => (string)($b['productUrl'] ?? ''),
    ];
}

/** Keyword search, up to 10 results. */
function flipkart_search(string $query, array &$log, int $count = 10): array
{
    $c = cfg('flipkart');
    $r = http_call('GET', rtrim((string)cfg('flipkart.api_base', 'https://affiliate-api.flipkart.net/affiliate'), '/') . '/1.0/search.json?query=' . rawurlencode($query) . '&resultCount=' . max(1, min(10, $count)), [
        'Fk-Affiliate-Id: ' . $c['affiliate_id'], 'Fk-Affiliate-Token: ' . $c['affiliate_token'],
    ]);
    if ($r['status'] !== 200 || !is_array($r['json'])) {
        $log[] = "Flipkart: search \"$query\" failed (HTTP " . $r['status'] . '). ' . substr($r['raw'] ?: $r['error'], 0, 200);
        return [];
    }
    return array_values(array_filter(array_map('flipkart_item', (array)($r['json']['productInfoList'] ?? []))));
}

/* ---------- email (only used when price tracking is switched on) ---------- */

function send_alert_mail(string $to, array $p, int $target): bool
{
    $site = cfg('site_name', 'IndiBucket');
    $subject = "Price drop on {$p['name']}";
    $body = "Good news. {$p['name']} has reached your target of " . money($target) . ".\n\n"
        . "See today's prices here: {$p['url']}\n\n"
        . "You asked $site for this one-time alert. We will not email you about this product again unless you set a new alert.";
    $from = cfg('mail_from', 'alerts@localhost');
    return @mail($to, $subject, $body, "From: $site <$from>\r\nContent-Type: text/plain; charset=UTF-8");
}

/* ---------- the run ---------- */

function run_fetch(): array
{
    $log = [];
    $now = date('Y-m-d H:i:s');
    $rows = q('SELECT * FROM products WHERE active=1 AND is_sample=0 ORDER BY id')->fetchAll();
    if (!$rows) { $log[] = 'No products to check. Add products in the admin panel first.'; return $log; }

    $amazonOn = cfg('amazon.enabled') && function_exists('curl_init');
    $flipOn = cfg('flipkart.enabled') && function_exists('curl_init');
    if (!$amazonOn) $log[] = 'Amazon API is off in config. Amazon shows a "Check price" link with no price.';
    if (!$flipOn) $log[] = 'Flipkart API is off in config. Flipkart shows a "Check price" link with no price.';

    // Amazon: ten ASINs per call.
    $amz = [];
    if ($amazonOn) {
        $asins = array_values(array_unique(array_filter(array_column($rows, 'amazon_asin'))));
        foreach (array_chunk($asins, 10) as $chunk) {
            $amz += amazon_get_items($chunk, $log);
            usleep(1100000); // stay well inside the API's request rate
        }
    }

    $updated = 0;
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $set = [];
        // Amazon: keep only the price and link, never the title or image (Amazon forbids storing images).
        if ($amazonOn && $r['amazon_asin'] !== '') {
            $x = $amz[$r['amazon_asin']] ?? null;
            $set['amazon_price'] = $x['price'] ?? null;
            $set['amazon_checked_at'] = $x && $x['price'] !== null ? $now : null;
            if ($x && $x['url'] !== '') $set['amazon_url'] = $x['url'];
        }
        if ($flipOn && $r['flipkart_pid'] !== '') {
            $x = flipkart_get_product($r['flipkart_pid'], $log);
            $set['flipkart_price'] = $x['price'] ?? null;
            $set['flipkart_checked_at'] = $x && $x['price'] !== null ? $now : null;
            if ($x && $x['url'] !== '') $set['flipkart_url'] = $x['url'];
            if ($x && $x['image'] !== '') $set['image'] = $x['image'];
            usleep(100000);
        }
        $set['checked_at'] = $now;
        $cols = implode(', ', array_map(fn($k) => "$k=?", array_keys($set)));
        q("UPDATE products SET $cols WHERE id=?", [...array_values($set), $id]);
        $r = array_merge($r, $set);
        record_price($id, fresh_price($r['amazon_price'], $r['amazon_checked_at'] ?? null), fresh_price($r['flipkart_price'], $r['flipkart_checked_at'] ?? null));
        $updated++;
    }
    $log[] = "Checked $updated products.";

    if (!tracking()) return $log;
    // Price alert emails (only when Amazon has approved price tracking in writing).
    $sent = 0;
    $byId = [];
    foreach (load_products() as $p) $byId[$p['id']] = $p;
    foreach (q('SELECT * FROM alerts WHERE sent_at IS NULL')->fetchAll() as $al) {
        $p = $byId[$al['product_id']] ?? null;
        if (!$p || $p['best'] === null || $p['best'] > (int)$al['target']) continue;
        if (send_alert_mail($al['email'], $p, (int)$al['target'])) {
            q('UPDATE alerts SET sent_at=? WHERE id=?', [$now, $al['id']]);
            $sent++;
        }
    }
    if ($sent) $log[] = "Sent $sent price alert emails.";
    return $log;
}
