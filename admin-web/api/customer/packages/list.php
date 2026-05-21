<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../../php/includes/packages_repo.php';

api_require_method('GET');
api_require_user();

$rows = packages_list();

$packages = [];
foreach ($rows as $r) {
    $parsed = packages_parse_description($r['description'] ?? null);
    $packages[] = [
        'id'                     => $r['id'],
        'name'                   => $r['name'],
        'tagline'                => $parsed['tagline'],
        'features'               => $parsed['features'],
        'base_price'             => $r['base_price'] !== null ? (float) $r['base_price'] : null,
        'estimated_duration_min' => $r['estimated_duration_min'] !== null ? (int) $r['estimated_duration_min'] : null,
    ];
}

api_send(200, ['packages' => $packages]);
