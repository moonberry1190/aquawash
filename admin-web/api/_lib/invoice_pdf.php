<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/invoice_template.php';
require_once __DIR__ . '/../../php/includes/database.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Absolute path to the invoice storage directory. Created on first use.
 */
function invoice_storage_dir(): string
{
    $dir = realpath(__DIR__ . '/../../storage/invoices');
    if ($dir === false) {
        $dir = __DIR__ . '/../../storage/invoices';
        @mkdir($dir, 0775, true);
        $dir = realpath($dir) ?: $dir;
    }
    return rtrim(str_replace('\\', '/', $dir), '/');
}

/**
 * Slugify an invoice number into a safe filename. The invoice numbers we
 * generate already match `[A-Z0-9-]+` but be defensive for legacy rows.
 */
function invoice_pdf_filename(string $invoiceNo): string
{
    $clean = preg_replace('/[^A-Za-z0-9_-]+/', '_', $invoiceNo) ?: 'invoice';
    return $clean . '.pdf';
}

/**
 * Pull every row needed to render an invoice PDF for the given invoice id.
 * Returns the data array shape consumed by render_invoice_html(). Throws
 * RuntimeException if the invoice doesn't exist.
 */
function invoice_load_data(string $invoiceId): array
{
    $st = db()->prepare(<<<'SQL'
SELECT i.id              AS invoice_id,
       i.invoice_no,
       i.payment_status,
       i.subtotal,
       i.tax,
       i.grand_total,
       i.created_at AS issued_at,
       i.pdf_path,
       b.id              AS booking_id,
       b.booking_status,
       u.id              AS customer_id,
       u.full_name       AS customer_name,
       u.email           AS customer_email,
       u.phone           AS customer_phone,
       p.name            AS package_name,
       p.description     AS package_description,
       v.plate_number,
       v.make            AS vehicle_make,
       v.model           AS vehicle_model,
       v.color           AS vehicle_color,
       s.slot_date,
       s.start_time,
       s.end_time,
       t.id              AS txn_id,
       t.gateway         AS txn_gateway,
       t.gateway_payment_intent_id,
       t.updated_at      AS txn_updated_at
  FROM public.invoices i
  INNER JOIN public.bookings b         ON b.id = i.booking_id
  INNER JOIN public.users u            ON u.id = i.user_id
  LEFT  JOIN public.service_packages p ON p.id = b.package_id
  LEFT  JOIN public.vehicles v         ON v.id = b.vehicle_id
  LEFT  JOIN public.service_slots s    ON s.id = b.service_slot_id
  LEFT  JOIN public.transactions t     ON t.invoice_id = i.id
                                       AND t.status = 'paid'
 WHERE i.id = :id
 LIMIT 1
SQL);
    $st->execute(['id' => $invoiceId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException('Invoice not found: ' . $invoiceId);
    }

    $companyCfg = require __DIR__ . '/../config/company.php';
    $taxRate    = (float) ($companyCfg['tax_rate'] ?? 0);

    $payment = null;
    if (!empty($row['txn_id'])) {
        $payment = [
            'gateway' => $row['txn_gateway'] ?? 'card',
            'txn_id'  => $row['gateway_payment_intent_id'] ?? $row['txn_id'],
            'paid_at' => $row['txn_updated_at']
                ? date('d M Y, H:i', strtotime((string) $row['txn_updated_at']))
                : null,
        ];
    }

    return [
        'company' => $companyCfg,
        'invoice' => [
            'id'             => $row['invoice_id'],
            'invoice_no'     => $row['invoice_no'],
            'issued_at'      => $row['issued_at']
                ? date('d M Y', strtotime((string) $row['issued_at']))
                : date('d M Y'),
            'payment_status' => $row['payment_status'] ?? 'unpaid',
            'subtotal'       => $row['subtotal']    ?? $row['grand_total'],
            'tax'            => $row['tax']         ?? 0,
            'tax_rate'       => $taxRate,
            'grand_total'    => $row['grand_total'] ?? 0,
        ],
        'customer' => [
            'full_name' => $row['customer_name'],
            'email'     => $row['customer_email'],
            'phone'     => $row['customer_phone'],
        ],
        'booking' => [
            'id'         => $row['booking_id'],
            'slot_date'  => $row['slot_date'],
            'start_time' => substr((string) $row['start_time'], 0, 5),
            'end_time'   => substr((string) $row['end_time'], 0, 5),
            'status'     => $row['booking_status'],
        ],
        'package' => [
            'name'        => $row['package_name'],
            'description' => $row['package_description'],
        ],
        'vehicle' => [
            'plate_number' => $row['plate_number'],
            'make'         => $row['vehicle_make'],
            'model'        => $row['vehicle_model'],
            'color'        => $row['vehicle_color'],
        ],
        'payment' => $payment,
    ];
}

/**
 * Render the PDF (or return the cached one), persist `pdf_path` on the
 * invoice row, and return the absolute path to the file on disk.
 *
 * Set $force=true to regenerate even if a file already exists -- handy
 * if you change the template and want to refresh historical invoices.
 */
function generate_invoice_pdf(string $invoiceId, bool $force = false): string
{
    $absDir = invoice_storage_dir();

    // Cache hit: cheap path -- a single SELECT, no Dompdf round-trip.
    if (!$force) {
        $st = db()->prepare('SELECT pdf_path FROM public.invoices WHERE id = :id');
        $st->execute(['id' => $invoiceId]);
        $cached = (string) ($st->fetchColumn() ?: '');
        if ($cached !== '') {
            $abs = $absDir . '/' . basename($cached);
            if (is_file($abs) && filesize($abs) > 0) {
                return $abs;
            }
        }
    }

    $data      = invoice_load_data($invoiceId);
    $invoiceNo = (string) $data['invoice']['invoice_no'];
    $filename  = invoice_pdf_filename($invoiceNo);
    $absPath   = $absDir . '/' . $filename;
    $relPath   = 'storage/invoices/' . $filename;

    $html = render_invoice_html($data);

    $opts = new Options();
    $opts->set('isRemoteEnabled', false);
    $opts->set('defaultFont', 'DejaVu Sans');
    $opts->set('chroot', $absDir);

    $dompdf = new Dompdf($opts);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $bytes = $dompdf->output();
    if (file_put_contents($absPath, $bytes) === false) {
        throw new RuntimeException('Failed to write invoice PDF to ' . $absPath);
    }

    db()->prepare('UPDATE public.invoices SET pdf_path = :p WHERE id = :id')
        ->execute(['p' => $relPath, 'id' => $invoiceId]);

    return $absPath;
}

/**
 * Stream a file to the client as `application/pdf`. Sends an inline
 * disposition by default so the browser opens it in the built-in viewer
 * (the customer can still hit "save"). Set $download=true to force a
 * Save-As dialog with a sensible filename.
 */
function stream_invoice_pdf(string $absPath, string $invoiceNo, bool $download = false): never
{
    if (!is_file($absPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Invoice PDF not found.';
        exit;
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $disposition = $download ? 'attachment' : 'inline';
    $filename    = invoice_pdf_filename($invoiceNo);

    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($absPath));
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');

    readfile($absPath);
    exit;
}

/**
 * HMAC-sign a download URL so the customer app can hand a plain URL to
 * the system browser without leaking the bearer token.
 *
 * Returns [url_path, exp_unix].
 */
function sign_invoice_download_url(string $invoiceId, string $userId): array
{
    $cfg     = require __DIR__ . '/../config/company.php';
    $secret  = (string) ($cfg['download_secret'] ?? '');
    $ttl     = (int) ($cfg['download_ttl_seconds'] ?? 600);
    if ($secret === '' || str_starts_with($secret, 'CHANGE-ME')) {
        throw new RuntimeException(
            'company.download_secret is not configured. Edit '
            . 'admin-web/api/config/company.php and set a random string.'
        );
    }

    $exp = time() + $ttl;
    $sig = hash_hmac('sha256', $invoiceId . '|' . $userId . '|' . $exp, $secret);

    $base = invoice_api_base_url();
    $path = $base . '/customer/invoices/download.php'
          . '?id='  . urlencode($invoiceId)
          . '&exp=' . $exp
          . '&sig=' . $sig;

    return [$path, $exp];
}

/**
 * Verify a signed URL. Returns true if the signature matches AND the
 * expiry has not passed.
 */
function verify_invoice_download_signature(
    string $invoiceId,
    string $userId,
    int $exp,
    string $sig
): bool {
    if ($exp < time()) return false;
    $cfg    = require __DIR__ . '/../config/company.php';
    $secret = (string) ($cfg['download_secret'] ?? '');
    if ($secret === '') return false;
    $expected = hash_hmac('sha256', $invoiceId . '|' . $userId . '|' . $exp, $secret);
    return hash_equals($expected, $sig);
}

/**
 * Best-effort base URL for the API root (used when building signed
 * download links). Falls back to a relative path if SERVER vars are
 * missing (CLI / unit tests).
 */
function invoice_api_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST']    ?? 'localhost';
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin-web/api/index.php');
    // Climb up to /admin-web/api regardless of which endpoint is calling.
    $apiPos = strpos($script, '/admin-web/api');
    if ($apiPos !== false) {
        $base = substr($script, 0, $apiPos) . '/admin-web/api';
    } else {
        $base = '/admin-web/api';
    }
    return $scheme . '://' . $host . $base;
}
