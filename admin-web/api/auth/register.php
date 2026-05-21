<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';

api_require_method('POST');

$body = api_json_body();
$fullName = api_str($body, 'full_name');
$email    = strtolower(api_str($body, 'email'));
$phone    = api_str($body, 'phone');
$password = $body['password'] ?? '';
if (!is_string($password)) $password = '';

// Normalise phone: keep leading "+" then digits only.
if ($phone !== '') {
    $hasPlus = ($phone[0] ?? '') === '+';
    $digits  = preg_replace('/\D+/', '', $phone) ?? '';
    $phone   = ($hasPlus ? '+' : '') . $digits;
}

$errors = [];
if ($fullName === '' || mb_strlen($fullName) < 2) {
    $errors['full_name'] = 'Please enter your full name.';
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Enter a valid email address.';
}
if (strlen($password) < 8) {
    $errors['password'] = 'Password must be at least 8 characters.';
}
if ($phone !== '' && strlen(preg_replace('/\D+/', '', $phone) ?? '') < 6) {
    $errors['phone'] = 'Enter a valid phone number.';
}
if ($errors) api_error(422, 'Please fix the highlighted fields.', $errors);

$pdo = db();

$stmt = $pdo->prepare('SELECT id FROM public.users WHERE email = :e LIMIT 1');
$stmt->execute(['e' => $email]);
if ($stmt->fetch()) {
    api_error(409, 'An account with that email already exists.', [
        'email' => 'This email is already registered.',
    ]);
}

if ($phone !== '') {
    $stmt = $pdo->prepare('SELECT id FROM public.users WHERE phone = :p LIMIT 1');
    $stmt->execute(['p' => $phone]);
    if ($stmt->fetch()) {
        api_error(409, 'An account with that phone number already exists.', [
            'phone' => 'This phone number is already registered.',
        ]);
    }
}

$hash = password_hash($password, PASSWORD_BCRYPT);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(<<<'SQL'
INSERT INTO public.users (full_name, email, phone, is_active)
VALUES (:full_name, :email, :phone, TRUE)
RETURNING id, email, full_name, phone
SQL);
    $stmt->execute([
        'full_name' => $fullName,
        'email'     => $email,
        'phone'     => $phone === '' ? null : $phone,
    ]);
    $user = $stmt->fetch();

    $stmt = $pdo->prepare(<<<'SQL'
INSERT INTO public.user_auth_accounts (user_id, provider, provider_user_id, password_hash)
VALUES (:user_id, 'local', :pid, :ph)
SQL);
    $stmt->execute([
        'user_id' => $user['id'],
        'pid'     => $email,
        'ph'      => $hash,
    ]);

    $token = api_new_token();
    $stmt = $pdo->prepare(<<<'SQL'
INSERT INTO public.user_api_tokens (user_id, token_hash, expires_at)
VALUES (:user_id, :h, CURRENT_TIMESTAMP + INTERVAL '30 days')
SQL);
    $stmt->execute([
        'user_id' => $user['id'],
        'h'       => api_hash_token($token),
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    api_error(500, 'Could not create your account. Please try again.');
}

api_send(201, [
    'token' => $token,
    'user'  => [
        'id'             => $user['id'],
        'email'          => $user['email'],
        'full_name'      => $user['full_name'],
        'phone'          => $user['phone'],
        'loyalty_points' => 0,
    ],
]);
