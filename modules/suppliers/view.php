<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('suppliers.manage');
$pdo = db(); $id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM suppliers WHERE id = ?'); $st->execute([$id]); $s = $st->fetch();
if (!$s) { flash('Supplier not found.', 'danger'); redirect('modules/suppliers/index.php'); }
$st = $pdo->prepare('SELECT * FROM purchases WHERE supplier_id = ? ORDER BY purchase_date DESC, id DESC'); $st->execute([$id]); $rows = $st->fetchAll();
$bought = array_sum(array_column($rows, 'total')); $owed = $bought - array_sum(array_column($rows, 'paid'));
$pageTitle = $s['name']; $navKey = 'suppliers';
include __DIR__ . '/../../includes/header.php';
?>
<a class="btn btn-sm btn-outline-secondary mb-3" href="<?= e(url('modules/suppliers/index.php')) ?>"><i class="bi bi-arrow-left"></i> All suppliers</a>
<div class="row g-3 mb-3">
  <div class="col-md-6"><div class="panel h-100">
    <div><span class="text-muted small">Contact:</span> <?= e($s['contact_person'] ?? '-') ?></div>
    <div><span class="text-muted small">Phone:</span> <?= e($s['phone'] ?? '-') ?></div>
    <div><span class="text-muted small">Email:</span> <?= e($s['email'] ?? '-') ?></div>
    <div><span class="text-muted small">Address:</span> <?= e($s['address'] ?? '-') ?></div>
    <a class="btn btn-sm btn-outline-primary mt-2" href="<?= e(url('modules/suppliers/form.php?id=' . $id)) ?>">Edit supplier</a></div></div>
  <div class="col-6 col-md-3"><div class="stat"><div class="label">Total purchased</div><div class="value"><?= e(money($bought)) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="stat <?= $owed > 0 ? 'danger' : '' ?>"><div class="label">Amount owed</div><div class="value"><?= e(money($owed)) ?></div></div></div>
</div>
<div class="panel p-0 table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>Reference</th><th>Date</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $bal = $r['total'] - $r['paid']; ?><tr>
    <td><?= e($r['reference_no']) ?></td><td><?= e($r['purchase_date']) ?></td>
    <td class="text-end"><?= e(money($r['total'])) ?></td><td class="text-end"><?= e(money($r['paid'])) ?></td>
    <td class="text-end <?= $bal > 0 ? 'text-danger' : '' ?>"><?= e(money($bal)) ?></td>
    <td><span class="badge text-bg-<?= ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger'][$r['payment_status']] ?>"><?= e(ucfirst($r['payment_status'])) ?></span></td>
  </tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No purchases from this supplier yet.</td></tr><?php endif; ?>
</tbody></table></div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
