<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';

api_require_method('POST');

$token = api_bearer_token();
if ($token !== null) {
    db()->prepare(
        'UPDATE public.user_api_tokens
         SET revoked_at = CURRENT_TIMESTAMP
         WHERE token_hash = :h AND revoked_at IS NULL'
    )->execute(['h' => api_hash_token($token)]);
}

api_send(200, ['message' => 'Signed out.']);
