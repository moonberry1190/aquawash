<?php
declare(strict_types=1);
/** @var string $adminPhp escaped href prefix */
/** @var array $txnStats invoices_stats refunds_stats same as before */
/** @var string $chartJson */
/** @var array $revTxnDelta today/yesterday from transactions */
/** @var array $avg7d */
/** @var int $bookings7d */
/** @var list<array> $slotsToday */
/** @var list<array> $recentBookings */
?>

      <div class="bookings-page dashboard-page">
        <div class="card header-card">
          <div class="title">
            <div class="h">Dashboard</div>
            <div class="p">Real-time business metrics, payment trends, and booking mix. All money amounts in PKR unless noted.</div>
          </div>
          <div class="filters">
            <a class="btn secondary" href="<?= $adminPhp ?>bookings/index.php" style="text-decoration:none;">Bookings</a>
            <a class="btn secondary" href="<?= $adminPhp ?>transactions/index.php" style="text-decoration:none;">Transactions</a>
            <a class="btn secondary" href="<?= $adminPhp ?>invoices/index.php" style="text-decoration:none;">Invoices</a>
            <a class="btn" href="<?= $adminPhp ?>refunds/index.php" style="text-decoration:none;">Refunds<?= ((int) ($refStats['pending'] ?? 0)) > 0 ? ' (' . (int) $refStats['pending'] . ')' : '' ?></a>
            <a class="btn secondary" href="<?= $adminPhp ?>settings/index.php" style="text-decoration:none;">Settings</a>
          </div>
        </div>

        <div style="height:14px"></div>

        <section class="card block">
          <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:baseline; justify-content:space-between;">
            <h2 style="margin:0; font-size:1rem; font-weight:900;">Key metrics</h2>
            <div class="pill" style="margin:0; font-size:12px;">
              Paid today (Stripe): <strong>Rs. <?= number_format((float) ($revTxnDelta['today'] ?? 0), 0) ?></strong>
              <?php
              $y = (float) ($revTxnDelta['yesterday'] ?? 0);
              $t = (float) ($revTxnDelta['today'] ?? 0);
              if ($y > 0.0001) {
                  $p = round(100.0 * ($t - $y) / $y, 1);
                  $cls = $p >= 0 ? 'up' : 'down';
                  echo ' &nbsp; <span class="' . htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') . '">' . ($p >= 0 ? '+' : '') . htmlspecialchars((string) $p, ENT_QUOTES, 'UTF-8') . '%</span> vs yesterday';
              } else {
                  echo ' &nbsp; <span class="muted">(no paid txns yesterday)</span>';
              }
              ?>
            </div>
          </div>
          <div class="dashboard-kpis">
            <div class="kpi">
              <div class="t">Revenue today</div>
              <div class="v">Rs. <?= number_format($revenueToday, 0) ?></div>
              <div class="d">Bookings paid · slot today</div>
            </div>
            <div class="kpi">
              <div class="t">Pending today</div>
              <div class="v"><?= (int) $pendingToday ?></div>
              <div class="d">Awaiting payment</div>
            </div>
            <div class="kpi">
              <div class="t">Paid invoices</div>
              <div class="v"><?= (int) ($invStats['paid'] ?? 0) ?></div>
              <div class="d">Rs. <?= number_format((float) ($invStats['paid_amount'] ?? 0), 0) ?> all time</div>
            </div>
            <div class="kpi">
              <div class="t">Paid transactions</div>
              <div class="v"><?= (int) ($txnStats['paid'] ?? 0) ?></div>
              <div class="d"><?= (int) ($txnStats['pending'] ?? 0) ?> pending · <?= (int) ($txnStats['failed'] ?? 0) ?> failed</div>
            </div>
            <div class="kpi">
              <div class="t">Refund requests</div>
              <div class="v"><?= (int) ($refStats['pending'] ?? 0) ?></div>
              <div class="d"><?= (int) ($refStats['approved'] ?? 0) ?> approved · <?= (int) ($refStats['rejected'] ?? 0) ?> rejected</div>
            </div>
            <div class="kpi">
              <div class="t">Refunded amount</div>
              <div class="v">Rs. <?= number_format((float) ($txnStats['refunded_amount'] ?? 0), 0) ?></div>
              <div class="d"><?= (int) ($txnStats['refunded'] ?? 0) ?> refunded txns</div>
            </div>
          </div>
        </section>

        <div style="height:14px"></div>

        <div class="dashboard-charts-grid">
          <div class="card block chart-card">
            <div class="hd" style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; flex-wrap:wrap;">
              <div>
                <h2 style="margin:0;">Paid revenue (Stripe)</h2>
                <div class="muted" style="font-size:12px; margin-top:2px;">Last 7 days, successful payments only</div>
              </div>
            </div>
            <div class="bd">
              <div class="chart-wrap">
                <canvas id="chartRevenue" aria-label="Revenue last 7 days"></canvas>
              </div>
            </div>
          </div>
          <div class="card block chart-card">
            <div class="hd">
              <h2 style="margin:0;">New bookings</h2>
              <div class="muted" style="font-size:12px; margin-top:2px;">Count by day created (last 7 days)</div>
            </div>
            <div class="bd">
              <div class="chart-wrap">
                <canvas id="chartBookings" aria-label="Bookings per day"></canvas>
              </div>
            </div>
          </div>
        </div>

        <div style="height:14px"></div>

        <div class="split-2">
          <div class="card block chart-card">
            <div class="hd">
              <h2 style="margin:0;">Bookings by status</h2>
              <div class="muted" style="font-size:12px; margin-top:2px;">All time mix</div>
            </div>
            <div class="bd">
              <div class="donut-wrap chart-wrap">
                <canvas id="chartStatus" aria-label="Booking status distribution"></canvas>
              </div>
            </div>
          </div>
          <div class="card block">
            <div class="hd" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
              <div>
                <h2 style="margin:0;">Recent bookings</h2>
                <div class="muted" style="font-size:12px; margin-top:2px;">Latest activity</div>
              </div>
              <a class="btn secondary" href="<?= $adminPhp ?>bookings/index.php" style="text-decoration:none;">View all</a>
            </div>
            <div class="bd" style="padding-top:0;">
              <div style="overflow:auto;">
                <table class="table compact">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>Customer</th>
                      <th>Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if ($recentBookings === []) : ?>
                      <tr><td colspan="3" class="muted" style="text-align:center; padding:20px;">No bookings yet.</td></tr>
                    <?php else : ?>
                      <?php foreach ($recentBookings as $r) : ?>
                        <?php
                        $id = (string) ($r['id'] ?? '');
                        $st = (string) ($r['booking_status'] ?? 'pending');
                        $ui = dashboard_booking_status_ui($st);
                        $who = trim((string) ($r['user_name'] ?? ''));
                        if ($who === '') {
                            $who = (string) ($r['user_email'] ?? '—');
                        }
                        ?>
                        <tr>
                          <td>
                            <a href="<?= $adminPhp ?>bookings/index.php?q=<?= urlencode($id) ?>" style="font-weight:800; color:var(--bm-green-2, #15803d); text-decoration:none;"><?= htmlspecialchars(dashboard_booking_short_id($id), ENT_QUOTES, 'UTF-8') ?></a>
                          </td>
                          <td>
                            <div style="font-weight:700;"><?= htmlspecialchars($who, ENT_QUOTES, 'UTF-8') ?></div>
                            <?php if (!empty($r['package_name'])) : ?>
                              <div class="muted" style="font-size:11px;"><?= htmlspecialchars((string) $r['package_name'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                          </td>
                          <td><span class="status <?= htmlspecialchars($ui['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($ui['label'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <div style="height:14px"></div>

        <div class="split-2">
          <div class="card block chart-card">
            <div class="hd">
              <h2 style="margin:0;">Top packages</h2>
              <div class="muted" style="font-size:12px; margin-top:2px;">By number of bookings (all time)</div>
            </div>
            <div class="bd">
              <div class="pkg-bar-wrap chart-wrap">
                <canvas id="chartPackages" aria-label="Top packages"></canvas>
              </div>
            </div>
          </div>
          <div class="card block">
            <div class="hd" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
              <div>
                <h2 style="margin:0;">Today&rsquo;s slots</h2>
                <div class="muted" style="font-size:12px; margin-top:2px;">Utilization = booked ÷ capacity</div>
              </div>
              <a class="btn secondary" href="<?= $adminPhp ?>slots/index.php" style="text-decoration:none;">Manage slots</a>
            </div>
            <div class="bd">
              <?php if ($slotsToday === []) : ?>
                <p class="muted" style="margin:0; padding:8px 0;">No slot rows for today&rsquo;s date.</p>
              <?php else : ?>
                <div class="slotlist">
                  <?php foreach ($slotsToday as $sl) : ?>
                    <?php
                    $t0 = $sl['start_time'] ?? '';
                    $t1 = $sl['end_time'] ?? '';
                    if (is_string($t0) && strlen($t0) > 5) {
                        $t0 = substr($t0, 0, 5);
                    }
                    if (is_string($t1) && strlen($t1) > 5) {
                        $t1 = substr($t1, 0, 5);
                    }
                    $u = (float) ($sl['utilization'] ?? 0);
                    $w = (int) round(min(100, $u));
                    ?>
                    <div class="slotrow" style="grid-template-columns: 1.2fr 1fr;">
                      <div>
                        <div class="time"><?= htmlspecialchars((string) $t0, ENT_QUOTES, 'UTF-8') ?> &ndash; <?= htmlspecialchars((string) $t1, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="muted" style="font-size:12px; margin-top:2px;"><?= (int) ($sl['booked_count'] ?? 0) ?> / <?= (int) ($sl['max_capacity'] ?? 0) ?> cars</div>
                      </div>
                      <div>
                        <div class="bar"><span style="width:<?= $w ?>%;"></span></div>
                        <div class="muted" style="font-size:11px; margin-top:4px; text-align:right;"><?= htmlspecialchars((string) $u, ENT_QUOTES, 'UTF-8') ?>%</div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
            <div style="padding: 0 14px 14px; display:grid; grid-template-columns:1fr 1fr; gap:10px;">
              <div class="card" style="box-shadow:none; border:1px solid var(--bm-border, #e5e7eb);">
                <div class="bd" style="padding:12px;">
                  <div class="muted" style="font-size:12px; font-weight:800;">Avg. paid ticket (7d)</div>
                  <div style="font-weight:900; font-size:20px; margin-top:4px;">Rs. <?= number_format((float) ($avg7d['avg'] ?? 0), 0) ?></div>
                  <div class="muted" style="font-size:12px; margin-top:4px;"><?= (int) ($avg7d['count'] ?? 0) ?> payments</div>
                </div>
              </div>
              <div class="card" style="box-shadow:none; border:1px solid var(--bm-border, #e5e7eb);">
                <div class="bd" style="padding:12px;">
                  <div class="muted" style="font-size:12px; font-weight:800;">New bookings (7d)</div>
                  <div style="font-weight:900; font-size:20px; margin-top:4px;"><?= (int) $bookings7d ?></div>
                  <div class="muted" style="font-size:12px; margin-top:4px;">Created in app / admin</div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div style="height:20px"></div>
        <div class="muted" style="text-align:right; font-size:11px; padding:0 4px 8px;">Charts use Chart.js · Data from PostgreSQL</div>
      </div>

      <script type="application/json" id="dashboard-chart-data"><?= $chartJson ?></script>
