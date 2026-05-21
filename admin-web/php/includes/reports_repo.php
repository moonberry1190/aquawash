<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

/** Report type keys sent from the UI */
const REPORT_TYPES = [
    'slot_daily',
    'sales',
    'cancellations',
    'packages',
    'summary',
];

const REPORT_SALES_GRAIN = ['day', 'month'];
const REPORT_SUMMARY_GRAIN = ['week', 'month'];

/**
 * @return array{start: string, end: string}|array{error: string}
 */
function reports_normalize_date_range(?string $start, ?string $end): array
{
    $start = $start !== null ? trim($start) : '';
    $end = $end !== null ? trim($end) : '';
    if ($start === '' || $end === '') {
        $t = new \DateTimeImmutable('today');
        $start = $t->modify('first day of this month')->format('Y-m-d');
        $end = $t->format('Y-m-d');
    }
    $ds = \DateTimeImmutable::createFromFormat('Y-m-d', $start);
    $de = \DateTimeImmutable::createFromFormat('Y-m-d', $end);
    if (!$ds || $ds->format('Y-m-d') !== $start || !$de || $de->format('Y-m-d') !== $end) {
        return ['error' => 'Invalid date format. Use YYYY-MM-DD.'];
    }
    if ($ds > $de) {
        return ['error' => 'Start date must be on or before end date.'];
    }
    $maxDays = 800;
    if ($ds->diff($de)->days > $maxDays) {
        return ['error' => 'Date range cannot exceed ' . $maxDays . ' days.'];
    }

    return ['start' => $start, 'end' => $end];
}

/**
 * Bookings with slot times in range (or created date if slot missing).
 *
 * @return list<array<string,mixed>>
 */
function reports_slot_bookings_rows(string $start, string $end): array
{
    $st = db()->prepare(
        'SELECT b.id, b.booking_status, b.final_price, b.created_at,
                u.full_name AS user_name, u.email AS user_email,
                COALESCE(p.name, \'(No package)\') AS package_name,
                s.slot_date, s.start_time, s.end_time,
                v.plate_number
           FROM public.bookings b
           LEFT JOIN public.users u ON u.id = b.user_id
           LEFT JOIN public.service_packages p ON p.id = b.package_id
           LEFT JOIN public.service_slots s ON s.id = b.service_slot_id
           LEFT JOIN public.vehicles v ON v.id = b.vehicle_id
          WHERE (
                (s.slot_date IS NOT NULL AND s.slot_date BETWEEN :s1 AND :e1)
             OR (s.slot_date IS NULL AND b.created_at::date BETWEEN :s2 AND :e2)
                )
       ORDER BY s.slot_date ASC NULLS LAST,
                s.start_time ASC NULLS LAST,
                b.created_at ASC'
    );
    $st->execute(['s1' => $start, 'e1' => $end, 's2' => $start, 'e2' => $end]);

    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Paid transaction totals by day (fills gaps with zero).
 *
 * @return list<array{day:string, revenue: float, txn_count: int}>
 */
function reports_sales_daily(string $start, string $end): array
{
    $st = db()->prepare(
        "WITH days AS (
            SELECT generate_series(:start::date, :end::date, interval '1 day')::date AS d
        )
        SELECT days.d::text AS day,
               COALESCE(SUM(t.amount::numeric) FILTER (WHERE t.status = 'paid'), 0)::float AS revenue,
               COUNT(t.id) FILTER (WHERE t.status = 'paid')::int AS txn_count
          FROM days
          LEFT JOIN public.transactions t
            ON t.status = 'paid' AND (t.updated_at::date = days.d)
         GROUP BY days.d
         ORDER BY days.d"
    );
    $st->execute(['start' => $start, 'end' => $end]);
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'day'       => (string) $r['day'],
            'revenue'   => (float) $r['revenue'],
            'txn_count' => (int) $r['txn_count'],
        ];
    }

    return $out;
}

/**
 * Paid transaction totals by calendar month.
 *
 * @return list<array{month_start: string, revenue: float, txn_count: int}>
 */
function reports_sales_monthly(string $start, string $end): array
{
    $st = db()->prepare(
        "SELECT date_trunc('month', t.updated_at)::date::text AS month_start,
                COALESCE(SUM(t.amount::numeric), 0)::float AS revenue,
                COUNT(*)::int AS txn_count
           FROM public.transactions t
          WHERE t.status = 'paid'
            AND t.updated_at::date BETWEEN :start AND :end
       GROUP BY date_trunc('month', t.updated_at)
       ORDER BY date_trunc('month', t.updated_at)"
    );
    $st->execute(['start' => $start, 'end' => $end]);
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'month_start' => (string) $r['month_start'],
            'revenue'     => (float) $r['revenue'],
            'txn_count'   => (int) $r['txn_count'],
        ];
    }

    return $out;
}

/**
 * Cancelled bookings in range (by slot date or booking created date).
 *
 * @return list<array<string,mixed>>
 */
