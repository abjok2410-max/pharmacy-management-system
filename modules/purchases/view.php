<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('purchases.manage');
$pdo = db(); $id = (int)($_GET['id'] ?? 0); $errors = [];
$load = function () use ($pdo, $id) { $st = $pdo->prepare('SELECT p.*, s.name AS supplier, u.full_name AS staff FROM purchases p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = p.user_id WHERE p.id = ?'); $st->execute([$id]); return $st->fetch(); };
$p = $load();
if (!$p) { flash('Purchase not found.', 'danger'); redirect('modules/purchases/index.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $amount = $_POST['amount'] ?? ''; $method = $_POST['method'] ?? 'cash';
    if (!in_array($method, ['cash', 'mobile_money', 'card', 'other'], true)) $method = 'cash';
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT total, paid FROM purchases WHERE id = ? FOR UPDATE'); $st->execute([$id]); $cur = $st->fetch();
    $balance = round($cur['total'] - $cur['paid'], 2);
    if (!is_numeric($amount) || $amount <= 0) $errors[] = 'Enter an amount above 0.';
    elseif (round((float)$amount, 2) > $balance) $errors[] = 'The amount is more than the balance (' . money($balance) . ').';
    if ($errors) $pdo->rollBack();
    else {
        $amount = round((float)$amount, 2); $newPaid = $cur['paid'] + $amount;
        $status = $newPaid >= $cur['total'] - 0.005 ? 'paid' : 'partial';
        $pdo->prepare('UPDATE purchases SET paid = ?, payment_status = ? WHERE id = ?')->execute([$newPaid, $status, $id]);
        $pdo->prepare("INSERT INTO payments (type, purchase_id, amount, method, user_id) VALUES ('purchase',?,?,?,?)")->execute([$id, $amount, $method, current_user()['id']]);
        $pdo->commit(); audit('purchase.payment', $p['reference_no'] . ' ' . $amount);
        flash('Payment recorded.'); redirect('modules/purchases/view.php?id=' . $id);
    }
}
$st = $pdo->prepare('SELECT pi.*, m.name, b.batch_no, b.expiry_date FROM purchase_items pi JOIN medicines m ON m.id = pi.medicine_id JOIN medicine_batches b ON b.id = pi.batch_id WHERE pi.purchase_id = ?'); $st->execute([$id]); $items = $st->fetchAll();
$st = $pdo->prepare("SELECT py.*, u.full_name FROM payments py JOIN users u ON u.id = py.user_id WHERE py.type = 'purchase' AND py.purchase_id = ? ORDER BY py.id"); $st->execute([$id]); $pays = $st->fetchAll();
$balance = $p['total'] - $p['paid'];
$badge = ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger'];
$pageTitle = 'Purchase ' . $p['reference_no']; $navKey = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/purchases/index.php')) ?>"><i class="bi bi-arrow-left"></i> All purchases</a>
  <button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button></div>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<div class="row g-3 mb-3">
  <div class="col-md-6"><div class="panel h-100">
    <div><span class="text-muted small">Supplier:</span> <?= e($p['supplier']) ?></div>
    <div><span class="text-muted small">Date:</span> <?= e($p['purchase_date']) ?></div>
    <div><span class="text-muted small">Recorded by:</span> <?= e($p['staff']) ?></div>
    <?php if ($p['notes']): ?><div><span class="text-muted small">Notes:</span> <?= e($p['notes']) ?></div><?php endif; ?>
    <div class="mt-2"><span class="badge text-bg-<?= $badge[$p['payment_status']] ?>"><?= e(ucfirst($p['payment_status'])) ?></span></div></div></div>
  <div class="col-4 col-md-2"><div class="stat"><div class="label">Total</div><div class="value fs-5"><?= e(money($p['total'])) ?></div></div></div>
  <div class="col-4 col-md-2"><div class="stat good"><div class="label">Paid</div><div class="value fs-5"><?= e(money($p['paid'])) ?></div></div></div>
  <div class="col-4 col-md-2"><div class="stat <?= $balance > 0 ? 'danger' : '' ?>"><div class="label">Balance</div><div class="value fs-5"><?= e(money($balance)) ?></div></div></div>
</div>
<div class="panel p-0 table-responsive mb-3"><table class="table align-middle mb-0">
  <thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="text-end">Qty</th><th class="text-end">Unit cost</th><th class="text-end">Line total</th></tr></thead><tbody>
  <?php foreach ($items as $i): ?><tr><td><?= e($i['name']) ?></td><td><?= e($i['batch_no']) ?></td><td><?= e($i['expiry_date']) ?></td><td class="text-end"><?= (int)$i['quantity'] ?></td>
    <td class="text-end"><?= e(number_format($i['unit_cost'], 2)) ?></td><td class="text-end"><?= e(number_format($i['line_total'], 2)) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="row g-3">
  <div class="col-md-6"><div class="panel"><h2 class="h6">Payments</h2>
    <?php if (!$pays): ?><p class="text-muted mb-0">No payments recorded.</p><?php endif; ?>
    <?php foreach ($pays as $y): ?><div class="d-flex justify-content-between border-bottom py-1 small"><span><?= e(substr($y['paid_at'], 0, 16)) ?> &middot; <?= e(str_replace('_', ' ', $y['method'])) ?> &middot; <?= e($y['full_name']) ?></span><strong><?= e(money($y['amount'])) ?></strong></div><?php endforeach; ?></div></div>
  <?php if ($balance > 0.005): ?><div class="col-md-6 no-print"><form method="post" class="panel"><?= csrf_field() ?><h2 class="h6">Record a payment</h2>
    <div class="row g-2"><div class="col-6"><input class="form-control" type="number" step="0.01" min="0.01" max="<?= e($balance) ?>" name="amount" placeholder="Amount" required></div>
    <div class="col-6"><select class="form-select" name="method"><option value="cash">Cash</option><option value="mobile_money">Mobile money</option><option value="card">Card</option><option value="other">Other</option></select></div></div>
    <button class="btn btn-primary mt-3">Save payment</button></form></div><?php endif; ?>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
