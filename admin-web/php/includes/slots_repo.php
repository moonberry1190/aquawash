<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function slots_day_of_week(string $dateYmd): ?int
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
        return null;
    }
    $ts = strtotime($dateYmd);
    if ($ts === false) {
        return null;
    }

    return (int) date('w', $ts); // 0=Sun ... 6=Sat
}

function slots_materialize_defaults_for_date(string $dateYmd): void
{
    $dow = slots_day_of_week($dateYmd);
    if ($dow === null) {
        return;
    }

    $tplStmt = db()->prepare(
        'SELECT id, start_time, end_time, max_capacity
         FROM public.slot_templates
         WHERE day_of_week = :dow
         ORDER BY start_time ASC'
    );
    $tplStmt->execute(['dow' => $dow]);
    $templates = $tplStmt->fetchAll(PDO::FETCH_ASSOC);
    if ($templates === []) {
        return;
    }

    // Insert each template time for this calendar day if that row is missing.
    // (We used to skip entirely when *any* slot existed for the date, which
    // blocked new admin templates from ever appearing for today/tomorrow.)
    $ins = db()->prepare(
        'INSERT INTO public.service_slots (slot_template_id, slot_date, start_time, end_time, max_capacity, booked_count)
         SELECT :tid, CAST(:d AS date), CAST(:st AS time), CAST(:en AS time), :mc, 0
         WHERE NOT EXISTS (
           SELECT 1
           FROM public.service_slots s
           WHERE s.slot_date = CAST(:d AS date)
             AND s.start_time = CAST(:st AS time)
             AND s.end_time = CAST(:en AS time)
         )'
    );

    foreach ($templates as $t) {
        $ins->execute([
            'tid' => (string) $t['id'],
            'd' => $dateYmd,
            'st' => (string) $t['start_time'],
            'en' => (string) $t['end_time'],
            'mc' => (int) $t['max_capacity'],
        ]);
    }
}

function slots_upsert_weekday_defaults(string $startTime, string $endTime, int $maxCapacity): void
{
    $select = db()->prepare(
        'SELECT id
         FROM public.slot_templates
         WHERE day_of_week = :dow
           AND start_time = CAST(:st AS time)
           AND end_time = CAST(:en AS time)
         LIMIT 1'
    );
    $update = db()->prepare('UPDATE public.slot_templates SET max_capacity = :mc WHERE id = :id');
    $insert = db()->prepare(
        'INSERT INTO public.slot_templates (day_of_week, start_time, end_time, max_capacity)
         VALUES (:dow, CAST(:st AS time), CAST(:en AS time), :mc)'
    );

    for ($dow = 1; $dow <= 5; $dow++) {
        $select->execute([
            'dow' => $dow,
            'st' => $startTime,
            'en' => $endTime,
        ]);
        $id = $select->fetchColumn();
        if ($id !== false) {
            $update->execute([
                'id' => (string) $id,
                'mc' => $maxCapacity,
            ]);
            continue;
        }
        $insert->execute([
            'dow' => $dow,
            'st' => $startTime,
            'en' => $endTime,
            'mc' => $maxCapacity,
        ]);
    }
}