function reports_cancellations_rows(string $start, string $end): array
{
    $st = db()->prepare(
        'SELECT b.id, b.final_price, b.created_at,
                u.full_name AS user_name, u.email AS user_email,
                COALESCE(p.name, \'(No package)\') AS package_name,
                s.slot_date, s.start_time, s.end_time,
                v.plate_number
           FROM public.bookings b
           LEFT JOIN public.users u ON u.id = b.user_id
           LEFT JOIN public.service_packages p ON p.id = b.package_id
           LEFT JOIN public.service_slots s ON s.id = b.service_slot_id
           LEFT JOIN public.vehicles v ON v.id = b.vehicle_id
          WHERE b.booking_status = \'cancelled\'
            AND (
                  (s.slot_date IS NOT NULL AND s.slot_date BETWEEN :s1 AND :e1)
               OR (s.slot_date IS NULL AND b.created_at::date BETWEEN :s2 AND :e2)
                )
       ORDER BY COALESCE(s.slot_date, b.created_at::date) DESC, b.created_at DESC'
    );
    $st->execute(['s1' => $start, 'e1' => $end, 's2' => $start, 'e2' => $end]);

    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Package totals for bookings whose slot (or creation) falls in range.
 *
 * @return list<array{package_name: string, booking_count: int, sum_final_price: float}>
 */
function reports_package_totals(string $start, string $end): array
{
    $st = db()->prepare(
        'SELECT COALESCE(p.name, \'(No package)\') AS package_name,
                COUNT(b.id)::int AS booking_count,
                COALESCE(SUM(b.final_price::numeric) FILTER (
                    WHERE COALESCE(b.booking_status, \'\') NOT IN (\'cancelled\', \'refunded\')
                ), 0)::float AS sum_final_price
           FROM public.bookings b
           LEFT JOIN public.service_packages p ON p.id = b.package_id
           LEFT JOIN public.service_slots s ON s.id = b.service_slot_id
          WHERE (
                (s.slot_date IS NOT NULL AND s.slot_date BETWEEN :s1 AND :e1)
             OR (s.slot_date IS NULL AND b.created_at::date BETWEEN :s2 AND :e2)
                )
       GROUP BY p.id, p.name
       ORDER BY booking_count DESC, package_name ASC'
    );
    $st->execute(['s1' => $start, 'e1' => $end, 's2' => $start, 'e2' => $end]);

    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'package_name'    => (string) $r['package_name'],
            'booking_count'   => (int) $r['booking_count'],
            'sum_final_price' => (float) $r['sum_final_price'],
        ];
    }

    return $out;
}

/**
 * Weekly or monthly KPI rows. Revenue = paid transactions in period; bookings/cancellations = by slot date in period.
 *
 * @return list<array{period_start: string, period_label: string, paid_revenue: float, paid_txn_count: int, active_bookings: int, cancellations: int}>
 */
function reports_summary_buckets(string $start, string $end, string $bucket): array
{
    $bucket = $bucket === 'month' ? 'month' : 'week';
    if ($bucket === 'week') {
        $st = db()->prepare(
            "WITH periods AS (
                SELECT DISTINCT date_trunc('week', gs)::date AS ps
                  FROM generate_series(:start::date, :end::date, interval '1 day') gs
             )
             SELECT p.ps::text AS period_start,
                    to_char(p.ps, 'YYYY-MM-DD') || ' – ' ||
                    to_char(p.ps + interval '6 days', 'YYYY-MM-DD') AS period_label,
                    COALESCE(rev.amt, 0)::float AS paid_revenue,
                    COALESCE(rev.cnt, 0)::int AS paid_txn_count,
                    COALESCE(bk.cnt, 0)::int AS active_bookings,
                    COALESCE(cx.cnt, 0)::int AS cancellations
               FROM periods p
               LEFT JOIN (
                    SELECT date_trunc('week', t.updated_at)::date AS ps,
                           SUM(t.amount::numeric) AS amt,
                           COUNT(*)::int AS cnt
                      FROM public.transactions t
                     WHERE t.status = 'paid'
                       AND t.updated_at::date BETWEEN :rs AND :re
                  GROUP BY 1
               ) rev ON rev.ps = p.ps
               LEFT JOIN (
                    SELECT date_trunc('week', s.slot_date)::date AS ps,
                           COUNT(*)::int AS cnt
                      FROM public.bookings b
                      JOIN public.service_slots s ON s.id = b.service_slot_id
                     WHERE COALESCE(b.booking_status, '') NOT IN ('cancelled', 'refunded')
                       AND s.slot_date BETWEEN :bs AND :be
                  GROUP BY 1
               ) bk ON bk.ps = p.ps
               LEFT JOIN (
                    SELECT date_trunc('week', s.slot_date)::date AS ps,
                           COUNT(*)::int AS cnt
                      FROM public.bookings b
                      JOIN public.service_slots s ON s.id = b.service_slot_id
                     WHERE b.booking_status = 'cancelled'
                       AND s.slot_date BETWEEN :bs2 AND :be2
                  GROUP BY 1
               ) cx ON cx.ps = p.ps
           ORDER BY p.ps"
        );
        $st->execute([
            'start' => $start, 'end' => $end,
            'rs' => $start, 're' => $end,
            'bs' => $start, 'be' => $end,
            'bs2' => $start, 'be2' => $end,
        ]);
    } else {
        $st = db()->prepare(
            "WITH periods AS (
                SELECT DISTINCT date_trunc('month', gs)::date AS ps
                  FROM generate_series(:start::date, :end::date, interval '1 day') gs
             )
             SELECT p.ps::text AS period_start,
                    to_char(p.ps, 'Month YYYY') AS period_label,
                    COALESCE(rev.amt, 0)::float AS paid_revenue,
                    COALESCE(rev.cnt, 0)::int AS paid_txn_count,
                    COALESCE(bk.cnt, 0)::int AS active_bookings,
                    COALESCE(cx.cnt, 0)::int AS cancellations
               FROM periods p
               LEFT JOIN (
                    SELECT date_trunc('month', t.updated_at)::date AS ps,
                           SUM(t.amount::numeric) AS amt,
                           COUNT(*)::int AS cnt
                      FROM public.transactions t
                     WHERE t.status = 'paid'
                       AND t.updated_at::date BETWEEN :rs AND :re
                  GROUP BY 1
               ) rev ON rev.ps = p.ps
               LEFT JOIN (
                    SELECT date_trunc('month', s.slot_date)::date AS ps,
                           COUNT(*)::int AS cnt
                      FROM public.bookings b
                      JOIN public.service_slots s ON s.id = b.service_slot_id
                     WHERE COALESCE(b.booking_status, '') NOT IN ('cancelled', 'refunded')
                       AND s.slot_date BETWEEN :bs AND :be
                  GROUP BY 1
               ) bk ON bk.ps = p.ps
               LEFT JOIN (
                    SELECT date_trunc('month', s.slot_date)::date AS ps,
                           COUNT(*)::int AS cnt
                      FROM public.bookings b
                      JOIN public.service_slots s ON s.id = b.service_slot_id
                     WHERE b.booking_status = 'cancelled'
                       AND s.slot_date BETWEEN :bs2 AND :be2
                  GROUP BY 1
               ) cx ON cx.ps = p.ps
           ORDER BY p.ps"
        );
        $st->execute([
            'start' => $start, 'end' => $end,
            'rs' => $start, 're' => $end,
            'bs' => $start, 'be' => $end,
            'bs2' => $start, 'be2' => $end,
        ]);
    }

    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'period_start'    => (string) $r['period_start'],
            'period_label'    => trim((string) $r['period_label']),
            'paid_revenue'    => (float) $r['paid_revenue'],
            'paid_txn_count'  => (int) $r['paid_txn_count'],
            'active_bookings' => (int) $r['active_bookings'],
            'cancellations'   => (int) $r['cancellations'],
        ];
    }

    return $out;
}

