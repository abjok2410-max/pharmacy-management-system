<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('users.manage');
$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $roleId = (int)($_POST['role_id'] ?? 0);

    if ($action === 'add_role') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 50) $errors[] = 'Role name must be 1 to 50 characters.';
        else {
            $st = $pdo->prepare('SELECT id FROM roles WHERE name = ?'); $st->execute([$name]);
            if ($st->fetch()) $errors[] = 'A role with this name already exists.';
            else { $pdo->prepare('INSERT INTO roles (name) VALUES (?)')->execute([$name]); audit('role.create', $name); flash('Role added. Now tick its permissions.'); redirect('modules/users/roles.php'); }
        }
    }

    if ($action === 'save_perms' && $roleId > 1) {   // Super Admin (1) is locked
        $valid = array_column($pdo->query('SELECT id FROM permissions')->fetchAll(), 'id');
        $chosen = array_values(array_intersect($valid, array_map('intval', $_POST['perm'] ?? [])));
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
        $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)');
        foreach ($chosen as $pid) $ins->execute([$roleId, $pid]);
        $pdo->commit();
        audit('role.permissions', 'role #' . $roleId);
        flash('Permissions saved.');
        redirect('modules/users/roles.php');
    }

    if ($action === 'delete_role' && $roleId > 4) {   // built-in roles 1-4 cannot be deleted
        $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role_id = ?'); $st->execute([$roleId]);
        if ((int)$st->fetchColumn() > 0) $errors[] = 'This role still has users. Move them to another role first.';
        else { $pdo->prepare('DELETE FROM roles WHERE id = ?')->execute([$roleId]); audit('role.delete', 'role #' . $roleId); flash('Role deleted.'); redirect('modules/users/roles.php'); }
    }
}

$roles = $pdo->query('SELECT id, name FROM roles ORDER BY id')->fetchAll();
$perms = $pdo->query('SELECT id, code, label FROM permissions ORDER BY id')->fetchAll();
$map = [];
foreach ($pdo->query('SELECT role_id, permission_id FROM role_permissions') as $r) $map[$r['role_id']][$r['permission_id']] = true;

$pageTitle = 'Roles & permissions'; $navKey = 'users';
include __DIR__ . '/../../includes/header.php';
?>
<a class="btn btn-sm btn-outline-secondary mb-3" href="<?= e(url('modules/users/index.php')) ?>"><i class="bi bi-arrow-left"></i> Back to users</a>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>

<div class="row g-3">
<?php foreach ($roles as $r): $locked = (int)$r['id'] === 1; ?>
  <div class="col-lg-6">
    <form method="post" class="panel h-100">
      <?= csrf_field() ?><input type="hidden" name="role_id" value="<?= (int)$r['id'] ?>">
      <div class="d-flex align-items-center mb-2">
        <h2 class="h6 mb-0"><?= e($r['name']) ?></h2>
        <?php if ($locked): ?><span class="badge text-bg-secondary ms-2">Full access, locked</span><?php endif; ?>
      </div>
      <div class="row row-cols-1 row-cols-sm-2 g-1">
      <?php foreach ($perms as $p): ?>
        <div class="col"><label class="form-check">
          <input class="form-check-input" type="checkbox" name="perm[]" value="<?= (int)$p['id'] ?>" <?= !empty($map[$r['id']][$p['id']]) ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
          <span class="form-check-label small"><?= e($p['label']) ?></span>
        </label></div>
      <?php endforeach; ?>
      </div>
      <?php if (!$locked): ?>
      <div class="mt-3 d-flex gap-2">
        <button class="btn btn-sm btn-primary" name="action" value="save_perms" type="submit">Save permissions</button>
        <?php if ((int)$r['id'] > 4): ?>
          <button class="btn btn-sm btn-outline-danger" name="action" value="delete_role" type="submit" onclick="return confirm('Delete this role?')">Delete role</button>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </form>
  </div>
<?php endforeach; ?>
</div>

<form method="post" class="panel mt-4" style="max-width:480px">
  <?= csrf_field() ?><input type="hidden" name="action" value="add_role">
  <h2 class="h6 mb-3">Add a new role</h2>
  <div class="input-group">
    <input class="form-control" name="name" maxlength="50" placeholder="e.g. Store keeper" required>
    <button class="btn btn-primary" type="submit">Add role</button>
  </div>
  <div class="form-text">Use this for other staff types. Tick the pages the role may open after adding it.</div>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
