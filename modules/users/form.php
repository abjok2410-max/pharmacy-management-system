<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('users.manage');
$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$me = current_user()['id'];
$errors = [];
$roles = $pdo->query('SELECT id, name FROM roles ORDER BY id')->fetchAll();

$user = ['full_name' => '', 'email' => '', 'phone' => '', 'role_id' => 3, 'is_active' => 1];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?'); $st->execute([$id]);
    $user = $st->fetch();
    if (!$user) { flash('User not found.', 'danger'); redirect('modules/users/index.php'); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['full_name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? ''); $roleId = (int)($_POST['role_id'] ?? 0);
    $active = empty($_POST['is_active']) ? 0 : 1; $pass = $_POST['password'] ?? '';

    if ($name === '') $errors[] = 'Name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
    if (!in_array($roleId, array_column($roles, 'id'))) $errors[] = 'Choose a role.';
    if (!$id && strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($id && $pass !== '' && strlen($pass) < 8) $errors[] = 'New password must be at least 8 characters.';

    $st = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?'); $st->execute([$email, $id]);
    if ($st->fetch()) $errors[] = 'Another user already uses this email.';

    if ($id) {
        if ($id === $me && (!$active || $roleId !== (int)$user['role_id'])) $errors[] = 'You cannot disable your own account or change your own role.';
        // Never remove the last active Super Admin
        if ((int)$user['role_id'] === 1 && ($roleId !== 1 || !$active)) {
            $n = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role_id = 1 AND is_active = 1 AND id <> ' . $id)->fetchColumn();
            if ($n === 0) $errors[] = 'There must be at least one active Super Admin.';
        }
    }

    if (!$errors) {
        if ($id) {
            $pdo->prepare('UPDATE users SET full_name=?, email=?, phone=?, role_id=?, is_active=? WHERE id=?')->execute([$name, $email, $phone, $roleId, $active, $id]);
            if ($pass !== '') $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
            audit('user.update', $email . ($pass !== '' ? ' (password reset)' : ''));
            flash('User updated.');
        } else {
            $pdo->prepare('INSERT INTO users (role_id, full_name, email, phone, password_hash, is_active) VALUES (?,?,?,?,?,?)')
                ->execute([$roleId, $name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT), $active]);
            audit('user.create', $email);
            flash('User created.');
        }
        redirect('modules/users/index.php');
    }
    $user = ['full_name' => $name, 'email' => $email, 'phone' => $phone, 'role_id' => $roleId, 'is_active' => $active];
}

$pageTitle = $id ? 'Edit user' : 'Add user'; $navKey = 'users';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="panel" style="max-width:640px" autocomplete="off">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label">Full name</label><input class="form-control" name="full_name" required value="<?= e($user['full_name']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= e($user['phone']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Email (used to log in)</label><input class="form-control" type="email" name="email" required value="<?= e($user['email']) ?>"></div>
    <div class="col-md-6">
      <label class="form-label">Role</label>
      <select class="form-select" name="role_id">
        <?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)$user['role_id'] === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-6">
      <label class="form-label"><?= $id ? 'Reset password (leave empty to keep)' : 'Password (8+ characters)' ?></label>
      <input class="form-control" type="password" name="password" <?= $id ? '' : 'required' ?> minlength="8" autocomplete="new-password">
    </div>
    <div class="col-md-6 d-flex align-items-end">
      <label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $user['is_active'] ? 'checked' : '' ?>> <span class="form-check-label">Account is active</span></label>
    </div>
  </div>
  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary" type="submit">Save user</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('modules/users/index.php')) ?>">Cancel</a>
  </div>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
