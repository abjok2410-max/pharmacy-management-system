<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('settings.manage');
$pdo = db();
$uploadDir = __DIR__ . '/../../assets/uploads/logo/';
$errors = [];

function save_setting(string $k, string $v): void {
    db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')->execute([$k, $v]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'general') {
        $name = trim($_POST['pharmacy_name'] ?? '');
        $currency = trim($_POST['currency'] ?? '');
        $tax = $_POST['tax_rate'] ?? '0';
        $near = $_POST['near_expiry_days'] ?? '90';
        if ($name === '') $errors[] = 'Pharmacy name is required.';
        if ($currency === '' || mb_strlen($currency) > 8) $errors[] = 'Currency must be 1 to 8 characters (e.g. TZS).';
        if (!is_numeric($tax) || $tax < 0 || $tax > 100) $errors[] = 'Tax rate must be between 0 and 100.';
        if (!ctype_digit((string)$near) || $near < 1 || $near > 730) $errors[] = 'Near-expiry days must be between 1 and 730.';

        // Logo upload
        $logoName = null;
        if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['logo'];
            if ($f['error'] !== UPLOAD_ERR_OK) $errors[] = 'Logo upload failed.';
            elseif ($f['size'] > 2 * 1024 * 1024) $errors[] = 'Logo must be 2 MB or smaller.';
            else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
                $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
                if (!$ext) $errors[] = 'Logo must be a PNG, JPG or WEBP image.';
                else {
                    $logoName = 'logo_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    if (!move_uploaded_file($f['tmp_name'], $uploadDir . $logoName)) { $errors[] = 'Could not save the logo file.'; $logoName = null; }
                }
            }
        }

        if (!$errors) {
            $keys = ['pharmacy_name' => $name, 'phone' => trim($_POST['phone'] ?? ''), 'address' => trim($_POST['address'] ?? ''),
                'whatsapp' => preg_replace('/[^0-9+]/', '', $_POST['whatsapp'] ?? ''), 'currency' => strtoupper($currency),
                'tax_rate' => (string)(float)$tax, 'near_expiry_days' => (string)(int)$near,
                'business_hours' => trim($_POST['business_hours'] ?? ''),
                'receipt_header' => trim($_POST['receipt_header'] ?? ''), 'receipt_footer' => trim($_POST['receipt_footer'] ?? '')];
            foreach ($keys as $k => $v) save_setting($k, $v);
            if ($logoName) {
                $old = setting('logo');
                save_setting('logo', $logoName);
                if ($old && is_file($uploadDir . $old)) @unlink($uploadDir . $old);
            }
            if (!empty($_POST['remove_logo']) && !$logoName) {
                $old = setting('logo');
                save_setting('logo', '');
                if ($old && is_file($uploadDir . $old)) @unlink($uploadDir . $old);
            }
            audit('settings.update', 'General settings saved');
            flash('Settings saved.');
            redirect('modules/settings/index.php');
        }
    }

    if ($action === 'password') {
        $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $conf = $_POST['confirm'] ?? '';
        $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?'); $st->execute([current_user()['id']]);
        $hash = $st->fetchColumn();
        if (!password_verify($cur, (string)$hash)) $errors[] = 'Current password is wrong.';
        elseif (strlen($new) < 8) $errors[] = 'New password must be at least 8 characters.';
        elseif ($new !== $conf) $errors[] = 'New password and confirmation do not match.';
        else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), current_user()['id']]);
            audit('password.change', 'Own password changed');
            flash('Password changed.');
            redirect('modules/settings/index.php');
        }
    }
}

// Values shown in the form (keep what the user typed if validation failed)
$v = fn(string $k, string $d = '') => $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$k]) ? $_POST[$k] : setting($k, $d);
$pageTitle = 'Settings'; $navKey = 'settings';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data" class="panel mb-4">
  <?= csrf_field() ?><input type="hidden" name="action" value="general">
  <h2 class="h6 mb-3">Pharmacy details</h2>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label">Pharmacy name</label><input class="form-control" name="pharmacy_name" required value="<?= e($v('pharmacy_name')) ?>"></div>
    <div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= e($v('phone')) ?>"></div>
    <div class="col-md-6"><label class="form-label">WhatsApp number</label><input class="form-control" name="whatsapp" placeholder="+255..." value="<?= e($v('whatsapp')) ?>"></div>
    <div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="address" value="<?= e($v('address')) ?>"></div>
    <div class="col-12"><label class="form-label">Business hours</label><input class="form-control" name="business_hours" value="<?= e($v('business_hours')) ?>"></div>
    <div class="col-md-6">
      <label class="form-label">Logo (PNG, JPG or WEBP, max 2 MB)</label>
      <input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
      <?php if (setting('logo')): ?>
        <div class="d-flex align-items-center gap-3 mt-2">
          <img src="<?= e(url('assets/uploads/logo/' . setting('logo'))) ?>" alt="Current logo" style="height:48px">
          <label class="form-check"><input class="form-check-input" type="checkbox" name="remove_logo" value="1"> <span class="form-check-label">Remove logo</span></label>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <h2 class="h6 mt-4 mb-3">Money and stock rules</h2>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">Currency</label><input class="form-control" name="currency" maxlength="8" value="<?= e($v('currency', 'TZS')) ?>"></div>
    <div class="col-md-4"><label class="form-label">Tax rate (%)</label><input class="form-control" type="number" step="0.01" min="0" max="100" name="tax_rate" value="<?= e($v('tax_rate', '0')) ?>"><div class="form-text">Use 0 if you do not charge tax.</div></div>
    <div class="col-md-4"><label class="form-label">Near-expiry warning (days)</label><input class="form-control" type="number" min="1" max="730" name="near_expiry_days" value="<?= e($v('near_expiry_days', '90')) ?>"></div>
  </div>

  <h2 class="h6 mt-4 mb-3">Invoice and receipt</h2>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label">Receipt header text</label><textarea class="form-control" name="receipt_header" rows="2"><?= e($v('receipt_header')) ?></textarea></div>
    <div class="col-md-6"><label class="form-label">Receipt footer text</label><textarea class="form-control" name="receipt_footer" rows="2"><?= e($v('receipt_footer')) ?></textarea></div>
  </div>
  <button class="btn btn-primary mt-4" type="submit">Save settings</button>
</form>

<form method="post" class="panel" autocomplete="off" style="max-width:520px">
  <?= csrf_field() ?><input type="hidden" name="action" value="password">
  <h2 class="h6 mb-3">Change my password</h2>
  <label class="form-label">Current password</label><input class="form-control mb-3" type="password" name="current" required>
  <label class="form-label">New password (8+ characters)</label><input class="form-control mb-3" type="password" name="new" required minlength="8">
  <label class="form-label">Confirm new password</label><input class="form-control mb-3" type="password" name="confirm" required minlength="8">
  <button class="btn btn-primary" type="submit">Change password</button>
  <div class="form-text mt-2">To reset another user's password, open Users &amp; permissions.</div>
</form>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
