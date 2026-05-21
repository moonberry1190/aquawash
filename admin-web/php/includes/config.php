<?php

declare(strict_types=1);

$cfg = [
    'db' => [
        'host' => 'localhost',
        'port' => 5432,
        'name' => 'aquawash',
        'user' => 'postgres',
        'password' => '',
    ],
    // Used for slot windows + wash progress (DB times are local wall clock, not UTC).
    'timezone' => 'Asia/Karachi',
    'session_name' => 'AW_ADMIN_SESSID',
    'session_cookie_lifetime' => 0,
    'session_cookie_secure' => false,
    'session_cookie_httponly' => true,
    'session_cookie_samesite' => 'Lax',
    // Loyalty ML: "Run scoring" button in admin calls pipeline.py (disable on public hosting).
    'loyalty_ml' => [
        'allow_web_trigger' => true,
        'python_executable' => 'python',
        'pipeline_script' => dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'ml'
            . DIRECTORY_SEPARATOR . 'loyalty_ml' . DIRECTORY_SEPARATOR . 'pipeline.py',
    ],
    'admin_ai' => [
        'enabled' => true,
        'endpoint' => 'http://127.0.0.1:8001/admin-ai/chat',
        'model' => 'llama3:8b',
        // If port 8001 (FastAPI) is down, PHP calls Ollama directly at this URL (same behavior as admin-web/ai/ai_server.py).
        'ollama_fallback' => true,
        'ollama_generate_url' => 'http://127.0.0.1:11434/api/generate',
        // Full round-trip includes FastAPI waiting on Ollama; local CPU inference often needs several minutes.
        'timeout_seconds' => 600,
        'connect_timeout_seconds' => 15,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $cfg = array_replace_recursive($cfg, $override);
    }
}

return $cfg;
