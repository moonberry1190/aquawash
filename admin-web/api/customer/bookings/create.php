<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';

api_require_method('POST');
$user = api_require_user();

$body      = api_json_body();
$slotId    = api_str($body, 'slot_id');
$packageId = api_str($body, 'package_id');
$vehicleId = api_str($body, 'vehicle_id');

$errors = [];
if ($slotId === '')    $errors['slot_id']    = 'Please pick a slot.';
if ($packageId === '') $errors['package_id'] = 'Please pick a package.';
if ($vehicleId === '') $errors['vehicle_id'] = 'Please pick a vehicle.';
if ($errors) api_error(422, 'Please check your selection.', $errors);

$uuidRe = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
if (!preg_match($uuidRe, $slotId) || !preg_match($uuidRe, $packageId) || !preg_match($uuidRe, $vehicleId)) {
    api_error(422, 'Invalid selection.');
}

$pdo = db();
$pdo->beginTransaction();
try {
    $st = $pdo->prepare(
        'SELECT id, slot_date, start_time, end_time, max_capacity, booked_count
         FROM public.service_slots WHERE id = :id FOR UPDATE'
    );
    $st->execute(['id' => $slotId]);
    $slot = $st->fetch(PDO::FETCH_ASSOC);
    if (!$slot) {
        $pdo->rollBack();
        api_error(404, 'Slot not found.');
    }

    $dateRow = $pdo->query(
        "SELECT CURRENT_DATE::text AS today,
                (CURRENT_DATE + 1)::text AS tomorrow,
                LOCALTIME::text AS ltime"
    )->fetch(PDO::FETCH_ASSOC);
    $today    = (string) $dateRow['today'];
    $tomorrow = (string) $dateRow['tomorrow'];
    $slotDate = (string) $slot['slot_date'];

    if ($slotDate !== $today && $slotDate !== $tomorrow) {
        $pdo->rollBack();
        api_error(422, 'You can only book slots for today or tomorrow.');
    }
    if ($slotDate === $today && strcmp((string) $slot['end_time'], (string) $dateRow['ltime']) <= 0) {
        $pdo->rollBack();
        api_error(422, 'This slot has already ended.');
    }

    $st = $pdo->prepare(
        'SELECT COUNT(*)::int FROM public.bookings b
         WHERE b.service_slot_id = :s
           AND COALESCE(b.booking_status, \'\') = \'paid\''
    );
    $st->execute(['s' => $slotId]);
    $live = (int) $st->fetchColumn();
    if ($live >= (int) $slot['max_capacity']) {
        $pdo->rollBack();
        api_error(409, 'This slot is full. Please choose another.');
    }

    $st = $pdo->prepare(
        'SELECT COUNT(*)::int
         FROM public.bookings b
         INNER JOIN public.service_slots s ON s.id = b.service_slot_id
         WHERE b.user_id = :u
           AND s.slot_date = CAST(:d AS date)
           AND COALESCE(b.booking_status, \'\') = \'paid\''
    );
    $st->execute(['u' => $user['id'], 'd' => $slotDate]);
    $userBookingsToday = (int) $st->fetchColumn();
    if ($userBookingsToday >= 2) {
        $pdo->rollBack();
        api_error(409, 'You already have 2 bookings for this day.');
    }

    $st = $pdo->prepare('SELECT id FROM public.vehicles WHERE id = :id AND user_id = :u LIMIT 1');
    $st->execute(['id' => $vehicleId, 'u' => $user['id']]);
    if (!$st->fetchColumn()) {
        $pdo->rollBack();
        api_error(422, 'Vehicle does not belong to you.', ['vehicle_id' => 'Vehicle not found.']);
    }

    $st = $pdo->prepare('SELECT id, base_price FROM public.service_packages WHERE id = :id LIMIT 1');
    $st->execute(['id' => $packageId]);
    $pkg = $st->fetch(PDO::FETCH_ASSOC);
    if (!$pkg) {
        $pdo->rollBack();
        api_error(422, 'Package not found.', ['package_id' => 'Package not found.']);
    }
    $finalPrice = $pkg['base_price'] !== null ? (float) $pkg['base_price'] : null;

    $st = $pdo->prepare(
        'INSERT INTO public.bookings (user_id, vehicle_id, package_id, service_slot_id, booking_status, final_price)
         VALUES (:u, :v, :p, :s, \'pending\', :fp)
         RETURNING id'
    );
    $st->execute([
        'u'  => $user['id'],
        'v'  => $vehicleId,
        'p'  => $packageId,
        's'  => $slotId,
        'fp' => $finalPrice,
    ]);
    $bookingId = (string) $st->fetchColumn();

    // Keep denormalised booked_count in sync. The DB check constraint
    // (booked_count <= max_capacity) is our last line of defence.
    $pdo->prepare(
        'UPDATE public.service_slots SET booked_count = booked_count + 1
         WHERE id = :s AND booked_count < max_capacity'
    )->execute(['s' => $slotId]);

    $pdo->commit();

    api_send(201, [
        'booking' => [
            'id'             => $bookingId,
            'booking_status' => 'pending',
            'slot_date'      => $slotDate,
            'start_time'     => substr((string) $slot['start_time'], 0, 5),
            'end_time'       => substr((string) $slot['end_time'], 0, 5),
            'final_price'    => $finalPrice,
        ],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
