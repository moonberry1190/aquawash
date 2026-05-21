<?php

declare(strict_types=1);

/**
 * Dev-only: set plain-text password in user_auth_accounts.password_hash (no bcrypt).
 * Usage: php tools/set_local_admin_password.php <email> <new_password>
 */
if ($argc < 3) {
    fwrite(STDERR, "Usage: php tools/set_local_admin_password.php <email> <new_password>\n");
    exit(64);
}

$email = trim((string) $argv[1]);
$plain = (string) $argv[2];
if ($email === '' || $plain === '') {
    fwrite(STDERR, "Email and password must not be empty.\n");
    exit(64);
}

require_once dirname(__DIR__) . '/includes/database.php';

$pdo = db();
$stmt = $pdo->prepare('SELECT id FROM public.users WHERE email = :e LIMIT 1');
$stmt->execute(['e' => $email]);
$id = $stmt->fetchColumn();
if ($id === false) {
    fwrite(STDERR, "No user with that email.\n");
    exit(1);
}

$upd = $pdo->prepare(
    'UPDATE public.user_auth_accounts SET password_hash = :h '
    . "WHERE user_id = :id AND provider = 'local'"
);
$upd->execute(['h' => $plain, 'id' => $id]);
if ($upd->rowCount() < 1) {
    fwrite(STDERR, "No local auth row for this user. Insert user_auth_accounts first.\n");
    exit(2);
}

echo "Updated local password (plain text in password_hash column) for {$email}.\n";
