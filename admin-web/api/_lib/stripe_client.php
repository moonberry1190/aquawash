<?php

declare(strict_types=1);

/**
 * Stripe SDK loader + helpers. Keep all Stripe interaction behind these
 * two functions so endpoints don't reach into the SDK directly.
 *
 * Requires composer dependencies installed:
 *     cd admin-web && composer install
 */

require_once __DIR__ . '/../../vendor/autoload.php';

/**
 * Return [stripe_client, config_array]. The config carries the publishable
 * key + currency so endpoints can echo them back to the Flutter app
 * without re-loading the file.
 *
 * Throws RuntimeException if the secret key is still the placeholder, so
 * we fail loud during local setup rather than silently calling Stripe
 * with "sk_test_REPLACE_ME".
 */
function stripe_client(): array
{
    static $cached = null;
    if ($cached !== null) return $cached;

    $cfg = require __DIR__ . '/../config/stripe.php';

    if (!is_array($cfg) || empty($cfg['secret_key']) || $cfg['secret_key'] === 'sk_test_REPLACE_ME') {
        throw new RuntimeException(
            'Stripe secret key is not configured. '
            . 'Edit admin-web/api/config/stripe.php and set sk_test_... + pk_test_... '
            . 'from https://dashboard.stripe.com/test/apikeys'
        );
    }

    $client = new \Stripe\StripeClient([
        'api_key'        => $cfg['secret_key'],
        'stripe_version' => '2024-09-30.acacia',
    ]);

    $cached = [$client, $cfg];
    return $cached;
}

/**
 * Convert PKR rupees to the smallest currency unit Stripe expects.
 *
 *   PKR has 2 decimal places per Stripe (smallest unit = paisa).
 *   USD has 2 decimal places (smallest unit = cent).
 *   JPY/KRW have 0 decimal places (smallest unit = the currency itself).
 *
 * For our PKR-only project this is just `round($rupees * 100)`.
 */
function stripe_amount_minor(float $rupees, string $currency = 'pkr'): int
{
    $zeroDecimal = ['bif','clp','djf','gnf','jpy','kmf','krw','mga','pyg',
                    'rwf','ugx','vnd','vuv','xaf','xof','xpf'];
    if (in_array(strtolower($currency), $zeroDecimal, true)) {
        return (int) round($rupees);
    }
    return (int) round($rupees * 100);
}
