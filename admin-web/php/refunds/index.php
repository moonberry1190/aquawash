<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/refunds_repo.php';

require_admin();

function refunds_redirect_preserve(): void
{
    $qs = [];
    if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
        $qs['q'] = trim((string) $_GET['q']);
    }
    if (isset($_GET['status']) && (string) $_GET['status'] !== '') {
        $qs['status'] = (string) $_GET['status'];
    }
    $suffix = $qs === [] ? '' : ('?' . http_build_query($qs));
    header('Location: ' . admin_php_href_prefix() . 'refunds/index.php' . $suffix);
    exit;
}

function refund_short_id(string $uuid): string
{
    return '#' . strtoupper(substr(str_replace('-', '', $uuid), 0, 8));
}

function refund_status_ui(string $s): array
{
    $map = [
        'pending'  => ['label' => 'Pending',  'class' => 'new'],
        'approved' => ['label' => 'Approved', 'class' => 'complete'],
        'rejected' => ['label' => 'Rejected', 'class' => 'noshow'],
    ];
    return $map[$s] ?? ['label' => ucfirst($s), 'class' => 'upcoming'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token.');
        refunds_redirect_preserve();
    }

    $action = (string) ($_POST['_action'] ?? '');
    $id     = (string) ($_POST['id']      ?? '');
    $note   = trim((string) ($_POST['admin_note'] ?? ''));
    $note   = $note === '' ? null : mb_substr($note, 0, 500);
    $adminId = current_admin_user_id() ?? '';

    try {
        if ($action === 'approve') {
            $res = refunds_apply_approval(db(), $id, $adminId, $note);
            if ($res['ok'] ?? false) {
                admin_flash_set('ok', 'Refund approved. Booking and slot updated.');
            } else {
                admin_flash_set('error', (string) ($res['error'] ?? 'Could not approve refund.'));
            }
        } elseif ($action === 'reject') {
            $res = refunds_apply_rejection(db(), $id, $adminId, $note);
            if ($res['ok'] ?? false) {
                admin_flash_set('ok', 'Refund rejected.');
            } else {
                admin_flash_set('error', (string) ($res['error'] ?? 'Could not reject refund.'));
            }
        } else {
            admin_flash_set('error', 'Unknown action.');
        }
    } catch (PDOException $e) {
        admin_flash_set('error', 'Database error. Please try again.');
    }

    refunds_redirect_preserve();
}

$searchQ = isset($_GET['q'])     ? trim((string) $_GET['q']) : '';
$status  = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$rows    = refunds_list($status === '' ? null : $status, $searchQ === '' ? null : $searchQ);
$stats   = refunds_stats();
$flash   = admin_flash_take();

