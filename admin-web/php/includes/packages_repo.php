<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

const PACKAGE_FEATURES_DELIM = "\n---FEATURES---\n";

function packages_format_description(string $tagline, array $features): string
{
    $tagline = trim($tagline);
    $feat = array_values(array_filter(array_map('trim', $features), static fn ($s) => $s !== ''));
    if ($feat === []) {
        return $tagline;
    }

    return $tagline . PACKAGE_FEATURES_DELIM . implode("\n", $feat);
}

/** @return array{tagline:string, features:string[]} */
function packages_parse_description(?string $desc): array
{
    $desc = $desc ?? '';
    if (str_contains($desc, PACKAGE_FEATURES_DELIM)) {
        [$tagline, $rest] = explode(PACKAGE_FEATURES_DELIM, $desc, 2);
        $features = array_values(array_filter(array_map('trim', explode("\n", $rest)), static fn ($s) => $s !== ''));

        return ['tagline' => trim($tagline), 'features' => $features];
    }

    $t = trim($desc);

    return ['tagline' => $t, 'features' => []];
}

/** @return list<array<string,mixed>> */
function packages_list(?string $search = null): array
{
    $sql = 'SELECT id, name, description, base_price, estimated_duration_min, created_at, updated_at
            FROM public.service_packages';
    $params = [];
    if ($search !== null && $search !== '') {
        $sql .= ' WHERE name ILIKE :q OR COALESCE(description, \'\') ILIKE :q OR CAST(base_price AS TEXT) ILIKE :q';
        $params['q'] = '%' . $search . '%';
    }
    $sql .= ' ORDER BY name ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array<string,mixed>|null */
function packages_get_by_id(string $id): ?array
{
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT id, name, description, base_price, estimated_duration_min, created_at, updated_at
         FROM public.service_packages WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

/** @return array{count:int, avg_price:?float, avg_duration:?float, top_name:?string} */
function packages_summary_stats(): array
{
    $pdo = db();
    $row = $pdo->query(
        'SELECT COUNT(*)::int AS c,
                AVG(base_price)::float AS avg_p,
                AVG(estimated_duration_min)::float AS avg_d
         FROM public.service_packages'
    )->fetch(PDO::FETCH_ASSOC);
    $top = $pdo->query(
        'SELECT p.name, COUNT(b.id)::int AS cnt
         FROM public.service_packages p
         LEFT JOIN public.bookings b ON b.package_id = p.id
         GROUP BY p.id, p.name
         ORDER BY cnt DESC, p.name ASC
         LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);

    return [
        'count' => (int) ($row['c'] ?? 0),
        'avg_price' => isset($row['avg_p']) && $row['avg_p'] !== null ? (float) $row['avg_p'] : null,
        'avg_duration' => isset($row['avg_d']) && $row['avg_d'] !== null ? (float) $row['avg_d'] : null,
        'top_name' => isset($top['name']) ? (string) $top['name'] : null,
    ];
}

function packages_create(string $name, string $description, ?float $basePrice, ?int $durationMin): void
{
    $stmt = db()->prepare(
        'INSERT INTO public.service_packages (name, description, base_price, estimated_duration_min)
         VALUES (:name, :description, :base_price, :duration)'
    );
    $stmt->execute([
        'name' => $name,
        'description' => $description === '' ? null : $description,
        'base_price' => $basePrice,
        'duration' => $durationMin,
    ]);
}

function packages_update(
    string $id,
    string $name,
    string $description,
    ?float $basePrice,
    ?int $durationMin
): bool {
    $stmt = db()->prepare(
        'UPDATE public.service_packages
         SET name = :name, description = :description, base_price = :base_price,
             estimated_duration_min = :duration, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'name' => $name,
        'description' => $description === '' ? null : $description,
        'base_price' => $basePrice,
        'duration' => $durationMin,
    ]);

    return $stmt->rowCount() > 0;
}

/**
 * Count rows in other tables that will be affected when this package is
 * deleted. Used by the admin UI to show an impact-aware confirmation
 * before the operator cascades the delete.
 *
 * @return array{bookings:int,invoices:int,status_history:int,rewards:int}
 */
function packages_related_counts(string $id): array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) {
        return ['bookings' => 0, 'invoices' => 0, 'status_history' => 0, 'rewards' => 0];
    }
    $stmt = db()->prepare(
        "SELECT
            (SELECT COUNT(*) FROM public.bookings WHERE package_id = :id)::int AS bookings,
            (SELECT COUNT(*) FROM public.invoices
              WHERE booking_id IN (SELECT id FROM public.bookings WHERE package_id = :id))::int AS invoices,
            (SELECT COUNT(*) FROM public.booking_status_history
              WHERE booking_id IN (SELECT id FROM public.bookings WHERE package_id = :id))::int AS status_history,
            (SELECT COUNT(*) FROM public.rewards_catalog WHERE free_package_id = :id)::int AS rewards"
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'bookings'       => (int) ($row['bookings']       ?? 0),
        'invoices'       => (int) ($row['invoices']       ?? 0),
        'status_history' => (int) ($row['status_history'] ?? 0),
        'rewards'        => (int) ($row['rewards']        ?? 0),
    ];
}

/**
 * Delete a package AND every record in other tables that depends on it.
 * Wrapped in a transaction so the admin never ends up with half-deleted
 * data if one step trips an unexpected constraint.
 *
 * Depends on migration_cascade_deletes.sql having been applied; without
 * it the explicit DELETE statements below still keep things consistent
 * by cleaning the usual dependents before the package row is removed.
 *
 * @return true|string
 */
function packages_delete(string $id): bool|string
{
    if (!packages_get_by_id($id)) {
        return 'Package not found.';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $bookingIdsStmt = $pdo->prepare('SELECT id, service_slot_id FROM public.bookings WHERE package_id = :id');
        $bookingIdsStmt->execute(['id' => $id]);
        $affectedBookings = $bookingIdsStmt->fetchAll(PDO::FETCH_ASSOC);

        // Free capacity in every slot that held a non-cancelled booking.
        $freeSlot = $pdo->prepare(
            "UPDATE public.service_slots
                SET booked_count = GREATEST(booked_count - 1, 0)
              WHERE id = :sid"
        );
        foreach ($affectedBookings as $b) {
            if (!empty($b['service_slot_id'])) {
                $freeSlot->execute(['sid' => $b['service_slot_id']]);
            }
        }

        // Belt-and-suspenders: delete dependents even if the migration
        // wasn't applied yet. With the migration these become no-ops
        // because the CASCADE already cleared the rows.
        $pdo->prepare(
            'DELETE FROM public.invoices
              WHERE booking_id IN (SELECT id FROM public.bookings WHERE package_id = :id)'
        )->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM public.bookings WHERE package_id = :id')
            ->execute(['id' => $id]);
        $pdo->prepare('UPDATE public.rewards_catalog SET free_package_id = NULL WHERE free_package_id = :id')
            ->execute(['id' => $id]);

        $pdo->prepare('DELETE FROM public.service_packages WHERE id = :id')
            ->execute(['id' => $id]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return 'Could not delete package: ' . $e->getMessage();
    }
}
