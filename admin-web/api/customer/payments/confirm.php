<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../_lib/stripe_client.php';
require_once __DIR__ . '/../../_lib/invoice_pdf.php';

api_require_method('POST');
$user = api_require_user();

$body            = api_json_body();
$bookingId       = api_str($body, 'booking_id');
$paymentIntentId = api_str($body, 'payment_intent_id');

$errors = [];
if ($bookingId === '')       $errors['booking_id']        = 'Required.';
if ($paymentIntentId === '') $errors['payment_intent_id'] = 'Required.';
if ($errors) api_error(422, 'Missing required fields.', $errors);

if (!preg_match('/^[0-9a-f-]{36}$/i', $bookingId)) {
    api_error(422, 'Invalid booking id.');
}

[$stripe, $stripeCfg] = stripe_client();

// 1. Re-verify with Stripe that the payment really succeeded. Never trust
//    the client. The PaymentIntent must reference our booking id in its
//    metadata, otherwise someone is replaying a different transaction.
try {
    $intent = $stripe->paymentIntents->retrieve($paymentIntentId);
} catch (\Stripe\Exception\ApiErrorException $e) {
    api_error(502, 'Could not verify payment: ' . $e->getMessage(), null, 'stripe_error');
}

$piBookingId = isset($intent->metadata['booking_id']) ? (string) $intent->metadata['booking_id'] : '';
if ($piBookingId !== $bookingId) {
    api_error(409, 'Payment does not belong to this booking.', null, 'booking_mismatch');
}

