<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

admin_session_start();

if (current_admin_user_id() !== null) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        $error = 'Invalid session token. Please refresh the page and try again.';
    } else {
        $email = (string) ($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if (admin_login($email, $password)) {
            header('Location: dashboard.php');
            exit;
        }
        $error = 'Invalid email or password.';
    }
}

$csrf = admin_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="theme-color" content="#052e16" />
  <title>Admin sign in — Aqua Car Wash</title>
  <link rel="icon" type="image/png" href="assets/login_logo.png" />
  <link rel="stylesheet" href="assets/login.css" />
</head>
<body class="admin-login-page">
  <div class="login-bg-logo" aria-hidden="true"></div>
  <div class="login-wrap">
    <div class="login-card">
      <div class="brand">
        <img class="brand-logo" src="assets/login_logo.png" alt="Aqua Car Wash" />
        <div class="txt">
          <div class="title">Aqua Car Wash</div>
          <div class="sub">admin portal</div>
        </div>
      </div>

      <h1>Sign in</h1>
      <p class="lead">Welcome back. Enter your admin email and password to open the console.</p>

      <?php if ($error !== '') : ?>
        <div class="alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form method="post" action="login_page.php" autocomplete="on" novalidate>
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />

        <div class="field">
          <label for="email">Email</label>
          <div class="input-shell">
            <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
            </svg>
            <input id="email" name="email" type="email" required maxlength="255" placeholder="you@company.com" autocomplete="username" value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
          </div>
        </div>

        <div class="field">
          <label for="password">Password</label>
          <div class="input-shell">
            <svg class="input-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
            <input id="password" name="password" type="password" required placeholder="••••••••" autocomplete="current-password" />
          </div>
        </div>

        <button class="btn" type="submit">Sign in to admin</button>
      </form>
    </div>
  </div>
</body>
</html>
