<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../../api/_lib/refunds.php';

const REFUND_STATUSES = ['pending', 'approved', 'rejected'];

/**
 * List refund requests with the joined booking / customer / slot info that
 * the admin table needs. Optionally filter by status or text search.
 *
 * @return list<array<string,mixed>>
 */
function refunds_list(?string $statusFilter, ?string $search): array
{
    $sql = "SELECT r.id, r.booking_id, r.user_id, r.status, r.reason, r.admin_note,
                   r.requested_at, r.decided_at,
                   u.full_name AS user_name, u.email AS user_email,
                   b.booking_status, b.final_price,
                   s.slot_date, s.start_time, s.end_time,
                   p.name AS package_name,
                   v.plate_number, v.make AS vehicle_make, v.model AS vehicle_model
              FROM public.refund_requests r
              INNER JOIN public.bookings b         ON b.id = r.booking_id
              LEFT  JOIN public.users u            ON u.id = r.user_id
              LEFT  JOIN public.service_slots s    ON s.id = b.service_slot_id
              LEFT  JOIN public.service_packages p ON p.id = b.package_id
              LEFT  JOIN public.vehicles v         ON v.id = b.vehicle_id
              WHERE 1=1";
    $params = [];
    if ($statusFilter !== null && $statusFilter !== '' && in_array($statusFilter, REFUND_STATUSES, true)) {
        $sql .= ' AND r.status = :st';
        $params['st'] = $statusFilter;
    }
    if ($search !== null && $search !== '') {
        $sql .= " AND (
            CAST(r.id AS TEXT) ILIKE :q
            OR CAST(r.booking_id AS TEXT) ILIKE :q
            OR COALESCE(u.full_name, '') ILIKE :q
            OR COALESCE(u.email, '') ILIKE :q
            OR COALESCE(v.plate_number, '') ILIKE :q
        )";
        $params['q'] = '%' . $search . '%';
    }
    $sql .= ' ORDER BY r.requested_at DESC LIMIT 200';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Aggregate counts for the KPI strip at the top of the page.
 *
 * @return array{pending:int,approved:int,rejected:int,total:int}
 */
function refunds_stats(): array
{
    $row = db()->query(
        "SELECT
            COUNT(*) FILTER (WHERE status = 'pending')::int  AS pending,
            COUNT(*) FILTER (WHERE status = 'approved')::int AS approved,
            COUNT(*) FILTER (WHERE status = 'rejected')::int AS rejected,
            COUNT(*)::int                                    AS total
         FROM public.refund_requests"
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'pending'  => (int) ($row['pending']  ?? 0),
        'approved' => (int) ($row['approved'] ?? 0),
        'rejected' => (int) ($row['rejected'] ?? 0),
        'total'    => (int) ($row['total']    ?? 0),
    ];
}
