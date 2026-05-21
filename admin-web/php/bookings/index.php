<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/bookings_repo.php';
require_once __DIR__ . '/../../api/_lib/wash_progress.php';

require_admin();

function bookings_redirect_preserve(): void
{
    $qs = [];
    if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
        $qs['q'] = trim((string) $_GET['q']);
    }
    if (isset($_GET['status']) && (string) $_GET['status'] !== '') {
        $qs['status'] = (string) $_GET['status'];
    }
    if (isset($_GET['slot_date']) && (string) $_GET['slot_date'] !== '') {
        $qs['slot_date'] = (string) $_GET['slot_date'];
    }
    $suffix = $qs === [] ? '' : ('?' . http_build_query($qs));
    header('Location: ' . admin_php_href_prefix() . 'bookings/index.php' . $suffix);
    exit;
}

function booking_short_id(string $uuid): string
{
    return '#' . strtoupper(substr(str_replace('-', '', $uuid), 0, 8));
}

function booking_status_ui(string $s): array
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

/**
 * Render the inline wash-progress mini-card used in the booking history
 * table. Returns "—" for non-paid rows so admins can spot at a glance
 * which cars are actively being washed.
 */
function booking_wash_progress_html(?string $slotDate, ?string $startTime, ?string $endTime, string $status): string
{
    $p = wash_progress_for($slotDate, $startTime, $endTime, $status);
    if ($p === null) {
        return '<span style="color:#94a3b8; font-weight:700;">—</span>';
    }

    $pct       = (int) round(((float) $p['progress']) * 100);
    $stage     = htmlspecialchars((string) $p['stage_label'], ENT_QUOTES, 'UTF-8');
    $isDone    = (bool) ($p['is_complete'] ?? false);
    $isSched   = ($p['stage'] ?? '') === 'scheduled';
    $color     = $isDone ? '#22c55e' : ($isSched ? '#94a3b8' : '#0a84ff');
    $bg        = $isDone ? 'rgba(34,197,94,.12)' : ($isSched ? 'rgba(148,163,184,.18)' : 'rgba(10,132,255,.12)');

    $hint = '';
    if ($isSched) {
        $secs = (int) ($p['starts_in_seconds'] ?? 0);
        $hint = 'Starts ' . wash_progress_format_relative($secs);
    } elseif ($isDone) {
        $hint = 'Wash complete';
    } else {
        $remaining = (int) ($p['current_stage_remaining_seconds'] ?? 0);
        $hint = 'Next stage in ' . wash_progress_format_clock($remaining);
    }
    $hint = htmlspecialchars($hint, ENT_QUOTES, 'UTF-8');

    $bar = '<div style="height:6px;border-radius:99px;background:rgba(148,163,184,.2);overflow:hidden;margin-top:4px;">'
         . '<div style="height:6px;width:' . $pct . '%;background:' . $color . ';border-radius:99px;"></div></div>';

    return '<div style="min-width:160px;">'
         . '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-weight:800;font-size:11.5px;color:' . $color . ';background:' . $bg . ';">' . $stage . '</span>'
         . $bar
         . '<div style="font-size:11px;color:#64748b;margin-top:3px;font-weight:700;">' . $hint . '</div>'
         . '</div>';
}

function wash_progress_format_clock(int $seconds): string
{
    $s = max(0, $seconds);
    $m = intdiv($s, 60);
    $r = $s % 60;
    return sprintf('%02d:%02d', $m, $r);
}

