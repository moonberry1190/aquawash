<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

const INVOICE_STATUSES = ['unpaid', 'paid', 'cancelled', 'refunded'];

/**
 * @return list<array<string,mixed>>
 */
function invoices_list(?string $statusFilter, ?string $search, int $limit = 200): array
{
    $sql = "SELECT i.id, i.booking_id, i.user_id, i.invoice_no,
                   i.payment_status, i.subtotal, i.tax, i.grand_total,
                   i.pdf_path, i.created_at,
                   u.full_name AS user_name, u.email AS user_email,
                   b.booking_status,
                   p.name AS package_name,
                   s.slot_date, s.start_time, s.end_time
              FROM public.invoices i
              INNER JOIN public.bookings b         ON b.id = i.booking_id
              LEFT  JOIN public.users u            ON u.id = i.user_id
              LEFT  JOIN public.service_packages p ON p.id = b.package_id
              LEFT  JOIN public.service_slots s    ON s.id = b.service_slot_id
              WHERE 1=1";
    $params = [];
    if ($statusFilter !== null && $statusFilter !== '' && in_array($statusFilter, INVOICE_STATUSES, true)) {
        $sql .= ' AND i.payment_status = :st';
        $params['st'] = $statusFilter;
    }
    if ($search !== null && $search !== '') {
        $sql .= " AND (
            COALESCE(i.invoice_no, '') ILIKE :q
            OR CAST(i.id AS TEXT) ILIKE :q
            OR CAST(i.booking_id AS TEXT) ILIKE :q
            OR COALESCE(u.full_name, '') ILIKE :q
            OR COALESCE(u.email, '') ILIKE :q
            OR COALESCE(p.name, '') ILIKE :q
        )";
        $params['q'] = '%' . $search . '%';
    }
    $sql .= ' ORDER BY i.created_at DESC LIMIT ' . max(1, min(500, $limit));
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * @return array{
 *   total:int, paid:int, unpaid:int, refunded:int, cancelled:int,
 *   paid_amount:float, refunded_amount:float
 * }
 */
function invoices_stats(): array
{
    $row = db()->query(
        "SELECT
            COUNT(*)::int                                                            AS total,
            COUNT(*) FILTER (WHERE payment_status = 'paid')::int                     AS paid,
            COUNT(*) FILTER (WHERE payment_status = 'unpaid')::int                   AS unpaid,
            COUNT(*) FILTER (WHERE payment_status = 'refunded')::int                 AS refunded,
            COUNT(*) FILTER (WHERE payment_status = 'cancelled')::int                AS cancelled,
            COALESCE(SUM(grand_total) FILTER (WHERE payment_status = 'paid'), 0)
                ::numeric                                                            AS paid_amount,
            COALESCE(SUM(grand_total) FILTER (WHERE payment_status = 'refunded'), 0)
                ::numeric                                                            AS refunded_amount
         FROM public.invoices"
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'total'           => (int)   ($row['total']           ?? 0),
        'paid'            => (int)   ($row['paid']            ?? 0),
        'unpaid'          => (int)   ($row['unpaid']          ?? 0),
        'refunded'        => (int)   ($row['refunded']        ?? 0),
        'cancelled'       => (int)   ($row['cancelled']       ?? 0),
        'paid_amount'     => (float) ($row['paid_amount']     ?? 0),
        'refunded_amount' => (float) ($row['refunded_amount'] ?? 0),
    ];
}
