<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('users.manage');
$users = db()->query('SELECT u.id, u.full_name, u.email, u.phone, u.is_active, u.last_login, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.is_active DESC, u.full_name')->fetchAll();
$pageTitle = 'Users & permissions'; $navKey = 'users';
include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-primary" href="<?= e(url('modules/users/form.php')) ?>"><i class="bi bi-person-plus"></i> Add user</a>
  <a class="btn btn-outline-secondary" href="<?= e(url('modules/users/roles.php')) ?>"><i class="bi bi-shield-check"></i> Roles &amp; permissions</a>
</div>
<div class="panel p-0 table-responsive">
  <table class="table table-hover align-middle mb-0">
    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th>Last login</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><?= e($u['full_name']) ?></td><td><?= e($u['email']) ?></td><td><?= e($u['phone']) ?></td>
        <td><?= e($u['role']) ?></td>
        <td><span class="badge text-bg-<?= $u['is_active'] ? 'success' : 'secondary' ?>"><?= $u['is_active'] ? 'Active' : 'Disabled' ?></span></td>
        <td class="small text-muted"><?= $u['last_login'] ? e($u['last_login']) : 'Never' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modules/users/form.php?id=' . (int)$u['id'])) ?>">Edit</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
