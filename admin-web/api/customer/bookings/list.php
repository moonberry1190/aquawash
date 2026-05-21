<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../_lib/wash_progress.php';
require_once __DIR__ . '/../../_lib/refunds.php';

api_require_method('GET');
$user = api_require_user();

$scope = strtolower(trim((string) ($_GET['scope'] ?? 'upcoming')));
if (!in_array($scope, ['upcoming', 'past', 'all'], true)) {
    $scope = 'upcoming';
}

$base = <<<'SQL'
SELECT b.id,
       b.booking_status,
       b.final_price,
       b.created_at,
       s.id              AS slot_id,
       s.slot_date,
       s.start_time,
       s.end_time,
       p.id              AS package_id,
       p.name            AS package_name,
       v.id              AS vehicle_id,
       v.plate_number,
       v.make            AS vehicle_make,
       v.model           AS vehicle_model,
       v.color           AS vehicle_color,
       i.id              AS invoice_id,
       i.invoice_no,
       i.payment_status,
       i.pdf_path,
       (
         SELECT row_to_json(rr) FROM (
           SELECT r.id, r.status, r.reason, r.admin_note,
                  r.requested_at, r.decided_at
             FROM public.refund_requests r
            WHERE r.booking_id = b.id
            ORDER BY r.requested_at DESC
            LIMIT 1
         ) rr
       )                  AS refund_request_json
FROM public.bookings b
INNER JOIN public.service_slots s    ON s.id = b.service_slot_id
LEFT  JOIN public.service_packages p ON p.id = b.package_id
LEFT  JOIN public.vehicles v         ON v.id = b.vehicle_id
LEFT  JOIN public.invoices i         ON i.booking_id = b.id
WHERE b.user_id = :u
SQL;

switch ($scope) {
    case 'upcoming':
        $where = " AND b.booking_status NOT IN ('cancelled','refunded')
                   AND (s.slot_date > CURRENT_DATE
                        OR (s.slot_date = CURRENT_DATE AND s.end_time > LOCALTIME))";
        $order = ' ORDER BY s.slot_date ASC, s.start_time ASC';
        break;
    case 'past':
        $where = " AND (b.booking_status IN ('cancelled','refunded')
                        OR s.slot_date < CURRENT_DATE
                        OR (s.slot_date = CURRENT_DATE AND s.end_time <= LOCALTIME))";
        $order = ' ORDER BY s.slot_date DESC, s.start_time DESC';
        break;
    case 'all':
    default:
        $where = '';
        $order = ' ORDER BY s.slot_date DESC, s.start_time DESC';
        break;
}

$sql = $base . $where . $order . ' LIMIT 200';
$st = db()->prepare($sql);
$st->execute(['u' => $user['id']]);

$items = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $makeModelParts = [];
    if (!empty($r['vehicle_make']))  $makeModelParts[] = (string) $r['vehicle_make'];
    if (!empty($r['vehicle_model'])) $makeModelParts[] = (string) $r['vehicle_model'];

    $refund = null;
    if (!empty($r['refund_request_json'])) {
        $decoded = json_decode((string) $r['refund_request_json'], true);
        if (is_array($decoded)) {
            $refund = [
                'id'             => (string) ($decoded['id'] ?? ''),
                'status'         => (string) ($decoded['status'] ?? 'pending'),
                'reason'         => $decoded['reason']     ?? null,
                'admin_note'     => $decoded['admin_note'] ?? null,
                'requested_at'   => $decoded['requested_at'] ?? null,
                'decided_at'     => $decoded['decided_at']   ?? null,
                'refund_amount'  => refunds_compute_amount(
                    $r['final_price'] !== null ? (float) $r['final_price'] : null
                ),
                'refund_percent' => (int) round(REFUND_PERCENT * 100),
            ];
        }
    }

    $eligibility = refunds_eligibility(
        (string) ($r['booking_status'] ?? 'pending'),
        $r['slot_date'] !== null ? (string) $r['slot_date'] : null
    );
    $canRequestRefund = (bool) $eligibility['ok']
        && ($refund === null || ($refund['status'] ?? '') !== 'pending');

    $items[] = [
        'id'             => $r['id'],
        'booking_status' => (string) ($r['booking_status'] ?? 'pending'),
        'final_price'    => $r['final_price'] !== null ? (float) $r['final_price'] : null,
        'payment_status' => $r['payment_status'] ?? null,
        'created_at'     => $r['created_at'] ?? null,
        'slot_date'      => $r['slot_date'],
        'start_time'     => substr((string) $r['start_time'], 0, 5),
        'end_time'       => substr((string) $r['end_time'], 0, 5),
        'package'        => $r['package_id'] ? [
            'id'   => $r['package_id'],
            'name' => $r['package_name'],
        ] : null,
        'vehicle'        => $r['vehicle_id'] ? [
            'id'           => $r['vehicle_id'],
            'plate_number' => $r['plate_number'],
            'make'         => $r['vehicle_make'],
            'model'        => $r['vehicle_model'],
            'color'        => $r['vehicle_color'],
            'make_model'   => $makeModelParts !== [] ? implode(' ', $makeModelParts) : null,
        ] : null,
        'invoice'        => $r['invoice_id'] ? [
            'id'             => $r['invoice_id'],
            'invoice_no'     => $r['invoice_no'],
            'payment_status' => $r['payment_status'],
            'has_pdf'        => !empty($r['pdf_path']),
        ] : null,
        'wash_progress'  => wash_progress_for(
            (string) $r['slot_date'],
            (string) $r['start_time'],
            (string) $r['end_time'],
            (string) ($r['booking_status'] ?? 'pending'),
        ),
        'refund_request'    => $refund,
        'can_request_refund'=> $canRequestRefund,
        'refund_amount'     => refunds_compute_amount(
            $r['final_price'] !== null ? (float) $r['final_price'] : null
        ),
    ];
}

api_send(200, ['scope' => $scope, 'bookings' => $items]);
