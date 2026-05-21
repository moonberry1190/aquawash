<?php

declare(strict_types=1);

/**
 * Admin-side invoice PDF stream. Reuses the same generator as the
 * customer download path, but is gated on an admin session instead of
 * a Bearer token + ownership check.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../api/_lib/invoice_pdf.php';

require_admin();

$invoiceId = trim((string) ($_GET['id'] ?? ''));
$download  = ($_GET['download'] ?? '0') === '1';

if ($invoiceId === '' || !preg_match('/^[0-9a-f-]{36}$/i', $invoiceId)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad invoice id.';
    exit;
}

$st = db()->prepare(
    'SELECT id, invoice_no FROM public.invoices WHERE id = :id LIMIT 1'
);
$st->execute(['id' => $invoiceId]);
$invoice = $st->fetch(PDO::FETCH_ASSOC);
if (!$invoice) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invoice not found.';
    exit;
}

try {
    $absPath = generate_invoice_pdf($invoiceId);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Could not render invoice: ' . $e->getMessage();
    exit;
}

stream_invoice_pdf($absPath, (string) $invoice['invoice_no'], $download);
