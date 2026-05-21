<?php

declare(strict_types=1);

/**
 * Shared admin shell (matches static dashboard chrome).
 * Expects: $pageTitle (string), $activeNav (string), $topbarTitle (string), optional $searchPlaceholder (string).
 */
require_once __DIR__ . '/admin_paths.php';
require_once __DIR__ . '/settings_repo.php';

if (!isset($searchPlaceholder)) {
    $searchPlaceholder = 'Search packages, bookings, customers...';
}

if (!isset($adminExtraCss) || !is_array($adminExtraCss)) {
    $adminExtraCss = [];
}

if (!isset($adminScriptSrcs) || !is_array($adminScriptSrcs)) {
    $adminScriptSrcs = [];
}

$adminStatic = htmlspecialchars(admin_static_base_url(), ENT_QUOTES, 'UTF-8');
$adminPhp = htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8');
$adminBrandName = (string) (settings_company_config()['name'] ?? 'Aqua Wash');
$emailDisplay = current_admin_email() ?? 'Admin';
$avatarInitial = strtoupper(substr($emailDisplay, 0, 1));
$dateLabel = date('F j, Y');

function admin_nav_active(string $key, string $active): string
{
    return $key === $active ? ' class="active"' : '';
}

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="stylesheet" href="<?= $adminStatic ?>styles.css" />
<?php foreach ($adminExtraCss as $cssHref) : ?>
  <link rel="stylesheet" href="<?= htmlspecialchars($cssHref, ENT_QUOTES, 'UTF-8') ?>" />
<?php endforeach; ?>
</head>
<body>
  <div class="app">
    <aside class="sidebar">
      <div class="brand">
        <img src="<?= $adminStatic ?>assets/logo.png" alt=""/>
        <div class="txt">
          <div style="font-weight:900; line-height:1.2;"><?= htmlspecialchars($adminBrandName, ENT_QUOTES, 'UTF-8') ?></div>
          <div class="sub">admin portal</div>
        </div>
      </div>

      <nav class="nav">
        <a<?= admin_nav_active('dashboard', $activeNav) ?> href="<?= $adminPhp ?>dashboard.php"><span class="dot"></span><span>Dashboard</span></a>
        <a<?= admin_nav_active('bookings', $activeNav) ?> href="<?= $adminPhp ?>bookings/index.php"><span class="dot"></span><span>Bookings</span></a>
        <a<?= admin_nav_active('reports', $activeNav) ?> href="<?= $adminPhp ?>reports/index.php"><span class="dot"></span><span>Reports</span></a>
        <a<?= admin_nav_active('transactions', $activeNav) ?> href="<?= $adminPhp ?>transactions/index.php"><span class="dot"></span><span>Transactions</span></a>
        <a<?= admin_nav_active('invoices', $activeNav) ?> href="<?= $adminPhp ?>invoices/index.php"><span class="dot"></span><span>Invoices</span></a>
        <a<?= admin_nav_active('refunds', $activeNav) ?> href="<?= $adminPhp ?>refunds/index.php"><span class="dot"></span><span>Refunds</span></a>
        <a<?= admin_nav_active('slots', $activeNav) ?> href="<?= $adminPhp ?>slots/index.php"><span class="dot"></span><span>Slots</span></a>
        <a<?= admin_nav_active('packages', $activeNav) ?> href="<?= $adminPhp ?>packages/index.php"><span class="dot"></span><span>Packages</span></a>
        <a<?= admin_nav_active('users', $activeNav) ?> href="<?= $adminPhp ?>users/index.php"><span class="dot"></span><span>Users</span></a>
        <a<?= admin_nav_active('admin_ai', $activeNav) ?> href="<?= $adminPhp ?>admin_ai/index.php"><span class="dot"></span><span>Admin AI assistant</span></a>
        <a<?= admin_nav_active('settings', $activeNav) ?> href="<?= $adminPhp ?>settings/index.php"><span class="dot"></span><span>Settings</span></a>
        <a href="<?= $adminPhp ?>logout.php"><span class="dot"></span><span>Sign out</span></a>
      </nav>
    </aside>

    <main class="main">
      <div class="topbar">
        <h1><?= htmlspecialchars($topbarTitle, ENT_QUOTES, 'UTF-8') ?></h1>

        <div class="right">
          <div class="search">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="11" cy="11" r="7"></circle>
              <path d="M21 21l-4.3-4.3"></path>
            </svg>
            <input placeholder="<?= htmlspecialchars($searchPlaceholder, ENT_QUOTES, 'UTF-8') ?>" />
          </div>

          <div class="pill">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <rect x="3" y="4" width="18" height="18" rx="3"></rect>
              <path d="M16 2v4M8 2v4M3 10h18"></path>
            </svg>
            <span><?= htmlspecialchars($dateLabel, ENT_QUOTES, 'UTF-8') ?></span>
          </div>

          <div class="avatar">
            <div class="pic"><?= htmlspecialchars($avatarInitial, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="name"><?= htmlspecialchars($emailDisplay, ENT_QUOTES, 'UTF-8') ?></div>
          </div>
        </div>
      </div>
