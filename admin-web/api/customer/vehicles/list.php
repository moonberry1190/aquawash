<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';

api_require_method('GET');

$user = api_require_user();

$stmt = db()->prepare(<<<'SQL'
SELECT id,
       plate_number,
       make,
       model,
       color,
       vehicle_type,
       created_at,
       updated_at
FROM public.vehicles
WHERE user_id = :u
ORDER BY created_at DESC, plate_number ASC
SQL);
$stmt->execute(['u' => $user['id']]);

$rows = [];
foreach ($stmt->fetchAll() as $r) {
    $rows[] = [
        'id'            => $r['id'],
        'plate_number'  => $r['plate_number'],
        'make'          => $r['make'],
        'model'         => $r['model'],
        'color'         => $r['color'],
        'vehicle_type'  => $r['vehicle_type'],
        'created_at'    => $r['created_at'],
        'updated_at'    => $r['updated_at'],
    ];
}

api_send(200, ['vehicles' => $rows]);
