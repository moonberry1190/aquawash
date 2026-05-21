<?php

declare(strict_types=1);

/**
 * Business timezone: slot times in the database are "wall clock" in this zone.
 * Override in config.local.php: 'timezone' => 'Asia/Dubai' etc.
 */
function app_business_timezone(): DateTimeZone
{
    static $z;
    if ($z instanceof DateTimeZone) {
        return $z;
    }
    $cfg  = require __DIR__ . '/config.php';
    $name = trim((string) ($cfg['timezone'] ?? 'UTC'));
    try {
        $z = new DateTimeZone($name);
    } catch (Throwable $e) {
        $z = new DateTimeZone('UTC');
    }
    return $z;
}

function app_timezone_name(): string
{
    return app_business_timezone()->getName();
}
