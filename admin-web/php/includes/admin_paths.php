<?php

declare(strict_types=1);

/**
 * URL prefixes for admin pages under admin-web/php/ (root) or php/bookings/ etc.
 */
function admin_php_root_path(): string
{
    return dirname(__DIR__);
}

function admin_depth_below_php_root(): int
{
    $phpRoot = realpath(admin_php_root_path());
    $scriptDir = dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($phpRoot === false || $scriptDir === '') {
        return 0;
    }
    $scriptDir = realpath($scriptDir);
    if ($scriptDir === false) {
        return 0;
    }
    $phpRootNorm = str_replace('\\', '/', $phpRoot);
    $dirNorm = str_replace('\\', '/', $scriptDir);
    if (!str_starts_with($dirNorm, $phpRootNorm)) {
        return 0;
    }
    $rel = trim(substr($dirNorm, strlen($phpRootNorm)), '/');
    if ($rel === '') {
        return 0;
    }

    return substr_count($rel, '/') + 1;
}

/** Prefix for href to other PHP files in admin-web/php/ (e.g. '' or '../'). */
function admin_php_href_prefix(): string
{
    $d = admin_depth_below_php_root();

    return $d === 0 ? '' : str_repeat('../', $d);
}

/** Base URL to aqua_admin_dashboard_static/.../ (trailing slash). */
function admin_static_base_url(): string
{
    $n = admin_depth_below_php_root() + 1;

    return str_repeat('../', $n) . 'aqua_admin_dashboard_static/aqua_admin_dashboard/';
}
