<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('purchases.manage');
$pdo = db();
$sup = (int)($_GET['supplier'] ?? 0); $status = $_GET['status'] ?? ''; $from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 15;
$where = ['1=1']; $args = [];
if ($sup) { $where[] = 'p.supplier_id = ?'; $args[] = $sup; }
if (in_array($status, ['paid', 'partial', 'unpaid'], true)) { $where[] = 'p.payment_status = ?'; $args[] = $status; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'p.purchase_date >= ?'; $args[] = $from; } else $from = '';
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'p.purchase_date <= ?'; $args[] = $to; } else $to = '';
$w = implode(' AND ', $where);

$st = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS total, COALESCE(SUM(paid),0) AS paid FROM purchases p WHERE $w"); $st->execute($args); $sum = $st->fetch();
$st = $pdo->prepare("SELECT p.*, s.name AS supplier FROM purchases p JOIN suppliers s ON s.id = p.supplier_id WHERE $w ORDER BY p.purchase_date DESC, p.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args); $rows = $st->fetchAll();
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
$badge = ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger'];

$pageTitle = 'Purchases'; $navKey = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex mb-3"><a class="btn btn-primary" href="<?= e(url('modules/purchases/create.php')) ?>"><i class="bi bi-plus-lg"></i> New purchase</a></div>
<form class="panel mb-3 row g-2" method="get">
  <div class="col-md-3"><select class="form-select" name="supplier"><option value="0">All suppliers</option>
    <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $sup === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><select class="form-select" name="status"><option value="">Any payment status</option>
    <?php foreach (['paid', 'partial', 'unpaid'] as $x): ?><option value="<?= $x ?>" <?= $status === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><input class="form-control" type="date" name="from" value="<?= e($from) ?>" title="From"></div>
  <div class="col-6 col-md-2"><input class="form-control" type="date" name="to" value="<?= e($to) ?>" title="To"></div>
  <div class="col-6 col-md-3 d-grid"><button class="btn btn-outline-primary">Filter</button></div>
</form>
<div class="row g-3 mb-3">
  <div class="col-4"><div class="stat"><div class="label">Purchases (<?= (int)$sum['n'] ?>)</div><div class="value"><?= e(money($sum['total'])) ?></div></div></div>
  <div class="col-4"><div class="stat good"><div class="label">Paid</div><div class="value"><?= e(money($sum['paid'])) ?></div></div></div>
  <div class="col-4"><div class="stat <?= $sum['total'] > $sum['paid'] ? 'danger' : '' ?>"><div class="label">Still owed</div><div class="value"><?= e(money($sum['total'] - $sum['paid'])) ?></div></div></div>
</div>
<div class="panel p-0 table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Reference</th><th>Date</th><th>Supplier</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $bal = $r['total'] - $r['paid']; ?><tr>
    <td><a href="<?= e(url('modules/purchases/view.php?id=' . (int)$r['id'])) ?>"><?= e($r['reference_no']) ?></a></td>
    <td><?= e($r['purchase_date']) ?></td><td><?= e($r['supplier']) ?></td>
    <td class="text-end"><?= e(money($r['total'])) ?></td><td class="text-end"><?= e(money($r['paid'])) ?></td>
    <td class="text-end <?= $bal > 0 ? 'text-danger' : '' ?>"><?= e(money($bal)) ?></td>
    <td><span class="badge text-bg-<?= $badge[$r['payment_status']] ?>"><?= e(ucfirst($r['payment_status'])) ?></span></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/purchases/view.php?id=' . (int)$r['id'])) ?>">Open</a></td>
  </tr><?php endforeach; if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No purchases found.</td></tr><?php endif; ?>
</tbody></table></div>
<?= pager((int)$sum['n'], $per, $page, ['supplier' => $sup, 'status' => $status, 'from' => $from, 'to' => $to]) ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
