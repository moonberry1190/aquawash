<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../_lib/invoice_pdf.php';

api_require_method('GET');

/**
 * Two auth modes:
 *   1. Bearer token in Authorization header (used by the Flutter app
 *      directly via Dio if it ever wants to fetch bytes itself).
 *   2. Signed URL (id + exp + sig query params) so the system browser
 *      can open the link without bearer headers. The signature ties
 *      a specific invoice id to a specific user id, so the URL cannot
 *      be replayed for a different invoice or a different account.
 *
 * Either path resolves to the same authenticated state: we know which
 * user requested the file, and we still verify ownership against the
 * invoices.user_id column before streaming.
 */

$invoiceId = trim((string) ($_GET['id']  ?? ''));
$exp       = (int)  trim((string) ($_GET['exp'] ?? '0'));
$sig       = trim((string) ($_GET['sig'] ?? ''));
$download  = ($_GET['download'] ?? '0') === '1';

if ($invoiceId === '' || !preg_match('/^[0-9a-f-]{36}$/i', $invoiceId)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad invoice id.';
    exit;
}

$pdo = db();
$st = $pdo->prepare(
    'SELECT id, user_id, invoice_no FROM public.invoices WHERE id = :id LIMIT 1'
);
$st->execute(['id' => $invoiceId]);
$invoice = $st->fetch(PDO::FETCH_ASSOC);
if (!$invoice) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invoice not found.';
    exit;
}

$ownerId = (string) $invoice['user_id'];
$authorised = false;

if ($exp > 0 && $sig !== '') {
    $authorised = verify_invoice_download_signature(
        $invoiceId, $ownerId, $exp, $sig
    );
} else {
    $user = api_require_user();
    $authorised = ((string) $user['id'] === $ownerId);
}

if (!$authorised) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not authorised to download this invoice.';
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
