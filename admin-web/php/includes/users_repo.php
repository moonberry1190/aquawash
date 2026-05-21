<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

/**
 * Admin-side read/write for customer user accounts.
 *
 * Conventions:
 *  - "Customers" = rows in public.users with is_admin = FALSE.
 *  - `is_active` is the manual kill-switch the admin flips.
 *  - `disabled_until` is the auto-rate-limit timestamp set by the mobile
 *    /api/customer/bookings/cancel.php endpoint. When in the future, the
 *    user is locked out; when NULL or in the past, it is effectively clear.
 *
 * Shape of each row returned by users_list / users_get_by_id:
 *  id, full_name, email, phone,
 *  is_active (bool), disabled_until (timestamp | null),
 *  created_at, bookings_count (int), active_bookings_count (int),
 *  vehicles_count (int), loyalty_points (int),
 *  state ('active'|'disabled'|'locked').
 */

/**
 * Derive a simple lifecycle state for a user row. Matches api_user_state()
 * in admin-web/api/_bootstrap.php so the admin UI and the mobile API speak
 * the same language.
 */
function users_row_state(array $row): string
{
    $active = $row['is_active'] ?? true;
    if ($active === false || $active === 'f' || $active === 0 || $active === '0') {
        return 'disabled';
    }
    $until = $row['disabled_until'] ?? null;
    if ($until !== null && $until !== '') {
        $ts = strtotime((string) $until);
        if ($ts !== false && $ts > time()) return 'locked';
    }
    return 'active';
}

/**
 * @return list<array<string,mixed>>
 */
function users_list(?string $search, ?string $stateFilter): array
{
    $sql = "SELECT u.id, u.full_name, u.email, u.phone,
                   u.is_active, u.disabled_until, u.created_at,
                   COALESCE(b.cnt,  0) AS bookings_count,
                   COALESCE(ab.cnt, 0) AS active_bookings_count,
                   COALESCE(v.cnt,  0) AS vehicles_count,
                   COALESCE(lw.current_points, 0) AS loyalty_points
            FROM public.users u
            LEFT JOIN public.loyalty_wallets lw ON lw.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*)::int AS cnt
                FROM public.bookings
                GROUP BY user_id
            ) b ON b.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*)::int AS cnt
                FROM public.bookings
                WHERE booking_status NOT IN ('cancelled','completed')
                GROUP BY user_id
            ) ab ON ab.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*)::int AS cnt
                FROM public.vehicles
                GROUP BY user_id
            ) v ON v.user_id = u.id
            WHERE COALESCE(u.is_admin, FALSE) = FALSE";
    $params = [];

    if ($search !== null && trim($search) !== '') {
        $needle = '%' . strtolower(trim($search)) . '%';
        $sql .= " AND (LOWER(u.full_name) LIKE :q
                       OR LOWER(COALESCE(u.email,'')) LIKE :q
                       OR LOWER(COALESCE(u.phone,'')) LIKE :q
                       OR u.id::text = :id_exact)";
        $params['q'] = $needle;
        $params['id_exact'] = trim($search);
    }

    switch ($stateFilter) {
        case 'active':
            $sql .= " AND u.is_active IS NOT FALSE
                      AND (u.disabled_until IS NULL OR u.disabled_until <= CURRENT_TIMESTAMP)";
            break;
        case 'disabled':
            $sql .= " AND u.is_active IS FALSE";
            break;
        case 'locked':
            $sql .= " AND u.is_active IS NOT FALSE
                      AND u.disabled_until IS NOT NULL
                      AND u.disabled_until > CURRENT_TIMESTAMP";
            break;
        // 'all' or anything else -> no extra filter
    }

    $sql .= ' ORDER BY u.created_at DESC NULLS LAST LIMIT 500';

    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['state'] = users_row_state($r);
    }
    unset($r);
    return $rows;
}

