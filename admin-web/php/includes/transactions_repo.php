<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

const TRANSACTION_STATUSES = ['pending', 'paid', 'unpaid', 'cancelled', 'refunded'];

/**
 * List recent transactions with the joined booking + customer + invoice
 * info that the admin table needs.
 *
 * @return list<array<string,mixed>>
 */
function transactions_list(?string $statusFilter, ?string $search, int $limit = 200): array
{
    $sql = "SELECT t.id, t.booking_id, t.user_id, t.invoice_id,
                   t.amount, t.currency, t.gateway,
                   t.gateway_payment_intent_id, t.gateway_charge_id,
                   t.gateway_last_error,
                   t.status, t.created_at, t.updated_at,
                   u.full_name AS user_name, u.email AS user_email,
                   i.invoice_no,
                   b.booking_status,
                   p.name AS package_name
              FROM public.transactions t
              INNER JOIN public.bookings b         ON b.id = t.booking_id
              LEFT  JOIN public.users u            ON u.id = t.user_id
              LEFT  JOIN public.invoices i         ON i.id = t.invoice_id
              LEFT  JOIN public.service_packages p ON p.id = b.package_id
              WHERE 1=1";
    $params = [];
    if ($statusFilter !== null && $statusFilter !== '' && in_array($statusFilter, TRANSACTION_STATUSES, true)) {
        $sql .= ' AND t.status = :st';
        $params['st'] = $statusFilter;
    }
    if ($search !== null && $search !== '') {
        $sql .= " AND (
            CAST(t.id AS TEXT) ILIKE :q
            OR CAST(t.booking_id AS TEXT) ILIKE :q
            OR COALESCE(t.gateway_payment_intent_id, '') ILIKE :q
            OR COALESCE(t.gateway_charge_id, '') ILIKE :q
            OR COALESCE(i.invoice_no, '') ILIKE :q
            OR COALESCE(u.full_name, '') ILIKE :q
            OR COALESCE(u.email, '') ILIKE :q
        )";
        $params['q'] = '%' . $search . '%';
    }
    $sql .= ' ORDER BY t.created_at DESC LIMIT ' . max(1, min(500, $limit));
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Counts + paid revenue for the KPI strip.
 *
 * @return array{
 *   total:int, paid:int, pending:int, refunded:int, failed:int,
 *   paid_amount:float, refunded_amount:float
 * }
 */
function transactions_stats(): array
{
    $row = db()->query(
        "SELECT
            COUNT(*)::int                                                       AS total,
            COUNT(*) FILTER (WHERE status = 'paid')::int                        AS paid,
            COUNT(*) FILTER (WHERE status = 'pending')::int                     AS pending,
            COUNT(*) FILTER (WHERE status = 'refunded')::int                    AS refunded,
            COUNT(*) FILTER (WHERE status IN ('unpaid','cancelled'))::int       AS failed,
            COALESCE(SUM(amount) FILTER (WHERE status = 'paid'), 0)::numeric    AS paid_amount,
            COALESCE(SUM(amount) FILTER (WHERE status = 'refunded'), 0)::numeric AS refunded_amount
         FROM public.transactions"
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'total'           => (int)   ($row['total']           ?? 0),
        'paid'            => (int)   ($row['paid']            ?? 0),
        'pending'         => (int)   ($row['pending']         ?? 0),
        'refunded'        => (int)   ($row['refunded']        ?? 0),
        'failed'          => (int)   ($row['failed']          ?? 0),
        'paid_amount'     => (float) ($row['paid_amount']     ?? 0),
        'refunded_amount' => (float) ($row['refunded_amount'] ?? 0),
    ];
}
