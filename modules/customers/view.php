<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('customers.manage');
$pdo = db(); $id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM customers WHERE id = ?'); $st->execute([$id]); $c = $st->fetch();
if (!$c) { flash('Customer not found.', 'danger'); redirect('modules/customers/index.php'); }
$st = $pdo->prepare('SELECT * FROM sales WHERE customer_id = ? ORDER BY created_at DESC, id DESC'); $st->execute([$id]); $rows = $st->fetchAll();
$spent = array_sum(array_column($rows, 'total')); $balance = $spent - array_sum(array_column($rows, 'paid'));
$pageTitle = $c['name']; $navKey = 'customers';
include __DIR__ . '/../../includes/header.php';
?>
<a class="btn btn-sm btn-outline-secondary mb-3" href="<?= e(url('modules/customers/index.php')) ?>"><i class="bi bi-arrow-left"></i> All customers</a>
<div class="row g-3 mb-3">
  <div class="col-md-6"><div class="panel h-100">
    <div><span class="text-muted small">Phone:</span> <?= e($c['phone'] ?? '-') ?></div>
    <div><span class="text-muted small">Address:</span> <?= e($c['address'] ?? '-') ?></div>
    <a class="btn btn-sm btn-outline-primary mt-2" href="<?= e(url('modules/customers/form.php?id=' . $id)) ?>">Edit customer</a></div></div>
  <div class="col-6 col-md-3"><div class="stat"><div class="label">Total purchases</div><div class="value"><?= e(money($spent)) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="stat <?= $balance > 0 ? 'danger' : '' ?>"><div class="label">Outstanding balance</div><div class="value"><?= e(money($balance)) ?></div></div></div>
</div>
<div class="panel p-0 table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Invoice</th><th>Date</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $bal = $r['total'] - $r['paid']; ?><tr>
    <td><?php if (can('sales.view') || can('sales.pos')): ?><a href="<?= e(url('modules/sales/invoice.php?id=' . (int)$r['id'])) ?>"><?= e($r['invoice_no']) ?></a><?php else: ?><?= e($r['invoice_no']) ?><?php endif; ?></td><td><?= e(substr($r['created_at'], 0, 16)) ?></td>
    <td class="text-end"><?= e(money($r['total'])) ?></td><td class="text-end"><?= e(money($r['paid'])) ?></td>
    <td class="text-end <?= $bal > 0 ? 'text-danger' : '' ?>"><?= e(money($bal)) ?></td>
    <td><span class="badge text-bg-<?= ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger'][$r['payment_status']] ?>"><?= e(ucfirst($r['payment_status'])) ?></span></td>
  </tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No purchases yet.</td></tr><?php endif; ?>
</tbody></table></div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
