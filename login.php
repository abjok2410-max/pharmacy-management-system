<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) redirect('modules/dashboard/index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (too_many_attempts($email, $ip)) {
        $error = 'Too many failed attempts. Try again in ' . LOCKOUT_MINUTES . ' minutes.';
    } elseif (attempt_login($email, $pass)) {
        redirect('modules/dashboard/index.php');
    } else {
        $error = 'Wrong email or password, or the account is disabled.';
    }
}
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in | <?= e(setting('pharmacy_name', 'Pharmacy')) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;600;700&display=swap" rel="stylesheet">
<link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head><body>
<div class="login-wrap">
  <form class="login-card" method="post" autocomplete="off">
    <h1><?= e(setting('pharmacy_name', 'Pharmacy')) ?></h1>
    <p class="text-muted">Log in to manage your pharmacy.</p>
    <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <label class="form-label" for="email">Email</label>
    <input class="form-control mb-3" id="email" type="email" name="email" required autofocus>
    <label class="form-label" for="password">Password</label>
    <input class="form-control mb-4" id="password" type="password" name="password" required>
    <button class="btn btn-primary w-100" type="submit">Log in</button>
  </form>
</div></body></html>
