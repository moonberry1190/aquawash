<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_repo.php';
require_once __DIR__ . '/../includes/admin_ai_client.php';

require_admin();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload.']);
    exit;
}

$csrf = (string) ($input['_csrf'] ?? '');
if (!admin_verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid session token.']);
    exit;
}

$message = trim((string) ($input['message'] ?? ''));
if ($message === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Message is required.']);
    exit;
}

$top = dashboard_top_packages(3);
$status = dashboard_booking_status_counts();
$today = db()->query(
    "SELECT
        COUNT(*) FILTER (WHERE booking_status = 'paid'    AND s.slot_date = CURRENT_DATE)::int AS paid_today,
        COUNT(*) FILTER (WHERE booking_status = 'pending' AND s.slot_date = CURRENT_DATE)::int AS pending_today,
        COALESCE(SUM(b.final_price) FILTER (WHERE booking_status = 'paid' AND s.slot_date = CURRENT_DATE), 0)::numeric AS revenue_today
     FROM public.bookings b
     LEFT JOIN public.service_slots s ON s.id = b.service_slot_id"
)->fetch(PDO::FETCH_ASSOC) ?: [];

$contextParts = [];
$contextParts[] = 'Paid bookings today: ' . (int) ($today['paid_today'] ?? 0);
$contextParts[] = 'Pending bookings today: ' . (int) ($today['pending_today'] ?? 0);
$contextParts[] = 'Revenue today: ' . number_format((float) ($today['revenue_today'] ?? 0), 2);
$contextParts[] = 'Booking status counts: ' . json_encode($status, JSON_UNESCAPED_UNICODE);
$contextParts[] = 'Top booked packages: ' . json_encode($top, JSON_UNESCAPED_UNICODE);

$aiCfg = admin_config()['admin_ai'] ?? [];
$aiWait = max(30, (int) ($aiCfg['timeout_seconds'] ?? 600));
// Default max_execution_time (e.g. 120) would stop the script before curl finishes long Ollama runs.
@set_time_limit($aiWait + 180);

$result = admin_ai_send_message($message, implode("\n", $contextParts));
if (!($result['ok'] ?? false)) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => (string) ($result['error'] ?? 'Admin AI request failed.')]);
    exit;
}

echo json_encode(['ok' => true, 'reply' => (string) $result['reply']], JSON_UNESCAPED_UNICODE);
