<?php

declare(strict_types=1);

/**
 * One-off diagnostic: why admin login might fail for an email.
 * Run: php tools/check_admin_login.php admin@gmail.com
 * Remove or protect this file in production.
 */
$email = isset($argv[1]) ? trim((string) $argv[1]) : '';
if ($email === '') {
    fwrite(STDERR, "Usage: php tools/check_admin_login.php <email>\n");
    exit(64);
}

require_once dirname(__DIR__) . '/includes/database.php';

$pdo = db();

$stmt = $pdo->prepare('SELECT id, email, is_active, is_admin FROM public.users WHERE email = :e');
$stmt->execute(['e' => $email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo "NO_USER: No row in public.users with email matching exactly (after trim): {$email}\n";
    exit(1);
}

echo 'USER: id=' . $user['id'] . "\n";
echo '      is_active=' . json_encode($user['is_active']) . ' (must not be false for login)' . "\n";
echo '      is_admin=' . json_encode($user['is_admin']) . ' (must be true for login)' . "\n";

$stmt2 = $pdo->prepare(
    'SELECT provider, provider_user_id, '
    . '(password_hash IS NOT NULL AND length(trim(password_hash)) > 0) AS has_password '
    . 'FROM public.user_auth_accounts WHERE user_id = :id'
);
$stmt2->execute(['id' => $user['id']]);
$auths = $stmt2->fetchAll(PDO::FETCH_ASSOC);

if ($auths === []) {
    echo "NO_AUTH: No rows in user_auth_accounts for this user. Add provider='local' with password_hash.\n";
    exit(2);
}

foreach ($auths as $r) {
    echo 'AUTH: provider=' . $r['provider'] . ' has_password=' . json_encode($r['has_password']) . "\n";
}

$stmt3 = $pdo->prepare(
    "SELECT 1 AS ok FROM public.users u\n"
    . "INNER JOIN public.user_auth_accounts a ON a.user_id = u.id AND a.provider = 'local'\n"
    . 'WHERE u.email = :e AND u.is_active IS NOT FALSE AND u.is_admin IS TRUE LIMIT 1'
);
$stmt3->execute(['e' => $email]);
$match = $stmt3->fetch(PDO::FETCH_ASSOC);

echo 'LOGIN_QUERY_MATCHES: ' . ($match ? 'yes (plain password must match password_hash column exactly after trim)' : 'no (fix flags / local row above)') . "\n";