$intentStatus = (string) $intent->status;
$pdo = db();
$pdo->beginTransaction();
try {
    // 2. Lock the booking row.
    $st = $pdo->prepare(
        'SELECT b.id, b.user_id, b.booking_status, b.final_price, b.service_slot_id,
                b.package_id, b.vehicle_id
         FROM public.bookings b
         WHERE b.id = :id AND b.user_id = :u
         FOR UPDATE'
    );
    $st->execute(['id' => $bookingId, 'u' => $user['id']]);
    $booking = $st->fetch(PDO::FETCH_ASSOC);
    if (!$booking) { $pdo->rollBack(); api_error(404, 'Booking not found.'); }

    $oldStatus = (string) ($booking['booking_status'] ?? '');
    $finalPrice = $booking['final_price'] !== null ? (float) $booking['final_price'] : 0.0;

    // 3. Lock the matching transaction row (if it exists).
    $st = $pdo->prepare(
        'SELECT id, status FROM public.transactions
         WHERE booking_id = :b AND gateway_payment_intent_id = :pi
         FOR UPDATE'
    );
    $st->execute(['b' => $bookingId, 'pi' => $paymentIntentId]);
    $txn = $st->fetch(PDO::FETCH_ASSOC);

    if ($intentStatus === 'succeeded') {
        // ----- PAID PATH -----------------------------------------------
        // Idempotent: if booking is already 'paid' just return current state.
        if ($oldStatus === 'paid') {
            $pdo->commit();
            api_send(200, [
                'ok'      => true,
                'already' => true,
                'booking' => [
                    'id'             => $bookingId,
                    'booking_status' => 'paid',
                ],
            ]);
        }

        if ($oldStatus !== 'pending' && $oldStatus !== 'unpaid') {
            $pdo->rollBack();
            api_error(409, 'Booking is not in a payable state.', null, 'booking_not_payable',
                ['booking_status' => $oldStatus]);
        }

        // 4. Flip booking -> paid + history row.
        $pdo->prepare(
            "UPDATE public.bookings SET booking_status = 'paid' WHERE id = :id"
        )->execute(['id' => $bookingId]);

        $pdo->prepare(
            "INSERT INTO public.booking_status_history (booking_id, old_status, new_status)
             VALUES (:b, :o, 'paid')"
        )->execute(['b' => $bookingId, 'o' => $oldStatus]);

        // 5. Mark transaction paid.
        $latestCharge = is_string($intent->latest_charge ?? null) ? $intent->latest_charge : null;
        if ($txn) {
            $pdo->prepare(
                "UPDATE public.transactions
                    SET status = 'paid',
                        gateway_charge_id = :ch,
                        updated_at = CURRENT_TIMESTAMP
                  WHERE id = :id"
            )->execute(['ch' => $latestCharge, 'id' => $txn['id']]);
            $txnId = $txn['id'];
        } else {
            $st = $pdo->prepare(
                "INSERT INTO public.transactions
                    (booking_id, user_id, amount, currency, gateway,
                     gateway_payment_intent_id, gateway_charge_id, status)
                 VALUES
                    (:b, :u, :a, :c, 'stripe', :pi, :ch, 'paid')
                 RETURNING id"
            );
            $st->execute([
                'b'  => $bookingId,
                'u'  => $user['id'],
                'a'  => $finalPrice,
                'c'  => strtoupper(strtolower((string) ($stripeCfg['currency'] ?? 'pkr'))),
                'pi' => $paymentIntentId,
                'ch' => $latestCharge,
            ]);
            $txnId = (string) $st->fetchColumn();
        }

        // 6. Create / refresh invoice row. PDF generation lands in Phase 2;
        //    pdf_path stays NULL for now.
        $companyCfg = require __DIR__ . '/../../config/company.php';
        $taxRate    = (float) ($companyCfg['tax_rate'] ?? 0);
        $subtotal   = $finalPrice;
        $taxAmount  = round($subtotal * ($taxRate / 100), 2);
        $grandTotal = round($subtotal + $taxAmount, 2);

        $st = $pdo->prepare(
            'SELECT id FROM public.invoices WHERE booking_id = :b LIMIT 1'
        );
        $st->execute(['b' => $bookingId]);
        $invoiceId = $st->fetchColumn();

        if (!$invoiceId) {
            // Generate a sequential-ish invoice number.
            $today = date('Ymd');
            $st = $pdo->prepare(
                "SELECT COUNT(*)::int + 1 FROM public.invoices
                 WHERE invoice_no LIKE :p"
            );
            $st->execute(['p' => 'INV-' . $today . '-%']);
            $seq = (int) $st->fetchColumn();
            $invoiceNo = sprintf('INV-%s-%04d', $today, $seq);

            $st = $pdo->prepare(
                "INSERT INTO public.invoices
                    (booking_id, user_id, invoice_no, payment_status,
                     subtotal, tax, grand_total)
                 VALUES (:b, :u, :n, 'paid', :sub, :tax, :gt)
                 RETURNING id"
            );
            $st->execute([
                'b'   => $bookingId,
                'u'   => $user['id'],
                'n'   => $invoiceNo,
                'sub' => $subtotal,
                'tax' => $taxAmount,
                'gt'  => $grandTotal,
            ]);
            $invoiceId = (string) $st->fetchColumn();
        } else {
            $pdo->prepare(
                "UPDATE public.invoices
                    SET payment_status = 'paid',
                        subtotal       = :sub,
                        tax            = :tax,
                        grand_total    = :gt
                  WHERE id = :id"
            )->execute([
                'sub' => $subtotal,
                'tax' => $taxAmount,
                'gt'  => $grandTotal,
                'id'  => $invoiceId,
            ]);
            $invoiceId = (string) $invoiceId;
        }

        // Link transaction -> invoice.
        $pdo->prepare(
            'UPDATE public.transactions SET invoice_id = :inv WHERE id = :id'
        )->execute(['inv' => $invoiceId, 'id' => $txnId]);

        $pdo->commit();

        // Generate the PDF now so the user can download it immediately
        // from the success screen. Failures here are non-fatal -- the
        // booking is already paid and the PDF can be regenerated on
        // demand from the download endpoint.
        $pdfReady = false;
        $signedUrl = null;
        try {
            generate_invoice_pdf($invoiceId);
            $pdfReady = true;
            try {
                [$signedUrl, ] = sign_invoice_download_url(
                    $invoiceId, (string) $user['id']
                );
            } catch (Throwable $e) {
                // download_secret unset -- skip URL but still return ok.
            }
        } catch (Throwable $e) {
            error_log('[invoice_pdf] generation failed for ' . $invoiceId
                . ': ' . $e->getMessage());
        }

        // Re-read invoice_no for the response (we generated it above).
        $st = db()->prepare(
            'SELECT invoice_no FROM public.invoices WHERE id = :id'
        );
        $st->execute(['id' => $invoiceId]);
        $invoiceNo = (string) ($st->fetchColumn() ?: '');

        api_send(200, [
            'ok'      => true,
            'booking' => [
                'id'             => $bookingId,
                'booking_status' => 'paid',
            ],
            'transaction' => [
                'id'     => $txnId,
                'status' => 'paid',
            ],
            'invoice' => [
                'id'             => $invoiceId,
                'invoice_no'     => $invoiceNo,
                'payment_status' => 'paid',
                'subtotal'       => $subtotal,
                'tax'            => $taxAmount,
                'grand_total'    => $grandTotal,
                'pdf_ready'      => $pdfReady,
                'pdf_url'        => $signedUrl,
            ],
        ]);
    }

    // ----- NOT-PAID PATHS ----------------------------------------------
    // Anything else (canceled / requires_payment_method / processing) means
    // the user did not complete the payment. Mark transaction unpaid (if
    // canceled) or leave pending (if still mid-flow), and do NOT touch
    // booking status.
    if ($intentStatus === 'canceled' || $intentStatus === 'requires_payment_method') {
        if ($txn && $txn['status'] === 'pending') {
            $pdo->prepare(
                "UPDATE public.transactions
                    SET status = 'unpaid',
                        gateway_last_error = :err,
                        updated_at = CURRENT_TIMESTAMP
                  WHERE id = :id"
            )->execute([
                'err' => $intent->last_payment_error->message ?? 'Payment was not completed.',
                'id'  => $txn['id'],
            ]);
        }

        // Also flip booking to 'unpaid' so the customer sees a "Pay" button on
        // the failed booking instead of "Pending".
        if ($oldStatus === 'pending') {
            $pdo->prepare(
                "UPDATE public.bookings SET booking_status = 'unpaid' WHERE id = :id"
            )->execute(['id' => $bookingId]);

            $pdo->prepare(
                "INSERT INTO public.booking_status_history (booking_id, old_status, new_status)
                 VALUES (:b, :o, 'unpaid')"
            )->execute(['b' => $bookingId, 'o' => $oldStatus]);
        }

        $pdo->commit();
        api_error(402, 'Payment was not completed.', null, 'payment_not_completed',
            ['intent_status' => $intentStatus]);
    }

    // 'processing' / 'requires_action' / 'requires_confirmation' -> leave
    // everything as-is and tell the client to retry.
    $pdo->commit();
    api_error(202, 'Payment is still processing. Please try again shortly.', null,
        'payment_processing', ['intent_status' => $intentStatus]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
