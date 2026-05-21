<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports_fragment.php';
require_once __DIR__ . '/../includes/reports_render.php';

require_once __DIR__ . '/../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

require_admin();

$format = isset($_GET['format']) ? strtolower(trim((string) $_GET['format'])) : 'pdf';
if (!in_array($format, ['pdf', 'txt'], true)) {
    $format = 'pdf';
}

$reportType = isset($_GET['type']) ? (string) $_GET['type'] : 'slot_daily';
if (!in_array($reportType, REPORT_TYPES, true)) {
    $reportType = 'slot_daily';
}

$salesGrain = isset($_GET['sales_grain']) ? (string) $_GET['sales_grain'] : 'day';
if (!in_array($salesGrain, REPORT_SALES_GRAIN, true)) {
    $salesGrain = 'day';
}

$summaryGrain = isset($_GET['summary_grain']) ? (string) $_GET['summary_grain'] : 'week';
if (!in_array($summaryGrain, REPORT_SUMMARY_GRAIN, true)) {
    $summaryGrain = 'week';
}

$rawStart = isset($_GET['start']) ? (string) $_GET['start'] : null;
$rawEnd = isset($_GET['end']) ? (string) $_GET['end'] : null;

$range = reports_normalize_date_range($rawStart, $rawEnd);
if (isset($range['error'])) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $range['error'];

    exit;
}

$start = (string) $range['start'];
$end = (string) $range['end'];

$built = reports_build_fragment($reportType, $start, $end, $salesGrain, $summaryGrain);
$subtitle = $start . ' — ' . $end;

if ($format === 'txt') {
    $body = implode("\r\n", $built['lines']);
    if ($built['footnotes'] !== '') {
        $body .= "\r\n\r\n" . $built['footnotes'];
    }
    $fn = preg_replace('/[^A-Za-z0-9_-]+/', '_', $built['title']) ?: 'report';
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fn . '_' . $start . '_' . $end . '.txt"');
    echo $body;

    exit;
}

$fullHtml = reports_html_wrap($built['title'], $subtitle, $built['html'], $built['footnotes']);

$opts = new Options();
$opts->set('isRemoteEnabled', false);
$opts->set('defaultFont', 'DejaVu Sans');
$chroot = realpath(__DIR__ . '/../..');
if ($chroot !== false) {
    $opts->set('chroot', $chroot);
}

$dompdf = new Dompdf($opts);
$dompdf->loadHtml($fullHtml, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

$pdfFn = preg_replace('/[^A-Za-z0-9_-]+/', '_', $built['title']) ?: 'report';
$filename = $pdfFn . '_' . $start . '_' . $end . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo $dompdf->output();
