<?php
// Usage: set $pageTitle and $navKey before including. Page must call require_login() first.
$pageTitle = $pageTitle ?? 'Pharmacy';
$navKey = $navKey ?? '';
$hdrUser = current_user();
$flash = flash();
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | <?= e(setting('pharmacy_name', 'Pharmacy')) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="app-main">
  <header class="topbar">
    <button class="btn btn-sm btn-light d-lg-none" id="menuBtn" aria-label="Open menu"><i class="bi bi-list"></i></button>
    <h1 class="page-title"><?= e($pageTitle) ?></h1>
    <div class="ms-auto d-flex align-items-center gap-3">
      <span class="text-end small lh-sm"><strong><?= e($hdrUser['name']) ?></strong><br><span class="text-muted"><?= e($hdrUser['role']) ?></span></span>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right"></i> Log out</a>
    </div>
  </header>
  <main class="content">
  <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
      <?= e($flash['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>
