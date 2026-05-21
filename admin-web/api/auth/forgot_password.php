<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';

api_require_method('POST');

$body  = api_json_body();
$email = strtolower(api_str($body, 'email'));

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_error(422, 'Enter a valid email address.', [
        'email' => 'Enter a valid email address.',
    ]);
}

$pdo = db();

$stmt = $pdo->prepare('SELECT id, full_name FROM public.users WHERE email = :e LIMIT 1');
$stmt->execute(['e' => $email]);
$user = $stmt->fetch();

// Always respond with the same generic message so attackers can't enumerate
// which emails are registered.
$generic = 'If that email is registered, we have sent a reset link.';

if (!$user) {
    api_send(200, ['message' => $generic]);
}

// Generate a 32-byte opaque token; store only its sha256 hash.
$token     = bin2hex(random_bytes(32));
$tokenHash = api_hash_token($token);

$stmt = $pdo->prepare(<<<'SQL'
INSERT INTO public.password_reset_tokens (user_id, code_hash, expires_at)
VALUES (:user_id, :h, CURRENT_TIMESTAMP + INTERVAL '30 minutes')
SQL);
$stmt->execute([
    'user_id' => $user['id'],
    'h'       => $tokenHash,
]);

// Build the link to the web reset page hosted by Apache.
// Uses the same scheme/host the request came in on, so it works for any
// XAMPP setup (port 80, 8080, LAN IP, etc).
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$link   = sprintf(
    '%s://%s/final/admin-web/reset_password.php?token=%s&email=%s',
    $scheme,
    $host,
    urlencode($token),
    urlencode($email)
);

// Dev-mode "delivery": log to Apache error log AND return in the response.
// Replace this with PHPMailer + SMTP when going to production.
error_log('password reset link for ' . $email . ': ' . $link);

api_send(200, [
    'message'     => $generic,
    '_debug_link' => $link,
]);
