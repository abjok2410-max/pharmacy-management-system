<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('inventory.view');
$pdo = db();
$nearDays = (int)setting('near_expiry_days', '90'); $today = date('Y-m-d'); $nearDate = date('Y-m-d', strtotime("+$nearDays days"));
$tabs = ['stock' => 'Current stock', 'batches' => 'Batches', 'low' => 'Low stock', 'near' => 'Near expiry', 'expired' => 'Expired', 'movements' => 'Stock movements'];
$tab = array_key_exists($_GET['tab'] ?? '', $tabs) ? $_GET['tab'] : 'stock';
$q = trim($_GET['q'] ?? ''); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 20;
$canAdjust = can('inventory.adjust');

// Write off an expired batch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'writeoff') {
    if (!$canAdjust) { http_response_code(403); exit('403'); }
    csrf_check(); $bid = (int)($_POST['batch_id'] ?? 0);
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT id, medicine_id, quantity, expiry_date FROM medicine_batches WHERE id = ? FOR UPDATE'); $st->execute([$bid]); $b = $st->fetch();
    if ($b && $b['quantity'] > 0 && $b['expiry_date'] < $today) {
        $pdo->prepare('UPDATE medicine_batches SET quantity = 0 WHERE id = ?')->execute([$bid]);
        log_stock((int)$b['medicine_id'], $bid, 'expired', -(int)$b['quantity'], null, 'Written off as expired');
        $pdo->commit(); audit('stock.writeoff', 'batch #' . $bid); flash('Expired stock written off.');
    } else { $pdo->rollBack(); flash('Nothing to write off for this batch.', 'warning'); }
    redirect('modules/inventory/index.php?tab=expired');
}

// Summary cards
$val = (float)$pdo->query('SELECT COALESCE(SUM(quantity * purchase_price),0) FROM medicine_batches WHERE quantity > 0')->fetchColumn();
$nLow = (int)$pdo->query('SELECT COUNT(*) FROM (SELECT m.id FROM medicines m LEFT JOIN medicine_batches b ON b.medicine_id = m.id WHERE m.is_active = 1 GROUP BY m.id, m.min_stock HAVING COALESCE(SUM(b.quantity),0) <= m.min_stock) t')->fetchColumn();
$st = $pdo->prepare('SELECT COUNT(*) FROM medicine_batches WHERE quantity > 0 AND expiry_date < ?'); $st->execute([$today]); $nExp = (int)$st->fetchColumn();
$st = $pdo->prepare('SELECT COUNT(*) FROM medicine_batches WHERE quantity > 0 AND expiry_date >= ? AND expiry_date <= ?'); $st->execute([$today, $nearDate]); $nNear = (int)$st->fetchColumn();

