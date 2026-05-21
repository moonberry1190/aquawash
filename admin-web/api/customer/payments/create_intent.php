<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../_lib/stripe_client.php';

api_require_method('POST');
$user = api_require_user();

$body      = api_json_body();
$bookingId = api_str($body, 'booking_id');

if ($bookingId === '') {
    api_error(422, 'Missing booking id.', ['booking_id' => 'Required.']);
}
if (!preg_match('/^[0-9a-f-]{36}$/i', $bookingId)) {
    api_error(422, 'Invalid booking id.');
}

$pdo = db();

// Pull booking + price; ensure it belongs to the user and is awaiting payment.
$st = $pdo->prepare(
    'SELECT b.id, b.booking_status, b.final_price,
            p.name AS package_name, s.slot_date, s.start_time, s.end_time
     FROM public.bookings b
     LEFT JOIN public.service_packages p ON p.id = b.package_id
     LEFT JOIN public.service_slots    s ON s.id = b.service_slot_id
     WHERE b.id = :id AND b.user_id = :u
     LIMIT 1'
);
$st->execute(['id' => $bookingId, 'u' => $user['id']]);
$booking = $st->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    api_error(404, 'Booking not found.');
}

$status = (string) ($booking['booking_status'] ?? '');
if (!in_array($status, ['pending', 'unpaid'], true)) {
    api_error(409, 'This booking is not awaiting payment.', null, 'booking_not_payable',
        ['booking_status' => $status]);
}

$amountRupees = $booking['final_price'] !== null ? (float) $booking['final_price'] : null;
if ($amountRupees === null || $amountRupees <= 0) {
    api_error(422, 'Booking has no payable amount.');
}

[$stripe, $stripeCfg] = stripe_client();
$currency       = strtolower((string) $stripeCfg['currency']);
$amountMinor    = stripe_amount_minor($amountRupees, $currency);
$publishableKey = (string) $stripeCfg['publishable_key'];

try {
    // Reuse an existing pending PaymentIntent for this booking if there is
    // one (avoids spawning a new intent on every retry from the mobile app).
    $st = $pdo->prepare(
        "SELECT id, gateway_payment_intent_id
         FROM public.transactions
         WHERE booking_id = :b
           AND status = 'pending'
           AND gateway_payment_intent_id IS NOT NULL
         ORDER BY created_at DESC
         LIMIT 1"
    );
    $st->execute(['b' => $bookingId]);
    $existing = $st->fetch(PDO::FETCH_ASSOC);

    $intent = null;
    if ($existing && $existing['gateway_payment_intent_id']) {
        try {
            $intent = $stripe->paymentIntents->retrieve(
                (string) $existing['gateway_payment_intent_id']
            );
            // If the intent already settled (succeeded / canceled / requires_capture),
            // throw it away and make a new one.
            if (!in_array($intent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)) {
                $intent = null;
            } elseif ((int) $intent->amount !== $amountMinor || strtolower($intent->currency) !== $currency) {
                // Amount/currency drifted -- update it.
                $intent = $stripe->paymentIntents->update($intent->id, [
                    'amount'   => $amountMinor,
                    'currency' => $currency,
                ]);
            }
        } catch (\Stripe\Exception\ApiErrorException $e) {
            $intent = null;
        }
    }

    if (!$intent) {
        $intent = $stripe->paymentIntents->create([
            'amount'                    => $amountMinor,
            'currency'                  => $currency,
            'automatic_payment_methods' => ['enabled' => true],
            'metadata'                  => [
                'booking_id' => $bookingId,
                'user_id'    => $user['id'],
            ],
            'description' => 'Aqua Wash booking ' . substr($bookingId, 0, 8),
        ]);

        $pdo->prepare(
            "INSERT INTO public.transactions
                (booking_id, user_id, amount, currency, gateway,
                 gateway_payment_intent_id, status)
             VALUES
                (:b, :u, :a, :c, 'stripe', :pi, 'pending')"
        )->execute([
            'b'  => $bookingId,
            'u'  => $user['id'],
            'a'  => $amountRupees,
            'c'  => strtoupper($currency),
            'pi' => $intent->id,
        ]);
    }

    api_send(200, [
        'client_secret'   => $intent->client_secret,
        'payment_intent_id' => $intent->id,
        'publishable_key' => $publishableKey,
        'amount'          => $amountRupees,
        'amount_minor'    => $amountMinor,
        'currency'        => strtoupper($currency),
        'merchant_country'=> $stripeCfg['merchant_country'] ?? 'PK',
        'merchant_name'   => $stripeCfg['merchant_name']    ?? 'Aqua Wash',
        'booking' => [
            'id'           => $bookingId,
            'package_name' => $booking['package_name'],
            'slot_date'    => $booking['slot_date'],
            'start_time'   => substr((string) $booking['start_time'], 0, 5),
            'end_time'     => substr((string) $booking['end_time'], 0, 5),
            'final_price'  => $amountRupees,
        ],
    ]);
} catch (\Stripe\Exception\ApiErrorException $e) {
    api_error(502, 'Payment gateway error: ' . $e->getMessage(), null, 'stripe_error');
}
