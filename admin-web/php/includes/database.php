<?php

declare(strict_types=1);

require_once __DIR__ . '/app_timezone.php';

/**
 * PostgreSQL connection (singleton).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = require __DIR__ . '/config.php';
    $db = $cfg['db'];
    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s',
        $db['host'],
        (int) $db['port'],
        $db['name']
    );

    $pdo = new PDO($dsn, $db['user'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Align CURRENT_DATE / LOCALTIME with the same business timezone used in PHP
    // for slot expiry and wash progress (avoids "Scheduled" at wrong real times).
    $tzName = app_timezone_name();
    $pdo->exec('SET TIME ZONE ' . $pdo->quote($tzName));

    return $pdo;
}
