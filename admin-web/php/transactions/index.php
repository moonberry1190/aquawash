<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/transactions_repo.php';

require_admin();

function txn_short_id(string $uuid): string
{
    return '#' . strtoupper(substr(str_replace('-', '', $uuid), 0, 8));
}

function txn_status_ui(string $s): array
{
    $map = [
        'pending'   => ['label' => 'Pending',   'class' => 'new'],
        'paid'      => ['label' => 'Paid',      'class' => 'complete'],
        'unpaid'    => ['label' => 'Unpaid',    'class' => 'progress'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'noshow'],
        'refunded'  => ['label' => 'Refunded',  'class' => 'noshow'],
    ];
    return $map[$s] ?? ['label' => ucfirst($s), 'class' => 'upcoming'];
}

$searchQ = isset($_GET['q'])      ? trim((string) $_GET['q']) : '';
$status  = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$rows    = transactions_list($status === '' ? null : $status, $searchQ === '' ? null : $searchQ);
$stats   = transactions_stats();
$flash   = admin_flash_take();

$pageTitle         = 'Transactions — Aqua Car Wash Admin';
$activeNav         = 'transactions';
$topbarTitle       = 'Transactions';
$searchPlaceholder = 'Search txn ID, booking ID, customer, payment intent...';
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
            <div class="h">Payment Transactions</div>
            <div class="p">Every payment attempt against a booking. Each row links back to its booking and (when available) its invoice. All amounts are in PKR.</div>
          </div>
          <div class="filters">
            <form method="get" class="filters" style="flex-wrap:wrap; gap:10px;">
              <label class="pill" style="margin:0;"><span style="font-weight:800;">Status</span>
                <select name="status" onchange="this.form.submit()" style="border:0;background:transparent;font-weight:700;color:inherit;">
                  <option value="" <?= $status === '' ? 'selected' : '' ?>>All</option>
                  <?php foreach (TRANSACTION_STATUSES as $s) : ?>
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
                <div class="t">Paid revenue</div>
                <div class="v">Rs. <?= number_format((float) $stats['paid_amount'], 0) ?></div>
                <div class="d"><?= (int) $stats['paid'] ?> paid txns</div>
              </div>
              <div class="kpi">
                <div class="t">Refunded</div>
                <div class="v">Rs. <?= number_format((float) $stats['refunded_amount'], 0) ?></div>
                <div class="d"><?= (int) $stats['refunded'] ?> refunds</div>
              </div>
              <div class="kpi">
                <div class="t">Pending</div>
                <div class="v"><?= (int) $stats['pending'] ?></div>
                <div class="d">Awaiting confirm</div>
              </div>
              <div class="kpi">
                <div class="t">Failed</div>
                <div class="v"><?= (int) $stats['failed'] ?></div>
                <div class="d">Unpaid + cancelled</div>
              </div>
            </div>
          </div>
        </section>

        <div style="height:14px"></div>

        <section class="card block bookings-history-card">
          <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
            <h2 style="margin:0;">All transactions</h2>
            <div style="color:#64748b; font-size:12px;">Showing latest <?= count($rows) ?></div>
          </div>

          <table class="table">
            <thead>
              <tr>
                <th style="width:11%">Txn</th>
                <th style="width:11%">Booking</th>
                <th>Customer</th>
                <th>Amount</th>
                <th>Gateway</th>
                <th style="width:11%">Status</th>
                <th>Invoice</th>
                <th>When</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($rows === []) : ?>
                <tr><td colspan="8" style="text-align:center; color:#64748b;">No transactions match your filters.</td></tr>
              <?php else : ?>
                <?php foreach ($rows as $r) : ?>
                  <?php
                  $sui = txn_status_ui((string) $r['status']);
                  $cust = trim((string) ($r['user_name'] ?? '')) !== ''
                      ? (string) $r['user_name']
                      : (string) ($r['user_email'] ?? '—');
                  $pi = (string) ($r['gateway_payment_intent_id'] ?? '');
                  $piShort = $pi !== '' ? substr($pi, 0, 18) . (strlen($pi) > 18 ? '…' : '') : '—';
                  $when = $r['created_at'] !== null
                      ? date('M j, H:i', strtotime((string) $r['created_at']))
                      : '—';
                  $err = trim((string) ($r['gateway_last_error'] ?? ''));
                  ?>
                  <tr>
                    <td style="font-size:12px;"><b><?= htmlspecialchars(txn_short_id((string) $r['id']), ENT_QUOTES, 'UTF-8') ?></b></td>
                    <td style="font-size:12px;">
                      <a href="<?= $adminPhp ?>bookings/index.php?q=<?= htmlspecialchars((string) $r['booking_id'], ENT_QUOTES, 'UTF-8') ?>" style="color:inherit; text-decoration:none; font-weight:700;">
                        <?= htmlspecialchars(txn_short_id((string) $r['booking_id']), ENT_QUOTES, 'UTF-8') ?>
                      </a>
                      <?php if (!empty($r['package_name'])) : ?>
                        <div style="color:#64748b; font-size:11px;"><?= htmlspecialchars((string) $r['package_name'], ENT_QUOTES, 'UTF-8') ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div style="font-weight:800;"><?= htmlspecialchars($cust, ENT_QUOTES, 'UTF-8') ?></div>
                      <?php if (!empty($r['user_email'])) : ?>
                        <div style="color:#64748b; font-size:12px;"><?= htmlspecialchars((string) $r['user_email'], ENT_QUOTES, 'UTF-8') ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div style="font-weight:900;">Rs. <?= number_format((float) $r['amount'], 0) ?></div>
                      <div style="color:#64748b; font-size:11px;"><?= htmlspecialchars((string) $r['currency'], ENT_QUOTES, 'UTF-8') ?></div>
                    </td>
                    <td>
                      <div style="font-weight:700; text-transform:uppercase; font-size:12px;"><?= htmlspecialchars((string) ($r['gateway'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></div>
                      <div style="color:#64748b; font-size:11px;" title="<?= htmlspecialchars($pi, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($piShort, ENT_QUOTES, 'UTF-8') ?></div>
                      <?php if ($err !== '') : ?>
                        <div style="color:#b91c1c; font-size:11px; max-width:220px;"><?= htmlspecialchars(mb_substr($err, 0, 80), ENT_QUOTES, 'UTF-8') ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="status <?= htmlspecialchars($sui['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sui['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    </td>
                    <td>
                      <?php if (!empty($r['invoice_id'])) : ?>
                        <a class="btn secondary" href="<?= $adminPhp ?>invoices/download.php?id=<?= htmlspecialchars((string) $r['invoice_id'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" style="text-decoration:none;">
                          <?= htmlspecialchars((string) ($r['invoice_no'] ?? 'PDF'), ENT_QUOTES, 'UTF-8') ?>
                        </a>
                      <?php else : ?>
                        <span style="color:#94a3b8;">—</span>
                      <?php endif; ?>
                    </td>
                    <td style="font-size:12px; color:#64748b;"><?= htmlspecialchars($when, ENT_QUOTES, 'UTF-8') ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </section>

        <div class="bookings-footer">© Aqua Car Wash • Transactions</div>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
