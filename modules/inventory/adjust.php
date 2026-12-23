<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('inventory.adjust');
$pdo = db(); $errors = [];
$batches = $pdo->query('SELECT b.id, b.batch_no, b.expiry_date, b.quantity, m.name FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id ORDER BY m.name, b.expiry_date')->fetchAll();
$sel = (int)($_POST['batch_id'] ?? ($_GET['batch_id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $dir = $_POST['direction'] ?? ''; $qty = trim($_POST['quantity'] ?? ''); $reason = trim($_POST['reason'] ?? '');
    if (!in_array($dir, ['add', 'remove'], true)) $errors[] = 'Choose whether to add or remove stock.';
    if (!ctype_digit($qty) || (int)$qty < 1) $errors[] = 'Quantity must be a whole number of 1 or more.';
    if ($reason === '') $errors[] = 'Give a reason (for example: damaged, counting correction, returned).';
    if (!$errors) {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT id, medicine_id, quantity FROM medicine_batches WHERE id = ? FOR UPDATE'); $st->execute([$sel]); $b = $st->fetch();
        if (!$b) { $pdo->rollBack(); $errors[] = 'Choose a batch.'; }
        elseif ($dir === 'remove' && (int)$qty > (int)$b['quantity']) { $pdo->rollBack(); $errors[] = 'You cannot remove more than the ' . (int)$b['quantity'] . ' units in stock.'; }
        else {
            $delta = $dir === 'add' ? (int)$qty : -(int)$qty;
            $pdo->prepare('UPDATE medicine_batches SET quantity = quantity + ? WHERE id = ?')->execute([$delta, $sel]);
            log_stock((int)$b['medicine_id'], $sel, 'adjustment', $delta, null, mb_substr($reason, 0, 250));
            $pdo->commit(); audit('stock.adjust', 'batch #' . $sel . ' ' . $delta);
            flash('Stock adjusted.'); redirect('modules/inventory/index.php?tab=movements');
        }
    }
}
$pageTitle = 'Adjust stock'; $navKey = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>
<a class="btn btn-sm btn-outline-secondary mb-3" href="<?= e(url('modules/inventory/index.php')) ?>"><i class="bi bi-arrow-left"></i> Inventory</a>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:640px"><?= csrf_field() ?>
  <div class="mb-3"><label class="form-label">Medicine and batch</label><select class="form-select" name="batch_id" required><option value="">Choose a batch</option>
    <?php foreach ($batches as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $sel === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['name'] . ' | batch ' . $b['batch_no'] . ' | exp ' . $b['expiry_date'] . ' | stock ' . $b['quantity']) ?></option><?php endforeach; ?></select></div>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label">Action</label><select class="form-select" name="direction" required>
      <option value="remove" <?= ($_POST['direction'] ?? '') === 'remove' ? 'selected' : '' ?>>Remove stock (damaged, lost, counting)</option><option value="add" <?= ($_POST['direction'] ?? '') === 'add' ? 'selected' : '' ?>>Add stock (counting, returned)</option></select></div>
    <div class="col-md-6"><label class="form-label">Quantity</label><input class="form-control" type="number" min="1" name="quantity" required value="<?= e($_POST['quantity'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label">Reason</label><input class="form-control" name="reason" maxlength="250" required value="<?= e($_POST['reason'] ?? '') ?>"></div>
  </div>
  <div class="mt-4 d-flex gap-2"><button class="btn btn-primary">Save adjustment</button><a class="btn btn-outline-secondary" href="<?= e(url('modules/inventory/index.php')) ?>">Cancel</a></div>
  <div class="form-text mt-2">Every adjustment is recorded in Stock movements with your name.</div>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
