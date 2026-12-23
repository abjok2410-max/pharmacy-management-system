<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('medicines.view');
$pdo = db();
$nearDays = (int)setting('near_expiry_days', '90');
$today = date('Y-m-d'); $nearDate = date('Y-m-d', strtotime("+$nearDays days"));

$q = trim($_GET['q'] ?? ''); $cat = (int)($_GET['cat'] ?? 0); $status = $_GET['status'] ?? ''; $filter = $_GET['filter'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 15;

$where = ['1=1']; $args = [];
if ($q !== '') { $where[] = '(m.name LIKE ? OR m.brand LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
if ($cat) { $where[] = 'm.category_id = ?'; $args[] = $cat; }
if ($status === 'active') $where[] = 'm.is_active = 1';
if ($status === 'inactive') $where[] = 'm.is_active = 0';
$having = $filter === 'low' ? 'HAVING COALESCE(SUM(b.quantity),0) <= m.min_stock' : '';

$base = 'FROM medicines m LEFT JOIN categories c ON c.id = m.category_id LEFT JOIN medicine_batches b ON b.medicine_id = m.id WHERE ' . implode(' AND ', $where) . ' GROUP BY m.id, c.name ' . $having;
$st = $pdo->prepare("SELECT COUNT(*) FROM (SELECT m.id $base) t"); $st->execute($args); $total = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT m.*, c.name AS category, COALESCE(SUM(b.quantity),0) AS stock,
    MIN(CASE WHEN b.quantity > 0 THEN b.expiry_date END) AS next_expiry $base ORDER BY m.name LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args); $rows = $st->fetchAll();
$cats = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

$pageTitle = 'Medicines'; $navKey = 'medicines';
include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if (can('medicines.manage')): ?>
    <a class="btn btn-primary" href="<?= e(url('modules/medicines/form.php')) ?>"><i class="bi bi-plus-lg"></i> Add medicine</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('modules/medicines/categories.php')) ?>"><i class="bi bi-tags"></i> Categories</a>
  <?php endif; ?>
</div>
<form class="panel mb-3 row g-2" method="get">
  <div class="col-md-4"><input class="form-control" name="q" placeholder="Search name or brand" value="<?= e($q) ?>"></div>
  <div class="col-6 col-md-2"><select class="form-select" name="cat"><option value="0">All categories</option>
    <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><select class="form-select" name="status">
    <option value="">Any status</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></div>
  <div class="col-6 col-md-2"><select class="form-select" name="filter"><option value="">All stock levels</option><option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>Low stock only</option></select></div>
  <div class="col-6 col-md-2 d-grid"><button class="btn btn-outline-primary">Filter</button></div>
</form>

<div class="panel p-0 table-responsive">
<table class="table table-hover align-middle mb-0">
  <thead><tr><th></th><th>Medicine</th><th>Category</th><th>Brand</th><th class="text-end">Stock</th><th>Next expiry</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
    $low = (int)$r['stock'] <= (int)$r['min_stock'];
    $exp = $r['next_expiry'];
    $expCls = !$exp ? '' : ($exp < $today ? 'text-danger fw-semibold' : ($exp <= $nearDate ? 'text-warning-emphasis fw-semibold' : '')); ?>
    <tr>
      <td style="width:56px"><?php if ($r['image']): ?><img src="<?= e(url('assets/uploads/medicines/' . $r['image'])) ?>" alt="" width="40" height="40" style="object-fit:cover;border-radius:6px"><?php else: ?><span class="text-muted fs-4"><i class="bi bi-capsule"></i></span><?php endif; ?></td>
      <td><?= e($r['name']) ?></td><td><?= e($r['category'] ?? '-') ?></td><td><?= e($r['brand'] ?? '') ?></td>
      <td class="text-end"><span class="<?= $low ? 'text-danger fw-semibold' : '' ?>"><?= (int)$r['stock'] ?></span><div class="small text-muted">min <?= (int)$r['min_stock'] ?></div></td>
      <td class="<?= $expCls ?>"><?= $exp ? e($exp) : '-' ?></td>
      <td><span class="badge text-bg-<?= $r['is_active'] ? 'success' : 'secondary' ?>"><?= $r['is_active'] ? 'Active' : 'Inactive' ?></span></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/medicines/batches.php?medicine_id=' . (int)$r['id'])) ?>">Batches</a>
        <?php if (can('medicines.manage')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/medicines/form.php?id=' . (int)$r['id'])) ?>">Edit</a><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; if (!$rows): ?>
    <tr><td colspan="8" class="text-center text-muted py-4">No medicines found. <?= can('medicines.manage') ? 'Use "Add medicine" to create the first one.' : '' ?></td></tr>
  <?php endif; ?>
  </tbody>
</table>
</div>
<div class="d-flex justify-content-between align-items-center">
  <?= pager($total, $per, $page, ['q' => $q, 'cat' => $cat, 'status' => $status, 'filter' => $filter]) ?>
  <span class="small text-muted mt-3"><?= $total ?> medicine<?= $total === 1 ? '' : 's' ?></span>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
