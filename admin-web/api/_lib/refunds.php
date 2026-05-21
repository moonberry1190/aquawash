<?php

declare(strict_types=1);

/**
 * Refund workflow helpers.
 *
 * Refund rules (per project spec):
 *   - Only PAID bookings can be refunded.
 *   - Only bookings whose slot is TOMORROW or later (not today, not past).
 *   - Customer gets back 50% of the final price.
 *   - Money movement is OFFLINE (manual bank transfer / cash).
 *   - On admin approval we flip booking + transaction + invoice statuses
 *     to 'refunded' AND free the slot (decrement booked_count).
 */

require_once __DIR__ . '/../../php/includes/database.php';

const REFUND_PERCENT = 0.50;

/**
 * Compute the refundable PKR amount (50% of the booking's final price).
 * Returns 0 when there's nothing to refund.
 */
function refunds_compute_amount(?float $finalPrice): float
{
    if ($finalPrice === null || $finalPrice <= 0) return 0.0;
    return round($finalPrice * REFUND_PERCENT, 2);
}

/**
 * Tell us whether a booking is currently eligible for a customer-initiated
 * refund request. Returns an associative array shaped like:
 *
 *   [ 'ok' => true ]
 *   [ 'ok' => false, 'reason' => 'Same-day bookings cannot be refunded.', 'code' => 'too_late' ]
 */
function refunds_eligibility(string $bookingStatus, ?string $slotDateYmd): array
{
    if ($bookingStatus !== 'paid') {
        return [
            'ok'     => false,
            'reason' => 'Only paid bookings can be refunded.',
            'code'   => 'not_paid',
        ];
    }
    if ($slotDateYmd === null || $slotDateYmd === '') {
        return [
            'ok'     => false,
            'reason' => 'Booking has no slot date.',
            'code'   => 'no_slot',
        ];
    }
    try {
        $slot  = new DateTimeImmutable($slotDateYmd);
        $today = new DateTimeImmutable('today');
    } catch (Exception $e) {
        return [
            'ok'     => false,
            'reason' => 'Could not read the slot date.',
            'code'   => 'bad_slot',
        ];
    }
    if ($slot <= $today) {
        return [
            'ok'     => false,
            'reason' => 'Refunds are only available for tomorrow or later. Same-day and past bookings cannot be refunded.',
            'code'   => 'too_late',
        ];
    }
    return ['ok' => true];
}

/**
 * Apply an admin approval to a refund_requests row.
 *
 * This wraps everything in one transaction:
 *   - flip refund_requests.status        => 'approved'
 *   - flip bookings.booking_status       => 'refunded'
 *   - flip transactions.status           => 'refunded' (latest paid txn)
 *   - flip invoices.payment_status       => 'refunded'
 *   - decrement service_slots.booked_count
 *   - append a row to booking_status_history
 *
 * Returns either ['ok' => true] or ['ok' => false, 'error' => '...'].
 */
function refunds_apply_approval(
    PDO $pdo,
    string $refundRequestId,
    string $adminUserId,
    ?string $adminNote
): array {
    if (!preg_match('/^[0-9a-f-]{36}$/i', $refundRequestId)) {
        return ['ok' => false, 'error' => 'Invalid refund request id.'];
    }
    if (!preg_match('/^[0-9a-f-]{36}$/i', $adminUserId)) {
        return ['ok' => false, 'error' => 'Invalid admin id.'];
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'SELECT r.id, r.status, r.booking_id,
                    b.booking_status, b.service_slot_id, b.user_id
               FROM public.refund_requests r
               INNER JOIN public.bookings b ON b.id = r.booking_id
              WHERE r.id = :id
              FOR UPDATE'
        );
        $st->execute(['id' => $refundRequestId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Refund request not found.'];
        }
        if ((string) $row['status'] !== 'pending') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Refund request already decided (' . $row['status'] . ').'];
        }

        $bookingId  = (string) $row['booking_id'];
        $slotId     = $row['service_slot_id'] !== null ? (string) $row['service_slot_id'] : null;
        $oldStatus  = (string) $row['booking_status'];

        $pdo->prepare(
            "UPDATE public.refund_requests
                SET status = 'approved',
                    decided_by = :admin,
                    decided_at = CURRENT_TIMESTAMP,
                    admin_note = :note
              WHERE id = :id"
        )->execute([
            'admin' => $adminUserId,
            'note'  => $adminNote,
            'id'    => $refundRequestId,
        ]);

        $pdo->prepare(
            "UPDATE public.bookings
                SET booking_status = 'refunded'
              WHERE id = :id"
        )->execute(['id' => $bookingId]);

        $pdo->prepare(
            "UPDATE public.transactions
                SET status = 'refunded'
              WHERE booking_id = :id AND status = 'paid'"
        )->execute(['id' => $bookingId]);

        $pdo->prepare(
            "UPDATE public.invoices
                SET payment_status = 'refunded'
              WHERE booking_id = :id"
        )->execute(['id' => $bookingId]);

        if ($slotId !== null) {
            $pdo->prepare(
                'UPDATE public.service_slots
                    SET booked_count = GREATEST(booked_count - 1, 0)
                  WHERE id = :s'
            )->execute(['s' => $slotId]);
        }

        // Audit trail (best-effort; non-fatal if the row insert fails).
        try {
            $pdo->prepare(
                'INSERT INTO public.booking_status_history
                    (booking_id, old_status, new_status)
                 VALUES (:bid, :old, :new)'
            )->execute([
                'bid' => $bookingId,
                'old' => $oldStatus,
                'new' => 'refunded',
            ]);
        } catch (Throwable $e) {
            // ignore
        }

        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not apply refund: ' . $e->getMessage()];
    }
}

/**
 * Mark a refund request as rejected. No money / status changes apply
 * to the booking - the customer simply sees "Rejected" with the note.
 */
function refunds_apply_rejection(
    PDO $pdo,
    string $refundRequestId,
    string $adminUserId,
    ?string $adminNote
): array {
    if (!preg_match('/^[0-9a-f-]{36}$/i', $refundRequestId)) {
        return ['ok' => false, 'error' => 'Invalid refund request id.'];
    }

    $st = $pdo->prepare(
        "UPDATE public.refund_requests
            SET status = 'rejected',
                decided_by = :admin,
                decided_at = CURRENT_TIMESTAMP,
                admin_note = :note
          WHERE id = :id AND status = 'pending'"
    );
    $st->execute([
        'admin' => $adminUserId,
        'note'  => $adminNote,
        'id'    => $refundRequestId,
    ]);
    if ($st->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Refund request not found or already decided.'];
    }
    return ['ok' => true];
}