$pageTitle         = 'Refund Requests — Aqua Car Wash Admin';
$activeNav         = 'refunds';
$topbarTitle       = 'Refund Requests';
$searchPlaceholder = 'Search refund/booking ID, customer, plate...';
$adminExtraCss     = [admin_php_href_prefix() . 'assets/bookings_module.css'];
$csrf              = admin_csrf_token();

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="bookings-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert"><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Refund Requests</div>
            <div class="p">Customers can request a refund on a paid booking whose slot is tomorrow or later. Approving here flips the booking to <b>Refunded</b>, frees the slot, and marks the transaction + invoice as refunded. Money movement is offline (manual bank transfer / cash).</div>
          </div>
          <div class="filters">
            <form method="get" class="filters" style="flex-wrap:wrap; gap:10px;">
              <label class="pill" style="margin:0;"><span style="font-weight:800;">Status</span>
                <select name="status" onchange="this.form.submit()" style="border:0;background:transparent;font-weight:700;color:inherit;">
                  <option value="" <?= $status === '' ? ' selected' : '' ?>>All</option>
                  <?php foreach (REFUND_STATUSES as $s) : ?>
                    <option value="<?= htmlspecialchars($s, ENT_QUOTES, 'UTF-8') ?>" <?= $status === $s ? ' selected' : '' ?>><?= htmlspecialchars(ucfirst($s), ENT_QUOTES, 'UTF-8') ?></option>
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
              <input type="search" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search refund/booking ID, customer, plate..." />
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
                <div class="t">Pending</div>
                <div class="v"><?= (int) $stats['pending'] ?></div>
                <div class="d">Awaiting review</div>
              </div>
              <div class="kpi">
                <div class="t">Approved</div>
                <div class="v"><?= (int) $stats['approved'] ?></div>
                <div class="d">All time</div>
              </div>
              <div class="kpi">
                <div class="t">Rejected</div>
                <div class="v"><?= (int) $stats['rejected'] ?></div>
                <div class="d">All time</div>
              </div>
            </div>
          </div>
        </section>

        <div style="height:14px"></div>

        <section class="card block bookings-history-card">
          <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
            <h2 style="margin:0;">All requests</h2>
          </div>

          <table class="table">
            <thead>
              <tr>
                <th style="width:11%">Refund</th>
                <th style="width:11%">Booking</th>
                <th>Customer</th>
                <th>Slot</th>
                <th>Package</th>
                <th>Refund (50%)</th>
                <th style="width:11%">Status</th>
                <th style="width:18%; text-align:right;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($rows === []) : ?>
                <tr><td colspan="8" style="text-align:center; color:#64748b;">No refund requests match your filters.</td></tr>
              <?php else : ?>
                <?php foreach ($rows as $r) : ?>
                  <?php
                  $sui = refund_status_ui((string) $r['status']);
                  $cust = trim((string) ($r['user_name'] ?? '')) !== ''
                      ? (string) $r['user_name']
                      : (string) ($r['user_email'] ?? '—');
                  $slotLabel = '—';
                  if (!empty($r['slot_date'])) {
                      $slotLabel = (string) $r['slot_date'] . ' '
                          . substr((string) ($r['start_time'] ?? ''), 0, 5)
                          . '–' . substr((string) ($r['end_time'] ?? ''), 0, 5);
                  }
                  $price  = $r['final_price'] !== null ? (float) $r['final_price'] : null;
                  $refund = refunds_compute_amount($price);
                  $isPending = (string) $r['status'] === 'pending';
                  $reasonText = trim((string) ($r['reason'] ?? ''));
                  $adminNoteText = trim((string) ($r['admin_note'] ?? ''));
                  ?>
                  <tr>
                    <td><b><?= htmlspecialchars(refund_short_id((string) $r['id']), ENT_QUOTES, 'UTF-8') ?></b></td>
                    <td style="font-size:12px;"><?= htmlspecialchars(refund_short_id((string) $r['booking_id']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                      <div style="font-weight:800;"><?= htmlspecialchars($cust, ENT_QUOTES, 'UTF-8') ?></div>
                      <?php if (!empty($r['user_email'])) : ?>
                        <div style="color:#64748b; font-size:12px;"><?= htmlspecialchars((string) $r['user_email'], ENT_QUOTES, 'UTF-8') ?></div>
                      <?php endif; ?>
                      <?php if ($reasonText !== '') : ?>
                        <div style="margin-top:4px; color:#475569; font-size:12px; max-width:260px;"><i>“<?= htmlspecialchars($reasonText, ENT_QUOTES, 'UTF-8') ?>”</i></div>
                      <?php endif; ?>
                    </td>
                    <td style="font-size:12px;"><?= htmlspecialchars($slotLabel, ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) ($r['package_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                      <div style="font-weight:900;">Rs. <?= number_format($refund, 0) ?></div>
                      <?php if ($price !== null) : ?>
                        <div style="color:#64748b; font-size:12px;">of Rs. <?= number_format($price, 0) ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="status <?= htmlspecialchars($sui['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sui['label'], ENT_QUOTES, 'UTF-8') ?></span>
                      <?php if (!$isPending && $adminNoteText !== '') : ?>
                        <div style="margin-top:4px; color:#475569; font-size:12px; max-width:200px;"><?= htmlspecialchars($adminNoteText, ENT_QUOTES, 'UTF-8') ?></div>
                      <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                      <?php if ($isPending) : ?>
                        <button type="button" class="btn" data-refund-action="approve" data-refund-id="<?= htmlspecialchars((string) $r['id'], ENT_QUOTES, 'UTF-8') ?>" data-refund-label="<?= htmlspecialchars(refund_short_id((string) $r['id']), ENT_QUOTES, 'UTF-8') ?>" data-refund-amount="<?= htmlspecialchars((string) $refund, ENT_QUOTES, 'UTF-8') ?>">Approve</button>
                        <button type="button" class="btn danger" data-refund-action="reject" data-refund-id="<?= htmlspecialchars((string) $r['id'], ENT_QUOTES, 'UTF-8') ?>" data-refund-label="<?= htmlspecialchars(refund_short_id((string) $r['id']), ENT_QUOTES, 'UTF-8') ?>">Reject</button>
                      <?php else : ?>
                        <span style="color:#94a3b8;">Decided <?= !empty($r['decided_at']) ? htmlspecialchars(date('M j, H:i', strtotime((string) $r['decided_at'])), ENT_QUOTES, 'UTF-8') : '' ?></span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </section>

        <div class="bookings-footer">© Aqua Car Wash • Refunds</div>
      </div>

      <div class="modal-overlay bookings-modal" id="refundModalOverlay" aria-hidden="true">
        <div class="modal" role="dialog" aria-modal="true">
          <div class="modal-head">
            <div class="h" id="refundModalTitle">Decide refund</div>
            <button class="iconbtn" type="button" data-close-refund-modal aria-label="Close">×</button>
          </div>
          <form class="form" method="post" action="" id="refundDecisionForm">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="_action" id="refundActionField" value="" />
            <input type="hidden" name="id" id="refundIdField" value="" />

            <div class="field full">
              <label id="refundModalSummary" style="font-weight:800;">—</label>
            </div>

            <div class="field full">
              <label for="refundAdminNote">Admin note (optional, shown to customer)</label>
              <textarea name="admin_note" id="refundAdminNote" rows="3" maxlength="500" placeholder="e.g. Bank transfer made on 26-Apr at 14:30, ref #12345"></textarea>
            </div>
          </form>
          <div class="modal-foot">
            <button type="button" class="btn secondary" data-close-refund-modal>Cancel</button>
            <button type="submit" class="btn" form="refundDecisionForm" id="refundConfirmBtn">Confirm</button>
          </div>
        </div>
      </div>

      <script>
        (function() {
          const overlay = document.getElementById('refundModalOverlay');
          const titleEl = document.getElementById('refundModalTitle');
          const summaryEl = document.getElementById('refundModalSummary');
          const actionField = document.getElementById('refundActionField');
          const idField = document.getElementById('refundIdField');
          const confirmBtn = document.getElementById('refundConfirmBtn');
          const noteField = document.getElementById('refundAdminNote');

          function open(action, refundId, label, amount) {
            actionField.value = action;
            idField.value = refundId;
            noteField.value = '';
            if (action === 'approve') {
              titleEl.textContent = 'Approve refund ' + label;
              summaryEl.textContent = 'This will refund Rs. ' + Math.round(parseFloat(amount || '0'))
                + ' (50%), mark the booking as Refunded, and free the slot.';
              confirmBtn.textContent = 'Approve refund';
              confirmBtn.classList.remove('danger');
            } else {
              titleEl.textContent = 'Reject refund ' + label;
              summaryEl.textContent = 'No money is moved. The customer will see the rejection note below.';
              confirmBtn.textContent = 'Reject refund';
              confirmBtn.classList.add('danger');
            }
            overlay.setAttribute('aria-hidden', 'false');
            overlay.classList.add('show');
          }

          function close() {
            overlay.setAttribute('aria-hidden', 'true');
            overlay.classList.remove('show');
          }

          document.querySelectorAll('[data-refund-action]').forEach(function(btn) {
            btn.addEventListener('click', function() {
              open(
                btn.dataset.refundAction,
                btn.dataset.refundId,
                btn.dataset.refundLabel || '',
                btn.dataset.refundAmount || '0'
              );
            });
          });
          document.querySelectorAll('[data-close-refund-modal]').forEach(function(el) {
            el.addEventListener('click', close);
          });
          overlay.addEventListener('click', function(e) {
            if (e.target === overlay) close();
          });
        })();
      </script>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
