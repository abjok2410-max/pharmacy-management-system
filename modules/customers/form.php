<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('customers.manage');
$pdo = db(); $id = (int)($_GET['id'] ?? 0); $errors = [];
$c = ['name' => '', 'phone' => '', 'address' => ''];
if ($id) { $st = $pdo->prepare('SELECT * FROM customers WHERE id = ?'); $st->execute([$id]); $c = $st->fetch();
  if (!$c) { flash('Customer not found.', 'danger'); redirect('modules/customers/index.php'); } }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete' && $id) {
        $n = $pdo->prepare('SELECT COUNT(*) FROM sales WHERE customer_id = ?'); $n->execute([$id]);
        if ((int)$n->fetchColumn() > 0) $errors[] = 'This customer has purchase history and cannot be deleted.';
        else { $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]); audit('customer.delete', $c['name']); flash('Customer deleted.'); redirect('modules/customers/index.php'); }
    } else {
        foreach (['name', 'phone', 'address'] as $k) $c[$k] = trim($_POST[$k] ?? '');
        if ($c['name'] === '') $errors[] = 'Customer name is required.';
        if ($c['phone'] !== '' && !preg_match('/^[0-9+\s\-()]{6,30}$/', $c['phone'])) $errors[] = 'Phone may contain only digits, spaces, + - ( ).';
        if (!$errors && $c['phone'] !== '') {
            $x = $pdo->prepare('SELECT id FROM customers WHERE phone = ? AND id <> ?'); $x->execute([$c['phone'], $id]);
            if ($x->fetch()) $errors[] = 'Another customer already uses this phone number.';
        }
        if (!$errors) {
            $vals = [$c['name'], $c['phone'] ?: null, $c['address'] ?: null];
            if ($id) $pdo->prepare('UPDATE customers SET name=?, phone=?, address=? WHERE id=?')->execute([...$vals, $id]);
            else $pdo->prepare('INSERT INTO customers (name, phone, address) VALUES (?,?,?)')->execute($vals);
            audit('customer.save', $c['name']); flash('Customer saved.'); redirect('modules/customers/index.php');
        }
    }
}
$pageTitle = $id ? 'Edit customer' : 'Add customer'; $navKey = 'customers';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:560px"><?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-7"><label class="form-label">Name</label><input class="form-control" name="name" required maxlength="120" value="<?= e($c['name']) ?>"></div>
    <div class="col-md-5"><label class="form-label">Phone</label><input class="form-control" name="phone" maxlength="30" value="<?= e($c['phone']) ?>"></div>
    <div class="col-12"><label class="form-label">Address</label><input class="form-control" name="address" maxlength="200" value="<?= e($c['address']) ?>"></div>
  </div>
  <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Save customer</button><a class="btn btn-outline-secondary" href="<?= e(url('modules/customers/index.php')) ?>">Cancel</a>
  <?php if ($id && can('users.manage')): ?><button class="btn btn-outline-danger ms-auto" name="action" value="delete" onclick="return confirm('Delete this customer?')">Delete</button><?php endif; ?></div>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
