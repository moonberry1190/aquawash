<?php

declare(strict_types=1);

require_once __DIR__ . '/../../_bootstrap.php';

api_require_method('POST');
$user = api_require_user();

/**
 * Cancel-abuse rate limit.
 *
 * Goal: block the trivial "create + cancel + create + cancel..." pattern
 * that would otherwise let a single user tie up slot capacity and churn
 * through counters.
 *
 * If, right after this cancellation lands, the user has had CANCEL_RATE_LIMIT
 * or more cancellations within CANCEL_RATE_WINDOW, we set
 *   users.disabled_until = NOW() + CANCEL_LOCKOUT
 * and revoke their live bearer tokens so the mobile app is signed out on
 * its next request. No cron is needed - auth checks evaluate disabled_until
 * against NOW() every time.
 *
 * Timestamp source: public.bookings has no updated_at column, so we use
 * created_at. That intentionally targets the fresh "book-then-cancel"
 * pattern (new booking made AND cancelled inside the window), which is
 * the abuse we actually care about. Legitimate users cancelling an older
 * booking will not trip the limit.
 */
const CANCEL_RATE_LIMIT  = 3;
const CANCEL_RATE_WINDOW = '1 hour';
const CANCEL_LOCKOUT     = '24 hours';

$body = api_json_body();
$id   = api_str($body, 'id');
if ($id === '') {
    api_error(422, 'Missing booking id.', ['id' => 'Required.']);
}
if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) {
    api_error(422, 'Invalid booking id.');
}

$pdo = db();
$pdo->beginTransaction();
try {
    $st = $pdo->prepare(
        'SELECT b.id, b.booking_status, b.service_slot_id, s.slot_date
         FROM public.bookings b
         INNER JOIN public.service_slots s ON s.id = b.service_slot_id
         WHERE b.id = :id AND b.user_id = :u
         FOR UPDATE'
    );
    $st->execute(['id' => $id, 'u' => $user['id']]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    if (!$b) {
        $pdo->rollBack();
        api_error(404, 'Booking not found.');
    }

    $status = (string) ($b['booking_status'] ?? '');
    if ($status === 'cancelled') { $pdo->rollBack(); api_error(409, 'Booking is already cancelled.'); }
    if ($status === 'refunded')  { $pdo->rollBack(); api_error(409, 'Booking has already been refunded.'); }
    if ($status === 'paid') {
        // Paid bookings cannot be cancelled directly; they must go through
        // the refund flow (Phase 4) so the money path is auditable.
        $pdo->rollBack();
        api_error(409,
            'Paid bookings cannot be cancelled. Please request a refund instead.',
            null,
            'booking_paid_use_refund'
        );
    }

    // Only future-day cancellation per plan default.
    $today = (string) $pdo->query("SELECT CURRENT_DATE::text")->fetchColumn();
    if ((string) $b['slot_date'] <= $today) {
        $pdo->rollBack();
        api_error(409, 'Same-day bookings cannot be cancelled.');
    }

    $pdo->prepare(
        "UPDATE public.bookings SET booking_status = 'cancelled' WHERE id = :id"
    )->execute(['id' => $id]);

    $pdo->prepare(
        'UPDATE public.service_slots
            SET booked_count = GREATEST(booked_count - 1, 0)
          WHERE id = :s'
    )->execute(['s' => $b['service_slot_id']]);

    // Rate-limit check. Count freshly-cancelled bookings for this user in
    // the rolling window (the booking we just updated is included because
    // its created_at is by definition <= now).
    $rl = $pdo->prepare(
        "SELECT COUNT(*)::int
           FROM public.bookings
          WHERE user_id = :u
            AND booking_status = 'cancelled'
            AND created_at >= NOW() - INTERVAL '" . CANCEL_RATE_WINDOW . "'"
    );
    $rl->execute(['u' => $user['id']]);
    $recent = (int) $rl->fetchColumn();

    $lockedOut = false;
    if ($recent >= CANCEL_RATE_LIMIT) {
        $pdo->prepare(
            "UPDATE public.users
                SET disabled_until = NOW() + INTERVAL '" . CANCEL_LOCKOUT . "',
                    updated_at     = CURRENT_TIMESTAMP
              WHERE id = :u"
        )->execute(['u' => $user['id']]);

        // Kick any live sessions out so the next mobile request gets 401
        // then redirects to login, where the 403 / error_code flow will
        // surface a friendly "too many cancellations" message.
        $pdo->prepare(
            'UPDATE public.user_api_tokens
                SET revoked_at = CURRENT_TIMESTAMP
              WHERE user_id = :u AND revoked_at IS NULL'
        )->execute(['u' => $user['id']]);

        $lockedOut = true;
    }

    $pdo->commit();

    api_send(200, [
        'ok'         => true,
        'locked_out' => $lockedOut,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
