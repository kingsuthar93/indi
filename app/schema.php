<?php
// Creates the database tables and starter content. Called by install.php.

function install_schema(): void
{
    $my = is_mysql();
    $pk = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $tables = [
        "CREATE TABLE IF NOT EXISTS admins (id $pk, username VARCHAR(60) NOT NULL UNIQUE, pass_hash VARCHAR(255) NOT NULL)",
        "CREATE TABLE IF NOT EXISTS products (id $pk, slug VARCHAR(160) NOT NULL UNIQUE, cat VARCHAR(40) NOT NULL, name VARCHAR(255) NOT NULL,
            spec VARCHAR(255) NOT NULL DEFAULT '', image VARCHAR(500) NOT NULL DEFAULT '',
            amazon_asin VARCHAR(20) NOT NULL DEFAULT '', amazon_url VARCHAR(1000) NOT NULL DEFAULT '', amazon_price INT NULL,
            flipkart_pid VARCHAR(40) NOT NULL DEFAULT '', flipkart_url VARCHAR(1000) NOT NULL DEFAULT '', flipkart_price INT NULL,
            upvotes INT NOT NULL DEFAULT 0, active INT NOT NULL DEFAULT 1, is_sample INT NOT NULL DEFAULT 0,
            amazon_checked_at DATETIME NULL, flipkart_checked_at DATETIME NULL,
            checked_at DATETIME NULL, created_at DATETIME NULL)",
        "CREATE TABLE IF NOT EXISTS price_history (id $pk, product_id INT NOT NULL, day DATE NOT NULL, best_price INT NOT NULL,
            amazon_price INT NULL, flipkart_price INT NULL, UNIQUE (product_id, day))",
        "CREATE TABLE IF NOT EXISTS posts (id $pk, slug VARCHAR(160) NOT NULL UNIQUE, title VARCHAR(255) NOT NULL, tag VARCHAR(60) NOT NULL DEFAULT '',
            cat VARCHAR(40) NOT NULL DEFAULT '', excerpt VARCHAR(500) NOT NULL DEFAULT '', body TEXT NOT NULL, read_min INT NOT NULL DEFAULT 3,
            published INT NOT NULL DEFAULT 1, created_at DATETIME NULL)",
        "CREATE TABLE IF NOT EXISTS sales (id $pk, name VARCHAR(120) NOT NULL, sale_date DATE NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS polls (id $pk, question VARCHAR(255) NOT NULL, active INT NOT NULL DEFAULT 1)",
        "CREATE TABLE IF NOT EXISTS poll_options (id $pk, poll_id INT NOT NULL, label VARCHAR(255) NOT NULL, votes INT NOT NULL DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS alerts (id $pk, product_id INT NOT NULL, email VARCHAR(190) NOT NULL, target INT NOT NULL, created_at DATETIME NULL, sent_at DATETIME NULL)",
        "CREATE TABLE IF NOT EXISTS clicks (id $pk, product_id INT NOT NULL, store VARCHAR(1) NOT NULL, created_at DATETIME NOT NULL)",
    ];
    foreach ($tables as $sql) db()->exec($sql . $end);
    // Columns added after the first release: add them to older databases.
    foreach (['amazon_checked_at', 'flipkart_checked_at'] as $col) {
        try { db()->exec("ALTER TABLE products ADD COLUMN $col DATETIME NULL"); } catch (Throwable $e) { /* already there */ }
    }
}

