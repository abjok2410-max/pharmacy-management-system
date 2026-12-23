<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('medicines.view');
$pdo = db();
$mid = (int)($_GET['medicine_id'] ?? 0);
$st = $pdo->prepare('SELECT m.*, c.name AS category FROM medicines m LEFT JOIN categories c ON c.id = m.category_id WHERE m.id = ?'); $st->execute([$mid]);
$med = $st->fetch();
if (!$med) { flash('Medicine not found.', 'danger'); redirect('modules/medicines/index.php'); }
$manage = can('medicines.manage');
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$manage) { http_response_code(403); exit('403'); }
    csrf_check();
    $action = $_POST['action'] ?? '';
    $batchNo = trim($_POST['batch_no'] ?? ''); $exp = trim($_POST['expiry_date'] ?? '');
    $pp = $_POST['purchase_price'] ?? ''; $sp = $_POST['selling_price'] ?? ''; $qty = trim($_POST['quantity'] ?? '0');
    $d = DateTime::createFromFormat('Y-m-d', $exp);
    if (!$d || $d->format('Y-m-d') !== $exp) $errors[] = 'Enter a valid expiry date.';
    if (!is_numeric($pp) || $pp < 0) $errors[] = 'Purchase price must be 0 or more.';
    if (!is_numeric($sp) || $sp <= 0) $errors[] = 'Selling price must be more than 0.';

    if ($action === 'add') {
        if ($batchNo === '') $errors[] = 'Batch number is required.';
        if (!ctype_digit($qty)) $errors[] = 'Quantity must be a whole number, 0 or more.';
        if (!$errors && $exp < date('Y-m-d')) $errors[] = 'This batch has already expired, so it cannot be added.';
        if (!$errors) {
            $x = $pdo->prepare('SELECT id FROM medicine_batches WHERE medicine_id = ? AND batch_no = ?'); $x->execute([$mid, $batchNo]);
            if ($x->fetch()) $errors[] = 'This batch number already exists for this medicine. Use Purchases to add more stock to it.';
        }
        if (!$errors) {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO medicine_batches (medicine_id, batch_no, expiry_date, purchase_price, selling_price, quantity) VALUES (?,?,?,?,?,?)')->execute([$mid, $batchNo, $exp, $pp, $sp, (int)$qty]);
            if ((int)$qty > 0) log_stock($mid, (int)$pdo->lastInsertId(), 'adjustment', (int)$qty, null, 'Opening stock');
            $pdo->commit();
            audit('batch.create', $med['name'] . ' / ' . $batchNo);
            flash('Batch added.'); redirect('modules/medicines/batches.php?medicine_id=' . $mid);
        }
    }
    if ($action === 'edit') {
        $bid = (int)($_POST['batch_id'] ?? 0);
        if (!$errors) {
            $pdo->prepare('UPDATE medicine_batches SET expiry_date=?, purchase_price=?, selling_price=? WHERE id=? AND medicine_id=?')->execute([$exp, $pp, $sp, $bid, $mid]);
            audit('batch.update', $med['name'] . ' / batch #' . $bid);
            flash('Batch updated.'); redirect('modules/medicines/batches.php?medicine_id=' . $mid);
        }
        $editId = $bid;
    }
}

$st = $pdo->prepare('SELECT * FROM medicine_batches WHERE medicine_id = ? ORDER BY expiry_date'); $st->execute([$mid]);
$batches = $st->fetchAll();
$editRow = null; foreach ($batches as $x) if ((int)$x['id'] === $editId) $editRow = $x;
$totalStock = array_sum(array_column($batches, 'quantity'));
$nearDays = (int)setting('near_expiry_days', '90'); $today = date('Y-m-d'); $nearDate = date('Y-m-d', strtotime("+$nearDays days"));

$pageTitle = $med['name']; $navKey = 'medicines';
include __DIR__ . '/../../includes/header.php';
?>
<a class="btn btn-sm btn-outline-secondary mb-3" href="<?= e(url('modules/medicines/index.php')) ?>"><i class="bi bi-arrow-left"></i> All medicines</a>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>

