<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/invoices_repo.php';

require_admin();

function invoice_short_id(string $uuid): string
{
    return strtoupper(substr(str_replace('-', '', $uuid), 0, 8));
}

function invoice_status_ui(string $s): array
{
    $map = [
        'paid'      => ['label' => 'Paid',      'class' => 'complete'],
        'unpaid'    => ['label' => 'Unpaid',    'class' => 'progress'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'noshow'],
        'refunded'  => ['label' => 'Refunded',  'class' => 'noshow'],
    ];
    return $map[$s] ?? ['label' => ucfirst($s), 'class' => 'upcoming'];
}

$searchQ = isset($_GET['q'])      ? trim((string) $_GET['q']) : '';
$status  = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$rows    = invoices_list($status === '' ? null : $status, $searchQ === '' ? null : $searchQ);
$stats   = invoices_stats();
$flash   = admin_flash_take();

$pageTitle         = 'Invoices — Aqua Car Wash Admin';
$activeNav         = 'invoices';
$topbarTitle       = 'Invoices';
$searchPlaceholder = 'Search invoice no, customer, package...';
$adminExtraCss     = [admin_php_href_prefix() . 'assets/bookings_module.css'];
$adminPhp          = htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="bookings-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert"><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Invoices</div>
            <div class="p">PDFs are generated automatically when a booking is paid. Click "PDF" to view or download. All amounts are in PKR.</div>
          </div>
          <div class="filters">
            <form method="get" class="filters" style="flex-wrap:wrap; gap:10px;">
              <label class="pill" style="margin:0;"><span style="font-weight:800;">Status</span>
                <select name="status" onchange="this.form.submit()" style="border:0;background:transparent;font-weight:700;color:inherit;">
                  <option value="" <?= $status === '' ? 'selected' : '' ?>>All</option>
                  <?php foreach (INVOICE_STATUSES as $s) : ?>
                    <option value="<?= htmlspecialchars($s, ENT_QUOTES, 'UTF-8') ?>" <?= $status === $s ? 'selected' : '' ?>><?= htmlspecialchars(ucfirst($s), ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <?php if ($searchQ !== '') : ?>
                <input type="hidden" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" />
              <?php endif; ?>
            </form>
            <form method="get" class="search-get">
              <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="7"></circle>
                <path d="M21 21l-4.3-4.3"></path>
              </svg>
              <input type="search" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= htmlspecialchars($searchPlaceholder, ENT_QUOTES, 'UTF-8') ?>" />
              <?php if ($status !== '') : ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>" />
              <?php endif; ?>
              <button type="submit" class="btn secondary" style="margin-left:8px;">Search</button>
            </form>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="bookings-layout">
          <div class="card block">
            <div class="kpis">
              <div class="kpi">
                <div class="t">Paid invoices</div>
                <div class="v"><?= (int) $stats['paid'] ?></div>
                <div class="d">Rs. <?= number_format((float) $stats['paid_amount'], 0) ?> collected</div>
              </div>
              <div class="kpi">
                <div class="t">Refunded</div>
                <div class="v"><?= (int) $stats['refunded'] ?></div>
                <div class="d">Rs. <?= number_format((float) $stats['refunded_amount'], 0) ?></div>
              </div>
              <div class="kpi">
                <div class="t">Unpaid</div>
                <div class="v"><?= (int) $stats['unpaid'] ?></div>
                <div class="d">Awaiting payment</div>
              </div>
              <div class="kpi">
                <div class="t">Total</div>
                <div class="v"><?= (int) $stats['total'] ?></div>
                <div class="d">All time</div>
              </div>
            </div>
          </div>
        </section>

        <div style="height:14px"></div>

        <section class="card block bookings-history-card">
          <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
            <h2 style="margin:0;">All invoices</h2>
            <div style="color:#64748b; font-size:12px;">Showing latest <?= count($rows) ?></div>
          </div>

          <table class="table">
            <thead>
              <tr>
                <th style="width:14%">Invoice</th>
                <th>Customer</th>
                <th>Package / Slot</th>
                <th>Subtotal</th>
                <th>Tax</th>
                <th>Total</th>
                <th style="width:10%">Status</th>
                <th>Issued</th>
                <th style="text-align:right;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($rows === []) : ?>
                <tr><td colspan="9" style="text-align:center; color:#64748b;">No invoices match your filters.</td></tr>
              <?php else : ?>
                <?php foreach ($rows as $r) : ?>
                  <?php
                  $sui = invoice_status_ui((string) $r['payment_status']);
                  $cust = trim((string) ($r['user_name'] ?? '')) !== ''
                      ? (string) $r['user_name']
                      : (string) ($r['user_email'] ?? '—');
                  $invoiceNo = (string) ($r['invoice_no'] ?? '') !== ''
                      ? (string) $r['invoice_no']
                      : invoice_short_id((string) $r['id']);
                  $slotLabel = '—';
                  if (!empty($r['slot_date'])) {
                      $slotLabel = (string) $r['slot_date'] . ' '
                          . substr((string) ($r['start_time'] ?? ''), 0, 5)
                          . '–' . substr((string) ($r['end_time'] ?? ''), 0, 5);
                  }
                  $when = $r['created_at'] !== null
                      ? date('M j, Y', strtotime((string) $r['created_at']))
                      : '—';
                  ?>
                  <tr>
                    <td><b><?= htmlspecialchars($invoiceNo, ENT_QUOTES, 'UTF-8') ?></b>
                      <div style="color:#64748b; font-size:11px;">Booking <a href="<?= $adminPhp ?>bookings/index.php?q=<?= htmlspecialchars((string) $r['booking_id'], ENT_QUOTES, 'UTF-8') ?>" style="color:inherit;">#<?= htmlspecialchars(invoice_short_id((string) $r['booking_id']), ENT_QUOTES, 'UTF-8') ?></a></div>
                    </td>
                    <td>
                      <div style="font-weight:800;"><?= htmlspecialchars($cust, ENT_QUOTES, 'UTF-8') ?></div>
                      <?php if (!empty($r['user_email'])) : ?>
                        <div style="color:#64748b; font-size:12px;"><?= htmlspecialchars((string) $r['user_email'], ENT_QUOTES, 'UTF-8') ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div><?= htmlspecialchars((string) ($r['package_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></div>
                      <div style="color:#64748b; font-size:12px;"><?= htmlspecialchars($slotLabel, ENT_QUOTES, 'UTF-8') ?></div>
                    </td>
                    <td>Rs. <?= number_format((float) ($r['subtotal']    ?? 0), 0) ?></td>
                    <td>Rs. <?= number_format((float) ($r['tax']         ?? 0), 0) ?></td>
                    <td><b>Rs. <?= number_format((float) ($r['grand_total'] ?? 0), 0) ?></b></td>
                    <td><span class="status <?= htmlspecialchars($sui['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sui['label'], ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td style="font-size:12px; color:#64748b;"><?= htmlspecialchars($when, ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="text-align:right;">
                      <a class="btn secondary" target="_blank" href="<?= $adminPhp ?>invoices/download.php?id=<?= htmlspecialchars((string) $r['id'], ENT_QUOTES, 'UTF-8') ?>" style="text-decoration:none;">View PDF</a>
                      <a class="btn" href="<?= $adminPhp ?>invoices/download.php?id=<?= htmlspecialchars((string) $r['id'], ENT_QUOTES, 'UTF-8') ?>&download=1" style="text-decoration:none;">Download</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </section>

        <div class="bookings-footer">© Aqua Car Wash • Invoices</div>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
