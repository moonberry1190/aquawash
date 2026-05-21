<?php

declare(strict_types=1);

require_once __DIR__ . '/php/includes/database.php';

/**
 * Web page for completing a password reset.
 * Linked to from the email sent by /api/auth/forgot_password.php.
 *
 * GET  → render the form (validates token first).
 * POST → set new password, mark token used, kill all existing API tokens.
 */

function api_hash_token_local(string $token): string
{
    return hash('sha256', $token);
}

function render_page(string $title, string $bodyHtml): void
{
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title} · Aqua Wash</title>
<style>
 :root { --brand:#1F4DBF; --bg:#F4F7FB; --card:#fff; --text:#0E1E33; --muted:#6B7A90; --err:#C0392B; --ok:#1E8449; }
 *{box-sizing:border-box} body{margin:0;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
 .card{background:var(--card);max-width:420px;width:100%;border-radius:18px;box-shadow:0 10px 30px rgba(20,40,80,0.08);padding:32px}
 h1{margin:0 0 6px;font-size:22px;letter-spacing:-0.3px}
 p.lead{margin:0 0 22px;color:var(--muted);font-size:14px;line-height:1.5}
 label{display:block;font-size:13px;font-weight:600;margin:14px 0 6px}
 input[type=password]{width:100%;padding:12px 14px;border:1px solid #D7DEE9;border-radius:10px;font-size:15px;outline:none}
 input[type=password]:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(31,77,191,0.12)}
 button{margin-top:20px;width:100%;padding:13px 16px;background:var(--brand);color:#fff;border:0;border-radius:10px;font-weight:700;font-size:15px;cursor:pointer}
 button:hover{filter:brightness(1.05)}
 .alert{padding:12px 14px;border-radius:10px;font-size:14px;margin-bottom:14px}
 .alert.err{background:#FDECEA;color:var(--err)}
 .alert.ok{background:#E6F4EA;color:var(--ok)}
 .small{font-size:12px;color:var(--muted);margin-top:18px;text-align:center}
</style>
</head>
<body>
<div class="card">{$bodyHtml}</div>
</body>
</html>
HTML;
}

$token = isset($_REQUEST['token']) && is_string($_REQUEST['token']) ? trim($_REQUEST['token']) : '';
$email = isset($_REQUEST['email']) && is_string($_REQUEST['email']) ? strtolower(trim($_REQUEST['email'])) : '';

if ($token === '') {
    http_response_code(400);
    render_page('Invalid link', '<h1>Invalid link</h1><p class="lead">This reset link is missing its token.</p>');
    exit;
}

$pdo       = db();
$tokenHash = api_hash_token_local($token);

// Lookup the token row first; we want to know if it's expired vs. used vs. unknown.
$stmt = $pdo->prepare(<<<'SQL'
SELECT t.id, t.user_id, t.expires_at, t.used_at, u.email
FROM public.password_reset_tokens t
INNER JOIN public.users u ON u.id = t.user_id
WHERE t.code_hash = :h
LIMIT 1
SQL);
$stmt->execute(['h' => $tokenHash]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(400);
    render_page('Invalid link', '<h1>Invalid or unknown link</h1><p class="lead">This reset link is not recognised. Please request a new one from the app.</p>');
    exit;
}
if (!empty($row['used_at'])) {
    http_response_code(400);
    render_page('Already used', '<h1>Link already used</h1><p class="lead">This reset link has already been used. Please request a new one from the app.</p>');
    exit;
}
if (strtotime((string) $row['expires_at']) < time()) {
    http_response_code(400);
    render_page('Expired', '<h1>Link expired</h1><p class="lead">This reset link has expired. Please request a new one from the app.</p>');
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'POST') {
    $newPwd = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';
    if (!is_string($newPwd)) $newPwd = '';
    if (!is_string($confirm)) $confirm = '';

    $err = null;
    if (strlen($newPwd) < 8) {
        $err = 'Password must be at least 8 characters.';
    } elseif ($newPwd !== $confirm) {
        $err = 'Passwords do not match.';
    }

    if ($err === null) {
        $hash = password_hash($newPwd, PASSWORD_BCRYPT);
        try {
            $pdo->beginTransaction();

            // Update local password.
            $pdo->prepare(<<<'SQL'
UPDATE public.user_auth_accounts
SET password_hash = :h
WHERE user_id = :u AND provider = 'local'
SQL)->execute(['h' => $hash, 'u' => $row['user_id']]);

            // Mark this reset token used.
            $pdo->prepare(
                'UPDATE public.password_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE id = :id'
            )->execute(['id' => $row['id']]);

            // Invalidate all live mobile API tokens for this user — forces re-login everywhere.
            $pdo->prepare(<<<'SQL'
UPDATE public.user_api_tokens
SET revoked_at = CURRENT_TIMESTAMP
WHERE user_id = :u AND revoked_at IS NULL
SQL)->execute(['u' => $row['user_id']]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('reset_password failed: ' . $e->getMessage());
            render_page('Reset failed', '<div class="alert err">Something went wrong. Please try again.</div><h1>Reset failed</h1><p class="lead">Please request a new reset link from the app.</p>');
            exit;
        }

        render_page(
            'Password updated',
            '<div class="alert ok">Your password has been updated.</div>'
            . '<h1>All set</h1>'
            . '<p class="lead">Open the Aqua Wash app and log in with your new password.</p>'
        );
        exit;
    }

    // Render form again with error message.
    $errHtml  = '<div class="alert err">' . htmlspecialchars($err, ENT_QUOTES) . '</div>';
    $emailHtml = htmlspecialchars((string) $row['email'], ENT_QUOTES);
    $tokenHtml = htmlspecialchars($token, ENT_QUOTES);
    render_page(
        'Reset password',
        $errHtml
        . '<h1>Set a new password</h1>'
        . '<p class="lead">For account <b>' . $emailHtml . '</b>.</p>'
        . '<form method="post">'
        . '<input type="hidden" name="token" value="' . $tokenHtml . '">'
        . '<label for="password">New password</label>'
        . '<input id="password" type="password" name="password" minlength="8" required autocomplete="new-password">'
        . '<label for="confirm">Confirm new password</label>'
        . '<input id="confirm" type="password" name="confirm" minlength="8" required autocomplete="new-password">'
        . '<button type="submit">Update password</button>'
        . '<p class="small">After updating, you will be signed out from all devices.</p>'
        . '</form>'
    );
    exit;
}

// GET → render the form.
$emailHtml = htmlspecialchars((string) $row['email'], ENT_QUOTES);
$tokenHtml = htmlspecialchars($token, ENT_QUOTES);
render_page(
    'Reset password',
    '<h1>Set a new password</h1>'
    . '<p class="lead">For account <b>' . $emailHtml . '</b>.</p>'
    . '<form method="post">'
    . '<input type="hidden" name="token" value="' . $tokenHtml . '">'
    . '<label for="password">New password</label>'
    . '<input id="password" type="password" name="password" minlength="8" required autocomplete="new-password">'
    . '<label for="confirm">Confirm new password</label>'
    . '<input id="confirm" type="password" name="confirm" minlength="8" required autocomplete="new-password">'
    . '<button type="submit">Update password</button>'
    . '<p class="small">After updating, you will be signed out from all devices.</p>'
    . '</form>'
);