/** @return list<array<string,mixed>> */
function slots_list_for_date(string $dateYmd): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
        return [];
    }
    slots_materialize_defaults_for_date($dateYmd);
    $stmt = db()->prepare(
        'SELECT s.id, s.slot_date, s.start_time, s.end_time, s.max_capacity, s.booked_count, s.slot_template_id,
                (SELECT COUNT(*)::int FROM public.bookings b
                 WHERE b.service_slot_id = s.id
                 AND COALESCE(b.booking_status, \'\') = \'paid\') AS live_booked
         FROM public.service_slots s
         WHERE s.slot_date = CAST(:d AS date)
           AND s.slot_template_id IS NOT NULL
           AND EXISTS (
             SELECT 1
             FROM public.slot_templates t
             WHERE t.id = s.slot_template_id
           )
         ORDER BY s.start_time ASC'
    );
    $stmt->execute(['d' => $dateYmd]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array<string,mixed>|null */
function slots_get_by_id(string $id): ?array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT s.id, s.slot_date, s.start_time, s.end_time, s.max_capacity, s.booked_count, s.slot_template_id,
                (SELECT COUNT(*)::int FROM public.bookings b
                 WHERE b.service_slot_id = s.id
                 AND COALESCE(b.booking_status, \'\') = \'paid\') AS live_booked
         FROM public.service_slots s
         WHERE s.id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function slots_create(string $dateYmd, string $startTime, string $endTime, int $maxCapacity, ?string $templateId): void
{
    $tid = $templateId !== null && $templateId !== '' ? $templateId : null;
    $stmt = db()->prepare(
        'INSERT INTO public.service_slots (slot_date, start_time, end_time, max_capacity, booked_count, slot_template_id)
         VALUES (CAST(:d AS date), CAST(:st AS time), CAST(:en AS time), :mc, 0, :tid)'
    );
    $stmt->execute([
        'd' => $dateYmd,
        'st' => $startTime,
        'en' => $endTime,
        'mc' => $maxCapacity,
        'tid' => $tid,
    ]);
}

function slots_update(
    string $id,
    string $dateYmd,
    string $startTime,
    string $endTime,
    int $maxCapacity,
    ?string $templateId
): bool|string {
    $slot = slots_get_by_id($id);
    if (!$slot) {
        return 'Slot not found.';
    }
    $live = (int) ($slot['live_booked'] ?? $slot['booked_count'] ?? 0);
    if ($maxCapacity < $live) {
        return 'Max cars cannot be less than current bookings (' . $live . ').';
    }
    $tid = $templateId !== null && $templateId !== '' ? $templateId : null;
    try {
        $stmt = db()->prepare(
            'UPDATE public.service_slots SET
                slot_date = CAST(:d AS date),
                start_time = CAST(:st AS time),
                end_time = CAST(:en AS time),
                max_capacity = :mc,
                slot_template_id = :tid
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'd' => $dateYmd,
            'st' => $startTime,
            'en' => $endTime,
            'mc' => $maxCapacity,
            'tid' => $tid,
        ]);

        return true;
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'unique') || str_contains($e->getMessage(), 'duplicate')) {
            return 'A slot already exists for this date and time range.';
        }
        throw $e;
    }
}

/**
 * Count rows in other tables that will be removed when this slot is
 * deleted (bookings in the slot, their invoices, booking history and
 * any AI recommendations / discount offers tied to the slot).
 *
 * @return array{bookings:int,invoices:int,status_history:int,ai_recommendations:int,discount_offers:int}
 */
function slots_related_counts(string $id): array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) {
        return ['bookings' => 0, 'invoices' => 0, 'status_history' => 0, 'ai_recommendations' => 0, 'discount_offers' => 0];
    }
    $stmt = db()->prepare(
        "SELECT
            (SELECT COUNT(*) FROM public.bookings WHERE service_slot_id = :id)::int AS bookings,
            (SELECT COUNT(*) FROM public.invoices
              WHERE booking_id IN (SELECT id FROM public.bookings WHERE service_slot_id = :id))::int AS invoices,
            (SELECT COUNT(*) FROM public.booking_status_history
              WHERE booking_id IN (SELECT id FROM public.bookings WHERE service_slot_id = :id))::int AS status_history,
            (SELECT COUNT(*) FROM public.ai_recommendations WHERE service_slot_id = :id)::int AS ai_recommendations,
            (SELECT COUNT(*) FROM public.discount_offers     WHERE service_slot_id = :id)::int AS discount_offers"
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'bookings'           => (int) ($row['bookings']           ?? 0),
        'invoices'           => (int) ($row['invoices']           ?? 0),
        'status_history'     => (int) ($row['status_history']     ?? 0),
        'ai_recommendations' => (int) ($row['ai_recommendations'] ?? 0),
        'discount_offers'    => (int) ($row['discount_offers']    ?? 0),
    ];
}

/**
 * Delete a slot AND every record that depends on it, atomically.
 * Safe whether or not migration_cascade_deletes.sql has been applied:
 * we clean dependents explicitly first.
 *
 * @return true|string
 */
function slots_delete(string $id): bool|string
{
    if (!slots_get_by_id($id)) {
        return 'Slot not found.';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'DELETE FROM public.invoices
              WHERE booking_id IN (SELECT id FROM public.bookings WHERE service_slot_id = :id)'
        )->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM public.bookings           WHERE service_slot_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM public.ai_recommendations WHERE service_slot_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM public.discount_offers    WHERE service_slot_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM public.service_slots      WHERE id = :id')->execute(['id' => $id]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return 'Could not delete slot: ' . $e->getMessage();
    }
}

/** @return array{total_slots:int,total_capacity:int,total_booked:int} */
function slots_summary_for_date(string $dateYmd): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
        return ['total_slots' => 0, 'total_capacity' => 0, 'total_booked' => 0];
    }
    slots_materialize_defaults_for_date($dateYmd);
    $stmt = db()->prepare(
        'SELECT
            COUNT(*)::int AS ns,
            COALESCE(SUM(max_capacity), 0)::int AS cap,
            COALESCE(SUM(booked_count), 0)::int AS bk
         FROM public.service_slots
         WHERE slot_date = CAST(:d AS date)'
    );
    $stmt->execute(['d' => $dateYmd]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);

    return [
        'total_slots' => (int) ($r['ns'] ?? 0),
        'total_capacity' => (int) ($r['cap'] ?? 0),
        'total_booked' => (int) ($r['bk'] ?? 0),
    ];
}