$rows = []; $total = 0; $params = ['tab' => $tab, 'q' => $q];
$off = ($page - 1) * $per;
if ($tab === 'stock') {
    $a = []; $w = 'm.is_active = 1'; if ($q !== '') { $w .= ' AND (m.name LIKE ? OR m.brand LIKE ?)'; $a = ["%$q%", "%$q%"]; }
    $st = $pdo->prepare("SELECT COUNT(*) FROM medicines m WHERE $w"); $st->execute($a); $total = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT m.id, m.name, m.brand, m.min_stock, COALESCE(SUM(b.quantity),0) AS stock, COALESCE(SUM(b.quantity * b.purchase_price),0) AS value,
        MIN(CASE WHEN b.quantity > 0 THEN b.expiry_date END) AS next_expiry FROM medicines m LEFT JOIN medicine_batches b ON b.medicine_id = m.id WHERE $w GROUP BY m.id ORDER BY m.name LIMIT $per OFFSET $off");
    $st->execute($a); $rows = $st->fetchAll();
} elseif ($tab === 'batches') {
    $a = []; $w = 'b.quantity > 0'; if ($q !== '') { $w .= ' AND (m.name LIKE ? OR b.batch_no LIKE ?)'; $a = ["%$q%", "%$q%"]; }
    $st = $pdo->prepare("SELECT COUNT(*) FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id WHERE $w"); $st->execute($a); $total = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT b.*, m.name FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id WHERE $w ORDER BY b.expiry_date, m.name LIMIT $per OFFSET $off"); $st->execute($a); $rows = $st->fetchAll();
} elseif ($tab === 'low') {
    $rows = $pdo->query('SELECT m.id, m.name, m.brand, m.min_stock, COALESCE(SUM(b.quantity),0) AS stock FROM medicines m LEFT JOIN medicine_batches b ON b.medicine_id = m.id
        WHERE m.is_active = 1 GROUP BY m.id HAVING COALESCE(SUM(b.quantity),0) <= m.min_stock ORDER BY (COALESCE(SUM(b.quantity),0) - m.min_stock), m.name LIMIT 300')->fetchAll();
} elseif ($tab === 'near' || $tab === 'expired') {
    $cond = $tab === 'expired' ? 'b.expiry_date < ?' : 'b.expiry_date >= ? AND b.expiry_date <= ?';
    $a = $tab === 'expired' ? [$today] : [$today, $nearDate];
    $st = $pdo->prepare("SELECT b.*, m.name FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id WHERE b.quantity > 0 AND $cond ORDER BY b.expiry_date LIMIT 300"); $st->execute($a); $rows = $st->fetchAll();
} else {
    $type = $_GET['type'] ?? ''; $from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
    $w = ['1=1']; $a = [];
    if ($q !== '') { $w[] = 'm.name LIKE ?'; $a[] = "%$q%"; }
    if (in_array($type, ['purchase', 'sale', 'adjustment', 'expired', 'return'], true)) { $w[] = 'sm.type = ?'; $a[] = $type; } else $type = '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $w[] = 'DATE(sm.created_at) >= ?'; $a[] = $from; } else $from = '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $w[] = 'DATE(sm.created_at) <= ?'; $a[] = $to; } else $to = '';
    $ws = implode(' AND ', $w); $params += ['type' => $type, 'from' => $from, 'to' => $to];
    $st = $pdo->prepare("SELECT COUNT(*) FROM stock_movements sm JOIN medicines m ON m.id = sm.medicine_id WHERE $ws"); $st->execute($a); $total = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT sm.*, m.name, b.batch_no, u.full_name FROM stock_movements sm JOIN medicines m ON m.id = sm.medicine_id JOIN medicine_batches b ON b.id = sm.batch_id JOIN users u ON u.id = sm.user_id
        WHERE $ws ORDER BY sm.id DESC LIMIT $per OFFSET $off"); $st->execute($a); $rows = $st->fetchAll();
}
$tag = fn($exp) => $exp < $today ? ['Expired', 'danger'] : ($exp <= $nearDate ? ['Near expiry', 'warning'] : null);

$pageTitle = 'Inventory'; $navKey = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="stat"><div class="label">Stock value (at cost)</div><div class="value fs-5"><?= e(money($val)) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="stat <?= $nLow ? 'warn' : '' ?>"><div class="label">Low-stock medicines</div><div class="value"><?= $nLow ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="stat <?= $nNear ? 'warn' : '' ?>"><div class="label">Near-expiry batches (<?= $nearDays ?> days)</div><div class="value"><?= $nNear ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="stat <?= $nExp ? 'danger' : '' ?>"><div class="label">Expired batches with stock</div><div class="value"><?= $nExp ?></div></div></div>
</div>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
  <ul class="nav nav-pills">
    <?php foreach ($tabs as $k => $l): ?><li class="nav-item"><a class="nav-link py-1 <?= $tab === $k ? 'active' : '' ?>" style="<?= $tab === $k ? 'background:var(--pine)' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?></a></li><?php endforeach; ?>
  </ul>
  <?php if ($canAdjust): ?><a class="btn btn-sm btn-primary ms-auto" href="<?= e(url('modules/inventory/adjust.php')) ?>"><i class="bi bi-sliders"></i> Adjust stock</a><?php endif; ?>
</div>

<?php if (in_array($tab, ['stock', 'batches', 'movements'], true)): ?>
<form class="d-flex flex-wrap gap-2 mb-3" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>">
  <input class="form-control" style="max-width:260px" name="q" placeholder="<?= $tab === 'batches' ? 'Search medicine or batch' : 'Search medicine' ?>" value="<?= e($q) ?>">
  <?php if ($tab === 'movements'): ?>
    <select class="form-select" style="max-width:160px" name="type"><option value="">All types</option><?php foreach (['purchase', 'sale', 'adjustment', 'expired', 'return'] as $t): ?><option value="<?= $t ?>" <?= ($params['type'] ?? '') === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option><?php endforeach; ?></select>
    <input class="form-control" style="max-width:160px" type="date" name="from" value="<?= e($params['from'] ?? '') ?>" title="From"><input class="form-control" style="max-width:160px" type="date" name="to" value="<?= e($params['to'] ?? '') ?>" title="To">
  <?php endif; ?>
  <button class="btn btn-outline-primary">Search</button></form>
<?php endif; ?>

