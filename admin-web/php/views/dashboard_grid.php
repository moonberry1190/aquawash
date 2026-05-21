<?php
/** @var string $adminAssets escaped base URL ending with assets/ */
?>
      <section class="grid">
        <!-- KPI cards -->
        <div class="card col-4">
          <div class="hd">
            <div>
              <h2>Daily Earnings</h2>
              <div class="muted">vs yesterday</div>
            </div>
            <span class="badge">Live</span>
          </div>
          <div class="bd">
            <div class="kpi">
              <div class="value">$1,280</div>
              <div class="delta"><span class="up">+15.8%</span> from yesterday</div>
            </div>
            <div style="margin-top:12px;">
              <img class="imgchart" src="<?= $adminAssets ?>chart_earnings.png" alt="Earnings chart">
            </div>
          </div>
        </div>

        <div class="card col-4">
          <div class="hd">
            <div>
              <h2>Total Bookings</h2>
              <div class="muted">last 7 days</div>
            </div>
            <a class="btn secondary" href="<?= htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8') ?>bookings/index.php" style="text-decoration:none;display:inline-block;">View All</a>
          </div>
          <div class="bd">
            <div class="kpi">
              <div class="value">124</div>
              <div class="delta"><span class="down">-3.1%</span> from last week</div>
            </div>
            <div style="margin-top:12px;">
              <img class="imgchart" src="<?= $adminAssets ?>chart_bookings.png" alt="Bookings chart">
            </div>
          </div>
        </div>

        <div class="card col-4">
          <div class="hd">
            <div>
              <h2>Slot Utilization</h2>
              <div class="muted">today</div>
            </div>
            <a class="btn" href="<?= htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8') ?>slots/index.php" style="text-decoration:none;display:inline-block;">Manage slots</a>
          </div>
          <div class="bd" style="display:flex; gap:14px; align-items:center;">
            <img src="<?= $adminAssets ?>donut_utilization.png" alt="Utilization donut" style="width:120px; height:auto;">
            <div style="flex:1;">
              <div class="stat-row">
                <div class="label">Slots filled</div>
                <div class="num">87%</div>
              </div>
              <div class="stat-row">
                <div class="label">Avg. wait time</div>
                <div class="num">9 min</div>
              </div>
              <div class="stat-row">
                <div class="label">Cancellations</div>
                <div class="num">4</div>
              </div>
            </div>
          </div>
        </div>

        <!-- Earnings overview -->
        <div class="card col-7">
          <div class="hd">
            <div>
              <h2>Earnings Overview</h2>
              <div class="muted">Last 30 days (static demo)</div>
            </div>
            <div class="pill">Last 30 Days</div>
          </div>
          <div class="bd">
            <img class="imgchart" src="<?= $adminAssets ?>chart_utilization.png" alt="Utilization chart">
            <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-top:12px;">
              <div class="card" style="box-shadow:none;">
                <div class="bd">
                  <div class="muted" style="font-size:12px;">Total Revenue</div>
                  <div style="font-weight:900; font-size:18px; margin-top:6px;">$8,540</div>
                  <div class="delta" style="margin-top:4px;"><span class="up">+11.4%</span> this month</div>
                </div>
              </div>
              <div class="card" style="box-shadow:none;">
                <div class="bd">
                  <div class="muted" style="font-size:12px;">Avg. Ticket</div>
                  <div style="font-weight:900; font-size:18px; margin-top:6px;">$29.80</div>
                  <div class="muted" style="margin-top:4px; font-size:12px;">per booking</div>
                </div>
              </div>
              <div class="card" style="box-shadow:none;">
                <div class="bd">
                  <div class="muted" style="font-size:12px;">Top Package</div>
                  <div style="font-weight:900; font-size:18px; margin-top:6px;">Standard Wash</div>
                  <div class="muted" style="margin-top:4px; font-size:12px;">37% share</div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Slot timings -->
        <div class="card col-5">
          <div class="hd">
            <div>
              <h2>Slot Timings</h2>
              <div class="muted">Manage daily slot capacity</div>
            </div>
            <a class="btn" href="<?= htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8') ?>slots/index.php" style="text-decoration:none;display:inline-block;">+ Add Slot</a>
          </div>
          <div class="bd">
            <div class="slotlist">
              <div class="slot">
                <div>
                  <div class="time">9:00 AM — 10:00 AM</div>
                  <div class="muted" style="font-size:12px; margin-top:2px;">Max cars: 4</div>
                </div>
                <div class="right">
                  <div class="mini"><span style="width:75%"></span></div>
                  <button class="btn secondary" type="button">Edit</button>
                </div>
              </div>
              <div class="slot">
                <div>
                  <div class="time">10:00 AM — 11:00 AM</div>
                  <div class="muted" style="font-size:12px; margin-top:2px;">Max cars: 4</div>
                </div>
                <div class="right">
                  <div class="mini"><span style="width:68%"></span></div>
                  <button class="btn secondary" type="button">Edit</button>
                </div>
              </div>
              <div class="slot">
                <div>
                  <div class="time">11:00 AM — 12:00 PM</div>
                  <div class="muted" style="font-size:12px; margin-top:2px;">Max cars: 4</div>
                </div>
                <div class="right">
                  <div class="mini"><span style="width:82%"></span></div>
                  <button class="btn secondary" type="button">Edit</button>
                </div>
              </div>
              <div class="slot">
                <div>
                  <div class="time">1:00 PM — 2:00 PM</div>
                  <div class="muted" style="font-size:12px; margin-top:2px;">Max cars: 4</div>
                </div>
                <div class="right">
                  <div class="mini"><span style="width:64%"></span></div>
                  <button class="btn secondary" type="button">Edit</button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Packages -->
        <div class="card col-7">
          <div class="hd">
            <div>
              <h2>Packages</h2>
              <div class="muted">Create & manage your wash packages</div>
            </div>
            <a class="btn" href="<?= htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8') ?>packages/index.php" style="text-decoration:none;display:inline-block;">+ Add Package</a>
          </div>
          <div class="bd">
            <div class="packages">
              <div class="pkg">
                <img src="<?= $adminAssets ?>icon_package.png" alt="Package icon" />
                <div style="flex:1;">
                  <div class="t">Basic Wash</div>
                  <div class="p">Exterior wash • Tire cleaning</div>
                  <div class="price">$20</div>
                  <div class="meta">Duration: 20 min</div>
                </div>
                <button class="btn secondary" type="button">Edit</button>
              </div>

              <div class="pkg">
                <img src="<?= $adminAssets ?>icon_package.png" alt="Package icon" />
                <div style="flex:1;">
                  <div class="t">Standard Wash</div>
                  <div class="p">Exterior • Interior vacuum</div>
                  <div class="price">$35</div>
                  <div class="meta">Duration: 30 min</div>
                </div>
                <button class="btn secondary" type="button">Edit</button>
              </div>

              <div class="pkg">
                <img src="<?= $adminAssets ?>icon_package.png" alt="Package icon" />
                <div style="flex:1;">
                  <div class="t">Premium Wash</div>
                  <div class="p">Waxing • Polishing • Shine</div>
                  <div class="price">$50</div>
                  <div class="meta">Duration: 45 min</div>
                </div>
                <button class="btn secondary" type="button">Edit</button>
              </div>
            </div>
          </div>
        </div>

        <!-- History -->
        <div class="card col-5">
          <div class="hd">
            <div>
              <h2>History</h2>
              <div class="muted">Day-wise search (static demo)</div>
            </div>
            <button class="btn secondary" type="button">Today</button>
          </div>
          <div class="bd">
            <div style="display:flex; gap:10px; margin-bottom:12px;">
              <div class="search" style="flex:1;">
                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <circle cx="11" cy="11" r="7"></circle>
                  <path d="M21 21l-4.3-4.3"></path>
                </svg>
                <input placeholder="Search booking ID / customer..." />
              </div>
              <a class="btn" href="<?= htmlspecialchars(admin_php_href_prefix(), ENT_QUOTES, 'UTF-8') ?>bookings/index.php" style="text-decoration:none;display:inline-block;">Bookings</a>
            </div>

            <table class="table">
              <thead>
                <tr>
                  <th>Booking ID</th>
                  <th>Customer</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>#1045</td>
                  <td>John Doe</td>
                  <td><span class="badge">Completed</span></td>
                </tr>
                <tr>
                  <td>#1044</td>
                  <td>Sarah Lee</td>
                  <td><span class="badge gray">Upcoming</span></td>
                </tr>
                <tr>
                  <td>#1043</td>
                  <td>James Smith</td>
                  <td><span class="badge">Completed</span></td>
                </tr>
                <tr>
                  <td>#1042</td>
                  <td>Emma Brown</td>
                  <td><span class="badge">Completed</span></td>
                </tr>
              </tbody>
            </table>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:12px;">
              <div class="card" style="box-shadow:none;">
                <div class="bd">
                  <div class="muted" style="font-size:12px;">Customer Rating</div>
                  <div style="font-weight:900; font-size:22px; margin-top:6px;">4.8</div>
                  <div class="muted" style="font-size:12px; margin-top:4px;">1,482 reviews</div>
                </div>
              </div>
              <div class="card" style="box-shadow:none;">
                <div class="bd">
                  <div class="muted" style="font-size:12px;">Today's Revenue</div>
                  <div style="font-weight:900; font-size:22px; margin-top:6px;">$1,280</div>
                  <div class="delta" style="margin-top:4px;"><span class="up">+15.8%</span> vs yesterday</div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 footer">
          © Aqua Car Wash • Admin Dashboard (static HTML/CSS + PNG charts)
        </div>
      </section>
