<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/_form.php';

api_require_method('POST');

$user = api_require_user();
$body = api_json_body();

$id = api_str($body, 'id');
if ($id === '') {
    api_error(422, 'Vehicle id is required.');
}

[$plate, $make, $category, $color] = vehicles_validate_form($body);

$pdo = db();

// Ownership check.
$stmt = $pdo->prepare(
    'SELECT id FROM public.vehicles WHERE id = :id AND user_id = :u LIMIT 1'
);
$stmt->execute(['id' => $id, 'u' => $user['id']]);
if (!$stmt->fetch()) {
    api_error(404, 'Vehicle not found.');
}

// Plate uniqueness (excluding this row).
$stmt = $pdo->prepare(
    'SELECT id FROM public.vehicles WHERE plate_number = :p AND id <> :id LIMIT 1'
);
$stmt->execute(['p' => $plate, 'id' => $id]);
if ($stmt->fetch()) {
    api_error(409, 'That registration number is already registered.', [
        'plate_number' => 'Already registered.',
    ]);
}

try {
    $stmt = $pdo->prepare(<<<'SQL'
UPDATE public.vehicles
   SET plate_number = :p,
       make         = :m,
       vehicle_type = :t,
       color        = :c
 WHERE id = :id AND user_id = :u
RETURNING id, plate_number, make, model, color, vehicle_type, created_at, updated_at
SQL);
    $stmt->execute([
        'p'  => $plate,
        'm'  => $make,
        't'  => $category,
        'c'  => $color,
        'id' => $id,
        'u'  => $user['id'],
    ]);
    $row = $stmt->fetch();
} catch (Throwable $e) {
    api_error(500, 'Could not update the vehicle. Please try again.');
}

if (!$row) {
    api_error(404, 'Vehicle not found.');
}

api_send(200, ['vehicle' => $row]);
