<?php
// Creates a fresh build database with the tables, starter guides, sale dates and poll. No admin account is needed.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/boot.php';
require __DIR__ . '/../app/schema.php';
install_schema();
seed_starter();
echo "Build database ready.\n";
