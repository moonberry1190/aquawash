<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../_lib/invoice_pdf.php';

api_require_method('POST', 'GET');
$user = api_require_user();

$invoiceId = trim((string) ($_GET['id'] ?? ''));
if ($invoiceId === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $body = api_json_body();
    $invoiceId = trim((string) ($body['invoice_id'] ?? $body['id'] ?? ''));
}

if ($invoiceId === '') {
    api_error(422, 'Missing invoice id.', ['invoice_id' => 'Required.']);
}
if (!preg_match('/^[0-9a-f-]{36}$/i', $invoiceId)) {
    api_error(422, 'Invalid invoice id.');
}

// Confirm the invoice belongs to this user before handing out a signed
// link. We also accept booking_id as an alias for convenience.
$st = db()->prepare(
    'SELECT i.id, i.invoice_no, i.user_id
       FROM public.invoices i
      WHERE i.id = :id AND i.user_id = :u
      LIMIT 1'
);
$st->execute(['id' => $invoiceId, 'u' => $user['id']]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    api_error(404, 'Invoice not found.');
}

try {
    [$url, $exp] = sign_invoice_download_url((string) $row['id'], (string) $user['id']);
} catch (RuntimeException $e) {
    api_error(500, $e->getMessage());
}

api_send(200, [
    'url'        => $url,
    'expires_at' => date('c', $exp),
    'invoice_no' => $row['invoice_no'],
]);
