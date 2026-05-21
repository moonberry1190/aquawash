<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/users_repo.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token.');
        header('Location: ' . admin_php_href_prefix() . 'users/index.php');
        exit;
    }

    $action = (string) ($_POST['_action'] ?? '');
    $id     = (string) ($_POST['id']       ?? '');

    // Preserve current filters on redirect so the admin stays on the same view.
    $back = [];
    if (isset($_POST['q'])     && trim((string) $_POST['q'])     !== '') $back['q']     = trim((string) $_POST['q']);
    if (isset($_POST['state']) && trim((string) $_POST['state']) !== '') $back['state'] = trim((string) $_POST['state']);
    $suffix = $back ? ('?' . http_build_query($back)) : '';
    $redirect = admin_php_href_prefix() . 'users/index.php' . $suffix;

    try {
        if ($action === 'enable' || $action === 'disable') {
            $res = users_set_active($id, $action === 'enable');
            if ($res === true) {
                admin_flash_set('ok', $action === 'enable' ? 'User enabled.' : 'User disabled.');
            } else {
                admin_flash_set('error', (string) $res);
            }
        } elseif ($action === 'delete') {
            $confirm = strtolower(trim((string) ($_POST['confirm'] ?? '')));
            if ($confirm !== 'delete') {
                admin_flash_set('error', 'Type "delete" to confirm.');
            } else {
                $res = users_hard_delete($id);
                if ($res === true) {
                    admin_flash_set('ok', 'User and all related data deleted.');
                } else {
                    admin_flash_set('error', (string) $res);
                }
            }
        } else {
            admin_flash_set('error', 'Unknown action.');
        }
    } catch (PDOException $e) {
        admin_flash_set('error', 'Database error.');
    }

    header('Location: ' . $redirect);
    exit;
}

$q     = isset($_GET['q'])     ? trim((string) $_GET['q'])     : '';
$state = isset($_GET['state']) ? trim((string) $_GET['state']) : 'all';
if (!in_array($state, ['all', 'active', 'disabled', 'locked'], true)) {
    $state = 'all';
}

$users = users_list($q !== '' ? $q : null, $state);
$flash = admin_flash_take();

$pageTitle = 'Users - Aqua Car Wash Admin';
$activeNav = 'users';
$topbarTitle = 'Users';
$searchPlaceholder = 'Filter by name / email / phone below...';
$adminExtraCss = [admin_php_href_prefix() . 'assets/users_module.css'];

$csrf = admin_csrf_token();

require_once __DIR__ . '/../includes/admin_layout.php';

$fmtDate = function ($iso): string {
    if (!$iso) return '-';
    $ts = strtotime((string) $iso);
    return $ts ? date('d M Y, H:i', $ts) : '-';
};

$stateBadge = function (string $state, ?string $disabledUntil): string {
    switch ($state) {
        case 'disabled':
            return '<span class="badge red">Disabled</span>';
        case 'locked':
            $until = $disabledUntil ? strtotime($disabledUntil) : false;
            $tip   = $until
                ? ('Locked until ' . date('d M Y, H:i', $until) . ' (auto rate-limit).')
                : 'Auto rate-limit lockout.';
            return '<span class="badge amber" title="' . htmlspecialchars($tip, ENT_QUOTES, 'UTF-8') . '">Locked</span>';
        case 'active':
        default:
            return '<span class="badge green">Active</span>';
    }
};

