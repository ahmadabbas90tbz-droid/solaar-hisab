<?php
declare(strict_types=1);

/**
 * Session, CSRF, and administrator authentication helpers.
 */
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    return $forwardedProto === 'https';
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => is_https_request(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf_token(?string $submittedToken): bool
{
    $sessionToken = $_SESSION['_csrf_token'] ?? null;
    if (!is_string($sessionToken) || !is_string($submittedToken) || $submittedToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

function require_valid_csrf(): void
{
    if (!verify_csrf_token($_POST['_csrf'] ?? null)) {
        http_response_code(403);
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>403 Forbidden</title></head>'
            . '<body style="font-family:sans-serif;padding:2rem;"><h1>403 Forbidden</h1>'
            . '<p>Invalid or missing CSRF token. Please reload the form and try again.</p></body></html>';
        exit;
    }
}

function current_admin(PDO $pdo): ?array
{
    $adminId = $_SESSION['admin_id'] ?? null;
    if (!is_int($adminId) && !ctype_digit((string) $adminId)) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, username, created_at FROM admins WHERE id = :id');
    $stmt->execute([':id' => (int) $adminId]);
    $admin = $stmt->fetch();

    if ($admin === false) {
        unset($_SESSION['admin_id'], $_SESSION['admin_username']);
        return null;
    }

    return $admin;
}

function attempt_admin_login(PDO $pdo, string $username, string $password): bool
{
    $cleanUsername = trim($username);
    if ($cleanUsername === '' || $password === '') {
        return false;
    }

    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = :username');
    $stmt->execute([':username' => $cleanUsername]);
    $admin = $stmt->fetch();

    if ($admin === false || !password_verify($password, (string) $admin['password_hash'])) {
        return false;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_username'] = (string) $admin['username'];
    return true;
}

function logout_admin(): void
{
    unset($_SESSION['admin_id'], $_SESSION['admin_username']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function require_admin(PDO $pdo): array
{
    $admin = current_admin($pdo);
    if ($admin !== null) {
        return $admin;
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        http_response_code(403);
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>403 Forbidden</title></head>'
            . '<body style="font-family:sans-serif;padding:2rem;"><h1>403 Forbidden</h1>'
            . '<p>Administrator authentication is required for this action.</p></body></html>';
        exit;
    }

    set_flash('warning', 'Please sign in as an administrator to continue.');
    redirect_to('/admin/login.php');
}
