<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/reports_repo.php';
require_once __DIR__ . '/../includes/reports_render.php';

require_admin();

$pageTitle = 'Reports — Admin';
$activeNav = 'reports';
$topbarTitle = 'Reports';
$adminExtraCss = [admin_php_href_prefix() . 'assets/bookings_module.css', admin_php_href_prefix() . 'assets/reports.css'];
$adminPhp = htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8');

$cards = [
    ['href' => $adminPhp . 'reports/daily_booking_slots.php', 'type' => 'slot_daily'],
    ['href' => $adminPhp . 'reports/sales_daily_monthly.php', 'type' => 'sales'],
    ['href' => $adminPhp . 'reports/cancelled_slots.php', 'type' => 'cancellations'],
    ['href' => $adminPhp . 'reports/package_wise_bookings.php', 'type' => 'packages'],
    ['href' => $adminPhp . 'reports/weekly_monthly_summary.php', 'type' => 'summary'],
];

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="bookings-page reports-page">
        <div class="card header-card">
          <div class="title">
            <div class="h">Reports</div>
            <div class="p">Five operational reports with date range, on-screen preview, print, and PDF or plain-text download.</div>
          </div>
        </div>

        <div style="height:18px"></div>

        <div class="report-hub-grid">
          <?php foreach ($cards as $c) :
              $m = reports_type_meta((string) $c['type']);
              ?>
            <a class="report-hub-card card block" href="<?= htmlspecialchars((string) $c['href'], ENT_QUOTES, 'UTF-8') ?>">
              <div class="report-hub-card-title"><?= reports_escape($m['hub_title']) ?></div>
              <p class="report-hub-card-desc"><?= reports_escape($m['hub_desc']) ?></p>
              <span class="report-hub-card-cta">View Report</span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
<?php require_once __DIR__ . '/../includes/admin_layout_end.php'; ?>
