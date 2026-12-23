<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/sales_helpers.php';
require_login('sales.view');
$pdo = db(); $seeProfit = can('reports.view');
$q = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? ''; $method = $_GET['method'] ?? ''; $from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1)); $per = 20;
$w = ['1=1']; $a = [];
if ($q !== '') { $w[] = '(s.invoice_no LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)'; array_push($a, "%$q%", "%$q%", "%$q%"); }
if (in_array($status, ['paid', 'partial', 'unpaid'], true)) { $w[] = 's.payment_status = ?'; $a[] = $status; } else $status = '';
if (in_array($method, ['cash', 'mobile_money', 'card', 'other'], true)) { $w[] = 's.payment_method = ?'; $a[] = $method; } else $method = '';
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $w[] = 'DATE(s.created_at) >= ?'; $a[] = $from; } else $from = '';
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $w[] = 'DATE(s.created_at) <= ?'; $a[] = $to; } else $to = '';
$ws = implode(' AND ', $w);
$st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(s.total),0) total, COALESCE(SUM(s.paid),0) paid, COALESCE(SUM(s.profit),0) profit FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE $ws");
$st->execute($a); $sum = $st->fetch();
$st = $pdo->prepare("SELECT s.*, c.name AS customer FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE $ws ORDER BY s.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($a); $rows = $st->fetchAll();
$badge = ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger'];
$pageTitle = 'Sales history'; $navKey = 'sales';
include __DIR__ . '/../../includes/header.php';
?>
<?php if (can('sales.pos')): ?><div class="mb-3"><a class="btn btn-primary" href="<?= e(url('modules/sales/index.php')) ?>"><i class="bi bi-plus-lg"></i> New sale</a></div><?php endif; ?>
<form class="panel mb-3 row g-2" method="get">
  <div class="col-md-3"><input class="form-control" name="q" placeholder="Invoice, customer or phone" value="<?= e($q) ?>"></div>
  <div class="col-6 col-md-2"><select class="form-select" name="status"><option value="">Any status</option><?php foreach (['paid', 'partial', 'unpaid'] as $x): ?><option value="<?= $x ?>" <?= $status === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><select class="form-select" name="method"><option value="">Any method</option><?php foreach (['cash', 'mobile_money', 'card', 'other'] as $x): ?><option value="<?= $x ?>" <?= $method === $x ? 'selected' : '' ?>><?= e(method_label($x)) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><input class="form-control" type="date" name="from" value="<?= e($from) ?>" title="From"></div>
  <div class="col-6 col-md-2"><input class="form-control" type="date" name="to" value="<?= e($to) ?>" title="To"></div>
  <div class="col-md-1 d-grid"><button class="btn btn-outline-primary">Go</button></div>
</form>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-<?= $seeProfit ? 3 : 4 ?>"><div class="stat"><div class="label">Sales (<?= (int)$sum['n'] ?>)</div><div class="value fs-5"><?= e(money($sum['total'])) ?></div></div></div>
  <div class="col-6 col-lg-<?= $seeProfit ? 3 : 4 ?>"><div class="stat good"><div class="label">Collected</div><div class="value fs-5"><?= e(money($sum['paid'])) ?></div></div></div>
  <div class="col-6 col-lg-<?= $seeProfit ? 3 : 4 ?>"><div class="stat <?= $sum['total'] > $sum['paid'] ? 'danger' : '' ?>"><div class="label">Unpaid</div><div class="value fs-5"><?= e(money($sum['total'] - $sum['paid'])) ?></div></div></div>
  <?php if ($seeProfit): ?><div class="col-6 col-lg-3"><div class="stat good"><div class="label">Profit</div><div class="value fs-5"><?= e(money($sum['profit'])) ?></div></div></div><?php endif; ?>
</div>
<div class="panel p-0 table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Invoice</th><th>Date</th><th>Customer</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><?php if ($seeProfit): ?><th class="text-end">Profit</th><?php endif; ?><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $bal = $r['total'] - $r['paid']; ?><tr>
    <td><a href="<?= e(url('modules/sales/invoice.php?id=' . (int)$r['id'])) ?>"><?= e($r['invoice_no']) ?></a></td><td class="small"><?= e(substr($r['created_at'], 0, 16)) ?></td>
    <td><?= e($r['customer'] ?? 'Walk-in') ?></td><td class="text-end"><?= e(money($r['total'])) ?></td><td class="text-end"><?= e(money($r['paid'])) ?></td>
    <td class="text-end <?= $bal > 0.005 ? 'text-danger' : '' ?>"><?= e(money($bal)) ?></td>
    <?php if ($seeProfit): ?><td class="text-end"><?= e(money($r['profit'])) ?></td><?php endif; ?>
    <td><span class="badge text-bg-<?= $badge[$r['payment_status']] ?>"><?= e(ucfirst($r['payment_status'])) ?></span></td>
    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/sales/invoice.php?id=' . (int)$r['id'])) ?>">Open</a>
      <a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?= e(url('modules/sales/invoice_pdf.php?id=' . (int)$r['id'])) ?>">PDF</a></td>
  </tr><?php endforeach; if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-4">No sales found.</td></tr><?php endif; ?>
</tbody></table></div>
<?= pager((int)$sum['n'], $per, $page, ['q' => $q, 'status' => $status, 'method' => $method, 'from' => $from, 'to' => $to]) ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
