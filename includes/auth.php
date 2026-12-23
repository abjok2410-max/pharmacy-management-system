<?php
require_once __DIR__ . '/functions.php';
start_session();

function current_user(): ?array { return $_SESSION['user'] ?? null; }

function can(string $perm): bool {
    return in_array($perm, $_SESSION['perms'] ?? [], true);
}

function load_permissions(int $roleId): array {
    $st = db()->prepare('SELECT p.code FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = ?');
    $st->execute([$roleId]);
    return array_column($st->fetchAll(), 'code');
}

// Call at top of every protected page. Re-checks the user is still active on each request.
function require_login(?string $perm = null): void {
    $u = current_user();
    if (!$u) redirect('login.php');
    $st = db()->prepare('SELECT u.is_active, u.role_id FROM users u WHERE u.id = ?');
    $st->execute([$u['id']]);
    $row = $st->fetch();
    if (!$row || !$row['is_active']) { logout_user(); redirect('login.php'); }
    $_SESSION['perms'] = load_permissions((int)$row['role_id']);
    if ($perm !== null && !can($perm)) {
        http_response_code(403);
        exit('<h3 style="font-family:sans-serif;padding:2rem">403 - You do not have permission to open this page.</h3>');
    }
}

function too_many_attempts(string $email, string $ip): bool {
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE (email = ? OR ip = ?) AND attempted_at > (NOW() - INTERVAL ' . (int)LOCKOUT_MINUTES . ' MINUTE)');
    $st->execute([$email, $ip]);
    return (int)$st->fetchColumn() >= MAX_LOGIN_ATTEMPTS;
}

function attempt_login(string $email, string $password): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (too_many_attempts($email, $ip)) return false;
    $st = db()->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? LIMIT 1');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u || !$u['is_active'] || !password_verify($password, $u['password_hash'])) {
        db()->prepare('INSERT INTO login_attempts (email, ip) VALUES (?,?)')->execute([$email, $ip]);
        return false;
    }
    db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['full_name'], 'email' => $u['email'], 'role_id' => (int)$u['role_id'], 'role' => $u['role_name']];
    $_SESSION['perms'] = load_permissions((int)$u['role_id']);
    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$u['id']]);
    audit('login', $u['email']);
    return true;
}

function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---- JSON API helpers (used by /api/*.php) ----
function api_json(array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d);
    exit;
}
function require_api(string $perm): void {
    $u = current_user();
    if (!$u) api_json(['error' => 'Session expired. Log in again.'], 401);
    $st = db()->prepare('SELECT is_active, role_id FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    $row = $st->fetch();
    if (!$row || !$row['is_active']) api_json(['error' => 'Your account is disabled.'], 401);
    $_SESSION['perms'] = load_permissions((int)$row['role_id']);
    if (!can($perm)) api_json(['error' => 'You do not have permission for this action.'], 403);
}
function api_csrf(): void {
    $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) api_json(['error' => 'Session expired. Refresh the page and try again.'], 419);
}
