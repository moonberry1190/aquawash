<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/slots_repo.php';

const BOOKING_STATUSES = ['pending', 'paid', 'unpaid', 'cancelled', 'refunded'];

/** @return list<array<string,mixed>> */
function bookings_list(?string $search, ?string $statusFilter): array
{
    $sql = 'SELECT b.id, b.user_id, b.vehicle_id, b.package_id, b.service_slot_id, b.booking_status,
                   b.final_price, b.created_at,
                   u.full_name AS user_name, u.email AS user_email,
                   v.plate_number, v.make AS vehicle_make, v.model AS vehicle_model,
                   p.name AS package_name,
                   s.slot_date, s.start_time, s.end_time, s.max_capacity, s.booked_count
            FROM public.bookings b
            LEFT JOIN public.users u ON u.id = b.user_id
            LEFT JOIN public.vehicles v ON v.id = b.vehicle_id
            LEFT JOIN public.service_packages p ON p.id = b.package_id
            LEFT JOIN public.service_slots s ON s.id = b.service_slot_id
            WHERE 1=1';
    $params = [];
    if ($statusFilter !== null && $statusFilter !== '' && in_array($statusFilter, BOOKING_STATUSES, true)) {
        $sql .= ' AND b.booking_status = :st';
        $params['st'] = $statusFilter;
    }
    if ($search !== null && $search !== '') {
        $searchFlex = preg_replace('/\s+/', '%', trim($search)) ?? $search;
        $sql .= ' AND (
            CAST(b.id AS TEXT) ILIKE :q
            OR COALESCE(u.full_name, \'\') ILIKE :q
            OR COALESCE(u.email, \'\') ILIKE :q
            OR COALESCE(v.plate_number, \'\') ILIKE :q
            OR COALESCE(v.make, \'\') ILIKE :q
            OR COALESCE(v.model, \'\') ILIKE :q
            OR CONCAT_WS(\' \', COALESCE(v.make, \'\'), COALESCE(v.model, \'\'), COALESCE(v.plate_number, \'\')) ILIKE :q
            OR CONCAT_WS(\' \', COALESCE(v.make, \'\'), COALESCE(v.model, \'\'), COALESCE(v.plate_number, \'\')) ILIKE :qflex
            OR CONCAT_WS(\' \', COALESCE(v.make, \'\'), COALESCE(v.plate_number, \'\')) ILIKE :qflex
            OR COALESCE(p.name, \'\') ILIKE :q
        )';
        $params['q'] = '%' . $search . '%';
        $params['qflex'] = '%' . $searchFlex . '%';
    }
    $sql .= ' ORDER BY b.created_at DESC NULLS LAST LIMIT 200';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array<string,mixed>|null */
function bookings_get_by_id(string $id): ?array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT b.id, b.user_id, b.vehicle_id, b.package_id, b.service_slot_id, b.booking_status,
                b.final_price, b.created_at,
                u.full_name AS user_name, u.email AS user_email,
                v.plate_number, v.make AS vehicle_make, v.model AS vehicle_model, v.user_id AS vehicle_owner_id
         FROM public.bookings b
         LEFT JOIN public.users u ON u.id = b.user_id
         LEFT JOIN public.vehicles v ON v.id = b.vehicle_id
         WHERE b.id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function bookings_update(
    string $id,
    string $status,
    ?float $finalPrice,
    ?string $packageId,
    ?string $serviceSlotId,
    ?string $vehicleId
): bool {
    if (!in_array($status, BOOKING_STATUSES, true)) {
        return false;
    }
    $b = bookings_get_by_id($id);
    if (!$b) {
        return false;
    }

    $pkg = $packageId !== null && $packageId !== '' ? $packageId : null;
    $slot = $serviceSlotId !== null && $serviceSlotId !== '' ? $serviceSlotId : null;
    $veh = $vehicleId !== null && $vehicleId !== '' ? $vehicleId : null;

    if ($veh !== null) {
        $chk = db()->prepare('SELECT user_id FROM public.vehicles WHERE id = :id LIMIT 1');
        $chk->execute(['id' => $veh]);
        $vuser = $chk->fetchColumn();
        if ($vuser === false) {
            return false;
        }
        if (!empty($b['user_id']) && (string) $vuser !== (string) $b['user_id']) {
            return false;
        }
    }

    $stmt = db()->prepare(
        'UPDATE public.bookings SET
            booking_status = :st,
            final_price = :fp,
            package_id = :pkg,
            service_slot_id = :slot,
            vehicle_id = :veh
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'st' => $status,
        'fp' => $finalPrice,
        'pkg' => $pkg,
        'slot' => $slot,
        'veh' => $veh,
    ]);

    return true;
}

/**
 * Count rows in other tables that will be removed alongside this booking.
 *
 * @return array{invoices:int,status_history:int}
 */
function bookings_related_counts(string $id): array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) {
        return ['invoices' => 0, 'status_history' => 0];
    }
    $stmt = db()->prepare(
        'SELECT
            (SELECT COUNT(*) FROM public.invoices                WHERE booking_id = :id)::int AS invoices,
            (SELECT COUNT(*) FROM public.booking_status_history  WHERE booking_id = :id)::int AS status_history'
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'invoices'       => (int) ($row['invoices']       ?? 0),
        'status_history' => (int) ($row['status_history'] ?? 0),
    ];
}

/**
 * Delete a booking AND the rows that depend on it (its invoice and
 * status-history entries). Atomic; safe whether or not the migration
 * has been applied.
 *
 * Also decrements the slot's booked_count so capacity stays honest.
 *
 * @return true|string
 */
function bookings_delete(string $id): bool|string
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT service_slot_id, booking_status FROM public.bookings WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return 'Booking not found.';
    }

    $pdo->beginTransaction();
    try {
        if (!empty($row['service_slot_id']) && (string) ($row['booking_status'] ?? '') !== 'cancelled') {
            $pdo->prepare(
                'UPDATE public.service_slots
                    SET booked_count = GREATEST(booked_count - 1, 0)
                  WHERE id = :sid'
            )->execute(['sid' => $row['service_slot_id']]);
        }

        $pdo->prepare('DELETE FROM public.invoices               WHERE booking_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM public.booking_status_history WHERE booking_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM public.bookings               WHERE id = :id')->execute(['id' => $id]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return 'Could not delete booking: ' . $e->getMessage();
    }
}

/** @return list<array{id:string,name:string}> */
function bookings_packages_options(): array
{
    $stmt = db()->query('SELECT id, name FROM public.service_packages ORDER BY name ASC');

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** @return list<array{id:string,label:string}> */
function bookings_slots_options(): array
{
    $stmt = db()->query(
        'SELECT id, slot_date, start_time, end_time, max_capacity, booked_count
         FROM public.service_slots
         ORDER BY slot_date DESC, start_time ASC
         LIMIT 500'
    );
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = (string) $r['slot_date'];
        $st = substr((string) $r['start_time'], 0, 5);
        $en = substr((string) $r['end_time'], 0, 5);
        $out[] = [
            'id' => (string) $r['id'],
            'label' => $d . ' ' . $st . '–' . $en . ' (' . (int) $r['booked_count'] . '/' . (int) $r['max_capacity'] . ')',
        ];
    }

    return $out;
}

/** @return list<array{id:string,label:string,user_id:?string}> */
function bookings_vehicles_options(): array
{
    $stmt = db()->query(
        'SELECT v.id, v.plate_number, v.make, v.model, v.user_id
         FROM public.vehicles v
         ORDER BY v.plate_number ASC NULLS LAST
         LIMIT 1000'
    );
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $label = trim(implode(' ', array_filter([(string) ($r['make'] ?? ''), (string) ($r['model'] ?? ''), (string) ($r['plate_number'] ?? '')])));
        $out[] = [
            'id' => (string) $r['id'],
            'label' => $label !== '' ? $label : (string) $r['id'],
            'user_id' => $r['user_id'] !== null ? (string) $r['user_id'] : null,
        ];
    }

    return $out;
}

/** @return array{pending:int,confirmed:int,completed:int,cancelled:int,total_today:int} */
function bookings_stats_today(): array
{
    $sql = "SELECT
        COUNT(*) FILTER (WHERE booking_status = 'pending')::int AS p,
        COUNT(*) FILTER (WHERE booking_status = 'confirmed')::int AS c,
        COUNT(*) FILTER (WHERE booking_status = 'completed')::int AS d,
        COUNT(*) FILTER (WHERE booking_status = 'cancelled')::int AS x,
        COUNT(*)::int AS t
        FROM public.bookings
        WHERE created_at::date = CURRENT_DATE";
    $row = db()->query($sql)->fetch(PDO::FETCH_ASSOC);

    return [
        'pending' => (int) ($row['p'] ?? 0),
        'confirmed' => (int) ($row['c'] ?? 0),
        'completed' => (int) ($row['d'] ?? 0),
        'cancelled' => (int) ($row['x'] ?? 0),
        'total_today' => (int) ($row['t'] ?? 0),
    ];
}

/** @return list<array<string,mixed>> */
function bookings_slots_for_date(string $dateYmd): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
        return [];
    }
    slots_materialize_defaults_for_date($dateYmd);
    $stmt = db()->prepare(
        'SELECT s.id, s.start_time, s.end_time, s.max_capacity, s.booked_count,
                (SELECT COUNT(*)::int FROM public.bookings b
                 WHERE b.service_slot_id = s.id
                 AND COALESCE(b.booking_status, \'\') <> \'cancelled\') AS live_booked
         FROM public.service_slots s
         WHERE s.slot_date = CAST(:d AS date)
         ORDER BY s.start_time ASC'
    );
    $stmt->execute(['d' => $dateYmd]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
