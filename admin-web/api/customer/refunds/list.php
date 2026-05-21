<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../_lib/refunds.php';

api_require_method('GET');
$user = api_require_user();

$st = db()->prepare(
    'SELECT r.id, r.booking_id, r.status, r.reason, r.admin_note,
            r.requested_at, r.decided_at,
            b.final_price,
            s.slot_date, s.start_time, s.end_time,
            p.name AS package_name
       FROM public.refund_requests r
       INNER JOIN public.bookings b         ON b.id = r.booking_id
       LEFT  JOIN public.service_slots s    ON s.id = b.service_slot_id
       LEFT  JOIN public.service_packages p ON p.id = b.package_id
      WHERE r.user_id = :u
      ORDER BY r.requested_at DESC
      LIMIT 100'
);
$st->execute(['u' => $user['id']]);

$out = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $price  = $r['final_price'] !== null ? (float) $r['final_price'] : null;
    $out[] = [
        'id'             => (string) $r['id'],
        'booking_id'     => (string) $r['booking_id'],
        'status'         => (string) $r['status'],
        'reason'         => $r['reason'],
        'admin_note'     => $r['admin_note'],
        'requested_at'   => $r['requested_at'],
        'decided_at'     => $r['decided_at'],
        'refund_amount'  => refunds_compute_amount($price),
        'refund_percent' => (int) round(REFUND_PERCENT * 100),
        'final_price'    => $price,
        'slot_date'      => $r['slot_date'],
        'start_time'     => $r['start_time'] !== null ? substr((string) $r['start_time'], 0, 5) : null,
        'end_time'       => $r['end_time']   !== null ? substr((string) $r['end_time'],   0, 5) : null,
        'package_name'   => $r['package_name'],
    ];
}

api_send(200, ['refund_requests' => $out]);
