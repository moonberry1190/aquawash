<?php

declare(strict_types=1);

/**
 * Admin entry: dashboard if signed in, otherwise login.
 */
require_once __DIR__ . '/includes/auth.php';

if (current_admin_user_id() !== null) {
    header('Location: dashboard.php');
    exit;
}

header('Location: login_page.php');
exit;
