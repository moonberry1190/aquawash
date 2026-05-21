<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';
require_once __DIR__ . '/../../_lib/refunds.php';

api_require_method('POST');
$user = api_require_user();

$body = api_json_body();
$bookingId = api_str($body, 'booking_id');
$reason    = api_str($body, 'reason');
if ($bookingId === '' || !preg_match('/^[0-9a-f-]{36}$/i', $bookingId)) {
    api_error(422, 'Invalid booking id.', ['booking_id' => 'Required.']);
}
if (mb_strlen($reason) > 500) {
    api_error(422, 'Reason is too long (500 characters max).', ['reason' => 'Too long.']);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $st = $pdo->prepare(
        'SELECT b.id, b.user_id, b.booking_status, b.final_price,
                s.slot_date
           FROM public.bookings b
           INNER JOIN public.service_slots s ON s.id = b.service_slot_id
          WHERE b.id = :id AND b.user_id = :u
          FOR UPDATE'
    );
    $st->execute(['id' => $bookingId, 'u' => $user['id']]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    if (!$b) {
        $pdo->rollBack();
        api_error(404, 'Booking not found.');
    }

    $eligibility = refunds_eligibility(
        (string) $b['booking_status'],
        $b['slot_date'] !== null ? (string) $b['slot_date'] : null
    );
    if (!$eligibility['ok']) {
        $pdo->rollBack();
        api_error(409, (string) $eligibility['reason'], null, (string) ($eligibility['code'] ?? 'not_refundable'));
    }

    // Only one OPEN (pending) refund request per booking is enforced by a
    // partial unique index, but we still want a friendly 409 instead of
    // letting the DB throw.
    $check = $pdo->prepare(
        "SELECT id FROM public.refund_requests
          WHERE booking_id = :b AND status = 'pending' LIMIT 1"
    );
    $check->execute(['b' => $bookingId]);
    if ($check->fetchColumn() !== false) {
        $pdo->rollBack();
        api_error(409, 'A refund request for this booking is already pending review.', null, 'refund_already_pending');
    }

    $ins = $pdo->prepare(
        'INSERT INTO public.refund_requests (booking_id, user_id, reason)
         VALUES (:b, :u, :r)
         RETURNING id, status, requested_at'
    );
    $ins->execute([
        'b' => $bookingId,
        'u' => $user['id'],
        'r' => $reason !== '' ? $reason : null,
    ]);
    $created = $ins->fetch(PDO::FETCH_ASSOC) ?: [];

    $pdo->commit();

    $refundAmount = refunds_compute_amount(
        $b['final_price'] !== null ? (float) $b['final_price'] : null
    );

    api_send(201, [
        'ok' => true,
        'refund_request' => [
            'id'             => (string) ($created['id'] ?? ''),
            'booking_id'     => $bookingId,
            'status'         => (string) ($created['status'] ?? 'pending'),
            'requested_at'   => $created['requested_at'] ?? null,
            'reason'         => $reason !== '' ? $reason : null,
            'refund_amount'  => $refundAmount,
            'refund_percent' => (int) round(REFUND_PERCENT * 100),
        ],
        'message' => '50% amount will be refunded within 24 hours. Our team will contact you for the refund process.',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
