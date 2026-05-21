<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

api_send(200, [
    'name'    => 'Aqua Wash mobile API',
    'status'  => 'ok',
    'version' => 1,
    'endpoints' => [
        'POST /auth/register.php',
        'POST /auth/login.php',
        'GET  /auth/me.php',
        'POST /auth/logout.php',
    ],
]);