function users_get_by_id(string $id): ?array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) return null;
    $st = db()->prepare(
        'SELECT u.id, u.full_name, u.email, u.phone, u.is_active, u.disabled_until,
                u.is_admin, u.created_at,
                COALESCE(lw.current_points, 0) AS loyalty_points
         FROM public.users u
         LEFT JOIN public.loyalty_wallets lw ON lw.user_id = u.id
         WHERE u.id = :id
         LIMIT 1'
    );
    $st->execute(['id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $row['state'] = users_row_state($row);
    return $row;
}

/**
 * Update the editable profile fields. Returns true on success, or an
 * associative array of field errors on validation failure.
 *
 * @return true|array<string,string>
 */
function users_update_profile(string $id, string $fullName, string $email, string $phone)
{
    $errors = [];

    $fullName = trim($fullName);
    if ($fullName === '')              $errors['full_name'] = 'Full name is required.';
    elseif (mb_strlen($fullName) > 150) $errors['full_name'] = 'Full name is too long.';

    $email = trim(strtolower($email));
    if ($email === '') {
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
        $errors['email'] = 'Enter a valid email.';
    }

    $phone = trim($phone);
    if ($phone !== '' && mb_strlen($phone) > 30) {
        $errors['phone'] = 'Phone number is too long.';
    }

    if ($errors) return $errors;

    // Uniqueness on email (ignore if unchanged).
    $st = db()->prepare(
        'SELECT 1 FROM public.users
         WHERE LOWER(email) = :e AND id <> :id
         LIMIT 1'
    );
    $st->execute(['e' => $email, 'id' => $id]);
    if ($st->fetchColumn()) {
        return ['email' => 'This email is already used by another account.'];
    }

    $st = db()->prepare(
        'UPDATE public.users
            SET full_name = :n, email = :e, phone = :p, updated_at = CURRENT_TIMESTAMP
          WHERE id = :id'
    );
    $st->execute([
        'n'  => $fullName,
        'e'  => $email,
        'p'  => $phone === '' ? null : $phone,
        'id' => $id,
    ]);

    return true;
}

/**
 * Toggle manual enable/disable.
 *  - Disable: is_active = FALSE. Any bearer tokens are revoked so the user
 *    is kicked out of the mobile app on their next request.
 *  - Enable:  is_active = TRUE AND disabled_until = NULL. (Enabling also
 *    clears any live rate-limit lockout, because the admin is deliberately
 *    overruling it.)
 *
 * Refuses to disable a user flagged as is_admin = TRUE.
 *
 * @return true|string  true on success, error string on failure.
 */
function users_set_active(string $id, bool $enable)
{
    $row = users_get_by_id($id);
    if (!$row) return 'User not found.';
    if (($row['is_admin'] ?? false) === true && !$enable) {
        return 'Admin users cannot be disabled here.';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($enable) {
            $pdo->prepare(
                'UPDATE public.users
                    SET is_active = TRUE, disabled_until = NULL,
                        updated_at = CURRENT_TIMESTAMP
                  WHERE id = :id'
            )->execute(['id' => $id]);
        } else {
            $pdo->prepare(
                'UPDATE public.users
                    SET is_active = FALSE,
                        updated_at = CURRENT_TIMESTAMP
                  WHERE id = :id'
            )->execute(['id' => $id]);
            $pdo->prepare(
                'UPDATE public.user_api_tokens
                    SET revoked_at = CURRENT_TIMESTAMP
                  WHERE user_id = :id AND revoked_at IS NULL'
            )->execute(['id' => $id]);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return 'Could not update account state.';
    }
}

/**
 * Count rows in other tables that will be removed when this user is
 * deleted. Used by the admin UI to show an impact-aware confirmation
 * before the operator cascades the delete.
 *
 * @return array{bookings:int,active_bookings:int,vehicles:int,invoices:int,loyalty_wallets:int,loyalty_transactions:int,reward_redemptions:int,auth_accounts:int}
 */
function users_related_counts(string $id): array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $id)) {
        return [
            'bookings' => 0, 'active_bookings' => 0, 'vehicles' => 0,
            'invoices' => 0, 'loyalty_wallets' => 0, 'loyalty_transactions' => 0,
            'reward_redemptions' => 0, 'auth_accounts' => 0,
        ];
    }
    $stmt = db()->prepare(
        "SELECT
            (SELECT COUNT(*) FROM public.bookings             WHERE user_id = :id)::int AS bookings,
            (SELECT COUNT(*) FROM public.bookings             WHERE user_id = :id
                  AND COALESCE(booking_status,'') NOT IN ('cancelled','completed'))::int AS active_bookings,
            (SELECT COUNT(*) FROM public.vehicles             WHERE user_id = :id)::int AS vehicles,
            (SELECT COUNT(*) FROM public.invoices             WHERE user_id = :id
                  OR booking_id IN (SELECT id FROM public.bookings WHERE user_id = :id))::int AS invoices,
            (SELECT COUNT(*) FROM public.loyalty_wallets      WHERE user_id = :id)::int AS loyalty_wallets,
            (SELECT COUNT(*) FROM public.loyalty_transactions WHERE user_id = :id)::int AS loyalty_transactions,
            (SELECT COUNT(*) FROM public.reward_redemptions   WHERE user_id = :id)::int AS reward_redemptions,
            (SELECT COUNT(*) FROM public.user_auth_accounts   WHERE user_id = :id)::int AS auth_accounts"
    );
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'bookings'             => (int) ($row['bookings']             ?? 0),
        'active_bookings'      => (int) ($row['active_bookings']      ?? 0),
        'vehicles'             => (int) ($row['vehicles']             ?? 0),
        'invoices'             => (int) ($row['invoices']             ?? 0),
        'loyalty_wallets'      => (int) ($row['loyalty_wallets']      ?? 0),
        'loyalty_transactions' => (int) ($row['loyalty_transactions'] ?? 0),
        'reward_redemptions'   => (int) ($row['reward_redemptions']   ?? 0),
        'auth_accounts'        => (int) ($row['auth_accounts']        ?? 0),
    ];
}