$nUsers = count($users);
?>
      <div class="users-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Customer Users</div>
            <div class="p">All accounts created from the customer mobile app. Edit the profile, temporarily disable, or permanently delete a test user.</div>
          </div>
          <div class="filters">
            <form method="get" class="filters" style="gap:10px; align-items:center;">
              <label class="pill" style="margin:0;">
                Search
                <input type="text" name="q" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>" placeholder="name / email / phone" style="border:0;background:transparent;font-weight:600; min-width:220px;" />
              </label>
              <label class="pill" style="margin:0;">
                State
                <select name="state" style="border:0;background:transparent;font-weight:700;">
                  <?php foreach (['all' => 'All', 'active' => 'Active', 'disabled' => 'Disabled', 'locked' => 'Locked'] as $k => $label) : ?>
                    <option value="<?= $k ?>" <?= $state === $k ? 'selected' : '' ?>><?= $label ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <button class="btn" type="submit">Apply</button>
              <?php if ($q !== '' || $state !== 'all') : ?>
                <a class="btn secondary" href="<?= $adminPhp ?>users/index.php">Clear</a>
              <?php endif; ?>
            </form>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="card table-wrap full-width">
          <table class="table">
            <thead>
              <tr>
                <th>Name / email</th>
                <th style="width:130px;">Phone</th>
                <th style="width:80px; text-align:center;">Bookings</th>
                <th style="width:80px; text-align:center;">Vehicles</th>
                <th style="width:90px; text-align:center;">Points</th>
                <th style="width:140px;">Joined</th>
                <th style="width:130px;">State</th>
                <th style="width:260px; text-align:right;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($nUsers === 0) : ?>
                <tr>
                  <td colspan="8" style="text-align:center; color:#64748b; padding:36px 0;">
                    <?= $q !== '' || $state !== 'all' ? 'No users match these filters.' : 'No customer accounts yet.' ?>
                  </td>
                </tr>
              <?php else : ?>
                <?php foreach ($users as $u) : ?>
                  <?php
                  $uid = (string) $u['id'];
                  $name = (string) ($u['full_name'] ?? '');
                  $email = (string) ($u['email']    ?? '');
                  $phone = (string) ($u['phone']    ?? '');
                  $bookings = (int) $u['bookings_count'];
                  $activeBookings = (int) $u['active_bookings_count'];
                  $vehicles = (int) $u['vehicles_count'];
                  $loyalty  = (int) ($u['loyalty_points'] ?? 0);
                  $uState = (string) $u['state'];
                  $canDelete = ($activeBookings === 0);
                  $impact = users_related_counts($uid);
                  $impactJson = htmlspecialchars(json_encode($impact, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                  ?>
                  <tr>
                    <td>
                      <div class="username">
                        <div class="avatar"><?= htmlspecialchars(strtoupper(mb_substr($name !== '' ? $name : $email, 0, 1)), ENT_QUOTES, 'UTF-8') ?></div>
                        <div>
                          <div class="t"><?= htmlspecialchars($name !== '' ? $name : '(no name)', ENT_QUOTES, 'UTF-8') ?></div>
                          <div class="s"><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                      </div>
                    </td>
                    <td><?= htmlspecialchars($phone !== '' ? $phone : '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="text-align:center;">
                      <span class="badge gray" title="<?= $activeBookings ?> active / <?= $bookings ?> total"><?= $bookings ?></span>
                    </td>
                    <td style="text-align:center;">
                      <span class="badge gray"><?= $vehicles ?></span>
                    </td>
                    <td style="text-align:center;">
                      <span class="badge gray" title="Loyalty points"><?= $loyalty ?></span>
                    </td>
                    <td><?= htmlspecialchars($fmtDate($u['created_at']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $stateBadge($uState, $u['disabled_until'] ?? null) ?></td>
                    <td>
                      <div class="action">
                        <a class="btn secondary" href="<?= $adminPhp ?>users/edit.php?id=<?= urlencode($uid) ?>">Edit</a>
                        <?php if ($uState === 'active' || $uState === 'locked') : ?>
                          <button class="btn secondary" type="button"
                                  data-toggle-user="<?= htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') ?>"
                                  data-toggle-mode="disable"
                                  data-toggle-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>">Disable</button>
                        <?php else : ?>
                          <button class="btn" type="button"
                                  data-toggle-user="<?= htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') ?>"
                                  data-toggle-mode="enable"
                                  data-toggle-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>">Enable</button>
                        <?php endif; ?>
                        <button class="btn danger" type="button"
                                data-delete-user="<?= htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') ?>"
                                data-delete-name="<?= htmlspecialchars($name !== '' ? $name : $email, ENT_QUOTES, 'UTF-8') ?>"
                                data-delete-active="<?= $activeBookings ?>"
                                data-delete-impact="<?= $impactJson ?>"
                                <?= $canDelete ? '' : 'disabled title="This user has active bookings. Cancel them first or disable the account instead."' ?>>Delete</button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
          <div style="display:flex; justify-content:space-between; align-items:center; margin-top:6px; padding:0 10px;">
            <div class="pill"><?= $nUsers === 0 ? 'No rows' : ('Showing 1-' . $nUsers . ' of ' . $nUsers) ?></div>
          </div>
        </section>

        <div class="users-footer">(c) Aqua Car Wash - Users</div>
      </div>

      <!-- Enable / Disable form (single-button confirm via JS) -->
      <form id="toggleUserForm" method="post" style="display:none;">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="_action" id="toggleUserAction" value="disable" />
        <input type="hidden" name="id"      id="toggleUserId" value="" />
        <input type="hidden" name="q"       value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="state"   value="<?= htmlspecialchars($state, ENT_QUOTES, 'UTF-8') ?>" />
      </form>

      <!-- Delete confirm modal (requires typing "delete") -->
      <div class="modal-overlay users-modal" id="deleteUserOverlay" aria-hidden="true">
        <div class="modal" role="dialog" aria-labelledby="deleteUserTitle">
          <div class="modal-head">
            <div class="h" id="deleteUserTitle">Permanently delete user</div>
            <button class="iconbtn" type="button" data-close-modal aria-label="Close">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"></path></svg>
            </button>
          </div>
          <div class="modal-body">
            <p style="margin-top:0;">You are about to permanently delete <b id="deleteUserName">this user</b> and every record tied to them. <b>This cannot be undone.</b></p>
            <div id="deleteUserImpact" style="background:#fff7ed; border:1px solid #fed7aa; color:#9a3412; border-radius:8px; padding:10px 12px; margin:10px 0; font-size:13px; line-height:1.5;">
              <div style="font-weight:700; margin-bottom:4px;">The following related records will also be deleted:</div>
              <ul id="deleteUserImpactList" style="margin:0; padding-left:18px;"></ul>
            </div>
            <p style="color:#b45309;">If you only want to prevent login, use <b>Disable</b> instead.</p>
            <form class="form" method="post" id="deleteUserForm">
              <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
              <input type="hidden" name="_action" value="delete" />
              <input type="hidden" name="id" id="deleteUserId" value="" />
              <input type="hidden" name="q"     value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>" />
              <input type="hidden" name="state" value="<?= htmlspecialchars($state, ENT_QUOTES, 'UTF-8') ?>" />
              <div class="field full">
                <label for="deleteConfirm">Type <code>delete</code> to confirm *</label>
                <input type="text" name="confirm" id="deleteConfirm" autocomplete="off" required />
              </div>
            </form>
          </div>
          <div class="modal-foot">
            <button type="button" class="btn secondary" data-close-modal>Cancel</button>
            <button type="submit" class="btn danger" form="deleteUserForm" id="deleteUserSubmit" disabled>Delete permanently</button>
          </div>
        </div>
      </div>

      <script>
      (function () {
        var overlay = document.getElementById('deleteUserOverlay');
        var input   = document.getElementById('deleteConfirm');
        var submit  = document.getElementById('deleteUserSubmit');
        var nameEl  = document.getElementById('deleteUserName');
        var idInput = document.getElementById('deleteUserId');

        function openModal() { overlay.setAttribute('aria-hidden', 'false'); overlay.classList.add('open'); setTimeout(function(){ input.focus(); }, 50); }
        function closeModal() { overlay.setAttribute('aria-hidden', 'true'); overlay.classList.remove('open'); input.value = ''; submit.disabled = true; }

        overlay.addEventListener('click', function (e) { if (e.target === overlay) closeModal(); });
        document.querySelectorAll('[data-close-modal]').forEach(function (b) { b.addEventListener('click', closeModal); });
        input.addEventListener('input', function () {
          submit.disabled = (input.value.trim().toLowerCase() !== 'delete');
        });

        var impactList = document.getElementById('deleteUserImpactList');
        var impactBox  = document.getElementById('deleteUserImpact');
        var LABELS = {
          bookings: 'booking(s)',
          vehicles: 'vehicle(s)',
          invoices: 'invoice(s)',
          loyalty_wallets: 'loyalty wallet(s)',
          loyalty_transactions: 'loyalty transaction(s)',
          reward_redemptions: 'reward redemption(s)',
          auth_accounts: 'linked sign-in account(s)'
        };
        function renderImpact(raw) {
          impactList.innerHTML = '';
          var data = {};
          try { data = raw ? JSON.parse(raw) : {}; } catch (_) { data = {}; }
          var any = false;
          Object.keys(LABELS).forEach(function (k) {
            var n = parseInt(data[k] || 0, 10) || 0;
            if (n > 0) {
              any = true;
              var li = document.createElement('li');
              li.textContent = n + ' ' + LABELS[k];
              impactList.appendChild(li);
            }
          });
          impactBox.style.display = any ? '' : 'none';
        }

        document.querySelectorAll('[data-delete-user]').forEach(function (b) {
          b.addEventListener('click', function () {
            if (b.disabled) return;
            idInput.value = b.getAttribute('data-delete-user') || '';
            nameEl.textContent = b.getAttribute('data-delete-name') || 'this user';
            renderImpact(b.getAttribute('data-delete-impact'));
            openModal();
          });
        });

        // Enable / Disable: lightweight JS confirm, then submit the form.
        var tForm = document.getElementById('toggleUserForm');
        var tAction = document.getElementById('toggleUserAction');
        var tId = document.getElementById('toggleUserId');
        document.querySelectorAll('[data-toggle-user]').forEach(function (b) {
          b.addEventListener('click', function () {
            var mode = b.getAttribute('data-toggle-mode') || 'disable';
            var name = b.getAttribute('data-toggle-name') || 'this user';
            var verb = mode === 'enable' ? 'Enable' : 'Disable';
            if (!window.confirm(verb + ' account for "' + name + '"?')) return;
            tId.value = b.getAttribute('data-toggle-user') || '';
            tAction.value = mode;
            tForm.submit();
          });
        });
      })();
      </script>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
