<?php

declare(strict_types=1);

/**
 * Company details for invoices, PDFs, and admin UI.
 * Defaults here are merged with admin-web/api/config/company.local.json
 * (created when you save "Business" on Admin → Settings).
 *
 * logo_path : absolute or admin-web-relative path to a PNG/JPG; null = text only
 * tax_rate  : percentage on top of subtotal (e.g. 5.0 = 5%)
 *
 * download_secret and download_ttl_seconds are only set in this file (not
 * overridden by the JSON file) so invoice URL signing stays server-controlled.
 */

$defaults = [
    'name'            => 'Aqua Wash',
    'address'         => 'Plot 12, Gulshan-e-Iqbal, Karachi, Pakistan',
    'phone'           => '+92 300 1234567',
    'email'           => 'info@aquawash.pk',
    'ntn'             => '1234567-8',
    'logo_path'       => null,
    'invoice_footer'  => 'Thank you for choosing Aqua Wash!',
    'tax_rate'        => 0.0,
    'currency_label'  => 'PKR',
    'currency_symbol' => 'Rs.',

    /*
     * Secret used to sign short-lived invoice download URLs (customer app / browser).
     * Replace in production. Not editable from the Settings form.
     */
    'download_secret'        => '9f2c4a8b1d6e0f3a7b5c9d2e6f0a4b8c1d5e9f0a2b6c3d7e1f4a8b0c2d5e9f1a3',
    'download_ttl_seconds'   => 600,
];

$localFile = __DIR__ . '/company.local.json';
if (is_readable($localFile)) {
    $decoded = json_decode((string) file_get_contents($localFile), true);
    if (is_array($decoded)) {
        $stringKeys = [
            'name', 'address', 'phone', 'email', 'ntn',
            'invoice_footer', 'currency_label', 'currency_symbol',
        ];
        foreach ($stringKeys as $k) {
            if (array_key_exists($k, $decoded) && is_string($decoded[$k])) {
                $defaults[$k] = $decoded[$k];
            }
        }
        if (array_key_exists('tax_rate', $decoded)) {
            $defaults['tax_rate'] = (float) $decoded['tax_rate'];
        }
        if (array_key_exists('logo_path', $decoded)) {
            $lp = $decoded['logo_path'];
            if ($lp === null) {
                $defaults['logo_path'] = null;
            } elseif (is_string($lp)) {
                $t = trim($lp);
                $defaults['logo_path'] = $t === '' ? null : $t;
            }
        }
    }
}

return $defaults;
