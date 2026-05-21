<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';

api_require_method('POST');

$user = api_require_user();
$body = api_json_body();

$id = api_str($body, 'id');
if ($id === '') {
    api_error(422, 'Vehicle id is required.');
}

$pdo = db();

// Ownership check.
$stmt = $pdo->prepare(
    'SELECT id FROM public.vehicles WHERE id = :id AND user_id = :u LIMIT 1'
);
$stmt->execute(['id' => $id, 'u' => $user['id']]);
if (!$stmt->fetch()) {
    api_error(404, 'Vehicle not found.');
}

// Refuse delete if there's an active (non-cancelled, non-refunded) booking
// using this vehicle — otherwise the user would lose history / slot links.
$stmt = $pdo->prepare(<<<'SQL'
SELECT COUNT(*) AS c
FROM public.bookings
WHERE vehicle_id = :id
  AND booking_status NOT IN ('cancelled','refunded')
SQL);
$stmt->execute(['id' => $id]);
$active = (int) ($stmt->fetch()['c'] ?? 0);
if ($active > 0) {
    api_error(409,
        'This vehicle has an active booking. Cancel or complete it first.');
}

try {
    $stmt = $pdo->prepare(
        'DELETE FROM public.vehicles WHERE id = :id AND user_id = :u'
    );
    $stmt->execute(['id' => $id, 'u' => $user['id']]);
} catch (Throwable $e) {
    api_error(500, 'Could not delete the vehicle. Please try again.');
}

api_send(200, ['deleted' => true]);