/**
 * Upsert the same (start, end, max_capacity) template across the weekend
 * days (Sat + Sun). Mirrors slots_upsert_weekday_defaults so admin can
 * manage a "weekend schedule" as a single logical row.
 */
function slots_upsert_weekend_defaults(string $startTime, string $endTime, int $maxCapacity): void
{
    $select = db()->prepare(
        'SELECT id
         FROM public.slot_templates
         WHERE day_of_week = :dow
           AND start_time = CAST(:st AS time)
           AND end_time = CAST(:en AS time)
         LIMIT 1'
    );
    $update = db()->prepare('UPDATE public.slot_templates SET max_capacity = :mc WHERE id = :id');
    $insert = db()->prepare(
        'INSERT INTO public.slot_templates (day_of_week, start_time, end_time, max_capacity)
         VALUES (:dow, CAST(:st AS time), CAST(:en AS time), :mc)'
    );

    foreach ([0, 6] as $dow) {
        $select->execute([
            'dow' => $dow,
            'st'  => $startTime,
            'en'  => $endTime,
        ]);
        $id = $select->fetchColumn();
        if ($id !== false) {
            $update->execute([
                'id' => (string) $id,
                'mc' => $maxCapacity,
            ]);
            continue;
        }
        $insert->execute([
            'dow' => $dow,
            'st'  => $startTime,
            'en'  => $endTime,
            'mc'  => $maxCapacity,
        ]);
    }
}

/**
 * Group slot templates into admin-facing buckets:
 *   - 'weekday' : rows where day_of_week in (1..5)
 *   - 'weekend' : rows where day_of_week in (0, 6)
 *   - 'other'   : any dangling rows (unexpected dow / NULL) we want to surface.
 *
 * Within a group, rows with the same (start_time, end_time) collapse into a
 * single summary entry so the admin UI can render one card per time range.
 *
 *   days_count     : how many days in the group cover this time range
 *   days_expected  : 5 for weekday, 2 for weekend
 *   capacity       : the max_capacity if consistent across all days
 *   inconsistent   : true when capacities disagree or days_count < days_expected
 *
 * @return array{
 *   weekday: list<array{start_time:string,end_time:string,capacity:int,days_count:int,days_expected:int,inconsistent:bool}>,
 *   weekend: list<array{start_time:string,end_time:string,capacity:int,days_count:int,days_expected:int,inconsistent:bool}>,
 *   other:   list<array{id:string,day_of_week:?int,start_time:string,end_time:string,max_capacity:int}>
 * }
 */
function slots_list_templates_grouped(): array
{
    $stmt = db()->query(
        'SELECT id, day_of_week, start_time, end_time, max_capacity
         FROM public.slot_templates
         ORDER BY start_time ASC, end_time ASC, day_of_week ASC'
    );

    $buckets = [
        'weekday' => [],
        'weekend' => [],
    ];
    $other = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dow = $r['day_of_week'];
        $st  = substr((string) $r['start_time'], 0, 5);
        $en  = substr((string) $r['end_time'], 0, 5);
        $cap = (int) $r['max_capacity'];

        if ($dow === null) {
            $other[] = [
                'id'           => (string) $r['id'],
                'day_of_week'  => null,
                'start_time'   => $st,
                'end_time'     => $en,
                'max_capacity' => $cap,
            ];
            continue;
        }

        $dowInt = (int) $dow;
        if ($dowInt >= 1 && $dowInt <= 5) {
            $group = 'weekday';
        } elseif ($dowInt === 0 || $dowInt === 6) {
            $group = 'weekend';
        } else {
            $other[] = [
                'id'           => (string) $r['id'],
                'day_of_week'  => $dowInt,
                'start_time'   => $st,
                'end_time'     => $en,
                'max_capacity' => $cap,
            ];
            continue;
        }

        $key = $st . '|' . $en;
        if (!isset($buckets[$group][$key])) {
            $buckets[$group][$key] = [
                'start_time' => $st,
                'end_time'   => $en,
                'caps'       => [],
                'days'       => [],
            ];
        }
        $buckets[$group][$key]['caps'][] = $cap;
        $buckets[$group][$key]['days'][] = $dowInt;
    }

    $finalize = static function (array $rows, int $expected): array {
        $out = [];
        foreach ($rows as $row) {
            $caps = array_unique($row['caps']);
            $count = count($row['days']);
            $cap = $caps[array_key_first($caps)] ?? 0;
            $out[] = [
                'start_time'    => $row['start_time'],
                'end_time'      => $row['end_time'],
                'capacity'      => (int) $cap,
                'days_count'    => $count,
                'days_expected' => $expected,
                'inconsistent'  => count($caps) > 1 || $count < $expected,
            ];
        }

        // Sort by start_time for stable admin rendering.
        usort($out, static fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
        return $out;
    };

    return [
        'weekday' => $finalize($buckets['weekday'], 5),
        'weekend' => $finalize($buckets['weekend'], 2),
        'other'   => $other,
    ];
}

