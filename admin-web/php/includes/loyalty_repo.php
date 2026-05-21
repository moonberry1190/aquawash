<?php

declare(strict_types=1);

require_once __DIR__ . '/app_timezone.php';
require_once __DIR__ . '/../../api/_lib/wash_progress.php';

const LOYALTY_POINTS_PER_COMPLETED_WASH = 10;
const LOYALTY_TXN_EARN_WASH = 'earn_wash';

/**
 * Credit loyalty for any paid bookings whose slot has ended and that have
 * not yet been marked as awarded. Safe under concurrency: claiming the row
 * is atomic via loyalty_points_awarded.
 */
function loyalty_settle_completed_washes(PDO $pdo, string $userId): void
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $userId)) {
        return;
    }

    $tz  = app_business_timezone();
    $now = new DateTimeImmutable('now', $tz);

    try {
        $st = $pdo->prepare(<<<'SQL'
SELECT b.id, s.slot_date, s.end_time
FROM public.bookings b
INNER JOIN public.service_slots s ON s.id = b.service_slot_id
WHERE b.user_id = :u
  AND b.booking_status = 'paid'
  AND COALESCE(b.loyalty_points_awarded, FALSE) IS NOT TRUE
SQL);
        $st->execute(['u' => $userId]);
        $candidates = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return;
    }

    foreach ($candidates as $row) {
        $slotDate = (string) ($row['slot_date'] ?? '');
        $endTime  = (string) ($row['end_time'] ?? '');
        $bookingId = (string) ($row['id'] ?? '');
        if ($slotDate === '' || $bookingId === '') {
            continue;
        }

        $endNorm = wash_progress_normalize_time($endTime);
        try {
            $endAt = new DateTimeImmutable($slotDate . ' ' . $endNorm, $tz);
        } catch (Throwable $e) {
            continue;
        }

        if ($now < $endAt) {
            continue;
        }

        loyalty_award_completed_booking($pdo, $userId, $bookingId);
    }
}

function loyalty_award_completed_booking(PDO $pdo, string $userId, string $bookingId): void
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(<<<'SQL'
UPDATE public.bookings
   SET loyalty_points_awarded = TRUE
 WHERE id = :id
   AND user_id = :u
   AND booking_status = 'paid'
   AND COALESCE(loyalty_points_awarded, FALSE) IS NOT TRUE
RETURNING id
SQL);
        $st->execute(['id' => $bookingId, 'u' => $userId]);
        if (!$st->fetchColumn()) {
            $pdo->rollBack();

            return;
        }

        $walletId = loyalty_ensure_wallet_id($pdo, $userId);

        $pdo->prepare(
            'UPDATE public.loyalty_wallets
                SET current_points = COALESCE(current_points, 0) + :p
              WHERE id = :w'
        )->execute([
            'p' => LOYALTY_POINTS_PER_COMPLETED_WASH,
            'w' => $walletId,
        ]);

        $pdo->prepare(<<<'SQL'
INSERT INTO public.loyalty_transactions (wallet_id, user_id, points, txn_type)
VALUES (:w, :u, :p, :t)
SQL)->execute([
            'w' => $walletId,
            'u' => $userId,
            'p' => LOYALTY_POINTS_PER_COMPLETED_WASH,
            't' => LOYALTY_TXN_EARN_WASH,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

function loyalty_ensure_wallet_id(PDO $pdo, string $userId): string
{
    $st = $pdo->prepare(
        'SELECT id FROM public.loyalty_wallets WHERE user_id = :u LIMIT 1'
    );
    $st->execute(['u' => $userId]);
    $id = $st->fetchColumn();
    if ($id !== false && $id !== null) {
        return (string) $id;
    }

    $st = $pdo->prepare(<<<'SQL'
INSERT INTO public.loyalty_wallets (user_id, current_points)
VALUES (:u, 0)
RETURNING id
SQL);
    $st->execute(['u' => $userId]);

    return (string) $st->fetchColumn();
}

/**
 * Settle any due wash rewards, then return the wallet balance (0 if none).
 */
function loyalty_points_current(PDO $pdo, string $userId): int
{
    loyalty_settle_completed_washes($pdo, $userId);
    $w = loyalty_wallet_for_user($pdo, $userId);

    return $w ? $w['current_points'] : 0;
}

/**
 * @return array{current_points:int}|null
 */
function loyalty_wallet_for_user(PDO $pdo, string $userId): ?array
{
    try {
        $st = $pdo->prepare(
            'SELECT COALESCE(current_points, 0) AS p
             FROM public.loyalty_wallets WHERE user_id = :u LIMIT 1'
        );
        $st->execute(['u' => $userId]);
        $w = $st->fetch(PDO::FETCH_ASSOC);
        if (!$w) {
            return null;
        }

        return ['current_points' => (int) $w['p']];
    } catch (Throwable $e) {
        return null;
    }
}
