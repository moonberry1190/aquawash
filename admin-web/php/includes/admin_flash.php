<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function admin_flash_set(string $kind, string $message): void
{
    admin_session_start();
    $_SESSION['admin_flash'] = ['kind' => $kind, 'message' => $message];
}

/** @return array{kind:string,message:string}|null */
function admin_flash_take(): ?array
{
    admin_session_start();
    $f = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);
    if (!is_array($f) || empty($f['message']) || !is_string($f['message'])) {
        return null;
    }
    $kind = isset($f['kind']) && is_string($f['kind']) ? $f['kind'] : 'info';

    return ['kind' => $kind, 'message' => $f['message']];
}