/**
 * Delete every slot_templates row in the given group ('weekday' | 'weekend')
 * whose (start_time, end_time) matches. Rows in the OTHER group (dow NULL /
 * unexpected) are never touched by this helper.
 *
 * Returns the number of rows deleted.
 */
function slots_delete_template_group(string $group, string $startTime, string $endTime): int
{
    if ($group === 'weekday') {
        $days = [1, 2, 3, 4, 5];
    } elseif ($group === 'weekend') {
        $days = [0, 6];
    } else {
        return 0;
    }
    $placeholders = implode(',', array_fill(0, count($days), '?'));
    $params = array_merge($days, [$startTime, $endTime]);
    $pdo = db();

    $pdo->beginTransaction();
    try {
        $templateIdsStmt = $pdo->prepare(
            'SELECT id
             FROM public.slot_templates
             WHERE day_of_week IN (' . $placeholders . ')
               AND start_time = CAST(? AS time)
               AND end_time   = CAST(? AS time)'
        );
        $templateIdsStmt->execute($params);
        $templateIds = $templateIdsStmt->fetchAll(PDO::FETCH_COLUMN);
        $deletedTemplates = count($templateIds);

        // Also remove future slot rows for this recurring window.
        // If a slot only has cancelled bookings, remove those cancelled rows first
        // so the slot can be deleted cleanly.
        $slotSql = 'DELETE FROM public.service_slots s
                     WHERE s.slot_date >= CURRENT_DATE
                       AND EXTRACT(DOW FROM s.slot_date)::int IN (' . $placeholders . ')
                       AND s.start_time = CAST(? AS time)
                       AND s.end_time   = CAST(? AS time)
                       AND NOT EXISTS (
                         SELECT 1 FROM public.bookings b
                         WHERE b.service_slot_id = s.id
                           AND COALESCE(b.booking_status, \'\') <> \'cancelled\'
                       )';
        $cancelledBookingIdsSql = 'SELECT b.id
            FROM public.bookings b
            INNER JOIN public.service_slots s ON s.id = b.service_slot_id
            WHERE s.slot_date >= CURRENT_DATE
              AND EXTRACT(DOW FROM s.slot_date)::int IN (' . $placeholders . ')
              AND s.start_time = CAST(? AS time)
              AND s.end_time   = CAST(? AS time)
              AND COALESCE(b.booking_status, \'\') = \'cancelled\'';
        $pdo->prepare(
            'DELETE FROM public.invoices
             WHERE booking_id IN (' . $cancelledBookingIdsSql . ')'
        )->execute($params);
        $pdo->prepare(
            'DELETE FROM public.bookings
             WHERE id IN (' . $cancelledBookingIdsSql . ')'
        )->execute($params);

        $slotStmt = $pdo->prepare($slotSql);
        $slotStmt->execute($params);

        if ($templateIds !== []) {
            // Detach any remaining historical/booked slots so template rows
            // can always be deleted without FK failures.
            $idPlaceholders = implode(',', array_fill(0, count($templateIds), '?'));
            $pdo->prepare(
                'UPDATE public.service_slots
                 SET slot_template_id = NULL
                 WHERE slot_template_id IN (' . $idPlaceholders . ')'
            )->execute($templateIds);
            $pdo->prepare(
                'DELETE FROM public.slot_templates
                 WHERE id IN (' . $idPlaceholders . ')'
            )->execute($templateIds);
        }

        $pdo->commit();
        return $deletedTemplates;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** @return list<array{id:string,label:string}> */
function slots_template_options(): array
{
    $stmt = db()->query(
        'SELECT id, day_of_week, start_time, end_time, max_capacity FROM public.slot_templates ORDER BY day_of_week NULLS LAST, start_time ASC'
    );
    $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dow = $r['day_of_week'];
        $dlabel = $dow !== null && isset($days[(int) $dow]) ? $days[(int) $dow] : 'Any';
        $st = substr((string) $r['start_time'], 0, 5);
        $en = substr((string) $r['end_time'], 0, 5);
        $out[] = [
            'id' => (string) $r['id'],
            'label' => $dlabel . ' ' . $st . '–' . $en . ' (cap ' . (int) $r['max_capacity'] . ')',
        ];
    }

    return $out;
}