function wash_progress_format_relative(int $seconds): string
{
    if ($seconds <= 0) return 'now';
    if ($seconds < 60) return 'in ' . $seconds . 's';
    $m = intdiv($seconds, 60);
    if ($m < 60) return 'in ' . $m . 'm';
    $h = intdiv($m, 60);
    $r = $m % 60;
    return $r === 0 ? 'in ' . $h . 'h' : 'in ' . $h . 'h ' . $r . 'm';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token.');
        bookings_redirect_preserve();
    }

    $q = isset($_POST['search_q']) ? trim((string) $_POST['search_q']) : '';
    $st = isset($_POST['status_q']) ? trim((string) $_POST['status_q']) : '';
    $sd = isset($_POST['slot_date_q']) ? trim((string) $_POST['slot_date_q']) : '';
    $build = [];
    if ($q !== '') {
        $build['q'] = $q;
    }
    if ($st !== '') {
        $build['status'] = $st;
    }
    if ($sd !== '') {
        $build['slot_date'] = $sd;
    }
    $suffix = $build === [] ? '' : ('?' . http_build_query($build));

    $action = (string) ($_POST['_action'] ?? '');

    try {
        if ($action === 'delete') {
            $id = (string) ($_POST['id'] ?? '');
            $result = bookings_delete($id);
            if ($result === true) {
                admin_flash_set('ok', 'Booking deleted.');
            } else {
                admin_flash_set('error', $result);
            }
            header('Location: ' . admin_php_href_prefix() . 'bookings/index.php' . $suffix);
            exit;
        }

        if ($action === 'update') {
            $id = (string) ($_POST['id'] ?? '');
            $status = (string) ($_POST['booking_status'] ?? '');
            $priceRaw = trim((string) ($_POST['final_price'] ?? ''));
            $finalPrice = $priceRaw === '' ? null : (float) $priceRaw;
            if ($finalPrice !== null && $finalPrice < 0) {
                admin_flash_set('error', 'Price cannot be negative.');
                header('Location: ' . admin_php_href_prefix() . 'bookings/index.php' . $suffix);
                exit;
            }
            $pkg = (string) ($_POST['package_id'] ?? '');
            $slot = (string) ($_POST['service_slot_id'] ?? '');
            $veh = (string) ($_POST['vehicle_id'] ?? '');

            if (!bookings_get_by_id($id)) {
                admin_flash_set('error', 'Booking not found.');
            } elseif (!bookings_update($id, $status, $finalPrice, $pkg, $slot, $veh)) {
                admin_flash_set('error', 'Could not update. Ensure the vehicle belongs to the customer.');
            } else {
                admin_flash_set('ok', 'Booking updated.');
            }
        }
    } catch (PDOException $e) {
        admin_flash_set('error', 'Database error. Please try again.');
    }

    header('Location: ' . admin_php_href_prefix() . 'bookings/index.php' . $suffix);
    exit;
}

