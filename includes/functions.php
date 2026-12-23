<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function url(string $path = ''): string { return BASE_URL . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . url($path)); exit; }

function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'httponly' => true,
            'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']),
        ]);
        session_start();
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        if (!empty($_SESSION['user'])) {
            if (time() - ($_SESSION['last'] ?? time()) > SESSION_IDLE_MINUTES * 60) $_SESSION = [];
            else $_SESSION['last'] = time();
        }
    }
}

function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    start_session();
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
    if (!$ok) { http_response_code(419); exit('Session expired. Go back, refresh the page and try again.'); }
}

function flash(?string $msg = null, string $type = 'success'): ?array {
    start_session();
    if ($msg !== null) { $_SESSION['flash'] = ['msg' => $msg, 'type' => $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}

function setting(string $key, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try { foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $r) $cache[$r['setting_key']] = (string)$r['setting_value']; }
        catch (Throwable $e) { $cache = []; }
    }
    return $cache[$key] ?? $default;
}

function money($n): string { return setting('currency', 'TZS') . ' ' . number_format((float)$n, 2); }

function audit(string $action, string $details = ''): void {
    start_session();
    $st = db()->prepare('INSERT INTO audit_log (user_id, action, details, ip) VALUES (?,?,?,?)');
    $st->execute([$_SESSION['user']['id'] ?? null, $action, mb_substr($details, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
}

// Save an uploaded PNG/JPG/WEBP (max 2 MB). Returns the new file name, or null (and sets $err if something was wrong).
function upload_image(array $f, string $dir, string $prefix, ?string &$err): ?string {
    if (empty($f['name']) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) { $err = 'Image upload failed.'; return null; }
    if ($f['size'] > 2 * 1024 * 1024) { $err = 'Image must be 2 MB or smaller.'; return null; }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) { $err = 'Image must be a PNG, JPG or WEBP file.'; return null; }
    $name = $prefix . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], rtrim($dir, '/') . '/' . $name)) { $err = 'Could not save the image.'; return null; }
    return $name;
}

// Bootstrap pagination links. $params = current filters (without page).
function pager(int $total, int $per, int $page, array $params = []): string {
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $link = function (int $p, string $label, bool $active = false, bool $disabled = false) use ($params) {
        $qs = http_build_query($params + ['page' => $p]);
        return '<li class="page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '') . '"><a class="page-link" href="?' . e($qs) . '">' . $label . '</a></li>';
    };
    $h = '<nav class="mt-3"><ul class="pagination pagination-sm mb-0">' . $link(max(1, $page - 1), '&laquo;', false, $page <= 1);
    for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) $h .= $link($i, (string)$i, $i === $page);
    return $h . $link(min($pages, $page + 1), '&raquo;', false, $page >= $pages) . '</ul></nav>';
}

// Record a stock movement row
function log_stock(int $medicineId, int $batchId, string $type, int $qty, ?string $ref, ?string $note): void {
    db()->prepare('INSERT INTO stock_movements (medicine_id, batch_id, type, quantity, reference, note, user_id) VALUES (?,?,?,?,?,?,?)')
        ->execute([$medicineId, $batchId, $type, $qty, $ref, $note, current_user()['id'] ?? 0]);
}
