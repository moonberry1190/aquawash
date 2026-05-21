<?php

declare(strict_types=1);

/**
 * Mobile (Flutter) REST API bootstrap.
 *
 * - Always responds JSON.
 * - Reuses the admin's PostgreSQL config + db() PDO singleton.
 * - Bearer-token auth (header: "Authorization: Bearer <token>").
 * - Customer passwords use bcrypt via password_hash() / password_verify().
 *   (Admin passwords still use the legacy plain-text scheme; that path is
 *    untouched here.)
 */

require_once __DIR__ . '/../php/includes/database.php';

header_remove('X-Powered-By');
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type, Authorization, Accept');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/** Send JSON and stop. */
function api_send(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Send an error envelope.
 *
 * $errorCode is a stable machine-readable identifier (e.g. "account_disabled",
 * "account_locked") so the mobile app can branch on behaviour without parsing
 * the human-readable `message`. $extra is merged at the top level and is handy
 * for attaching things like `disabled_until` ISO strings.
 */
function api_error(
    int $status,
    string $message,
    ?array $fieldErrors = null,
    ?string $errorCode = null,
    array $extra = []
): never {
    $body = ['message' => $message];
    if ($errorCode !== null) $body['error_code'] = $errorCode;
    if ($fieldErrors) $body['errors'] = $fieldErrors;
    foreach ($extra as $k => $v) $body[$k] = $v;
    api_send($status, $body);
}

/**
 * SQL fragment that evaluates TRUE when the referenced user row is effectively
 * active. Use with alias `u` (e.g. `INNER JOIN public.users u ...`).
 *
 *   is_active IS NOT FALSE      - admin hasn't flipped the manual kill-switch
 *   disabled_until IS NULL
 *     OR disabled_until <= NOW()- no live rate-limit lockout
 */
const USERS_ACTIVE_SQL = "u.is_active IS NOT FALSE
    AND (u.disabled_until IS NULL OR u.disabled_until <= CURRENT_TIMESTAMP)";

/**
 * Classify a user row (must contain is_active + disabled_until fields) into
 * one of: 'active' | 'disabled' | 'locked'. Pure function, no DB calls.
 */
function api_user_state(array $row): string
{
    if (isset($row['is_active']) && $row['is_active'] === false) return 'disabled';
    if (isset($row['is_active']) && $row['is_active'] === 'f')    return 'disabled';
    $until = $row['disabled_until'] ?? null;
    if ($until !== null && $until !== '') {
        $ts = strtotime((string) $until);
        if ($ts !== false && $ts > time()) return 'locked';
    }
    return 'active';
}

/** Restrict to the listed HTTP methods, else 405. */
function api_require_method(string ...$allowed): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        api_error(405, 'Method not allowed.');
    }
}

/** Decode JSON body. Returns [] on empty body. */
function api_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return [];
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        api_error(400, 'Request body must be valid JSON.');
    }
    return $data;
}

function api_str(array $data, string $key): string
{
    $v = $data[$key] ?? null;
    return is_string($v) ? trim($v) : '';
}

/** SHA-256 hex of a token; what we actually store in user_api_tokens. */
function api_hash_token(string $token): string
{
    return hash('sha256', $token);
}

/** Generate a fresh opaque bearer token. */
function api_new_token(): string
{
    return bin2hex(random_bytes(32)); // 64 hex chars
}

/** Pull "Authorization: Bearer ..." from the request, if present. */
function api_bearer_token(): ?string
{
    $header = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (function_exists('apache_request_headers')) {
        $h = apache_request_headers();
        foreach ($h as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) { $header = $v; break; }
        }
    }
    if (!is_string($header) || $header === '') return null;
    if (!preg_match('/^\s*Bearer\s+(.+)$/i', $header, $m)) return null;
    return trim($m[1]);
}

/**
 * Resolve the current authenticated customer.
 *
 * Returns a row with keys: id, email, full_name, phone, is_active,
 * disabled_until, plus a derived `state` ('active' | 'disabled' | 'locked').
 * Returns null when the bearer token is missing / unknown / revoked / expired.
 *
 * IMPORTANT: unlike the previous version, this does NOT filter out inactive
 * or locked users - that's the caller's job (see api_require_user()). This
 * lets us return a targeted 403 instead of a generic 401.
 */
function api_current_user(): ?array
{
    $token = api_bearer_token();
    if (!$token) return null;
    $stmt = db()->prepare(<<<'SQL'
SELECT u.id, u.email, u.full_name, u.phone, u.is_active, u.disabled_until
FROM public.user_api_tokens t
INNER JOIN public.users u ON u.id = t.user_id
WHERE t.token_hash = :h
  AND t.revoked_at IS NULL
  AND (t.expires_at IS NULL OR t.expires_at > CURRENT_TIMESTAMP)
LIMIT 1
SQL);
    $stmt->execute(['h' => api_hash_token($token)]);
    $row = $stmt->fetch();
    if (!$row) return null;

    db()->prepare(
        'UPDATE public.user_api_tokens SET last_used_at = CURRENT_TIMESTAMP WHERE token_hash = :h'
    )->execute(['h' => api_hash_token($token)]);

    $row['state'] = api_user_state($row);
    return $row;
}

/**
 * Require an authenticated AND currently-active user.
 *
 * Errors:
 *   401 (no / invalid / expired token)
 *   403 + error_code=account_disabled (admin manually disabled)
 *   403 + error_code=account_locked   (auto rate-limit lockout;
 *                                      includes `disabled_until` ISO string)
 */
function api_require_user(): array
{
    $user = api_current_user();
    if (!$user) api_error(401, 'Authentication required.');

    $state = $user['state'] ?? api_user_state($user);
    if ($state === 'disabled') {
        api_error(
            403,
            'Your account has been disabled. Please contact support.',
            null,
            'account_disabled'
        );
    }
    if ($state === 'locked') {
        api_error(
            403,
            'Your account is temporarily locked due to repeated cancellations. Please try again later.',
            null,
            'account_locked',
            ['disabled_until' => $user['disabled_until']]
        );
    }
    return $user;
}
