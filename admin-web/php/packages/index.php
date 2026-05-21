<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/packages_repo.php';

require_admin();

function packages_redirect_preserve_search(): void
{
    $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
    $suffix = $q === '' ? '' : ('?' . http_build_query(['q' => $q]));
    header('Location: ' . admin_php_href_prefix() . 'packages/index.php' . $suffix);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token. Please refresh and try again.');
        packages_redirect_preserve_search();
    }

    $searchQ = isset($_POST['search_q']) ? trim((string) $_POST['search_q']) : '';
    $suffix = $searchQ === '' ? '' : ('?' . http_build_query(['q' => $searchQ]));

    $action = (string) ($_POST['_action'] ?? '');

    try {
        if ($action === 'delete') {
            $id = (string) ($_POST['id'] ?? '');
            $result = packages_delete($id);
            if ($result === true) {
                admin_flash_set('ok', 'Package deleted.');
            } else {
                admin_flash_set('error', $result);
            }
            header('Location: ' . admin_php_href_prefix() . 'packages/index.php' . $suffix);
            exit;
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $tagline = trim((string) ($_POST['tagline'] ?? ''));
        $featuresRaw = (string) ($_POST['features'] ?? '');
        $featuresLines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $featuresRaw)), static fn ($s) => $s !== ''));
        $description = packages_format_description($tagline, $featuresLines);

        $priceRaw = trim((string) ($_POST['base_price'] ?? ''));
        $basePrice = $priceRaw === '' ? null : (float) $priceRaw;
        if ($basePrice !== null && $basePrice < 0) {
            admin_flash_set('error', 'Price cannot be negative.');
            header('Location: ' . admin_php_href_prefix() . 'packages/index.php' . $suffix);
            exit;
        }

        $durRaw = trim((string) ($_POST['estimated_duration_min'] ?? ''));
        $duration = $durRaw === '' ? null : (int) $durRaw;
        if ($duration !== null && $duration < 1) {
            admin_flash_set('error', 'Duration must be at least 1 minute (or leave empty).');
            header('Location: ' . admin_php_href_prefix() . 'packages/index.php' . $suffix);
            exit;
        }

        if ($name === '' || strlen($name) > 120) {
            admin_flash_set('error', 'Package name is required (max 120 characters).');
            header('Location: ' . admin_php_href_prefix() . 'packages/index.php' . $suffix);
            exit;
        }

        if ($action === 'create') {
            packages_create($name, $description, $basePrice, $duration);
            admin_flash_set('ok', 'Package created.');
        } elseif ($action === 'update') {
            $id = (string) ($_POST['id'] ?? '');
            if (!packages_get_by_id($id)) {
                admin_flash_set('error', 'Package not found.');
            } else {
                packages_update($id, $name, $description, $basePrice, $duration);
                admin_flash_set('ok', 'Package updated.');
            }
        } else {
            admin_flash_set('error', 'Unknown action.');
        }
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (str_contains($msg, 'unique') || str_contains($msg, 'duplicate') || (string) $e->getCode() === '23505') {
            admin_flash_set('error', 'A package with this name already exists.');
        } else {
            admin_flash_set('error', 'Database error. Please try again.');
        }
    }

    header('Location: ' . admin_php_href_prefix() . 'packages/index.php' . $suffix);
    exit;
}

$searchQ = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$packages = packages_list($searchQ === '' ? null : $searchQ);
$flash = admin_flash_take();

$pageTitle = 'Packages — Aqua Car Wash Admin';
$activeNav = 'packages';
$topbarTitle = 'Packages';
$searchPlaceholder = 'Search packages (name, feature, price)...';
$adminExtraCss = [admin_php_href_prefix() . 'assets/packages_module.css'];
$adminScriptSrcs = [admin_php_href_prefix() . 'assets/packages.js'];

$csrf = admin_csrf_token();
$adminStatic = htmlspecialchars(admin_static_base_url(), ENT_QUOTES, 'UTF-8');
$iconUrl = $adminStatic . 'assets/icon_package.png';

require_once __DIR__ . '/../includes/admin_layout.php';

$fmtMoney = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }

    return '$' . number_format((float) $v, 2);
};

$n = count($packages);

