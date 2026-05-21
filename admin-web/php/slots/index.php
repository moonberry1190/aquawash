<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';
require_once __DIR__ . '/../includes/admin_flash.php';
require_once __DIR__ . '/../includes/slots_repo.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf($_POST['_csrf'] ?? null)) {
        admin_flash_set('error', 'Invalid session token.');
        header('Location: ' . admin_php_href_prefix() . 'slots/index.php#templates');
        exit;
    }

    $action = (string) ($_POST['_action'] ?? '');

    try {
        if ($action === 'template_upsert' || $action === 'template_delete') {
            $group = (string) ($_POST['group'] ?? '');
            if ($group !== 'weekday' && $group !== 'weekend') {
                admin_flash_set('error', 'Invalid template group.');
                header('Location: ' . admin_php_href_prefix() . 'slots/index.php#templates');
                exit;
            }
            $tStart = trim((string) ($_POST['start_time'] ?? ''));
            $tEnd   = trim((string) ($_POST['end_time']   ?? ''));
            if ($tStart === '' || $tEnd === '') {
                admin_flash_set('error', 'Start and end time are required.');
                header('Location: ' . admin_php_href_prefix() . 'slots/index.php#templates');
                exit;
            }
            if (strlen($tStart) === 5) $tStart .= ':00';
            if (strlen($tEnd)   === 5) $tEnd   .= ':00';

            if ($action === 'template_upsert') {
                $cap = (int) ($_POST['max_capacity'] ?? 0);
                if ($cap < 1) {
                    admin_flash_set('error', 'Max cars must be at least 1.');
                    header('Location: ' . admin_php_href_prefix() . 'slots/index.php#templates');
                    exit;
                }
                // If the user renamed the time range, wipe the old row in that group first.
                $origStart = trim((string) ($_POST['orig_start'] ?? ''));
                $origEnd   = trim((string) ($_POST['orig_end']   ?? ''));
                if (strlen($origStart) === 5) $origStart .= ':00';
                if (strlen($origEnd)   === 5) $origEnd   .= ':00';
                if ($origStart !== '' && $origEnd !== '' &&
                    ($origStart !== $tStart || $origEnd !== $tEnd)) {
                    slots_delete_template_group($group, $origStart, $origEnd);
                }

                if ($group === 'weekday') {
                    slots_upsert_weekday_defaults($tStart, $tEnd, $cap);
                } else {
                    slots_upsert_weekend_defaults($tStart, $tEnd, $cap);
                }
                admin_flash_set('ok', ucfirst($group) . ' slot saved.');
            } else {
                slots_delete_template_group($group, $tStart, $tEnd);
                admin_flash_set('ok', ucfirst($group) . ' slot deleted.');
            }
            header('Location: ' . admin_php_href_prefix() . 'slots/index.php#templates');
            exit;
        }
    } catch (PDOException $e) {
        admin_flash_set('error', 'Database error.');
    }

    header('Location: ' . admin_php_href_prefix() . 'slots/index.php#templates');
    exit;
}

$templateGroups = slots_list_templates_grouped();
$flash = admin_flash_take();

$pageTitle = 'Slots — Aqua Car Wash Admin';
$activeNav = 'slots';
$topbarTitle = 'Slots';
$searchPlaceholder = '';
$adminExtraCss = [admin_php_href_prefix() . 'assets/slots_module.css'];

