<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('suppliers.manage');
$pdo = db();
$q = trim($_GET['q'] ?? ''); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 15;
$where = '1=1'; $args = [];
if ($q !== '') { $where = '(s.name LIKE ? OR s.contact_person LIKE ? OR s.phone LIKE ?)'; $args = ["%$q%", "%$q%", "%$q%"]; }
$st = $pdo->prepare("SELECT COUNT(*) FROM suppliers s WHERE $where"); $st->execute($args); $total = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT s.*, COUNT(p.id) AS n, COALESCE(SUM(p.total),0) AS bought, COALESCE(SUM(p.total - p.paid),0) AS owed
  FROM suppliers s LEFT JOIN purchases p ON p.supplier_id = s.id WHERE $where GROUP BY s.id ORDER BY s.name LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args); $rows = $st->fetchAll();
$pageTitle = 'Suppliers'; $navKey = 'suppliers';
include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-primary" href="<?= e(url('modules/suppliers/form.php')) ?>"><i class="bi bi-plus-lg"></i> Add supplier</a>
  <form class="d-flex gap-2 ms-auto" method="get"><input class="form-control" name="q" placeholder="Search name, contact or phone" value="<?= e($q) ?>"><button class="btn btn-outline-primary">Search</button></form>
</div>
<div class="panel p-0 table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Supplier</th><th>Contact person</th><th>Phone</th><th class="text-end">Purchases</th><th class="text-end">Amount owed</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td><a href="<?= e(url('modules/suppliers/view.php?id=' . (int)$r['id'])) ?>"><?= e($r['name']) ?></a></td>
    <td><?= e($r['contact_person'] ?? '') ?></td><td><?= e($r['phone'] ?? '') ?></td>
    <td class="text-end"><?= (int)$r['n'] ?></td>
    <td class="text-end <?= $r['owed'] > 0 ? 'text-danger fw-semibold' : '' ?>"><?= e(money($r['owed'])) ?></td>
    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/suppliers/view.php?id=' . (int)$r['id'])) ?>">History</a>
      <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/suppliers/form.php?id=' . (int)$r['id'])) ?>">Edit</a></td>
  </tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No suppliers found.</td></tr><?php endif; ?>
</tbody></table></div>
<?= pager($total, $per, $page, ['q' => $q]) ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
