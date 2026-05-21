<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

/**
 * @return list<array{date:string, revenue:float}>
 */
function dashboard_series_paid_revenue_by_day(int $days = 7): array
{
    $days = max(2, min(30, $days));
    $start = (new \DateTimeImmutable('today'))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
    $st    = db()->prepare(
        "WITH days AS (
            SELECT generate_series(:start::date, CURRENT_DATE::date, interval '1 day')::date AS d
        )
        SELECT days.d::text AS dt,
               COALESCE(SUM(t.amount::numeric), 0)::float AS rev
        FROM days
        LEFT JOIN public.transactions t
          ON t.status = 'paid' AND t.updated_at::date = days.d
        GROUP BY days.d
        ORDER BY days.d"
    );
    $st->execute(['start' => $start]);
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'date'    => (string) $r['dt'],
            'revenue' => (float) $r['rev'],
        ];
    }

    return $out;
}

/**
 * @return list<array{date:string, count:int}>
 */
function dashboard_series_bookings_created_by_day(int $days = 7): array
{
    $days = max(2, min(30, $days));
    $start = (new \DateTimeImmutable('today'))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
    $st    = db()->prepare(
        "WITH days AS (
            SELECT generate_series(:start::date, CURRENT_DATE::date, interval '1 day')::date AS d
        )
        SELECT days.d::text AS dt,
               COUNT(b.id)::int AS c
        FROM days
        LEFT JOIN public.bookings b ON b.created_at::date = days.d
        GROUP BY days.d
        ORDER BY days.d"
    );
    $st->execute(['start' => $start]);
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'date'  => (string) $r['dt'],
            'count' => (int) $r['c'],
        ];
    }

    return $out;
}

/**
 * @return array<string, int>
 */
function dashboard_booking_status_counts(): array
{
    $st = db()->query(
        "SELECT b.booking_status, COUNT(*)::int AS c
         FROM public.bookings b
         GROUP BY b.booking_status"
    );
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $k = (string) ($r['booking_status'] ?? 'unknown');
        $out[$k] = (int) ($r['c'] ?? 0);
    }

    return $out;
}

/**
 * @return list<array{name:string, count:int}>
 */
function dashboard_top_packages(int $limit = 5): array
{
    $limit = max(1, min(20, $limit));
    $st = db()->query(
        "SELECT COALESCE(p.name, '(No package)') AS n, COUNT(*)::int AS c
         FROM public.bookings b
         LEFT JOIN public.service_packages p ON p.id = b.package_id
         GROUP BY p.id, p.name
         ORDER BY c DESC, n ASC
         LIMIT " . (int) $limit
    );
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'name'  => (string) ($r['n'] ?? '—'),
            'count' => (int) ($r['c'] ?? 0),
        ];
    }

    return $out;
}

/**
 * @return list<array<string,mixed>>
 */
function dashboard_recent_bookings(int $limit = 6): array
{
    $limit = max(1, min(20, $limit));
    $st = db()->query(
        'SELECT b.id, b.booking_status, b.final_price, b.created_at,
                u.full_name AS user_name, u.email AS user_email,
                p.name AS package_name
         FROM public.bookings b
         LEFT JOIN public.users u ON u.id = b.user_id
         LEFT JOIN public.service_packages p ON p.id = b.package_id
         ORDER BY b.created_at DESC NULLS LAST
         LIMIT ' . (int) $limit
    );

    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * @return list<array{start_time:mixed, end_time:mixed, max_capacity:int, booked_count:int, utilization:float}>
 */
function dashboard_slots_today(int $limit = 6): array
{
    $limit = max(1, min(24, $limit));
    $st = db()->query(
        'SELECT s.start_time, s.end_time,
                COALESCE(s.max_capacity, 0)::int AS max_capacity,
                COALESCE(s.booked_count, 0)::int AS booked_count
         FROM public.service_slots s
         WHERE s.slot_date = CURRENT_DATE
         ORDER BY s.start_time ASC
         LIMIT ' . (int) $limit
    );
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out  = [];
    foreach ($rows as $r) {
        $max = (int) ($r['max_capacity'] ?? 0);
        $bk  = (int) ($r['booked_count'] ?? 0);
        $u   = $max > 0 ? min(100.0, round(100.0 * $bk / $max, 1)) : 0.0;
        $out[] = [
            'start_time'    => $r['start_time'] ?? '',
            'end_time'      => $r['end_time'] ?? '',
            'max_capacity'  => $max,
            'booked_count'  => $bk,
            'utilization'   => $u,
        ];
    }

    return $out;
}

/**
 * Paid transaction revenue: today vs yesterday (for % delta in UI).
 *
 * @return array{today:float, yesterday:float}
 */
function dashboard_txn_revenue_today_yesterday(): array
{
    $row = db()->query(
        "SELECT
            COALESCE(SUM(t.amount) FILTER (
                WHERE t.status = 'paid' AND t.updated_at::date = CURRENT_DATE
            ), 0)::numeric AS t0,
            COALESCE(SUM(t.amount) FILTER (
                WHERE t.status = 'paid' AND t.updated_at::date = CURRENT_DATE - 1
            ), 0)::numeric AS t1
         FROM public.transactions t"
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'today'     => (float) ($row['t0'] ?? 0),
        'yesterday' => (float) ($row['t1'] ?? 0),
    ];
}

/**
 * @return array{all_time:float, count:int}
 */
function dashboard_avg_paid_txn_7d(): array
{
    $row = db()->query(
        "SELECT
            COALESCE(SUM(t.amount) FILTER (WHERE t.status = 'paid'), 0)::numeric AS s,
            COUNT(*) FILTER (WHERE t.status = 'paid')::int AS c
         FROM public.transactions t
         WHERE t.updated_at::date >= CURRENT_DATE - interval '6 days'"
    )->fetch(PDO::FETCH_ASSOC) ?: [];
    $sum = (float) ($row['s'] ?? 0);
    $c   = (int) ($row['c'] ?? 0);

    return [
        'avg'   => $c > 0 ? round($sum / $c, 0) : 0.0,
        'count' => $c,
    ];
}

/**
 * @return array{label:string, class:string}
 */
function dashboard_booking_status_ui(string $s): array
{
    $map = [
        'pending'   => ['label' => 'Pending',   'class' => 'new'],
        'confirmed' => ['label' => 'Confirmed', 'class' => 'progress'],
        'completed' => ['label' => 'Completed', 'class' => 'complete'],
        'paid'      => ['label' => 'Paid',      'class' => 'complete'],
        'unpaid'    => ['label' => 'Unpaid',    'class' => 'progress'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'noshow'],
        'refunded'  => ['label' => 'Refunded',  'class' => 'noshow'],
    ];

    return $map[$s] ?? ['label' => ucfirst($s), 'class' => 'upcoming'];
}

function dashboard_booking_short_id(string $uuid): string
{
    return '#' . strtoupper(substr(str_replace('-', '', $uuid), 0, 8));
}