<div class="panel mb-3 d-flex flex-wrap gap-4 align-items-center">
  <?php if ($med['image']): ?><img src="<?= e(url('assets/uploads/medicines/' . $med['image'])) ?>" alt="" height="64" style="border-radius:8px"><?php endif; ?>
  <div><div class="small text-muted">Category</div><?= e($med['category'] ?? '-') ?></div>
  <div><div class="small text-muted">Brand / company</div><?= e($med['brand'] ?? '-') ?></div>
  <div><div class="small text-muted">Total stock</div><strong class="<?= $totalStock <= (int)$med['min_stock'] ? 'text-danger' : '' ?>"><?= (int)$totalStock ?></strong> <span class="text-muted small">(min <?= (int)$med['min_stock'] ?>)</span></div>
  <div><span class="badge text-bg-<?= $med['is_active'] ? 'success' : 'secondary' ?>"><?= $med['is_active'] ? 'Active' : 'Inactive' ?></span></div>
  <?php if ($manage): ?><a class="btn btn-sm btn-outline-primary ms-auto" href="<?= e(url('modules/medicines/form.php?id=' . $mid)) ?>">Edit medicine</a><?php endif; ?>
</div>

<div class="panel p-0 table-responsive mb-4">
<table class="table align-middle mb-0">
  <thead><tr><th>Batch no.</th><th>Expiry</th><th class="text-end">Purchase</th><th class="text-end">Selling</th><th class="text-end">Quantity</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($batches as $x):
    $cls = $x['expiry_date'] < $today ? 'text-danger fw-semibold' : ($x['expiry_date'] <= $nearDate ? 'text-warning-emphasis fw-semibold' : '');
    $tag = $x['expiry_date'] < $today ? 'Expired' : ($x['expiry_date'] <= $nearDate ? 'Near expiry' : ''); ?>
    <tr>
      <td><?= e($x['batch_no']) ?></td>
      <td class="<?= $cls ?>"><?= e($x['expiry_date']) ?> <?php if ($tag): ?><span class="badge text-bg-<?= $x['expiry_date'] < $today ? 'danger' : 'warning' ?>"><?= $tag ?></span><?php endif; ?></td>
      <td class="text-end"><?= e(number_format((float)$x['purchase_price'], 2)) ?></td>
      <td class="text-end"><?= e(number_format((float)$x['selling_price'], 2)) ?></td>
      <td class="text-end"><?= (int)$x['quantity'] ?></td>
      <td class="text-end"><?php if ($manage): ?><a class="btn btn-sm btn-outline-primary" href="?medicine_id=<?= $mid ?>&edit=<?= (int)$x['id'] ?>">Edit</a><?php endif; ?></td>
    </tr>
  <?php endforeach; if (!$batches): ?><tr><td colspan="6" class="text-center text-muted py-4">No batches yet.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<?php if ($manage): $f = $editRow ?: ['batch_no' => '', 'expiry_date' => '', 'purchase_price' => '', 'selling_price' => '', 'quantity' => '']; ?>
<form method="post" class="panel" style="max-width:760px">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $editRow ? 'edit' : 'add' ?>"><input type="hidden" name="batch_id" value="<?= (int)($editRow['id'] ?? 0) ?>">
  <h2 class="h6 mb-3"><?= $editRow ? 'Edit batch ' . e($editRow['batch_no']) : 'Add a batch' ?></h2>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">Batch number</label><input class="form-control" name="batch_no" maxlength="60" value="<?= e($_POST['batch_no'] ?? $f['batch_no']) ?>" <?= $editRow ? 'readonly' : 'required' ?>></div>
    <div class="col-md-4"><label class="form-label">Expiry date</label><input class="form-control" type="date" name="expiry_date" required value="<?= e($_POST['expiry_date'] ?? $f['expiry_date']) ?>"></div>
    <?php if (!$editRow): ?><div class="col-md-4"><label class="form-label">Quantity</label><input class="form-control" type="number" min="0" name="quantity" required value="<?= e($_POST['quantity'] ?? '') ?>"></div><?php endif; ?>
    <div class="col-md-6"><label class="form-label">Purchase price</label><input class="form-control" type="number" step="0.01" min="0" name="purchase_price" required value="<?= e($_POST['purchase_price'] ?? $f['purchase_price']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Selling price</label><input class="form-control" type="number" step="0.01" min="0" name="selling_price" required value="<?= e($_POST['selling_price'] ?? $f['selling_price']) ?>"></div>
  </div>
  <?php if ($editRow): ?><div class="form-text mt-2">To change the quantity, use a stock adjustment in Inventory.</div><?php endif; ?>
  <div class="mt-3 d-flex gap-2"><button class="btn btn-primary" type="submit"><?= $editRow ? 'Save batch' : 'Add batch' ?></button>
  <?php if ($editRow): ?><a class="btn btn-outline-secondary" href="?medicine_id=<?= $mid ?>">Cancel</a><?php endif; ?></div>
</form>
<?php endif; ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