$searchQ = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$statusFilter = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$slotDate = isset($_GET['slot_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['slot_date'])
    ? (string) $_GET['slot_date']
    : date('Y-m-d');

$rows = bookings_list($searchQ === '' ? null : $searchQ, $statusFilter === '' ? null : $statusFilter);
$stats = bookings_stats_today();
$todaySlots = bookings_slots_for_date($slotDate);
$flash = admin_flash_take();

$pkgOpts = bookings_packages_options();
$slotOpts = bookings_slots_options();
$vehOpts = bookings_vehicles_options();

$pageTitle = 'Bookings — Aqua Car Wash Admin';
$activeNav = 'bookings';
$topbarTitle = 'Bookings';
$searchPlaceholder = 'Search booking ID, customer, car, package...';
$adminExtraCss = [admin_php_href_prefix() . 'assets/bookings_module.css'];
$adminScriptSrcs = [admin_php_href_prefix() . 'assets/bookings.js'];

$csrf = admin_csrf_token();
$adminStatic = htmlspecialchars(admin_static_base_url(), ENT_QUOTES, 'UTF-8');
$iconBooking = $adminStatic . 'assets/icon_package.png';

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="bookings-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert"><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Daily Bookings</div>
            <div class="p">View and manage bookings. New bookings are created by customers in the app; use this screen to update status, slot, package, or price.</div>
          </div>
          <div class="filters">
            <form method="get" class="filters" style="flex-wrap:wrap; gap:10px;">
              <input type="hidden" name="slot_date" value="<?= htmlspecialchars($slotDate, ENT_QUOTES, 'UTF-8') ?>" />
              <?php if ($searchQ !== '') : ?>
                <input type="hidden" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" />
              <?php endif; ?>
              <label class="pill" style="margin:0;"><span style="font-weight:800;">Status</span>
                <select name="status" onchange="this.form.submit()" style="border:0;background:transparent;font-weight:700;color:inherit;">
                  <option value="" <?= $statusFilter === '' ? ' selected' : '' ?>>All</option>
                  <?php foreach (BOOKING_STATUSES as $bs) : ?>
                    <option value="<?= htmlspecialchars($bs, ENT_QUOTES, 'UTF-8') ?>" <?= $statusFilter === $bs ? ' selected' : '' ?>><?= htmlspecialchars(ucfirst($bs), ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            </form>
            <form method="get" class="search-get">
              <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="7"></circle>
                <path d="M21 21l-4.3-4.3"></path>
              </svg>
              <input type="search" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search booking ID, customer, car, package..." />
              <?php if ($statusFilter !== '') : ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>" />
              <?php endif; ?>
              <input type="hidden" name="slot_date" value="<?= htmlspecialchars($slotDate, ENT_QUOTES, 'UTF-8') ?>" />
              <button type="submit" class="btn secondary" style="margin-left:8px;">Search</button>
            </form>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="bookings-layout">
          <div class="card block">
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
              <img src="<?= $iconBooking ?>" alt="" style="width:26px;height:26px;" loading="lazy" />
              <h2 style="margin:0;">Slots overview</h2>
              <form method="get" style="margin-left:auto; display:flex; align-items:center; gap:8px;">
                <label style="font-size:12px; color:var(--muted); font-weight:800;">Date</label>
                <input type="date" name="slot_date" value="<?= htmlspecialchars($slotDate, ENT_QUOTES, 'UTF-8') ?>" />
                <?php if ($searchQ !== '') : ?><input type="hidden" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" /><?php endif; ?>
                <?php if ($statusFilter !== '') : ?><input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>" /><?php endif; ?>
                <button type="submit" class="btn secondary">Go</button>
              </form>
            </div>

            <div class="kpis">
              <div class="kpi">
                <div class="t">New (pending)</div>
                <div class="v"><?= (int) $stats['pending'] ?></div>
                <div class="d">Created today</div>
              </div>
              <div class="kpi">
                <div class="t">Confirmed</div>
                <div class="v"><?= (int) $stats['confirmed'] ?></div>
                <div class="d">Created today</div>
              </div>
              <div class="kpi">
                <div class="t">Completed</div>
                <div class="v"><?= (int) $stats['completed'] ?></div>
                <div class="d">Created today</div>
              </div>
            </div>

            <div class="sub" style="margin-top:14px; font-weight:900;">Slots on <?= htmlspecialchars($slotDate, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="slotlist">
              <?php if ($todaySlots === []) : ?>
                <div class="slotrow"><div class="muted">No slots for this date. Add slots in the Slots section.</div></div>
              <?php else : ?>
                <?php foreach ($todaySlots as $sl) : ?>
                  <?php
                  $max = (int) ($sl['max_capacity'] ?? 1);
                  $live = (int) ($sl['live_booked'] ?? $sl['booked_count'] ?? 0);
                  $pct = $max > 0 ? min(100, (int) round(($live / $max) * 100)) : 0;
                  $st = substr((string) $sl['start_time'], 0, 5);
                  $en = substr((string) $sl['end_time'], 0, 5);
                  ?>
                  <div class="slotrow">
                    <div>
                      <div class="time"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars($en, ENT_QUOTES, 'UTF-8') ?></div>
                      <div class="muted">Capacity <?= (int) $max ?> cars</div>
                    </div>
                    <div class="badge"><?= (int) $live ?>/<?= (int) $max ?></div>
                    <div class="bar"><span style="width:<?= $pct ?>%"></span></div>
                    <div style="text-align:right;">
                      <a class="btn secondary" href="<?= htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8') ?>slots/index.php?date=<?= htmlspecialchars(urlencode($slotDate), ENT_QUOTES, 'UTF-8') ?>" style="text-decoration:none;display:inline-block;">Manage slots</a>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>

          </div>

          <div class="card sidecard">
            <h2>Booking summary (today)</h2>
            <p>New vs confirmed vs completed for bookings created today.</p>
            <div class="legend">
              <div class="row">
                <div class="l"><span class="dot"></span> Pending</div>
                <div class="n"><?= (int) $stats['pending'] ?></div>
              </div>
              <div class="row">
                <div class="l"><span class="dot blue"></span> Confirmed</div>
                <div class="n"><?= (int) $stats['confirmed'] ?></div>
              </div>
              <div class="row">
                <div class="l"><span class="dot gray"></span> Completed</div>
                <div class="n"><?= (int) $stats['completed'] ?></div>
              </div>
            </div>
            <div style="margin-top:10px; border-top:1px dashed rgba(100,116,139,.25); padding-top:12px;">
              <div style="font-weight:900; font-size:16px;"><?= (int) $stats['total_today'] ?> <span style="color:#64748b; font-weight:800; font-size:13px;">bookings created today</span></div>
            </div>

            <div class="mini-table" style="margin-top:14px;">
              <div style="font-weight:900; font-size:14px; margin-bottom:8px;">Latest</div>
              <?php foreach (array_slice($rows, 0, 4) as $r) : ?>
                <?php $u = booking_status_ui((string) ($r['booking_status'] ?? 'pending')); ?>
                <div class="mini-row">
                  <div class="id"><?= htmlspecialchars(booking_short_id((string) $r['id']), ENT_QUOTES, 'UTF-8') ?></div>
                  <div>
                    <div style="font-weight:900;"><?= htmlspecialchars((string) ($r['user_name'] ?? $r['user_email'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></div>
                    <div style="color:#64748b; font-size:12px;"><?= htmlspecialchars((string) ($r['plate_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                  </div>
                  <div style="color:#64748b;"><?= htmlspecialchars((string) ($r['package_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></div>
                  <div><span class="status <?= htmlspecialchars($u['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($u['label'], ENT_QUOTES, 'UTF-8') ?></span></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </section>

        <div style="height:14px"></div>

        <section class="card block bookings-history-card">
          <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
            <h2 style="margin:0;">Booking history</h2>
          </div>

          <table class="table">
            <thead>
              <tr>
                <th style="width:11%">ID</th>
                <th>Customer</th>
                <th>Car</th>
                <th>Package</th>
                <th>Slot</th>
                <th style="width:12%">Status</th>
                <th style="width:14%">Wash progress</th>
                <th style="width:13%; text-align:right;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($rows === []) : ?>
                <tr>
                  <td colspan="8" style="text-align:center; color:#64748b;">No bookings match your filters.</td>
                </tr>
              <?php else : ?>
                <?php foreach ($rows as $r) : ?>
                  <?php
                  $ui = booking_status_ui((string) ($r['booking_status'] ?? 'pending'));
                  $cust = trim((string) ($r['user_name'] ?? '')) !== '' ? (string) $r['user_name'] : (string) ($r['user_email'] ?? '—');
                  $car = trim(implode(' ', array_filter([(string) ($r['vehicle_make'] ?? ''), (string) ($r['vehicle_model'] ?? ''), (string) ($r['plate_number'] ?? '')])));
                  if ($car === '') {
                      $car = '—';
                  }
                  $slotLabel = '—';
                  if (!empty($r['slot_date'])) {
                      $slotLabel = (string) $r['slot_date'] . ' ' . substr((string) ($r['start_time'] ?? ''), 0, 5) . '–' . substr((string) ($r['end_time'] ?? ''), 0, 5);
                  }
                  $editPayload = [
                      'id' => $r['id'],
                      'booking_status' => $r['booking_status'],
                      'final_price' => $r['final_price'],
                      'package_id' => $r['package_id'],
                      'service_slot_id' => $r['service_slot_id'],
                      'vehicle_id' => $r['vehicle_id'],
                      'customer_label' => $cust . (isset($r['user_email']) ? ' · ' . (string) $r['user_email'] : ''),
                  ];
                  $editJson = htmlspecialchars(json_encode($editPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                  $impact = bookings_related_counts((string) $r['id']);
                  $impactJson = htmlspecialchars(json_encode($impact, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                  ?>
                  <tr>
                    <td><b><?= htmlspecialchars(booking_short_id((string) $r['id']), ENT_QUOTES, 'UTF-8') ?></b></td>
                    <td><?= htmlspecialchars($cust, ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($car, ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) ($r['package_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="font-size:12px;"><?= htmlspecialchars($slotLabel, ENT_QUOTES, 'UTF-8') ?></td>
                    <td><span class="status <?= htmlspecialchars($ui['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($ui['label'], ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td><?= booking_wash_progress_html(
                            $r['slot_date']  !== null ? (string) $r['slot_date']  : null,
                            $r['start_time'] !== null ? (string) $r['start_time'] : null,
                            $r['end_time']   !== null ? (string) $r['end_time']   : null,
                            (string) ($r['booking_status'] ?? 'pending'),
                        ) ?></td>
                    <td style="text-align:right;">
                      <button type="button" class="btn secondary" data-edit-booking="<?= $editJson ?>">Edit</button>
                      <button type="button" class="btn danger" data-delete-booking="<?= htmlspecialchars((string) $r['id'], ENT_QUOTES, 'UTF-8') ?>" data-delete-label="<?= htmlspecialchars(booking_short_id((string) $r['id']), ENT_QUOTES, 'UTF-8') ?>" data-delete-impact="<?= $impactJson ?>">Delete</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </section>

        <div class="bookings-footer">© Aqua Car Wash • Bookings</div>
      </div>

      <form id="deleteBookingForm" method="post" style="display:none;">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="_action" value="delete" />
        <input type="hidden" name="search_q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="status_q" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="slot_date_q" value="<?= htmlspecialchars($slotDate, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="id" id="deleteBookingId" value="" />
      </form>

      <div class="modal-overlay bookings-modal" id="bookingsModalOverlay" aria-hidden="true">
        <div class="modal" role="dialog" aria-modal="true">
          <div class="modal-head">
            <div class="h">Edit booking</div>
            <button class="iconbtn" type="button" data-close-modal aria-label="Close">×</button>
          </div>
          <form class="form" method="post" action="" id="bookingEditForm">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="_action" value="update" />
            <input type="hidden" name="id" id="bkId" value="" />
            <input type="hidden" name="search_q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="status_q" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="slot_date_q" value="<?= htmlspecialchars($slotDate, ENT_QUOTES, 'UTF-8') ?>" />

            <div class="field full">
              <label>Customer</label>
              <p id="bkCustomerDisplay" style="margin:0; font-weight:700;">—</p>
            </div>

            <div class="field">
              <label for="bkStatus">Status *</label>
              <select name="booking_status" id="bkStatus" required>
                <?php foreach (BOOKING_STATUSES as $bs) : ?>
                  <option value="<?= htmlspecialchars($bs, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($bs), ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field">
              <label for="bkPrice">Final price ($)</label>
              <input type="number" name="final_price" id="bkPrice" step="0.01" min="0" />
            </div>

            <div class="field full">
              <label for="bkPackage">Package</label>
              <select name="package_id" id="bkPackage">
                <option value="">— None —</option>
                <?php foreach ($pkgOpts as $p) : ?>
                  <option value="<?= htmlspecialchars((string) $p['id'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $p['name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field full">
              <label for="bkSlot">Service slot</label>
              <select name="service_slot_id" id="bkSlot">
                <option value="">— None —</option>
                <?php foreach ($slotOpts as $s) : ?>
                  <option value="<?= htmlspecialchars($s['id'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($s['label'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field full">
              <label for="bkVehicle">Vehicle</label>
              <select name="vehicle_id" id="bkVehicle">
                <option value="">— None —</option>
                <?php foreach ($vehOpts as $v) : ?>
                  <option value="<?= htmlspecialchars($v['id'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($v['label'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </form>
          <div class="modal-foot">
            <button type="button" class="btn secondary" data-close-modal>Cancel</button>
            <button type="submit" class="btn" form="bookingEditForm">Save</button>
          </div>
        </div>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