function seed_starter(): void
{
    $now = date('Y-m-d H:i:s');
    if (!q('SELECT COUNT(*) c FROM sales')->fetch()['c']) {
        $y = (int)date('Y');
        // Calendar markers only. Edit these in Admin > Sales when the stores announce their real dates.
        $bf = date('Y-m-d', strtotime("fourth thursday of november $y +1 day"));
        if ($bf < date('Y-m-d')) $bf = date('Y-m-d', strtotime('fourth thursday of november ' . ($y + 1) . ' +1 day'));
        $rd = ($y . '-01-26' >= date('Y-m-d')) ? $y . '-01-26' : ($y + 1) . '-01-26';
        $ye = ($y . '-12-25' >= date('Y-m-d')) ? $y . '-12-25' : ($y + 1) . '-12-25';
        $rows = [
            ['Black Friday week', $bf, 'Electronics and accessories usually see the deepest cuts. Deals often start a few days before the Friday.'],
            ['Year-end sales', $ye, "Clearance on this year's phones and laptops before the January launches."],
            ['Republic Day sales', $rd, 'One of the biggest sale weeks of the year on both stores, usually starting several days before the 26th.'],
        ];
        foreach ($rows as $r) q('INSERT INTO sales (name, sale_date, note) VALUES (?,?,?)', $r);
    }
    if (!q('SELECT COUNT(*) c FROM polls')->fetch()['c']) {
        q('INSERT INTO polls (question, active) VALUES (?,1)', ['You have ₹15,000. What do you buy?']);
        $pid = (int)db()->lastInsertId();
        foreach (['One good 5G phone', 'A cheaper phone plus ANC earbuds', 'A GPS watch and earbuds, save the rest'] as $l) {
            q('INSERT INTO poll_options (poll_id, label) VALUES (?,?)', [$pid, $l]);
        }
    }
    if (!q('SELECT COUNT(*) c FROM posts')->fetch()['c']) {
        foreach (starter_posts() as $p) {
            q('INSERT INTO posts (slug,title,tag,cat,excerpt,body,read_min,published,created_at) VALUES (?,?,?,?,?,?,?,1,?)',
                [slugify($p[0]), $p[0], $p[1], $p[2], $p[3], $p[4], $p[5], $now]);
        }
    }
}

function starter_posts(): array
{
    return [
        ['5G phone under ₹15,000: five things to check before you buy', 'Buying guide', 'phones',
         'Two phones at the same price can feel very different after six months. These checks tell them apart.',
         "## Screen first\n\nAn AMOLED panel gives deeper blacks and better outdoor visibility than LCD. At this budget you usually pick between AMOLED at 60 to 90Hz and LCD at 120Hz. If you watch a lot of video, take AMOLED.\n\n## RAM and storage\n\n8GB RAM with 128GB storage is the safe choice. 6GB works today but slows down sooner as apps grow. Check the storage type too: UFS is noticeably faster than eMMC.\n\n## Updates and charger\n\nLook for how many years of Android and security updates the brand promises, and whether the fast charger is in the box. A missing charger adds to the real price.\n\n## Then compare both stores\n\nThe same phone is often priced differently on Amazon and Flipkart, and bank offers differ too. Check the price battle before you pay.", 4],
        ['Is that 70% off real? How to spot a fake discount', 'Deal tips', '',
         'A big discount on a big MRP means nothing. Here is what to look at instead.',
         "## Ignore the MRP\n\nMany gadgets never sell at MRP. A product listed at ₹4,999 that usually sells at ₹1,499 is not 70% off. It is ₹1,499, the same as most weeks.\n\n## Compare stores, not MRPs\n\nThe same product is often priced differently on Amazon and Flipkart. That gap is real money; the gap from MRP often is not. Check both stores before you pay.\n\n## Count bank offers separately\n\nAn extra 10% with a card is real money only if you have that card. Compare the base price first, then add the offers you can actually use.\n\n## Know when the big sales are\n\nPrices on phones and gadgets often drop during the big sale weeks. If you can wait, check our list of upcoming sales.", 3],
        ['ANC earbuds under ₹2,000: paisa vasool ya skip?', 'Worth it or skip', 'earbuds',
         'Budget noise cancellation works, but only on some kinds of noise. Know which before you pay extra.',
         "## What it blocks\n\nBudget ANC is good at steady low sounds: bus and train rumble, AC hum, ceiling fans. It does little against voices, horns and office chatter.\n\n## Check battery with ANC on\n\nThe big battery number on the box is usually with ANC off. Expect noticeably less with it on, so look for that figure in the specs.\n\n## Fit matters more than decibels\n\nANC needs a good seal. If the tips do not fit your ears, a high rating will not help. Try all the tip sizes in the box before you decide to return them.\n\n## Verdict\n\nPaisa vasool if you commute daily. Skip if you mostly take calls at home; put the money towards better microphones instead.", 3],
        ['AMOLED display or built-in GPS: which smartwatch feature deserves your money?', 'Versus', 'watches',
         'On a tight budget you rarely get both done well. Pick by what you do most.',
         "## Take AMOLED if\n\nYou want a watch that looks sharp, shows notifications clearly in sunlight and has an always-on face. Most people use a smartwatch this way.\n\n## Take GPS if\n\nYou run, cycle or walk outdoors and want distance and pace without carrying your phone. Watches that borrow the phone's GPS are less accurate and drain the phone.\n\n## Do not pay extra for\n\nHundreds of sports modes, or health readings that the brand itself calls for reference only. Battery life and strap comfort affect you every day; those do not.", 3],
    ];
}

