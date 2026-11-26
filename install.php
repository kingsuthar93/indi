<?php
// One-time setup: creates the database tables and your admin login. Delete this file after it succeeds.
require __DIR__ . '/app/boot.php';
require __DIR__ . '/app/schema.php';

$msg = '';
$done = false;
try {
    db();
    $hasAdmin = installed() && q('SELECT COUNT(*) c FROM admins')->fetch()['c'] > 0;
} catch (Throwable $ex) {
    $hasAdmin = false;
    $msg = 'Could not connect to the database. Check the db settings in app/config.php. Details: ' . $ex->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$hasAdmin && $msg === '') {
    $user = trim($_POST['username'] ?? '');
    $pass = (string)($_POST['password'] ?? '');
    if (!csrf_ok()) $msg = 'The form expired. Reload the page and try again.';
    elseif (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $user)) $msg = 'Choose a username of 3 to 40 letters or numbers.';
    elseif (strlen($pass) < 10) $msg = 'Choose a password of at least 10 characters.';
    else {
        install_schema();
        seed_starter();
        if (!empty($_POST['samples'])) seed_samples();
        q('INSERT INTO admins (username, pass_hash) VALUES (?,?)', [$user, password_hash($pass, PASSWORD_DEFAULT)]);
        $done = true;
    }
}
page_head('Set up', '', ['tabbar' => false]);
?>
<main><section class="sec"><div class="wrap narrow">
<?php if ($done): ?>
  <div class="head"><h1 class="h-page">Setup complete</h1><p class="sub">Your tables and admin login are ready. Delete <code>install.php</code> from your hosting now, then sign in.</p></div>
  <a class="btn btn-rani" href="<?= e(url('admin')) ?>">Go to the admin panel</a>
<?php elseif ($hasAdmin): ?>
  <div class="head"><h1 class="h-page">Already set up</h1><p class="sub">An admin account exists. Delete <code>install.php</code> from your hosting.</p></div>
  <a class="btn btn-rani" href="<?= e(url('admin')) ?>">Go to the admin panel</a>
<?php else: ?>
  <div class="head"><h1 class="h-page">Set up IndiBucket</h1><p class="sub">This creates the database tables and your admin login.</p></div>
  <?php if ($msg): ?><p class="note warn"><?= e($msg) ?></p><?php endif; ?>
  <form method="post" class="panel form">
    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
    <div class="field"><label for="username">Admin username</label><input class="inp" id="username" name="username" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>"></div>
    <div class="field"><label for="password">Admin password (10 characters or more)</label><input class="inp" id="password" name="password" type="password" required minlength="10" autocomplete="new-password"></div>
    <label class="check"><input type="checkbox" name="samples" value="1"> Load sample products so I can see the site working. I will delete them before launch.</label>
    <div class="row"><button class="btn btn-rani" type="submit">Create tables and admin login</button></div>
  </form>
<?php endif; ?>
</div></section></main>
<?php page_foot();
