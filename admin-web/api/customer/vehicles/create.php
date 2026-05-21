<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/_form.php';

api_require_method('POST');

$user = api_require_user();
$body = api_json_body();

[$plate, $make, $category, $color] = vehicles_validate_form($body);

$pdo = db();

// Global uniqueness on plate_number — the table enforces this too, but a
// friendly 409 is nicer than a 500 from the DB constraint.
$stmt = $pdo->prepare('SELECT id FROM public.vehicles WHERE plate_number = :p LIMIT 1');
$stmt->execute(['p' => $plate]);
if ($stmt->fetch()) {
    api_error(409, 'That registration number is already registered.', [
        'plate_number' => 'Already registered.',
    ]);
}

try {
    $stmt = $pdo->prepare(<<<'SQL'
INSERT INTO public.vehicles (user_id, plate_number, make, vehicle_type, color)
VALUES (:u, :p, :m, :t, :c)
RETURNING id, plate_number, make, model, color, vehicle_type, created_at, updated_at
SQL);
    $stmt->execute([
        'u' => $user['id'],
        'p' => $plate,
        'm' => $make,
        't' => $category,
        'c' => $color,
    ]);
    $row = $stmt->fetch();
} catch (Throwable $e) {
    api_error(500, 'Could not save the vehicle. Please try again.');
}

api_send(201, ['vehicle' => $row]);