/** Optional sample products with 30 days of made-up prices, so the site can be seen working before real products are added. */
function seed_samples(): void
{
    $items = [
        ['phones', '5G phone, 6GB/128GB', '120Hz LCD · 5000mAh · 18W', 11999, 11499, .14, .1],
        ['phones', '5G phone, 8GB/128GB', 'AMOLED · 5000mAh · 45W', 14999, 15499, .06, -.5],
        ['phones', '5G phone, 8GB/256GB', '50MP OIS camera · AMOLED', 19999, 18999, .2, .15],
        ['earbuds', 'TWS earbuds, 40h battery', '13mm drivers · IPX5', 899, 999, .22, .2],
        ['earbuds', 'TWS earbuds with ANC', '30dB ANC · dual pairing', 1799, 1599, .12, 0],
        ['watches', 'Smartwatch, 1.83in display', 'Bluetooth calling · 7-day battery', 1299, 1199, .18, .05],
        ['watches', 'GPS fitness watch', 'Built-in GPS · 5ATM · 14-day battery', 4999, 4699, .16, .1],
        ['power', 'Power bank, 20000mAh', '33W USB-C PD · charges 3 devices', 1699, 1799, .2, .2],
    ];
    $now = date('Y-m-d H:i:s');
    mt_srand(7);
    foreach ($items as $i => $it) {
        [$cat, $name, $spec, $a, $f, $amp, $bias] = $it;
        $slug = 'sample-' . slugify($name);
        if (q('SELECT id FROM products WHERE slug=?', [$slug])->fetch()) continue;
        q('INSERT INTO products (slug,cat,name,spec,amazon_url,amazon_price,flipkart_url,flipkart_price,upvotes,active,is_sample,amazon_checked_at,flipkart_checked_at,checked_at,created_at)
           VALUES (?,?,?,?,?,?,?,?,?,1,1,?,?,?,?)',
            [$slug, $cat, 'Sample: ' . $name, $spec, 'https://www.amazon.in/', $a, 'https://www.flipkart.com/', $f, 10 + $i * 7, $now, $now, $now, $now]);
        $id = (int)db()->lastInsertId();
        $best = min($a, $f);
        for ($d = 29; $d >= 0; $d--) {
            $p = $d === 0 ? $best : (int)(round($best * (1 + $amp * (mt_rand() / mt_getrandmax() + $bias)) / 10) * 10);
            q('INSERT INTO price_history (product_id, day, best_price, amazon_price, flipkart_price) VALUES (?,?,?,?,?)',
                [$id, date('Y-m-d', strtotime("-$d days")), $p, $d === 0 ? $a : null, $d === 0 ? $f : null]);
        }
    }
}
