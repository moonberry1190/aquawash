<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/settings_repo.php';

require_admin();

$cfg = settings_company_config();
$csrf = admin_csrf_token();
$userId = (string) current_admin_user_id();

$businessForm = [
    'name'             => (string) ($cfg['name'] ?? ''),
    'address'          => (string) ($cfg['address'] ?? ''),
    'phone'            => (string) ($cfg['phone'] ?? ''),
    'email'            => (string) ($cfg['email'] ?? ''),
    'ntn'              => (string) ($cfg['ntn'] ?? ''),
    'logo_path'        => (string) ($cfg['logo_path'] ?? ''),
    'invoice_footer'   => (string) ($cfg['invoice_footer'] ?? ''),
    'tax_rate'         => (string) (isset($cfg['tax_rate']) ? (string) (float) $cfg['tax_rate'] : '0'),
    'currency_label'   => (string) ($cfg['currency_label'] ?? 'PKR'),
    'currency_symbol'  => (string) ($cfg['currency_symbol'] ?? 'Rs.'),
];

$businessErrors = [];
$passwordErrors = [];
$action = (string) ($_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token. Try again.');
        header('Location: ' . admin_php_href_prefix() . 'settings/index.php');
        exit;
    }

    if ($action === 'save_business') {
        $businessForm = [
            'name'            => trim((string) ($_POST['name'] ?? '')),
            'address'         => trim((string) ($_POST['address'] ?? '')),
            'phone'           => trim((string) ($_POST['phone'] ?? '')),
            'email'           => trim((string) ($_POST['email'] ?? '')),
            'ntn'             => trim((string) ($_POST['ntn'] ?? '')),
            'logo_path'       => trim((string) ($_POST['logo_path'] ?? '')),
            'invoice_footer'  => trim((string) ($_POST['invoice_footer'] ?? '')),
            'tax_rate'        => trim((string) ($_POST['tax_rate'] ?? '0')),
            'currency_label'  => trim((string) ($_POST['currency_label'] ?? '')),
            'currency_symbol' => trim((string) ($_POST['currency_symbol'] ?? '')),
        ];

        if ($businessForm['name'] === '') {
            $businessErrors['name'] = 'Business name is required.';
        }
        if ($businessForm['email'] !== '' && !filter_var($businessForm['email'], FILTER_VALIDATE_EMAIL)) {
            $businessErrors['email'] = 'Enter a valid contact email or leave it blank.';
        }
        $tax = filter_var($businessForm['tax_rate'], FILTER_VALIDATE_FLOAT);
        if ($tax === false || $tax < 0 || $tax > 100) {
            $businessErrors['tax_rate'] = 'Tax rate must be a number from 0 to 100.';
        }

        if ($businessErrors === [] && $tax !== false) {
            $logo = $businessForm['logo_path'] === '' ? null : $businessForm['logo_path'];
            $res = settings_save_company_business(
                $businessForm['name'],
                $businessForm['address'],
                $businessForm['phone'],
                $businessForm['email'],
                $businessForm['ntn'],
                $logo,
                $businessForm['invoice_footer'],
                $tax,
                $businessForm['currency_label'] !== '' ? $businessForm['currency_label'] : 'PKR',
                $businessForm['currency_symbol'] !== '' ? $businessForm['currency_symbol'] : 'Rs.'
            );
            if ($res === true) {
                admin_flash_set('ok', 'Business details saved. Invoices and the admin header will use these values.');
                header('Location: ' . admin_php_href_prefix() . 'settings/index.php');
                exit;
            }
            $businessErrors['_form'] = is_string($res) ? $res : 'Save failed.';
        }
    } elseif ($action === 'change_password') {
        $cur = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $cnf = (string) ($_POST['confirm_password'] ?? '');

        if ($new !== $cnf) {
            $passwordErrors['confirm_password'] = 'New password and confirmation do not match.';
        }

        if ($passwordErrors === [] && $new !== '') {
            $res = admin_update_local_password($userId, $cur, $new);
            if ($res === true) {
                admin_flash_set('ok', 'Your admin password was updated. Use it next time you sign in.');
                header('Location: ' . admin_php_href_prefix() . 'settings/index.php');
                exit;
            }
            $passwordErrors['_form'] = is_string($res) ? $res : 'Password could not be updated.';
        } elseif ($passwordErrors === [] && $new === '') {
            $passwordErrors['new_password'] = 'Enter a new password (at least 8 characters).';
        }
    }
}

$flash = admin_flash_take();