/**
 * UI labels for each report (dedicated pages + hub cards).
 *
 * @return array{
 *   page_title: string,
 *   topbar: string,
 *   hub_title: string,
 *   hub_desc: string
 * }
 */
function reports_type_meta(string $type): array
{
    $all = [
        'slot_daily' => [
            'page_title' => 'Daily booking slot report',
            'topbar'     => 'Daily booking slots',
            'hub_title'  => 'Daily booking slot report',
            'hub_desc'   => 'All bookings in range with slot date, time window, customer, vehicle, package, status, and price.',
        ],
        'sales' => [
            'page_title' => 'Sales report',
            'topbar'     => 'Sales',
            'hub_title'  => 'Sales report',
            'hub_desc'   => 'Track paid transaction revenue across your selected date range.',
        ],
        'cancellations' => [
            'page_title' => 'Cancelled slots report',
            'topbar'     => 'Cancelled slots',
            'hub_title'  => 'Cancelled slots',
            'hub_desc'   => 'Bookings marked cancelled whose slot or booking falls in the selected range.',
        ],
        'packages' => [
            'page_title' => 'Package-wise bookings',
            'topbar'     => 'Package-wise bookings',
            'hub_title'  => 'Package-wise bookings',
            'hub_desc'   => 'Count and revenue by service package for bookings in range (price sum excludes cancelled/refunded).',
        ],
        'summary' => [
            'page_title' => 'Summary report',
            'topbar'     => 'Period summary',
            'hub_title'  => 'Summary report',
            'hub_desc'   => 'Overall performance snapshot for paid revenue, bookings, and cancellations.',
        ],
    ];

    return $all[$type] ?? [
        'page_title' => 'Report',
        'topbar'     => 'Report',
        'hub_title'  => 'Report',
        'hub_desc'   => '',
    ];
}
