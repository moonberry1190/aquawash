<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/loyalty_ml_repo.php';
require_once __DIR__ . '/../includes/loyalty_ml_runner.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token.');
    } else {
        $action = (string) ($_POST['_action'] ?? '');
        if ($action === 'run_pipeline') {
            $res = loyalty_ml_run_pipeline_web();
            admin_flash_set(($res['ok'] ?? false) ? 'ok' : 'error', (string) ($res['message'] ?? 'Unknown error.'));
        } else {
            admin_flash_set('error', 'Unknown action.');
        }
    }
    header('Location: ' . admin_php_href_prefix() . 'loyalty_ml/index.php');
    exit;
}

$flash     = admin_flash_take();
$lmCfg     = admin_config()['loyalty_ml'] ?? [];
$canRun    = !empty($lmCfg['allow_web_trigger']);
$phpDbName = (string) (admin_config()['db']['name'] ?? '');
$rows      = slot_demand_ai_rows(db());
$aiCount   = slot_demand_ai_count(db());
$csrf      = admin_csrf_token();
$successButEmpty = $flash !== null && ($flash['kind'] ?? '') === 'ok' && $aiCount === 0;

$pageTitle         = 'Slot demand AI — Admin';
$activeNav         = 'loyalty_ml';
$topbarTitle       = 'Slot demand AI';
$searchPlaceholder = 'Search…';
$adminExtraCss     = [admin_php_href_prefix() . 'assets/bookings_module.css'];

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="bookings-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert"><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Slot demand AI</div>
            <div class="p">Forecasts expected bookings per slot, compares to capacity, and stores recommendations for this screen.</div>
          </div>
          <div class="actions" style="display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center; margin-top:1rem;">
            <?php if ($canRun) : ?>
              <form method="post" style="display:inline;">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
                <input type="hidden" name="_action" value="run_pipeline" />
                <button type="submit" class="btn">Run AI scoring</button>
              </form>
            <?php else : ?>
              <span class="sub" title="Set loyalty_ml.allow_web_trigger in config to enable.">Run from server disabled</span>
            <?php endif; ?>
            <button type="button" class="btn secondary" onclick="location.reload()">Refresh view</button>
          </div>
        </div>

        <div class="card block" style="margin-top:14px;">
          <div class="h" style="margin-bottom:0.75rem;">ML models (scikit-learn)</div>
          <div style="overflow-x:auto;">
            <table class="table slot-ai-models-table">
              <thead>
                <tr>
                  <th scope="col">Role</th>
                  <th scope="col">Model</th>
                  <th scope="col">Used when</th>
                  <th scope="col">Parameters / notes</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>Primary</td>
                  <td><code>RandomForestRegressor</code></td>
                  <td>At least 8 slot rows in the training frame and booking counts are not all the same.</td>
                  <td><code>n_estimators=80</code>, <code>max_depth=8</code>, <code>random_state=42</code>, <code>n_jobs=-1</code></td>
                </tr>
                <tr>
                  <td>Fallback</td>
                  <td><code>LinearRegression</code></td>
                  <td>Fewer than 8 rows (but not the baseline case below).</td>
                  <td>Ordinary least squares on engineered features; predictions clipped to ≥ 0.</td>
                </tr>
                <tr>
                  <td>Baseline</td>
                  <td><code>mean_baseline</code></td>
                  <td>Only one row, or variance of booking counts is effectively zero.</td>
                  <td>Predicts the historical mean for every slot; confidence scaled conservatively.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="slot-ai-models-note">Per-slot confidence blends cross-validated R² (fit quality) with how extreme predicted demand is versus capacity.</p>
        </div>

        <?php if ($successButEmpty) : ?>
          <div class="flash error" role="alert">
            Scoring reported success, but <code>ai_recommendations</code> is empty. Confirm Python uses the same database as this admin
            <?php if ($phpDbName !== '') : ?>
              (<code>PGDATABASE=<?= htmlspecialchars($phpDbName, ENT_QUOTES, 'UTF-8') ?></code> in <code>ml/loyalty_ml/.env</code>)
            <?php endif; ?>
            and check the script output for errors.
          </div>
        <?php endif; ?>

        <?php if ($rows === []) : ?>
          <div class="card">
            <p><strong>No recommendations yet.</strong> Run the pipeline (button above or locally):</p>
            <pre style="overflow:auto;">cd ml/loyalty_ml
pip install -r requirements.txt
python pipeline.py</pre>
          </div>
        <?php else : ?>
          <div class="card">
            <div class="h" style="margin-bottom:0.75rem;">Slot recommendations (<?= (int) count($rows) ?>)</div>
            <div style="overflow-x:auto;">
              <table class="table">
                <thead>
                  <tr>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Booked / capacity</th>
                    <th>AI recommendation</th>
                    <th>Confidence</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($rows as $row) : ?>
                    <tr>
                      <td><?= htmlspecialchars($row['slot_date'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td><?= htmlspecialchars($row['start_time'] . '–' . $row['end_time'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td><?= (int) $row['booked_count'] ?> / <?= (int) $row['max_capacity'] ?></td>
                      <td><?= htmlspecialchars($row['recommendation_type'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td><?= htmlspecialchars(number_format($row['confidence_score'], 2), ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
