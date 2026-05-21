<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/users_repo.php';
require_once __DIR__ . '/../includes/loyalty_repo.php';

require_admin();

$backUrl = admin_php_href_prefix() . 'users/index.php';

$id = isset($_GET['id']) ? (string) $_GET['id'] : (isset($_POST['id']) ? (string) $_POST['id'] : '');
if ($id === '' || !preg_match('/^[0-9a-f-]{36}$/i', $id)) {
    admin_flash_set('error', 'Invalid user.');
    header('Location: ' . $backUrl);
    exit;
}

loyalty_settle_completed_washes(db(), $id);

$fieldErrors = [];
$form = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token.');
        header('Location: ' . $backUrl);
        exit;
    }

    $fullName = (string) ($_POST['full_name'] ?? '');
    $email    = (string) ($_POST['email']     ?? '');
    $phone    = (string) ($_POST['phone']     ?? '');

    $res = users_update_profile($id, $fullName, $email, $phone);
    if ($res === true) {
        admin_flash_set('ok', 'User profile updated.');
        header('Location: ' . $backUrl);
        exit;
    }
    $fieldErrors = is_array($res) ? $res : ['_form' => 'Update failed.'];
    // Keep submitted values for re-render
    $form = [
        'full_name' => $fullName,
        'email'     => $email,
        'phone'     => $phone,
    ];
}

$user = users_get_by_id($id);
if (!$user) {
    admin_flash_set('error', 'User not found.');
    header('Location: ' . $backUrl);
    exit;
}

if ($form === null) {
    $form = [
        'full_name' => (string) ($user['full_name'] ?? ''),
        'email'     => (string) ($user['email']     ?? ''),
        'phone'     => (string) ($user['phone']     ?? ''),
    ];
}

$flash = admin_flash_take();

$pageTitle = 'Edit user - Aqua Car Wash Admin';
$activeNav = 'users';
$topbarTitle = 'Edit user';
$searchPlaceholder = '';
$adminExtraCss = [admin_php_href_prefix() . 'assets/users_module.css'];

$csrf = admin_csrf_token();

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="users-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert">
            <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Edit user</div>
            <div class="p">Change the account's basic profile. For your own sign-in password, use Settings.</div>
          </div>
          <div class="filters">
            <a class="btn secondary" href="<?= $backUrl ?>">Back to users</a>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="card full-width" style="padding:18px;">
          <form class="form" method="post">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="id" value="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>" />

            <div class="field full">
              <label>User ID</label>
              <input type="text" value="<?= htmlspecialchars((string) $user['id'], ENT_QUOTES, 'UTF-8') ?>" readonly disabled />
            </div>

            <div class="field full">
              <label>Loyalty points</label>
              <input type="text" value="<?= (int) ($user['loyalty_points'] ?? 0) ?>" readonly disabled />
              <div class="p" style="margin-top:6px; color:#64748b; font-size:13px;">
                Customers earn <?= (int) LOYALTY_POINTS_PER_COMPLETED_WASH ?> points per completed wash (after the booked slot ends). Redemption is handled outside the app for now.
              </div>
            </div>

            <div class="field full">
              <label for="full_name">Full name *</label>
              <input type="text" name="full_name" id="full_name" maxlength="150" required value="<?= htmlspecialchars($form['full_name'], ENT_QUOTES, 'UTF-8') ?>" />
              <?php if (isset($fieldErrors['full_name'])) : ?>
                <div class="err"><?= htmlspecialchars($fieldErrors['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="email">Email *</label>
              <input type="email" name="email" id="email" maxlength="255" required value="<?= htmlspecialchars($form['email'], ENT_QUOTES, 'UTF-8') ?>" />
              <?php if (isset($fieldErrors['email'])) : ?>
                <div class="err"><?= htmlspecialchars($fieldErrors['email'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="phone">Phone</label>
              <input type="text" name="phone" id="phone" maxlength="30" value="<?= htmlspecialchars($form['phone'], ENT_QUOTES, 'UTF-8') ?>" />
              <?php if (isset($fieldErrors['phone'])) : ?>
                <div class="err"><?= htmlspecialchars($fieldErrors['phone'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>

            <div class="field full" style="display:flex; gap:10px; margin-top:8px;">
              <button type="submit" class="btn">Save changes</button>
              <a href="<?= $backUrl ?>" class="btn secondary">Cancel</a>
            </div>
          </form>
        </section>

        <div class="users-footer">(c) Aqua Car Wash - Users</div>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
