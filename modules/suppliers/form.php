<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('suppliers.manage');
$pdo = db(); $id = (int)($_GET['id'] ?? 0); $errors = [];
$s = ['name' => '', 'contact_person' => '', 'phone' => '', 'email' => '', 'address' => ''];
if ($id) { $st = $pdo->prepare('SELECT * FROM suppliers WHERE id = ?'); $st->execute([$id]); $s = $st->fetch();
  if (!$s) { flash('Supplier not found.', 'danger'); redirect('modules/suppliers/index.php'); } }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete' && $id) {
        $n = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE supplier_id = ?'); $n->execute([$id]);
        if ((int)$n->fetchColumn() > 0) $errors[] = 'This supplier has purchase history and cannot be deleted.';
        else { $pdo->prepare('DELETE FROM suppliers WHERE id = ?')->execute([$id]); audit('supplier.delete', $s['name']); flash('Supplier deleted.'); redirect('modules/suppliers/index.php'); }
    } else {
        foreach (['name', 'contact_person', 'phone', 'email', 'address'] as $k) $s[$k] = trim($_POST[$k] ?? '');
        if ($s['name'] === '') $errors[] = 'Supplier name is required.';
        if ($s['email'] !== '' && !filter_var($s['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email or leave it empty.';
        if (!$errors) {
            $vals = [$s['name'], $s['contact_person'] ?: null, $s['phone'] ?: null, $s['email'] ?: null, $s['address'] ?: null];
            if ($id) $pdo->prepare('UPDATE suppliers SET name=?, contact_person=?, phone=?, email=?, address=? WHERE id=?')->execute([...$vals, $id]);
            else $pdo->prepare('INSERT INTO suppliers (name, contact_person, phone, email, address) VALUES (?,?,?,?,?)')->execute($vals);
            audit('supplier.save', $s['name']); flash('Supplier saved.'); redirect('modules/suppliers/index.php');
        }
    }
}
$pageTitle = $id ? 'Edit supplier' : 'Add supplier'; $navKey = 'suppliers';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:640px"><?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label">Supplier name</label><input class="form-control" name="name" required maxlength="150" value="<?= e($s['name']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Contact person</label><input class="form-control" name="contact_person" maxlength="120" value="<?= e($s['contact_person']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone" maxlength="30" value="<?= e($s['phone']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" maxlength="150" value="<?= e($s['email']) ?>"></div>
    <div class="col-12"><label class="form-label">Address</label><input class="form-control" name="address" maxlength="200" value="<?= e($s['address']) ?>"></div>
  </div>
  <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Save supplier</button><a class="btn btn-outline-secondary" href="<?= e(url('modules/suppliers/index.php')) ?>">Cancel</a>
  <?php if ($id): ?><button class="btn btn-outline-danger ms-auto" name="action" value="delete" onclick="return confirm('Delete this supplier?')">Delete</button><?php endif; ?></div>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
