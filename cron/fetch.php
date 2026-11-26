<?php
// Scheduled price fetch. Runs from the command line only (Hostinger hPanel > Advanced > Cron Jobs).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run this from a cron job.'); }
require __DIR__ . '/../app/boot.php';
require __DIR__ . '/../app/fetch.php';
foreach (run_fetch() as $line) echo '[' . date('Y-m-d H:i') . '] ' . $line . PHP_EOL;
