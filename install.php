<?php
// Run once after importing database/schema.sql, then DELETE this file.
require_once __DIR__ . '/includes/functions.php';
start_session();
$msg = ''; $done = false;
try {
    $count = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
} catch (Throwable $e) {
    exit('Database not ready. Import database/schema.sql in phpMyAdmin first, then reload this page.');
}
if ($count > 0) exit('Setup already done. Delete install.php from the server. <a href="login.php">Go to login</a>');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? ''; $pharm = trim($_POST['pharmacy'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $msg = 'Enter your name and a valid email.';
    elseif (strlen($pass) < 8) $msg = 'Password must be at least 8 characters.';
    else {
        db()->prepare('INSERT INTO users (role_id, full_name, email, password_hash) VALUES (1,?,?,?)')
            ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        if ($pharm !== '') db()->prepare("UPDATE settings SET setting_value=? WHERE setting_key='pharmacy_name'")->execute([$pharm]);
        $done = true;
    }
}
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="assets/css/style.css" rel="stylesheet"></head><body>
<div class="login-wrap"><div class="login-card">
<?php if ($done): ?>
  <h1>Setup complete</h1>
  <p>Super Admin created. <strong>Delete install.php now.</strong></p>
  <a class="btn btn-primary w-100" href="login.php">Go to login</a>
<?php else: ?>
  <h1>First-time setup</h1>
  <p class="text-muted">Create the Super Admin account.</p>
  <?php if ($msg): ?><div class="alert alert-danger py-2"><?= e($msg) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label class="form-label">Pharmacy name</label><input class="form-control mb-3" name="pharmacy" value="<?= e($_POST['pharmacy'] ?? '') ?>">
    <label class="form-label">Your full name</label><input class="form-control mb-3" name="name" required value="<?= e($_POST['name'] ?? '') ?>">
    <label class="form-label">Email</label><input class="form-control mb-3" type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>">
    <label class="form-label">Password (8+ characters)</label><input class="form-control mb-4" type="password" name="password" required minlength="8">
    <button class="btn btn-primary w-100">Create Super Admin</button>
  </form>
<?php endif; ?>
</div></div></body></html>