/**
 * Permanently delete a customer user and every record tied to them.
 *
 * Order matters because not every FK in the schema is ON DELETE CASCADE:
 *   CASCADE from public.users:
 *     user_api_tokens, user_auth_accounts, vehicles, bookings
 *     (-> booking_status_history cascades from bookings), password_reset_tokens
 *   Manual cleanup first:
 *     loyalty_transactions, loyalty_wallets,
 *     reward_redemptions, invoices
 *
 * Also adjusts service_slots.booked_count so slot availability stays honest
 * after we yank the bookings.
 *
 * Safety: refuses to delete admin accounts (is_admin = TRUE).
 *
 * @return true|string  true on success, error string on failure.
 */
function users_hard_delete(string $id)
{
    $row = users_get_by_id($id);
    if (!$row) return 'User not found.';
    if (($row['is_admin'] ?? false) === true) {
        return 'Admin users cannot be deleted here.';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Decrement service_slots.booked_count for this user's live bookings
        // so other customers immediately see the freed capacity.
        $pdo->prepare(
            "UPDATE public.service_slots s
                SET booked_count = GREATEST(s.booked_count - sub.c, 0)
              FROM (
                    SELECT service_slot_id, COUNT(*)::int AS c
                    FROM public.bookings
                    WHERE user_id = :u
                      AND COALESCE(booking_status, '') <> 'cancelled'
                    GROUP BY service_slot_id
              ) sub
             WHERE s.id = sub.service_slot_id"
        )->execute(['u' => $id]);

        // Manual cleanup for non-cascading FKs.
        $pdo->prepare('DELETE FROM public.loyalty_transactions WHERE user_id = :u')
            ->execute(['u' => $id]);
        $pdo->prepare('DELETE FROM public.loyalty_wallets     WHERE user_id = :u')
            ->execute(['u' => $id]);
        $pdo->prepare('DELETE FROM public.reward_redemptions  WHERE user_id = :u')
            ->execute(['u' => $id]);

        // Invoices may reference the user either directly (user_id) or
        // transitively through a booking. Delete both.
        $pdo->prepare('DELETE FROM public.invoices WHERE user_id = :u')
            ->execute(['u' => $id]);
        $pdo->prepare(
            'DELETE FROM public.invoices
              WHERE booking_id IN (SELECT id FROM public.bookings WHERE user_id = :u)'
        )->execute(['u' => $id]);

        // CASCADE from users handles: user_api_tokens, user_auth_accounts,
        // vehicles, bookings (-> booking_status_history), password_reset_tokens.
        $pdo->prepare('DELETE FROM public.users WHERE id = :id')
            ->execute(['id' => $id]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return 'Could not delete user: ' . $e->getMessage();
    }
}
