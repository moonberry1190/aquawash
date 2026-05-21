<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../_lib/wash_progress.php';
require_once __DIR__ . '/../../php/includes/loyalty_repo.php';

api_require_method('GET');

$user = api_require_user();
$pdo  = db();

// --- Loyalty points (settle completed washes, then balance) ------------------

$points = loyalty_points_current($pdo, $user['id']);

// --- Upcoming bookings (today + tomorrow) -----------------------------------
// Booking rules: only same-day or next-day bookings are ever created, so we
// look between today and tomorrow. We also skip already-finished same-day
// slots (end_time has already passed). Only paid bookings are treated as
// confirmed upcoming slots for home.
$st = $pdo->prepare(<<<'SQL'
SELECT b.id                 AS booking_id,
       b.booking_status,
       b.final_price,
       s.slot_date,
       s.start_time,
       s.end_time,
       p.id                 AS package_id,
       p.name               AS package_name,
       p.estimated_duration_min,
       v.id                 AS vehicle_id,
       v.plate_number,
       v.make               AS vehicle_make,
       v.model              AS vehicle_model,
       v.color              AS vehicle_color,
       i.payment_status
FROM public.bookings b
INNER JOIN public.service_slots s      ON s.id = b.service_slot_id
LEFT  JOIN public.service_packages p   ON p.id = b.package_id
LEFT  JOIN public.vehicles v           ON v.id = b.vehicle_id
LEFT  JOIN public.invoices i           ON i.booking_id = b.id
WHERE b.user_id = :u
  AND b.booking_status = 'paid'
  AND s.slot_date BETWEEN CURRENT_DATE AND (CURRENT_DATE + 1)
  AND (s.slot_date > CURRENT_DATE OR s.end_time > LOCALTIME)
ORDER BY s.slot_date ASC, s.start_time ASC
LIMIT 10
SQL);
$st->execute(['u' => $user['id']]);
$rows = $st->fetchAll();

$upcoming = [];
foreach ($rows as $row) {
    $makeModelParts = [];
    if (!empty($row['vehicle_make']))  $makeModelParts[] = (string) $row['vehicle_make'];
    if (!empty($row['vehicle_model'])) $makeModelParts[] = (string) $row['vehicle_model'];

    $upcoming[] = [
        'id'             => $row['booking_id'],
        'slot_date'      => $row['slot_date'],
        'start_time'     => substr((string) $row['start_time'], 0, 5),
        'end_time'       => substr((string) $row['end_time'], 0, 5),
        'booking_status' => $row['booking_status'],
        'payment_status' => $row['payment_status'],
        'final_price'    => $row['final_price'] !== null ? (float) $row['final_price'] : null,
        'package'        => $row['package_id'] ? [
            'id'   => $row['package_id'],
            'name' => $row['package_name'],
        ] : null,
        'vehicle'        => $row['vehicle_id'] ? [
            'id'           => $row['vehicle_id'],
            'plate_number' => $row['plate_number'],
            'make'         => $row['vehicle_make'],
            'model'        => $row['vehicle_model'],
            'color'        => $row['vehicle_color'],
            'make_model'   => $makeModelParts !== [] ? implode(' ', $makeModelParts) : null,
        ] : null,
        'wash_progress'  => wash_progress_for(
            (string) $row['slot_date'],
            (string) $row['start_time'],
            (string) $row['end_time'],
            (string) $row['booking_status'],
        ),
    ];
}

api_send(200, [
    'user' => [
        'id'             => $user['id'],
        'email'          => $user['email'],
        'full_name'      => $user['full_name'],
        'phone'          => $user['phone'],
        'loyalty_points' => $points,
    ],
    // NEW shape. `upcoming_booking` (singular) is kept for backward compat and
    // simply mirrors the first entry in the list.
    'upcoming_bookings' => $upcoming,
    'upcoming_booking'  => $upcoming !== [] ? $upcoming[0] : null,
]);
