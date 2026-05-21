<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../../php/includes/slots_repo.php';

api_require_method('GET');
$user = api_require_user();

$date = isset($_GET['date']) ? trim((string) $_GET['date']) : '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    api_error(422, 'date is required (YYYY-MM-DD).');
}

$pdo = db();
$dr = $pdo->query(
    "SELECT CURRENT_DATE::text AS today,
            (CURRENT_DATE + 1)::text AS tomorrow,
            LOCALTIME::text AS ltime"
)->fetch(PDO::FETCH_ASSOC);

if ($date !== $dr['today'] && $date !== $dr['tomorrow']) {
    api_error(422, 'Only today or tomorrow can be booked.');
}

$rows = slots_list_for_date($date);

$st = $pdo->prepare(
    'SELECT COUNT(*)::int AS c
     FROM public.bookings b
     INNER JOIN public.service_slots s ON s.id = b.service_slot_id
     WHERE b.user_id = :u
       AND s.slot_date = CAST(:d AS date)
       AND COALESCE(b.booking_status, \'\') = \'paid\''
);
$st->execute(['u' => $user['id'], 'd' => $date]);
$userBookingsThisDay = (int) $st->fetchColumn();

$today = (string) $dr['today'];
$now   = (string) $dr['ltime'];

$slots = [];
foreach ($rows as $r) {
    $endT = (string) $r['end_time'];
    $expired = ($date === $today) && (strcmp($endT, $now) <= 0);
    $live = (int) ($r['live_booked'] ?? $r['booked_count'] ?? 0);
    $cap  = (int) $r['max_capacity'];
    $slots[] = [
        'id'           => (string) $r['id'],
        'start_time'   => substr((string) $r['start_time'], 0, 5),
        'end_time'     => substr($endT, 0, 5),
        'max_capacity' => $cap,
        'booked_count' => $live,
        'available'    => max($cap - $live, 0),
        'is_full'      => $live >= $cap,
        'is_expired'   => $expired,
    ];
}

api_send(200, [
    'date'                   => $date,
    'slots'                  => $slots,
    'user_bookings_this_day' => $userBookingsThisDay,
    'daily_cap'              => 2,
]);
