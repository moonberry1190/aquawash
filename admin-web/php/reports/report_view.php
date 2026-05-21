<?php

declare(strict_types=1);

/**
 * Shared report runner. Each dedicated report page sets $reportPageType (see stubs in this folder).
 *
 * @var string $reportPageType
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/reports_repo.php';
require_once __DIR__ . '/../includes/reports_fragment.php';

require_admin();

if (!isset($reportPageType) || !is_string($reportPageType) || !in_array($reportPageType, REPORT_TYPES, true)) {
    http_response_code(500);
    echo 'Invalid report configuration.';

    exit;
}

$reportType = $reportPageType;
$meta = reports_type_meta($reportType);

$rawStart = isset($_GET['start']) ? (string) $_GET['start'] : null;
$rawEnd = isset($_GET['end']) ? (string) $_GET['end'] : null;

$salesGrain = isset($_GET['sales_grain']) ? (string) $_GET['sales_grain'] : 'day';
if (!in_array($salesGrain, REPORT_SALES_GRAIN, true)) {
    $salesGrain = 'day';
}

$summaryGrain = isset($_GET['summary_grain']) ? (string) $_GET['summary_grain'] : 'week';
if (!in_array($summaryGrain, REPORT_SUMMARY_GRAIN, true)) {
    $summaryGrain = 'week';
}

$range = reports_normalize_date_range($rawStart, $rawEnd);
$error = isset($range['error']) ? (string) $range['error'] : null;
$start = $error === null ? (string) $range['start'] : (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');
$end = $error === null ? (string) $range['end'] : (new \DateTimeImmutable('today'))->format('Y-m-d');

$pageTitle = $meta['page_title'] . ' — Admin';
$activeNav = 'reports';
$topbarTitle = $meta['topbar'];
$adminExtraCss = [admin_php_href_prefix() . 'assets/bookings_module.css', admin_php_href_prefix() . 'assets/reports.css'];
$adminPhp = htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8');
$hubHref = $adminPhp . 'reports/index.php';

$previewTitle = '';
$previewHtml = '';
$footnotes = '';

if ($error === null) {
    $built = reports_build_fragment($reportType, $start, $end, $salesGrain, $summaryGrain);
    $previewTitle = $built['title'];
    $previewHtml = $built['html'];
    $footnotes = $built['footnotes'];
}

$qBase = [
    'type'          => $reportType,
    'start'         => $start,
    'end'           => $end,
    'sales_grain'   => $salesGrain,
    'summary_grain' => $summaryGrain,
];
$exportQs = htmlspecialchars(http_build_query($qBase + ['format' => 'pdf']), ENT_QUOTES, 'UTF-8');
$exportTxtQs = htmlspecialchars(http_build_query($qBase + ['format' => 'txt']), ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="bookings-page reports-page">
        <p class="report-back no-print"><a href="<?= htmlspecialchars($hubHref, ENT_QUOTES, 'UTF-8') ?>">&larr; All reports</a></p>

        <?php if ($error !== null) : ?>
          <div class="flash error" role="alert"><?= reports_escape($error) ?></div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h"><?= reports_escape($meta['hub_title']) ?></div>
            <div class="p"><?= reports_escape($meta['hub_desc']) ?> Set start and end dates, then preview, print, or download PDF / text.</div>
          </div>
          <form method="get" class="report-form no-print">
            <input type="hidden" name="type" value="<?= reports_escape($reportType) ?>" />
            <div class="report-form-grid">
              <label class="report-field">
                <span>Start date</span>
                <input type="date" name="start" value="<?= reports_escape($start) ?>" required />
              </label>
              <label class="report-field">
                <span>End date</span>
                <input type="date" name="end" value="<?= reports_escape($end) ?>" required />
              </label>
              <?php if ($reportType === 'sales') : ?>
              <label class="report-field" id="salesGrainWrap">
                <span>Sales breakdown</span>
                <select name="sales_grain">
                  <option value="day" <?= $salesGrain === 'day' ? 'selected' : '' ?>>Daily (each day in range)</option>
                  <option value="month" <?= $salesGrain === 'month' ? 'selected' : '' ?>>Monthly (by calendar month)</option>
                </select>
              </label>
              <?php endif; ?>
              <?php if ($reportType === 'summary') : ?>
              <label class="report-field" id="summaryGrainWrap">
                <span>Summary period</span>
                <select name="summary_grain">
                  <option value="week" <?= $summaryGrain === 'week' ? 'selected' : '' ?>>Weekly</option>
                  <option value="month" <?= $summaryGrain === 'month' ? 'selected' : '' ?>>Monthly</option>
                </select>
              </label>
              <?php endif; ?>
            </div>
            <div class="report-actions-top">
              <button type="submit" class="btn primary">Preview</button>
            </div>
          </form>
        </div>

        <div style="height:14px"></div>

        <?php if ($error === null && $previewHtml !== '') : ?>
          <section class="card block report-preview-card report-print-root">
            <div class="report-preview-toolbar no-print">
              <h2 style="margin:0;"><?= reports_escape($previewTitle) ?></h2>
              <div class="report-preview-actions">
                <span class="report-meta"><?= reports_escape($start) ?> — <?= reports_escape($end) ?></span>
                <button type="button" class="btn secondary" onclick="window.print()">Print</button>
                <a class="btn secondary" href="<?= $adminPhp ?>reports/export.php?<?= $exportTxtQs ?>">Download text</a>
                <a class="btn primary" href="<?= $adminPhp ?>reports/export.php?<?= $exportQs ?>">Download PDF</a>
              </div>
            </div>
            <div class="report-print-heading print-only">
              <h2 class="report-print-title"><?= reports_escape($previewTitle) ?></h2>
              <p class="report-print-sub"><?= reports_escape($start . ' — ' . $end) ?></p>
            </div>
            <div class="report-preview-body">
              <?= $previewHtml ?>
            </div>
            <?php if ($footnotes !== '') : ?>
              <p class="report-foot"><?= reports_escape($footnotes) ?></p>
            <?php endif; ?>
          </section>
        <?php endif; ?>
      </div>
<?php require_once __DIR__ . '/../includes/admin_layout_end.php'; ?>
