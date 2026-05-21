<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function admin_ai_is_proxy_connection_failure(string $curlError): bool
{
    $errLower = strtolower($curlError);

    return str_contains($errLower, "couldn't connect")
        || str_contains($errLower, 'could not connect')
        || str_contains($errLower, 'connection refused')
        || str_contains($errLower, 'failed to connect');
}

/**
 * Same prompt shape as admin-web/ai/ai_server.py (Ollama /api/generate).
 *
 * @return array{ok:bool,reply?:string,error?:string}
 */
function admin_ai_send_ollama_direct(
    string $message,
    ?string $context,
    string $model,
    int $timeout,
    int $connectTimeout,
    string $ollamaUrl,
): array {
    $systemPrompt = 'You are an assistant for an ecommerce car wash admin team. '
        . 'Give concise, practical recommendations in bullet points when useful. '
        . 'If data is missing, clearly state assumptions.';
    $finalPrompt = $systemPrompt . "\n\nContext:\n" . ($context ?? 'N/A') . "\n\nUser question:\n" . $message;

    $body = json_encode([
        'model' => $model,
        'prompt' => $finalPrompt,
        'stream' => false,
    ], JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        return ['ok' => false, 'error' => 'Could not encode Ollama request payload.'];
    }

    $ch = curl_init($ollamaUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_CONNECTTIMEOUT => $connectTimeout,
        CURLOPT_TIMEOUT => $timeout,
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        $hint = '';
        if (admin_ai_is_proxy_connection_failure((string) $error)) {
            $hint = ' Start Ollama (http://127.0.0.1:11434) or set admin_ai.ollama_generate_url if it runs elsewhere.';
        } elseif (str_contains(strtolower((string) $error), 'timed out') || str_contains(strtolower((string) $error), 'timeout')) {
            $hint = ' Local models can be slow: raise admin_ai.timeout_seconds in config (and ensure PHP set_time_limit allows it).'
                . ' Confirm the model is available (ollama run ' . $model . ').';
        }

        return ['ok' => false, 'error' => 'Ollama request failed: ' . $error . $hint];
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        return ['ok' => false, 'error' => 'Ollama returned HTTP ' . $httpCode . '.'];
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'Ollama returned invalid JSON.'];
    }
    $reply = trim((string) ($decoded['response'] ?? ''));
    if ($reply === '') {
        return ['ok' => false, 'error' => 'Model returned an empty response.'];
    }

    return ['ok' => true, 'reply' => $reply];
}

/**
 * @return array{ok:bool,reply?:string,error?:string}
 */
function admin_ai_send_message(string $message, ?string $context = null): array
{
    $cfg = admin_config()['admin_ai'] ?? [];
    if (!($cfg['enabled'] ?? true)) {
        return ['ok' => false, 'error' => 'Admin AI is disabled in config.'];
    }

    $endpoint = trim((string) ($cfg['endpoint'] ?? ''));
    if ($endpoint === '') {
        return ['ok' => false, 'error' => 'Admin AI endpoint is not configured.'];
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is required for Admin AI.'];
    }

    $model = (string) ($cfg['model'] ?? 'llama3:8b');
    $payload = [
        'message' => $message,
        'context' => $context,
        'model' => $model,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return ['ok' => false, 'error' => 'Could not encode Admin AI request payload.'];
    }

    $timeout = max(30, (int) ($cfg['timeout_seconds'] ?? 600));
    $connectTimeout = max(5, min(120, (int) ($cfg['connect_timeout_seconds'] ?? 15)));
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_CONNECTTIMEOUT => $connectTimeout,
        CURLOPT_TIMEOUT => $timeout,
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        $errLower = strtolower((string) $error);
        $useOllamaFallback = (bool) ($cfg['ollama_fallback'] ?? true);
        $ollamaUrl = trim((string) ($cfg['ollama_generate_url'] ?? 'http://127.0.0.1:11434/api/generate'));
        $fallbackError = '';
        if ($useOllamaFallback && $ollamaUrl !== '' && admin_ai_is_proxy_connection_failure((string) $error)) {
            $direct = admin_ai_send_ollama_direct($message, $context, $model, $timeout, $connectTimeout, $ollamaUrl);
            if ($direct['ok'] ?? false) {
                return $direct;
            }
            $fallbackError = trim((string) ($direct['error'] ?? ''));
        }

        $hint = '';
        if (str_contains($errLower, "couldn't connect")
            || str_contains($errLower, 'could not connect')
            || str_contains($errLower, 'connection refused')
            || str_contains($errLower, 'failed to connect')) {
            $hint = ' The FastAPI helper on port 8001 is not running (optional). From admin-web/ai run run_admin_ai_server.bat'
                . ' or .\\run_admin_ai_server.ps1 if you want the Python proxy.'
                . ' With Ollama at http://127.0.0.1:11434, this app tries a direct fallback automatically;'
                . ' if you still see this, Ollama is unreachable or set admin_ai.ollama_fallback to false.';
        } elseif (str_contains($errLower, 'timed out') || str_contains($errLower, 'timeout')) {
            $hint = ' Local models can be slow: raise admin_ai.timeout_seconds in config (and ensure PHP set_time_limit allows it).'
                . ' Confirm Ollama is running and the model is loaded (ollama run ' . $model . ').';
        }
        $msg = 'Admin AI request failed: ' . $error;
        if ($fallbackError !== '') {
            $msg .= ' Direct Ollama fallback: ' . $fallbackError;
        }
        $msg .= $hint;

        return ['ok' => false, 'error' => $msg];
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        return ['ok' => false, 'error' => 'Admin AI service returned HTTP ' . $httpCode . '.'];
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'Admin AI service returned invalid JSON.'];
    }

    $reply = trim((string) ($decoded['reply'] ?? ''));
    if ($reply === '') {
        return ['ok' => false, 'error' => 'Admin AI returned an empty response.'];
    }

    return ['ok' => true, 'reply' => $reply];
}