$pageTitle = 'Settings - Aqua Car Wash Admin';
$activeNav = 'settings';
$topbarTitle = 'Settings';
$searchPlaceholder = '';
$adminExtraCss = [admin_php_href_prefix() . 'assets/users_module.css'];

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
            <div class="h">Settings</div>
            <div class="p">Business details appear on customer invoices and PDFs. Change your own admin sign-in password below.</div>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="card full-width" style="padding:18px;">
          <div class="header-card" style="padding:0; box-shadow:none; border:0; margin-bottom:8px;">
            <div class="title">
              <div class="h">Business &amp; contact</div>
              <div class="p">These values are merged with server defaults. Invoice download signing is configured in the codebase (not here).</div>
            </div>
          </div>

          <form class="form" method="post">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="action" value="save_business" />

            <?php if (isset($businessErrors['_form'])) : ?>
              <div class="err" style="margin-bottom:10px;"><?= htmlspecialchars($businessErrors['_form'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <div class="field full">
              <label for="name">Business name *</label>
              <input type="text" name="name" id="name" required maxlength="200" value="<?= htmlspecialchars($businessForm['name'], ENT_QUOTES, 'UTF-8') ?>" />
              <?php if (isset($businessErrors['name'])) : ?>
                <div class="err"><?= htmlspecialchars($businessErrors['name'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>

            <div class="field full">
              <label for="address">Address</label>
              <textarea name="address" id="address" rows="2" maxlength="500"><?= htmlspecialchars($businessForm['address'], ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="field">
              <label for="phone">Phone</label>
              <input type="text" name="phone" id="phone" maxlength="80" value="<?= htmlspecialchars($businessForm['phone'], ENT_QUOTES, 'UTF-8') ?>" />
            </div>
            <div class="field">
              <label for="email">Contact email</label>
              <input type="text" name="email" id="email" maxlength="255" value="<?= htmlspecialchars($businessForm['email'], ENT_QUOTES, 'UTF-8') ?>" />
              <?php if (isset($businessErrors['email'])) : ?>
                <div class="err"><?= htmlspecialchars($businessErrors['email'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="ntn">NTN / tax ID</label>
              <input type="text" name="ntn" id="ntn" maxlength="80" value="<?= htmlspecialchars($businessForm['ntn'], ENT_QUOTES, 'UTF-8') ?>" />
            </div>
            <div class="field">
              <label for="tax_rate">Tax rate (%)</label>
              <input type="text" name="tax_rate" id="tax_rate" inputmode="decimal" value="<?= htmlspecialchars($businessForm['tax_rate'], ENT_QUOTES, 'UTF-8') ?>" />
              <?php if (isset($businessErrors['tax_rate'])) : ?>
                <div class="err"><?= htmlspecialchars($businessErrors['tax_rate'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="currency_label">Currency code</label>
              <input type="text" name="currency_label" id="currency_label" maxlength="20" value="<?= htmlspecialchars($businessForm['currency_label'], ENT_QUOTES, 'UTF-8') ?>" />
            </div>
            <div class="field">
              <label for="currency_symbol">Currency symbol</label>
              <input type="text" name="currency_symbol" id="currency_symbol" maxlength="10" value="<?= htmlspecialchars($businessForm['currency_symbol'], ENT_QUOTES, 'UTF-8') ?>" />
            </div>

            <div class="field full">
              <label for="invoice_footer">Invoice footer line</label>
              <input type="text" name="invoice_footer" id="invoice_footer" maxlength="300" value="<?= htmlspecialchars($businessForm['invoice_footer'], ENT_QUOTES, 'UTF-8') ?>" />
            </div>

            <div class="field full">
              <label for="logo_path">Logo path (optional)</label>
              <input type="text" name="logo_path" id="logo_path" maxlength="500" placeholder="e.g. ../path/to/logo.png" value="<?= htmlspecialchars($businessForm['logo_path'], ENT_QUOTES, 'UTF-8') ?>" />
              <div class="muted" style="font-size:12px; margin-top:4px;">Relative to admin-web or an absolute file path. Leave empty for text-only header.</div>
            </div>

            <div class="field full" style="display:flex; gap:10px; margin-top:8px;">
              <button type="submit" class="btn">Save business details</button>
            </div>
          </form>
        </section>

        <div style="height:18px"></div>

        <section class="card full-width" style="padding:18px;">
          <div class="header-card" style="padding:0; box-shadow:none; border:0; margin-bottom:8px;">
            <div class="title">
              <div class="h">Admin password</div>
              <div class="p">Updates the password for the account you are signed in with (<?= htmlspecialchars(current_admin_email() ?? '', ENT_QUOTES, 'UTF-8') ?>). Minimum 8 characters. Uses secure hashing after the first change.</div>
            </div>
          </div>

          <form class="form" method="post" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
            <input type="hidden" name="action" value="change_password" />

            <?php if (isset($passwordErrors['_form'])) : ?>
              <div class="err" style="margin-bottom:10px;"><?= htmlspecialchars($passwordErrors['_form'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <div class="field full">
              <label for="current_password">Current password</label>
              <input type="password" name="current_password" id="current_password" autocomplete="current-password" />
            </div>
            <div class="field">
              <label for="new_password">New password *</label>
              <input type="password" name="new_password" id="new_password" minlength="8" autocomplete="new-password" required />
              <?php if (isset($passwordErrors['new_password'])) : ?>
                <div class="err"><?= htmlspecialchars($passwordErrors['new_password'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>
            <div class="field">
              <label for="confirm_password">Confirm new password *</label>
              <input type="password" name="confirm_password" id="confirm_password" minlength="8" autocomplete="new-password" required />
              <?php if (isset($passwordErrors['confirm_password'])) : ?>
                <div class="err"><?= htmlspecialchars($passwordErrors['confirm_password'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>

            <div class="field full" style="display:flex; gap:10px; margin-top:8px;">
              <button type="submit" class="btn">Update password</button>
            </div>
          </form>
        </section>

        <div class="users-footer">(c) Aqua Car Wash — Settings</div>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
