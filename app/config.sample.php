<?php
// Copy this file to app/config.php and fill in your own values.
// Never share config.php or paste its contents anywhere: it holds your passwords and API keys.
return [
    'site_name'   => 'IndiBucket',
    'tagline'     => 'Amazon ya Flipkart? Jahan sasta, wahin se lo.',
    // Your site address, no trailing slash. Example: https://indibucket.in
    'base_url'    => 'https://yourdomain.com',
    // true on Hostinger (uses .htaccess for clean links like /p/phone-name). Set false if links give 404.
    'pretty_urls' => true,

    // Database. Create it in Hostinger hPanel > Databases > MySQL Databases, then fill in the three values.
    'db' => [
        'dsn'  => 'mysql:host=localhost;dbname=YOUR_DB_NAME;charset=utf8mb4',
        'user' => 'YOUR_DB_USER',
        'pass' => 'YOUR_DB_PASSWORD',
    ],

    // Categories shown on the site: 'short-code' => 'Display name'. Icons exist for the four codes below.
    'categories' => [
        'phones'  => 'Phones',
        'earbuds' => 'Earbuds',
        'watches' => 'Smartwatches',
        'power'   => 'Power banks',
    ],
    // "Best X under ₹Y" pages that get created for each category.
    'budgets' => [
        'phones'  => [10000, 15000, 20000, 25000, 30000],
        'earbuds' => [1000, 2000, 5000],
        'watches' => [2000, 3000, 5000],
        'power'   => [1000, 2000],
    ],

    // Amazon Creators API (Associates Central > Tools > Creators API).
    // Access needs an approved Associates account with recent qualifying sales.
    'amazon' => [
        'enabled'            => false,
        'credential_id'      => '',
        'credential_secret'  => '',
        // The version shown next to your credential in Associates Central, for example 3.2 or 2.2.
        'credential_version' => '3.2',
        'partner_tag'        => '',          // your tracking ID, for example indibucket-21
        'marketplace'        => 'www.amazon.in',
    ],

    // Flipkart Affiliate API (affiliate.flipkart.com > API > API Token).
    'flipkart' => [
        'enabled'         => false,
        'affiliate_id'    => '',
        'affiliate_token' => '',
    ],

    // Social links shown on the site ("Follow for deals"). Leave blank to hide.
    // Flipkart only pays for promotion on Facebook, Instagram, Snapchat and YouTube.
    // Do not promote affiliate links on Telegram: Flipkart's terms make that month's payout zero.
    'social' => [
        'instagram' => '',
        'youtube'   => '',
        'facebook'  => '',
    ],

    // Price history, deal scores and price alerts.
    // Amazon.in's Associates rules do not allow price tracking or price alerts on your site
    // unless Amazon agrees in writing. Keep this false unless you have that written approval.
    'price_tracking' => false,

    // "From" address for price alert emails (only used when price_tracking is true). Use a mailbox on your own domain.
    'mail_from' => 'alerts@yourdomain.com',
];
