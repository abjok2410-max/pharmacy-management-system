<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('medicines.manage');
$pdo = db();
$dir = __DIR__ . '/../../assets/uploads/medicines/';
$id = (int)($_GET['id'] ?? 0);
$errors = [];
$cats = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

$m = ['name' => '', 'category_id' => '', 'brand' => '', 'min_stock' => 10, 'image' => null, 'is_active' => 1];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM medicines WHERE id = ?'); $st->execute([$id]); $m = $st->fetch();
    if (!$m) { flash('Medicine not found.', 'danger'); redirect('modules/medicines/index.php'); }
}
$b = ['batch_no' => '', 'expiry_date' => '', 'purchase_price' => '', 'selling_price' => '', 'quantity' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? ''); $catId = (int)($_POST['category_id'] ?? 0); $brand = trim($_POST['brand'] ?? '');
    $min = $_POST['min_stock'] ?? '0'; $active = empty($_POST['is_active']) ? 0 : 1;
    if ($name === '' || mb_strlen($name) > 150) $errors[] = 'Medicine name is required (max 150 characters).';
    if (!ctype_digit((string)$min)) $errors[] = 'Minimum stock must be a whole number, 0 or more.';
    if ($catId && !in_array($catId, array_column($cats, 'id'))) $errors[] = 'Choose a valid category.';
    $dup = $pdo->prepare('SELECT id FROM medicines WHERE name = ? AND IFNULL(brand,"") = ? AND id <> ?'); $dup->execute([$name, $brand, $id]);
    if ($dup->fetch()) $errors[] = 'A medicine with the same name and brand already exists.';

    $imgErr = null; $newImg = upload_image($_FILES['image'] ?? [], $dir, 'med_', $imgErr);
    if ($imgErr) $errors[] = $imgErr;

    $addBatch = false;
    if (!$id) {
        foreach ($b as $k => $_) $b[$k] = trim($_POST[$k] ?? '');
        $addBatch = $b['batch_no'] !== '';
        if ($addBatch) {
            $d = DateTime::createFromFormat('Y-m-d', $b['expiry_date']);
            if (!$d || $d->format('Y-m-d') !== $b['expiry_date']) $errors[] = 'Enter a valid expiry date for the opening batch.';
            elseif ($b['expiry_date'] < date('Y-m-d')) $errors[] = 'The opening batch has already expired.';
            if (!is_numeric($b['purchase_price']) || $b['purchase_price'] < 0) $errors[] = 'Purchase price must be 0 or more.';
            if (!is_numeric($b['selling_price']) || $b['selling_price'] <= 0) $errors[] = 'Selling price must be more than 0.';
            if (!ctype_digit($b['quantity'])) $errors[] = 'Quantity must be a whole number, 0 or more.';
        }
    }

    if ($errors) { if ($newImg) @unlink($dir . $newImg); }
    else {
        $pdo->beginTransaction();
        try {
            if ($id) {
                $img = $m['image'];
                if ($newImg) $img = $newImg; elseif (!empty($_POST['remove_image'])) $img = null;
                $pdo->prepare('UPDATE medicines SET name=?, category_id=?, brand=?, min_stock=?, image=?, is_active=? WHERE id=?')
                    ->execute([$name, $catId ?: null, $brand ?: null, (int)$min, $img, $active, $id]);
                if ($m['image'] && $img !== $m['image'] && is_file($dir . $m['image'])) @unlink($dir . $m['image']);
                audit('medicine.update', $name);
            } else {
                $pdo->prepare('INSERT INTO medicines (name, category_id, brand, min_stock, image, is_active) VALUES (?,?,?,?,?,?)')
                    ->execute([$name, $catId ?: null, $brand ?: null, (int)$min, $newImg, $active]);
                $id = (int)$pdo->lastInsertId();
                if ($addBatch) {
                    $pdo->prepare('INSERT INTO medicine_batches (medicine_id, batch_no, expiry_date, purchase_price, selling_price, quantity) VALUES (?,?,?,?,?,?)')
                        ->execute([$id, $b['batch_no'], $b['expiry_date'], $b['purchase_price'], $b['selling_price'], (int)$b['quantity']]);
                    if ((int)$b['quantity'] > 0) log_stock($id, (int)$pdo->lastInsertId(), 'adjustment', (int)$b['quantity'], null, 'Opening stock');
                }
                audit('medicine.create', $name);
            }
            $pdo->commit();
            flash('Medicine saved.');
            redirect('modules/medicines/batches.php?medicine_id=' . $id);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($newImg) @unlink($dir . $newImg);
            $errors[] = 'Could not save. Please try again.';
        }
    }
    $m = ['name' => $name, 'category_id' => $catId, 'brand' => $brand, 'min_stock' => $min, 'image' => $m['image'], 'is_active' => $active];
}

$pageTitle = $id ? 'Edit medicine' : 'Add medicine'; $navKey = 'medicines';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="panel" style="max-width:760px">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-8"><label class="form-label">Medicine name</label><input class="form-control" name="name" required maxlength="150" value="<?= e($m['name']) ?>"></div>
    <div class="col-md-4"><label class="form-label">Brand / company</label><input class="form-control" name="brand" maxlength="120" value="<?= e($m['brand']) ?>"></div>
    <div class="col-md-5"><label class="form-label">Category</label>
      <select class="form-select" name="category_id"><option value="0">No category</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$m['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <div class="form-text"><a href="<?= e(url('modules/medicines/categories.php')) ?>">Manage categories</a></div></div>
    <div class="col-md-3"><label class="form-label">Minimum stock level</label><input class="form-control" type="number" min="0" name="min_stock" value="<?= e($m['min_stock']) ?>"></div>
    <div class="col-md-4 d-flex align-items-center"><label class="form-check mt-md-4"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $m['is_active'] ? 'checked' : '' ?>> <span class="form-check-label">Active (can be sold)</span></label></div>
    <div class="col-12"><label class="form-label">Medicine image (PNG, JPG or WEBP, max 2 MB)</label>
      <input class="form-control" type="file" name="image" accept="image/png,image/jpeg,image/webp">
      <?php if ($m['image']): ?><div class="d-flex align-items-center gap-3 mt-2"><img src="<?= e(url('assets/uploads/medicines/' . $m['image'])) ?>" alt="" height="56" style="border-radius:6px">
        <label class="form-check"><input class="form-check-input" type="checkbox" name="remove_image" value="1"> <span class="form-check-label">Remove image</span></label></div><?php endif; ?></div>
  </div>

  <?php if (!$id): ?>
  <h2 class="h6 mt-4">Opening stock (optional)</h2>
  <p class="text-muted small">Fill this only if the medicine is already on your shelf. New stock bought later goes through Purchases.</p>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">Batch number</label><input class="form-control" name="batch_no" maxlength="60" value="<?= e($b['batch_no']) ?>"></div>
    <div class="col-md-4"><label class="form-label">Expiry date</label><input class="form-control" type="date" name="expiry_date" value="<?= e($b['expiry_date']) ?>"></div>
    <div class="col-md-4"><label class="form-label">Quantity</label><input class="form-control" type="number" min="0" name="quantity" value="<?= e($b['quantity']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Purchase price</label><input class="form-control" type="number" step="0.01" min="0" name="purchase_price" value="<?= e($b['purchase_price']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Selling price</label><input class="form-control" type="number" step="0.01" min="0" name="selling_price" value="<?= e($b['selling_price']) ?>"></div>
  </div>
  <?php endif; ?>
  <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Save medicine</button><a class="btn btn-outline-secondary" href="<?= e(url('modules/medicines/index.php')) ?>">Cancel</a></div>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
