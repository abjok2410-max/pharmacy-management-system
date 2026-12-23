<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/sales_helpers.php';
require_login();
if (!can_see_sales()) { http_response_code(403); exit('403 - You do not have permission to open this page.'); }
$pdo = db(); $id = (int)($_GET['id'] ?? 0); $errors = [];
$data = load_sale($id);
if (!$data) { flash('Sale not found.', 'danger'); redirect(can('sales.view') ? 'modules/sales/list.php' : 'modules/sales/index.php'); }

// Record a payment on an unpaid / partly paid invoice
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!can('sales.pos')) { http_response_code(403); exit('403'); }
    csrf_check();
    $amount = $_POST['amount'] ?? ''; $method = $_POST['method'] ?? 'cash';
    if (!in_array($method, ['cash', 'mobile_money', 'card', 'other'], true)) $method = 'cash';
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT total, paid FROM sales WHERE id = ? FOR UPDATE'); $st->execute([$id]); $cur = $st->fetch();
    $bal = round($cur['total'] - $cur['paid'], 2);
    if (!is_numeric($amount) || $amount <= 0) $errors[] = 'Enter an amount above 0.';
    elseif (round((float)$amount, 2) > $bal) $errors[] = 'The amount is more than the balance (' . money($bal) . ').';
    if ($errors) $pdo->rollBack();
    else {
        $amount = round((float)$amount, 2); $newPaid = round($cur['paid'] + $amount, 2);
        $status = $newPaid >= $cur['total'] - 0.005 ? 'paid' : 'partial';
        $pdo->prepare('UPDATE sales SET paid = ?, payment_status = ? WHERE id = ?')->execute([$newPaid, $status, $id]);
        $pdo->prepare("INSERT INTO payments (type, sale_id, amount, method, user_id) VALUES ('sale',?,?,?,?)")->execute([$id, $amount, $method, current_user()['id']]);
        $pdo->commit(); audit('sale.payment', $data['sale']['invoice_no'] . ' ' . $amount);
        flash('Payment recorded.'); redirect('modules/sales/invoice.php?id=' . $id);
    }
}
['sale' => $s, 'items' => $items, 'pays' => $pays] = $data;
$bal = round($s['total'] - $s['paid'], 2);
$mode = ($_GET['mode'] ?? '') === 'receipt' ? 'receipt' : 'invoice';
$badge = ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger'];
$logo = setting('logo');
$pageTitle = 'Invoice ' . $s['invoice_no']; $navKey = 'sales';
include __DIR__ . '/../../includes/header.php';
?>
<?php if ($mode === 'receipt'): ?><style>@media print{@page{size:80mm auto;margin:3mm}}</style><?php endif; ?>
<style>
.doc{background:#fff;border:1px solid var(--line);border-radius:10px;padding:1.6rem;max-width:820px}
.doc.receipt{max-width:320px;padding:1rem;font-size:.82rem}
.doc.receipt .hide-r{display:none}
@media print{.doc{border:0;padding:0;max-width:none}.doc.receipt{max-width:none}.content{padding:0}}
</style>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2 no-print"><?= e($er) ?></div><?php endforeach; ?>
<?php if (!empty($_GET['new'])): ?><div class="alert alert-success py-2 no-print">Sale completed. Print the receipt or open the PDF below.</div><?php endif; ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <?php if (can('sales.pos')): ?><a class="btn btn-primary" href="<?= e(url('modules/sales/index.php')) ?>"><i class="bi bi-plus-lg"></i> New sale</a><?php endif; ?>
  <?php if ($mode === 'receipt'): ?><a class="btn btn-outline-secondary" href="?id=<?= $id ?>">A4 invoice view</a><?php else: ?><a class="btn btn-outline-secondary" href="?id=<?= $id ?>&mode=receipt">Receipt (80mm) view</a><?php endif; ?>
  <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
  <a class="btn btn-outline-secondary" target="_blank" href="<?= e(url('modules/sales/invoice_pdf.php?id=' . $id)) ?>"><i class="bi bi-filetype-pdf"></i> PDF invoice</a>
  <?php if (can('sales.view')): ?><a class="btn btn-outline-secondary" href="<?= e(url('modules/sales/list.php')) ?>">Sales history</a><?php endif; ?>
</div>

<div class="doc <?= $mode === 'receipt' ? 'receipt' : '' ?>">
  <div class="d-flex justify-content-between align-items-start gap-3 mb-3 <?= $mode === 'receipt' ? 'flex-column text-center align-items-center' : '' ?>">
    <div class="d-flex gap-2 align-items-center <?= $mode === 'receipt' ? 'flex-column' : '' ?>">
      <?php if ($logo): ?><img src="<?= e(url('assets/uploads/logo/' . $logo)) ?>" alt="" style="height:48px"><?php endif; ?>
      <div><div class="fw-bold fs-5"><?= e(setting('pharmacy_name')) ?></div>
        <?php foreach (['address', 'phone'] as $k) if (setting($k)): ?><div class="small text-muted"><?= $k === 'phone' ? 'Tel: ' : '' ?><?= e(setting($k)) ?></div><?php endif; ?>
        <?php if (setting('whatsapp')): ?><div class="small text-muted">WhatsApp: <?= e(setting('whatsapp')) ?></div><?php endif; ?>
        <?php if (setting('receipt_header')): ?><div class="small"><?= nl2br(e(setting('receipt_header'))) ?></div><?php endif; ?></div>
    </div>
    <div class="<?= $mode === 'receipt' ? '' : 'text-end' ?>"><div class="fw-bold fs-5"><?= $mode === 'receipt' ? 'RECEIPT' : 'INVOICE' ?></div>
      <div><?= e($s['invoice_no']) ?></div><div class="small text-muted"><?= e(substr($s['created_at'], 0, 16)) ?></div></div>
  </div>
  <div class="mb-3 small"><span class="text-muted">Customer:</span> <strong><?= e($s['customer_name'] ?? 'Walk-in customer') ?></strong>
    <?php if ($s['customer_phone']): ?> &middot; <?= e($s['customer_phone']) ?><?php endif; ?>
    <br><span class="text-muted">Served by:</span> <?= e($s['cashier']) ?></div>

  <table class="table table-sm align-middle">
    <thead><tr><th>Medicine</th><th class="hide-r">Batch</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Total</th></tr></thead>
    <tbody><?php foreach ($items as $i): ?><tr><td><?= e($i['name']) ?></td><td class="hide-r"><?= e($i['batch_no']) ?></td><td class="text-end"><?= (int)$i['quantity'] ?></td>
      <td class="text-end"><?= e(number_format($i['unit_price'], 2)) ?></td><td class="text-end"><?= e(number_format($i['line_total'], 2)) ?></td></tr><?php endforeach; ?></tbody>
  </table>
  <div class="ms-auto" style="max-width:300px">
    <div class="d-flex justify-content-between"><span>Subtotal</span><span><?= e(money($s['subtotal'])) ?></span></div>
    <?php if ($s['discount'] > 0): ?><div class="d-flex justify-content-between"><span>Discount</span><span>- <?= e(money($s['discount'])) ?></span></div><?php endif; ?>
    <?php if ($s['tax'] > 0): ?><div class="d-flex justify-content-between"><span>Tax</span><span><?= e(money($s['tax'])) ?></span></div><?php endif; ?>
    <div class="d-flex justify-content-between fw-bold fs-5 border-top mt-1 pt-1"><span>Total</span><span><?= e(money($s['total'])) ?></span></div>
    <div class="d-flex justify-content-between"><span>Paid (<?= e(method_label($s['payment_method'])) ?>)</span><span><?= e(money($s['paid'])) ?></span></div>
    <?php if ($bal > 0.005): ?><div class="d-flex justify-content-between text-danger fw-bold"><span>Balance due</span><span><?= e(money($bal)) ?></span></div><?php endif; ?>
    <div class="mt-1"><span class="badge text-bg-<?= $badge[$s['payment_status']] ?>"><?= e(ucfirst($s['payment_status'])) ?></span></div>
  </div>
  <?php if ($s['notes']): ?><div class="small mt-3"><span class="text-muted">Note:</span> <?= e($s['notes']) ?></div><?php endif; ?>
  <?php if (setting('receipt_footer')): ?><div class="text-center small text-muted mt-4"><?= nl2br(e(setting('receipt_footer'))) ?></div><?php endif; ?>
</div>

<?php if (count($pays) > 0 || $bal > 0.005): ?>
<div class="row g-3 mt-1 no-print">
  <div class="col-md-6"><div class="panel"><h2 class="h6">Payments</h2>
    <?php foreach ($pays as $y): ?><div class="d-flex justify-content-between border-bottom py-1 small"><span><?= e(substr($y['paid_at'], 0, 16)) ?> &middot; <?= e(method_label($y['method'])) ?> &middot; <?= e($y['full_name']) ?></span><strong><?= e(money($y['amount'])) ?></strong></div><?php endforeach; ?>
    <?php if (!$pays): ?><p class="text-muted mb-0">No payments recorded.</p><?php endif; ?></div></div>
  <?php if ($bal > 0.005 && can('sales.pos')): ?><div class="col-md-6"><form method="post" class="panel"><?= csrf_field() ?><h2 class="h6">Record a payment (balance <?= e(money($bal)) ?>)</h2>
    <div class="row g-2"><div class="col-6"><input class="form-control" type="number" step="0.01" min="0.01" max="<?= e($bal) ?>" name="amount" value="<?= e($bal) ?>" required></div>
    <div class="col-6"><select class="form-select" name="method"><option value="cash">Cash</option><option value="mobile_money">Mobile money</option><option value="card">Card</option><option value="other">Other</option></select></div></div>
    <button class="btn btn-primary mt-3">Save payment</button></form></div><?php endif; ?>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
