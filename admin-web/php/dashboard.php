<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/admin_paths.php';
require_once __DIR__ . '/includes/transactions_repo.php';
require_once __DIR__ . '/includes/invoices_repo.php';
require_once __DIR__ . '/includes/refunds_repo.php';
require_once __DIR__ . '/includes/dashboard_repo.php';

require_admin();

$pageTitle   = 'Dashboard — Aqua Car Wash Admin';
$activeNav   = 'dashboard';
$topbarTitle = 'Dashboard';

$txnStats    = transactions_stats();
$invStats    = invoices_stats();
$refStats    = refunds_stats();
$revTxnDelta = dashboard_txn_revenue_today_yesterday();
$avg7d       = dashboard_avg_paid_txn_7d();

$todayRow = db()->query(
    "SELECT
        COUNT(*) FILTER (WHERE booking_status = 'paid'    AND s.slot_date = CURRENT_DATE)::int AS paid_today,
        COUNT(*) FILTER (WHERE booking_status = 'pending' AND s.slot_date = CURRENT_DATE)::int AS pending_today,
        COALESCE(SUM(b.final_price) FILTER (
            WHERE booking_status = 'paid' AND s.slot_date = CURRENT_DATE
        ), 0)::numeric AS revenue_today
     FROM public.bookings b
     LEFT JOIN public.service_slots s ON s.id = b.service_slot_id"
)->fetch(PDO::FETCH_ASSOC) ?: [];

$paidToday     = (int) ($todayRow['paid_today'] ?? 0);
$pendingToday  = (int) ($todayRow['pending_today'] ?? 0);
$revenueToday  = (float) ($todayRow['revenue_today'] ?? 0);

$revSeries  = dashboard_series_paid_revenue_by_day(7);
$bkSeries   = dashboard_series_bookings_created_by_day(7);
$statusRaw  = dashboard_booking_status_counts();
$topPkgs    = dashboard_top_packages(5);
$recentBookings = dashboard_recent_bookings(6);
$slotsToday   = dashboard_slots_today(8);
$bookings7d   = 0;
foreach ($bkSeries as $row) {
    $bookings7d += (int) ($row['count'] ?? 0);
}

$labels = [];
foreach ($revSeries as $row) {
    $labels[] = date('D j', strtotime((string) $row['date']));
}

$statusOrder = ['paid', 'pending', 'unpaid', 'cancelled', 'refunded'];
$statusTitles = [
    'paid'      => 'Paid',
    'pending'   => 'Pending',
    'unpaid'    => 'Unpaid',
    'cancelled' => 'Cancelled',
    'refunded'  => 'Refunded',
];
$statusColors = [
    'paid'      => 'rgba(22, 163, 74, 0.9)',
    'pending'   => 'rgba(202, 138, 4, 0.9)',
    'unpaid'    => 'rgba(37, 99, 235, 0.85)',
    'cancelled' => 'rgba(100, 116, 139, 0.85)',
    'refunded'  => 'rgba(124, 58, 237, 0.85)',
];
$statusKeys   = [];
$statusValues = [];
$statusColorsList = [];
foreach ($statusOrder as $k) {
    $c = (int) ($statusRaw[$k] ?? 0);
    if ($c < 1) {
        continue;
    }
    $statusKeys[] = $statusTitles[$k] ?? ucfirst($k);
    $statusValues[] = $c;
    $statusColorsList[] = $statusColors[$k] ?? 'rgba(100, 116, 139, 0.8)';
}
foreach ($statusRaw as $k => $c) {
    if (in_array($k, $statusOrder, true)) {
        continue;
    }
    $c = (int) $c;
    if ($c < 1) {
        continue;
    }
    $statusKeys[] = ucfirst((string) $k);
    $statusValues[] = $c;
    $statusColorsList[] = 'rgba(14, 165, 233, 0.85)';
}
if ($statusKeys === []) {
    $statusKeys = ['—'];
    $statusValues = [1];
    $statusColorsList = ['rgba(203, 213, 225, 0.9)'];
}

$pkgLabels = array_column($topPkgs, 'name');
$pkgData   = array_column($topPkgs, 'count');
if ($pkgLabels === []) {
    $pkgLabels = ['(No data)'];
    $pkgData   = [0];
}

$chartPayload = [
    'labels'         => $labels,
    'revenue'        => array_map(static fn (array $r): float => (float) $r['revenue'], $revSeries),
    'bookings'       => array_map(static fn (array $r): int => (int) $r['count'], $bkSeries),
    'statusKeys'     => $statusKeys,
    'statusValues'   => $statusValues,
    'statusColors'   => $statusColorsList,
    'status'         => $statusRaw,
    'packages'       => [
        'labels' => $pkgLabels,
        'data'   => $pkgData,
    ],
];

$chartJson = json_encode(
    $chartPayload,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE
);
if ($chartJson === false) {
    $chartJson = '{}';
}

$adminExtraCss = [
    admin_php_href_prefix() . 'assets/bookings_module.css',
    admin_php_href_prefix() . 'assets/dashboard_page.css',
];
$adminScriptSrcs = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
    admin_php_href_prefix() . 'assets/dashboard_charts.js',
];

require_once __DIR__ . '/includes/admin_layout.php';

$adminPhp = htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/views/dashboard_content.php';

require_once __DIR__ . '/includes/admin_layout_end.php';
