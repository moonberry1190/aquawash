<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function admin_config(): array
{
    static $cfg;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
    }
    return $cfg;
}

function admin_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $cfg = admin_config();
    session_name($cfg['session_name']);

    $params = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => (int) $cfg['session_cookie_lifetime'],
        'path' => $params['path'] ?: '/',
        'domain' => $params['domain'] ?: '',
        'secure' => (bool) $cfg['session_cookie_secure'],
        'httponly' => (bool) $cfg['session_cookie_httponly'],
        'samesite' => (string) $cfg['session_cookie_samesite'],
    ]);

    session_start();
}

function current_admin_user_id(): ?string
{
    admin_session_start();
    $id = $_SESSION['admin_user_id'] ?? null;
    return is_string($id) && $id !== '' ? $id : null;
}

function current_admin_email(): ?string
{
    admin_session_start();
    $email = $_SESSION['admin_email'] ?? null;
    return is_string($email) && $email !== '' ? $email : null;
}

function admin_login(string $email, string $password): bool
{
    $email = trim($email);
    if ($email === '' || $password === '') {
        return false;
    }

    $sql = <<<'SQL'
SELECT u.id, u.email, a.password_hash
FROM public.users u
INNER JOIN public.user_auth_accounts a
  ON a.user_id = u.id AND a.provider = 'local'
WHERE u.email = :email
  AND u.is_active IS NOT FALSE
  AND u.is_admin IS TRUE
LIMIT 1
SQL;

    $stmt = db()->prepare($sql);
    $stmt->execute(['email' => $email]);
    $row = $stmt->fetch();
    if (!$row) {
        return false;
    }

    $stored = trim((string) ($row['password_hash'] ?? ''));
    if ($stored === '') {
        return false;
    }

    if (!admin_password_verify($password, $stored)) {
        return false;
    }

    admin_session_start();
    session_regenerate_id(true);
    $_SESSION['admin_user_id'] = (string) $row['id'];
    $_SESSION['admin_email'] = (string) $row['email'];

    return true;
}

function admin_logout(): void
{
    admin_session_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function require_admin(): void
{
    if (current_admin_user_id() === null) {
        require_once __DIR__ . '/admin_paths.php';
        header('Location: ' . admin_php_href_prefix() . 'login_page.php');
        exit;
    }
}

function admin_csrf_token(): string
{
    admin_session_start();
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function admin_verify_csrf(?string $token): bool
{
    admin_session_start();
    $expected = $_SESSION['_csrf'] ?? '';
    return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
}

/**
 * Verify a password against stored hash. Supports legacy plain-text (dev) and
 * password_hash() / Argon2 strings.
 */
function admin_password_verify(string $plain, string $stored): bool
{
    $stored = trim($stored);
    if ($stored === '' || $plain === '') {
        return false;
    }
    if (
        str_starts_with($stored, '$2y$')
        || str_starts_with($stored, '$2a$')
        || str_starts_with($stored, '$2b$')
        || str_starts_with($stored, '$argon2')
    ) {
        return password_verify($plain, $stored);
    }

    return trim($plain) === $stored;
}

/**
 * Change the local password for the given user (must be the linked admin account).
 *
 * @return true|string true on success, or an error message
 */
function admin_update_local_password(string $userId, string $currentPassword, string $newPassword): bool|string
{
    $userId = trim($userId);
    if ($userId === '' || !preg_match('/^[0-9a-f-]{36}$/i', $userId)) {
        return 'Invalid account.';
    }

    $newPassword = (string) $newPassword;
    if (strlen($newPassword) < 8) {
        return 'New password must be at least 8 characters.';
    }

    $st = db()->prepare(
        'SELECT password_hash FROM public.user_auth_accounts
         WHERE user_id = :id AND provider = \'local\''
    );
    $st->execute(['id' => $userId]);
    $hash = $st->fetchColumn();
    if ($hash === false) {
        return 'No local password is set for this account.';
    }
    $hash = trim((string) $hash);
    if ($hash === '') {
        return 'No local password is set for this account.';
    }

    if (!admin_password_verify($currentPassword, $hash)) {
        return 'Current password is incorrect.';
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if ($newHash === false) {
        return 'Could not hash the new password.';
    }

    $up = db()->prepare(
        'UPDATE public.user_auth_accounts
         SET password_hash = :h
         WHERE user_id = :id AND provider = \'local\''
    );
    $up->execute(['h' => $newHash, 'id' => $userId]);
    if ($up->rowCount() < 1) {
        return 'Password could not be updated.';
    }

    return true;
}
