<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('medicines.manage');
$pdo = db(); $errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? ''; $cid = (int)($_POST['id'] ?? 0); $name = trim($_POST['name'] ?? '');
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$cid]); audit('category.delete', '#' . $cid); flash('Category deleted. Its medicines now have no category.'); redirect('modules/medicines/categories.php');
    }
    if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Category name must be 1 to 100 characters.';
    else {
        $x = $pdo->prepare('SELECT id FROM categories WHERE name = ? AND id <> ?'); $x->execute([$name, $cid]);
        if ($x->fetch()) $errors[] = 'This category already exists.';
        else {
            if ($action === 'rename') $pdo->prepare('UPDATE categories SET name = ? WHERE id = ?')->execute([$name, $cid]);
            else $pdo->prepare('INSERT INTO categories (name) VALUES (?)')->execute([$name]);
            audit('category.save', $name); flash('Category saved.'); redirect('modules/medicines/categories.php');
        }
    }
}
$rows = $pdo->query('SELECT c.id, c.name, COUNT(m.id) AS n FROM categories c LEFT JOIN medicines m ON m.category_id = c.id GROUP BY c.id, c.name ORDER BY c.name')->fetchAll();
$pageTitle = 'Medicine categories'; $navKey = 'medicines';
include __DIR__ . '/../../includes/header.php';
?>
<a class="btn btn-sm btn-outline-secondary mb-3" href="<?= e(url('modules/medicines/index.php')) ?>"><i class="bi bi-arrow-left"></i> Medicines</a>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="panel mb-3" style="max-width:480px"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <div class="input-group"><input class="form-control" name="name" placeholder="New category, e.g. Antibiotics" maxlength="100" required><button class="btn btn-primary">Add category</button></div></form>
<div class="panel p-0 table-responsive" style="max-width:640px"><table class="table align-middle mb-0">
  <thead><tr><th>Category</th><th class="text-end">Medicines</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td><form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <input class="form-control form-control-sm" name="name" value="<?= e($r['name']) ?>" maxlength="100"><button class="btn btn-sm btn-outline-primary">Rename</button></form></td>
    <td class="text-end"><?= (int)$r['n'] ?></td>
    <td class="text-end"><form method="post" onsubmit="return confirm('Delete this category?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></td>
  </tr><?php endforeach; if (!$rows): ?><tr><td colspan="3" class="text-center text-muted py-4">No categories yet.</td></tr><?php endif; ?>
</tbody></table></div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
