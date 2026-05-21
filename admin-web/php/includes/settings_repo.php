<?php

declare(strict_types=1);

/**
 * Read merged company config (company.php + optional company.local.json).
 */
function settings_company_config(): array
{
    return require __DIR__ . '/../../api/config/company.php';
}

function settings_company_local_json_path(): string
{
    return __DIR__ . '/../../api/config/company.local.json';
}

/**
 * Persist business fields to company.local.json. Does not store download_secret.
 *
 * @return true|string true on success, or an error message
 */
function settings_save_company_business(
    string $name,
    string $address,
    string $phone,
    string $email,
    string $ntn,
    ?string $logoPath,
    string $invoiceFooter,
    float $taxRate,
    string $currencyLabel,
    string $currencySymbol
): bool|string {
    $data = [
        'name'             => $name,
        'address'          => $address,
        'phone'            => $phone,
        'email'            => $email,
        'ntn'              => $ntn,
        'logo_path'        => $logoPath,
        'invoice_footer'   => $invoiceFooter,
        'tax_rate'         => $taxRate,
        'currency_label'   => $currencyLabel,
        'currency_symbol'  => $currencySymbol,
    ];

    $path = settings_company_local_json_path();
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return 'Could not encode settings to JSON.';
    }

    if (file_put_contents($path, $json . "\n", LOCK_EX) === false) {
        return 'Could not write ' . basename($path) . '. Check that admin-web/api/config/ is writable by the web server.';
    }

    return true;
}