?>
      <div class="packages-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert"><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Manage Packages</div>
            <div class="p">Add new packages, edit details, update price &amp; duration, and manage features.</div>
          </div>
          <div class="filters">
            <form method="get" action="" class="search-get" style="position:relative;">
              <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="7"></circle>
                <path d="M21 21l-4.3-4.3"></path>
              </svg>
              <input type="search" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search packages (name, feature, price)..." />
            </form>
            <div class="pill">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="3"></rect>
                <path d="M16 2v4M8 2v4M3 10h18"></path>
              </svg>
              <span><?= htmlspecialchars(date('M j, Y'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <button class="btn" type="button" data-open-modal data-mode="add">+ Add Package</button>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="card table-wrap full-width">
            <table class="table">
              <thead>
                <tr>
                  <th style="width:32%">Package</th>
                  <th style="width:16%">Price</th>
                  <th>Features</th>
                  <th style="width:12%">Duration</th>
                  <th style="width:18%; text-align:right;">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($n === 0) : ?>
                  <tr>
                    <td colspan="5" style="text-align:center; color:var(--muted); padding:24px;">
                      No packages yet. Click <strong>+ Add Package</strong> to create one.
                    </td>
                  </tr>
                <?php else : ?>
                    <?php foreach ($packages as $row) : ?>
                    <?php
                    $parsed = packages_parse_description($row['description'] ?? null);
                    $editPayload = [
                        'id' => $row['id'],
                        'name' => $row['name'],
                        'base_price' => $row['base_price'],
                        'estimated_duration_min' => $row['estimated_duration_min'],
                        'tagline' => $parsed['tagline'],
                        'features' => $parsed['features'],
                    ];
                    $editJson = htmlspecialchars(json_encode($editPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                    $impact = packages_related_counts((string) $row['id']);
                    $impactJson = htmlspecialchars(json_encode($impact, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                    $featHtml = $parsed['features'] === []
                        ? '—'
                        : implode('<br/>', array_map(static fn ($f) => htmlspecialchars($f, ENT_QUOTES, 'UTF-8'), $parsed['features']));
                    $sub = $parsed['tagline'] !== '' ? $parsed['tagline'] : '—';
                    ?>
                    <tr>
                      <td>
                        <div class="pkgname">
                          <img src="<?= $iconUrl ?>" alt="" width="36" height="36" loading="lazy"/>
                          <div>
                            <div class="t"><?= htmlspecialchars((string) $row['name'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="s"><?= htmlspecialchars($sub, ENT_QUOTES, 'UTF-8') ?></div>
                          </div>
                        </div>
                      </td>
                      <td><span class="badge"><?= htmlspecialchars($fmtMoney($row['base_price']), ENT_QUOTES, 'UTF-8') ?></span></td>
                      <td class="features"><?= $featHtml ?></td>
                      <td>
                        <span class="badge gray"><?= $row['estimated_duration_min'] !== null && $row['estimated_duration_min'] !== ''
                          ? htmlspecialchars((string) (int) $row['estimated_duration_min'] . ' min', ENT_QUOTES, 'UTF-8')
                          : '—' ?></span>
                      </td>
                      <td>
                        <div class="action">
                          <button class="btn secondary" type="button" data-edit-package="<?= $editJson ?>">Edit</button>
                          <button class="btn danger" type="button" data-delete-package="<?= htmlspecialchars((string) $row['id'], ENT_QUOTES, 'UTF-8') ?>" data-delete-name="<?= htmlspecialchars((string) $row['name'], ENT_QUOTES, 'UTF-8') ?>" data-delete-impact="<?= $impactJson ?>">Delete</button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>

            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:6px; padding:0 10px;">
              <div class="pill"><?= $n === 0 ? 'No rows' : ('Showing 1–' . $n . ' of ' . $n) ?></div>
            </div>
        </section>

        <div class="packages-footer">© Aqua Car Wash • Packages</div>
      </div>

      <form id="deletePackageForm" method="post" action="" style="display:none;">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="_action" value="delete" />
        <input type="hidden" name="search_q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="id" id="deletePackageId" value="" />
      </form>

      <div class="modal-overlay packages-modal" id="packagesModalOverlay" aria-hidden="true">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="packagesModalTitle">
          <div class="modal-head">
            <div class="h" id="packagesModalTitle">Add Package</div>
            <button class="iconbtn" type="button" data-close-modal aria-label="Close">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M18 6L6 18M6 6l12 12"></path>
              </svg>
            </button>
          </div>

          <div class="modal-body">
            <div class="modal-illu">
              <img src="<?= $adminStatic ?>assets/modal_illustration.png" alt="" onerror="this.style.display='none'" />
              <div class="tip">Add package name, price, duration and features. Use &quot;Save Package&quot; to apply changes.</div>
            </div>

            <form class="form" id="packageForm" method="post" action="">
              <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
              <input type="hidden" name="_action" id="pkgAction" value="create" />
              <input type="hidden" name="id" id="pkgId" value="" />
              <input type="hidden" name="search_q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" />
              <input type="hidden" name="features" id="pkgFeaturesHidden" value="" />

              <div class="field full">
                <label for="pkgName">Package Name *</label>
                <input id="pkgName" name="name" required maxlength="120" autocomplete="off" />
              </div>

              <div class="field">
                <label for="pkgPrice">Price ($)</label>
                <input id="pkgPrice" name="base_price" type="number" step="0.01" min="0" placeholder="0.00" />
              </div>

              <div class="field">
                <label for="pkgDuration">Duration (minutes)</label>
                <input id="pkgDuration" name="estimated_duration_min" type="number" min="1" step="1" placeholder="Optional" />
              </div>

              <div class="field full">
                <label for="pkgTagline">Short Description</label>
                <input id="pkgTagline" name="tagline" maxlength="500" placeholder="Shown under the package name" />
              </div>

              <div class="field full">
                <label for="pkgFeatureInput">Features</label>
                <input id="pkgFeatureInput" type="text" placeholder="Type a feature and press Enter" autocomplete="off" />
                <div class="chips" id="pkgChips"></div>
              </div>
            </form>
          </div>

          <div class="modal-foot">
            <button class="btn secondary" type="button" data-close-modal>Cancel</button>
            <button class="btn" type="submit" form="packageForm">Save Package</button>
          </div>
        </div>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
