<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../php/includes/loyalty_repo.php';

api_require_method('POST');

$body = api_json_body();
// Accept either "identifier" (preferred) or legacy "email".
$identifier = api_str($body, 'identifier');
if ($identifier === '') {
    $identifier = api_str($body, 'email');
}
$password = $body['password'] ?? '';
if (!is_string($password)) $password = '';

if ($identifier === '' || $password === '') {
    api_error(422, 'Email/phone and password are required.');
}

// Heuristic: if it contains "@" treat as email, otherwise treat as phone.
$isEmail = str_contains($identifier, '@');
if ($isEmail) {
    $identifier = strtolower($identifier);
    $where = 'u.email = :id';
    $params = ['id' => $identifier];
} else {
    $hasPlus = ($identifier[0] ?? '') === '+';
    $digits  = preg_replace('/\D+/', '', $identifier) ?? '';
    $identifier = ($hasPlus ? '+' : '') . $digits;
    $where = 'u.phone = :id';
    $params = ['id' => $identifier];
}

// NOTE: we intentionally don't filter on is_active / disabled_until in the
// WHERE clause. Doing so would collapse "blocked user" into "invalid
// credentials". Instead, we verify the password first, THEN return a
// targeted 403 so the app can show the right message.
$stmt = db()->prepare(<<<SQL
SELECT u.id, u.email, u.full_name, u.phone, u.is_active, u.disabled_until,
       a.password_hash
FROM public.users u
INNER JOIN public.user_auth_accounts a
  ON a.user_id = u.id AND a.provider = 'local'
WHERE $where
LIMIT 1
SQL);
$stmt->execute($params);
$row = $stmt->fetch();

if (!$row) {
    api_error(401, 'Invalid credentials.');
}

$stored = (string) ($row['password_hash'] ?? '');
$ok = false;
if ($stored !== '' && (password_get_info($stored)['algo'] ?? null)) {
    $ok = password_verify($password, $stored);
}
if (!$ok) {
    api_error(401, 'Invalid credentials.');
}

$state = api_user_state($row);
if ($state === 'disabled') {
    api_error(
        403,
        'Your account has been disabled. Please contact support.',
        null,
        'account_disabled'
    );
}
if ($state === 'locked') {
    api_error(
        403,
        'Your account is temporarily locked due to repeated cancellations. Please try again later.',
        null,
        'account_locked',
        ['disabled_until' => $row['disabled_until']]
    );
}

if (password_needs_rehash($stored, PASSWORD_BCRYPT)) {
    $newHash = password_hash($password, PASSWORD_BCRYPT);
    db()->prepare(
        "UPDATE public.user_auth_accounts SET password_hash = :h
         WHERE user_id = :u AND provider = 'local'"
    )->execute(['h' => $newHash, 'u' => $row['id']]);
}

$token = api_new_token();
db()->prepare(<<<'SQL'
INSERT INTO public.user_api_tokens (user_id, token_hash, expires_at)
VALUES (:user_id, :h, CURRENT_TIMESTAMP + INTERVAL '30 days')
SQL)->execute([
    'user_id' => $row['id'],
    'h'       => api_hash_token($token),
]);

$pdo    = db();
$points = loyalty_points_current($pdo, (string) $row['id']);

api_send(200, [
    'token' => $token,
    'user'  => [
        'id'             => $row['id'],
        'email'          => $row['email'],
        'full_name'      => $row['full_name'],
        'phone'          => $row['phone'],
        'loyalty_points' => $points,
    ],
]);
