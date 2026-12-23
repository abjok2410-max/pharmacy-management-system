<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('customers.manage');
$pdo = db();
$q = trim($_GET['q'] ?? ''); $debt = ($_GET['debt'] ?? '') === '1'; $page = max(1, (int)($_GET['page'] ?? 1)); $per = 15;
$where = '1=1'; $args = [];
if ($q !== '') { $where = '(c.name LIKE ? OR c.phone LIKE ?)'; $args = ["%$q%", "%$q%"]; }
$having = $debt ? 'HAVING COALESCE(SUM(s.total - s.paid),0) > 0' : '';
$base = "FROM customers c LEFT JOIN sales s ON s.customer_id = c.id WHERE $where GROUP BY c.id $having";
$st = $pdo->prepare("SELECT COUNT(*) FROM (SELECT c.id $base) t"); $st->execute($args); $total = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT c.*, COUNT(s.id) AS n, COALESCE(SUM(s.total - s.paid),0) AS balance $base ORDER BY c.name LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args); $rows = $st->fetchAll();
$pageTitle = 'Customers'; $navKey = 'customers';
include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-primary" href="<?= e(url('modules/customers/form.php')) ?>"><i class="bi bi-plus-lg"></i> Add customer</a>
  <form class="d-flex gap-2 ms-auto flex-wrap" method="get">
    <input class="form-control" style="width:220px" name="q" placeholder="Search name or phone" value="<?= e($q) ?>">
    <label class="form-check align-self-center mb-0"><input class="form-check-input" type="checkbox" name="debt" value="1" <?= $debt ? 'checked' : '' ?>> <span class="form-check-label">Owing only</span></label>
    <button class="btn btn-outline-primary">Search</button></form>
</div>
<div class="panel p-0 table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Customer</th><th>Phone</th><th class="text-end">Purchases</th><th class="text-end">Outstanding balance</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td><a href="<?= e(url('modules/customers/view.php?id=' . (int)$r['id'])) ?>"><?= e($r['name']) ?></a></td><td><?= e($r['phone'] ?? '') ?></td>
    <td class="text-end"><?= (int)$r['n'] ?></td>
    <td class="text-end <?= $r['balance'] > 0 ? 'text-danger fw-semibold' : '' ?>"><?= e(money($r['balance'])) ?></td>
    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/customers/view.php?id=' . (int)$r['id'])) ?>">History</a>
      <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/customers/form.php?id=' . (int)$r['id'])) ?>">Edit</a></td>
  </tr><?php endforeach; if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">No customers found.</td></tr><?php endif; ?>
</tbody></table></div>
<?= pager($total, $per, $page, ['q' => $q, 'debt' => $debt ? 1 : 0]) ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
