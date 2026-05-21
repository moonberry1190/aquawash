<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../php/includes/loyalty_repo.php';

api_require_method('GET');

$user = api_require_user();

$pdo    = db();
$points = loyalty_points_current($pdo, $user['id']);

api_send(200, [
    'user' => [
        'id'             => $user['id'],
        'email'          => $user['email'],
        'full_name'      => $user['full_name'],
        'phone'          => $user['phone'] ?? null,
        'loyalty_points' => $points,
    ],
]);