$csrf = admin_csrf_token();
$adminStatic = htmlspecialchars(admin_static_base_url(), ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/../includes/admin_layout.php';

?>
      <div class="slots-page">
        <?php if ($flash !== null) : ?>
          <div class="flash <?= $flash['kind'] === 'ok' ? 'ok' : 'error' ?>" role="alert"><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="card header-card">
          <div class="title">
            <div class="h">Slot Management</div>
            <div class="p">Define your weekday and weekend schedules once. These slots automatically apply to every day &mdash; no per-date setup needed.</div>
          </div>
          <div class="filters">
            <button class="btn secondary" type="button" data-open-template-modal data-group="weekday">+ Add weekday slot</button>
            <button class="btn" type="button" data-open-template-modal data-group="weekend">+ Add weekend slot</button>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="card full-width" id="templates" style="padding:18px;">
          <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
            <div>
              <div style="font-weight:900; font-size:15px;">Recurring slots</div>
              <div style="color:#64748b; font-size:12px;">A weekday entry applies to <b>Monday &ndash; Friday</b>. A weekend entry applies to <b>Saturday &amp; Sunday</b>. Add 5&ndash;7 weekday slots and 8&ndash;10 weekend slots as needed.</div>
            </div>
          </div>

          <div class="tpl-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
            <?php
            $renderGroup = function (string $group, string $label, string $sub, array $rows) use ($csrf) {
                ?>
                <div class="card" style="padding:14px;">
                  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                    <div>
                      <div style="font-weight:800;"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></div>
                      <div style="color:#64748b; font-size:12px;"><?= htmlspecialchars($sub, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <button class="btn secondary" type="button" data-open-template-modal data-group="<?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>">+ Add</button>
                  </div>
                  <?php if ($rows === []) : ?>
                    <div style="color:#64748b; font-size:13px; padding:8px 0;">No slots yet. Click <b>+ Add</b> to create one.</div>
                  <?php else : ?>
                    <table class="table" style="width:100%; border-collapse:collapse; font-size:13px;">
                      <thead>
                        <tr>
                          <th style="text-align:left; padding:8px; border-bottom:1px solid #e5e7eb;">Time</th>
                          <th style="text-align:left; padding:8px; border-bottom:1px solid #e5e7eb;">Max cars</th>
                          <th style="text-align:right; padding:8px; border-bottom:1px solid #e5e7eb;">Actions</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($rows as $r) :
                            $payload = [
                                'group'      => $group,
                                'orig_start' => $r['start_time'],
                                'orig_end'   => $r['end_time'],
                                'start_time' => $r['start_time'],
                                'end_time'   => $r['end_time'],
                                'capacity'   => $r['capacity'],
                            ];
                            $payloadJson = htmlspecialchars(json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                            ?>
                          <tr>
                            <td style="padding:8px; border-bottom:1px solid #f1f5f9;">
                              <b><?= htmlspecialchars($r['start_time'], ENT_QUOTES, 'UTF-8') ?> &ndash; <?= htmlspecialchars($r['end_time'], ENT_QUOTES, 'UTF-8') ?></b>
                            </td>
                            <td style="padding:8px; border-bottom:1px solid #f1f5f9;">
                              <?= (int) $r['capacity'] ?>
                              <?php if ($r['inconsistent']) : ?>
                                <span class="badge" style="background:rgba(245,158,11,.15); color:#92400e; margin-left:6px;">mixed</span>
                              <?php endif; ?>
                            </td>
                            <td style="padding:8px; border-bottom:1px solid #f1f5f9; text-align:right;">
                              <button class="btn secondary" type="button" data-open-template-modal data-template='<?= $payloadJson ?>'>Edit</button>
                              <form method="post" style="display:inline;" onsubmit="return confirm('Delete this <?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?> slot from every day in the group?');">
                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
                                <input type="hidden" name="_action" value="template_delete" />
                                <input type="hidden" name="group" value="<?= htmlspecialchars($group, ENT_QUOTES, 'UTF-8') ?>" />
                                <input type="hidden" name="start_time" value="<?= htmlspecialchars($r['start_time'], ENT_QUOTES, 'UTF-8') ?>" />
                                <input type="hidden" name="end_time" value="<?= htmlspecialchars($r['end_time'], ENT_QUOTES, 'UTF-8') ?>" />
                                <button class="btn danger" type="submit">Delete</button>
                              </form>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  <?php endif; ?>
                </div>
                <?php
            };
            $renderGroup('weekday', 'Weekday schedule', 'Applies to Monday through Friday.', $templateGroups['weekday']);
            $renderGroup('weekend', 'Weekend schedule', 'Applies to Saturday and Sunday.',    $templateGroups['weekend']);
            ?>
          </div>

          <?php if (!empty($templateGroups['other'])) : ?>
            <div style="margin-top:14px; font-size:12px; color:#92400e; background:rgba(245,158,11,.12); border:1px solid rgba(245,158,11,.25); padding:10px 12px; border-radius:10px;">
              You have <?= count($templateGroups['other']) ?> legacy slot row(s) with no day assigned. They are not managed from this panel &mdash; clean them up via the database if needed.
            </div>
          <?php endif; ?>
        </section>

        <div class="slots-footer">© Aqua Car Wash • Slots</div>
      </div>

      <div class="modal-overlay slots-modal" id="tplModalOverlay" aria-hidden="true">
        <div class="modal" role="dialog" aria-labelledby="tplModalTitle">
          <div class="modal-head">
            <div class="h" id="tplModalTitle">Save slot</div>
            <button class="iconbtn" type="button" data-close-tpl-modal aria-label="Close">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"></path></svg>
            </button>
          </div>
          <div class="modal-body">
            <div class="modal-illu">
              <div class="tip" id="tplModalTip">Applies to every day in the selected group.</div>
            </div>
            <form class="form" method="post" id="tplForm">
              <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
              <input type="hidden" name="_action" value="template_upsert" />
              <input type="hidden" name="group" id="tplGroup" value="weekday" />
              <input type="hidden" name="orig_start" id="tplOrigStart" value="" />
              <input type="hidden" name="orig_end" id="tplOrigEnd" value="" />

              <div class="field">
                <label for="tplStart">Start time *</label>
                <input type="time" name="start_time" id="tplStart" required />
              </div>
              <div class="field">
                <label for="tplEnd">End time *</label>
                <input type="time" name="end_time" id="tplEnd" required />
              </div>
              <div class="field">
                <label for="tplCap">Max cars *</label>
                <input type="number" name="max_capacity" id="tplCap" min="1" step="1" value="4" required />
              </div>
              <div class="field full" style="font-size:12px; color:#64748b;">
                Saving will apply this slot to every day in the chosen group so the schedule stays in sync.
              </div>
            </form>
          </div>
          <div class="modal-foot">
            <button type="button" class="btn secondary" data-close-tpl-modal>Cancel</button>
            <button type="submit" class="btn" form="tplForm">Save slot</button>
          </div>
        </div>
      </div>

      <script>
        (function () {
          var overlay = document.getElementById('tplModalOverlay');
          if (!overlay) return;
          var title   = document.getElementById('tplModalTitle');
          var tip     = document.getElementById('tplModalTip');
          var grp     = document.getElementById('tplGroup');
          var oSt     = document.getElementById('tplOrigStart');
          var oEn     = document.getElementById('tplOrigEnd');
          var st      = document.getElementById('tplStart');
          var en      = document.getElementById('tplEnd');
          var cap     = document.getElementById('tplCap');

          function open(group, preset) {
            grp.value = group;
            if (preset) {
              title.textContent = 'Edit ' + group + ' slot';
              oSt.value = preset.orig_start || preset.start_time || '';
              oEn.value = preset.orig_end   || preset.end_time   || '';
              st.value  = (preset.start_time || '').slice(0,5);
              en.value  = (preset.end_time   || '').slice(0,5);
              cap.value = preset.capacity != null ? preset.capacity : 4;
            } else {
              title.textContent = 'Add ' + group + ' slot';
              oSt.value = '';
              oEn.value = '';
              st.value  = '';
              en.value  = '';
              cap.value = 4;
            }
            tip.textContent = group === 'weekday'
              ? 'Applies to Monday – Friday.'
              : 'Applies to Saturday + Sunday.';
            overlay.classList.add('show');
            overlay.setAttribute('aria-hidden', 'false');
          }
          function close() {
            overlay.classList.remove('show');
            overlay.setAttribute('aria-hidden', 'true');
          }

          document.querySelectorAll('[data-open-template-modal]').forEach(function (btn) {
            btn.addEventListener('click', function () {
              var raw = btn.getAttribute('data-template');
              var preset = null;
              if (raw) {
                try { preset = JSON.parse(raw); } catch (_) { preset = null; }
              }
              var group = (preset && preset.group) || btn.getAttribute('data-group') || 'weekday';
              open(group, preset);
            });
          });
          document.querySelectorAll('[data-close-tpl-modal]').forEach(function (b) {
            b.addEventListener('click', close);
          });
          overlay.addEventListener('click', function (e) {
            if (e.target === overlay) close();
          });
          document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && overlay.classList.contains('show')) close();
          });
        })();
      </script>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