<div class="panel p-0 table-responsive"><table class="table table-hover align-middle mb-0">
<?php if ($tab === 'stock'): ?>
  <thead><tr><th>Medicine</th><th>Brand</th><th class="text-end">In stock</th><th class="text-end">Minimum</th><th class="text-end">Value (cost)</th><th>Next expiry</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $s = (int)$r['stock']; $st2 = $s <= 0 ? ['Out of stock', 'danger'] : ($s <= $r['min_stock'] ? ['Low', 'warning'] : ['OK', 'success']); ?>
    <tr><td><a href="<?= e(url('modules/medicines/batches.php?medicine_id=' . (int)$r['id'])) ?>"><?= e($r['name']) ?></a></td><td><?= e($r['brand'] ?? '') ?></td><td class="text-end"><?= $s ?></td><td class="text-end"><?= (int)$r['min_stock'] ?></td>
    <td class="text-end"><?= e(number_format($r['value'], 2)) ?></td><td><?= e($r['next_expiry'] ?? '-') ?></td><td><span class="badge text-bg-<?= $st2[1] ?>"><?= $st2[0] ?></span></td></tr>
  <?php endforeach; ?>
<?php elseif ($tab === 'batches'): ?>
  <thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="text-end">Qty</th><th class="text-end">Cost</th><th class="text-end">Selling</th><th class="text-end">Value (cost)</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $t = $tag($r['expiry_date']); ?>
    <tr><td><?= e($r['name']) ?></td><td><?= e($r['batch_no']) ?></td><td><?= e($r['expiry_date']) ?> <?php if ($t): ?><span class="badge text-bg-<?= $t[1] ?>"><?= $t[0] ?></span><?php endif; ?></td>
    <td class="text-end"><?= (int)$r['quantity'] ?></td><td class="text-end"><?= e(number_format($r['purchase_price'], 2)) ?></td><td class="text-end"><?= e(number_format($r['selling_price'], 2)) ?></td>
    <td class="text-end"><?= e(number_format($r['quantity'] * $r['purchase_price'], 2)) ?></td></tr>
  <?php endforeach; ?>
<?php elseif ($tab === 'low'): ?>
  <thead><tr><th>Medicine</th><th>Brand</th><th class="text-end">In stock</th><th class="text-end">Minimum</th><th class="text-end">Shortfall</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['brand'] ?? '') ?></td><td class="text-end text-danger fw-semibold"><?= (int)$r['stock'] ?></td><td class="text-end"><?= (int)$r['min_stock'] ?></td>
    <td class="text-end"><?= max(0, (int)$r['min_stock'] - (int)$r['stock']) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/purchases/create.php')) ?>">Buy</a></td></tr><?php endforeach; ?>
<?php elseif ($tab === 'near' || $tab === 'expired'): ?>
  <thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="text-end">Days</th><th class="text-end">Qty</th><th class="text-end">Value (cost)</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $days = (int)((strtotime($r['expiry_date']) - strtotime($today)) / 86400); ?>
    <tr><td><?= e($r['name']) ?></td><td><?= e($r['batch_no']) ?></td><td><?= e($r['expiry_date']) ?></td>
    <td class="text-end <?= $days < 0 ? 'text-danger' : 'text-warning-emphasis' ?>"><?= $days < 0 ? abs($days) . ' ago' : $days ?></td>
    <td class="text-end"><?= (int)$r['quantity'] ?></td><td class="text-end"><?= e(number_format($r['quantity'] * $r['purchase_price'], 2)) ?></td>
    <td class="text-end"><?php if ($tab === 'expired' && $canAdjust): ?><form method="post" onsubmit="return confirm('Remove this expired stock? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="action" value="writeoff"><input type="hidden" name="batch_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Write off</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
<?php else: ?>
  <thead><tr><th>Date</th><th>Medicine</th><th>Batch</th><th>Type</th><th class="text-end">Change</th><th>Reference</th><th>Note</th><th>By</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td class="small"><?= e(substr($r['created_at'], 0, 16)) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['batch_no']) ?></td><td><?= e(ucfirst($r['type'])) ?></td>
    <td class="text-end fw-semibold <?= $r['quantity'] < 0 ? 'text-danger' : 'text-success' ?>"><?= $r['quantity'] > 0 ? '+' : '' ?><?= (int)$r['quantity'] ?></td>
    <td class="small"><?= e($r['reference'] ?? '') ?></td><td class="small"><?= e($r['note'] ?? '') ?></td><td class="small"><?= e($r['full_name']) ?></td></tr><?php endforeach; ?>
<?php endif; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">Nothing to show here.</td></tr><?php endif; ?>
</tbody></table></div>
<?= $total ? pager($total, $per, $page, $params) : '' ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
