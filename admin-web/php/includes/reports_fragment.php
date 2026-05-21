<?php

declare(strict_types=1);

require_once __DIR__ . '/reports_repo.php';
require_once __DIR__ . '/reports_render.php';

/**
 * @return array{title: string, html: string, footnotes: string, lines: list<string>}
 */
function reports_build_fragment(
    string $reportType,
    string $start,
    string $end,
    string $salesGrain,
    string $summaryGrain
): array {
    $footnotes = '';

    $shortId = static function (string $uuid): string {
        return '#' . strtoupper(substr(str_replace('-', '', $uuid), 0, 8));
    };

    $fmtTime = static function (?string $t): string {
        if ($t === null || $t === '') {
            return '—';
        }
        if (preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) {
            return $m[1] . ':' . $m[2];
        }

        return $t;
    };

    $lines = [];
    $push = static function (string $s) use (&$lines): void {
        $lines[] = $s;
    };

    switch ($reportType) {
        case 'slot_daily':
            $title = 'Daily booking slots';
            $rows = reports_slot_bookings_rows($start, $end);
            ob_start();
            ?>
            <table class="table report-table">
              <thead>
                <tr>
                  <th>Slot date</th>
                  <th>Time</th>
                  <th>Customer</th>
                  <th>Vehicle</th>
                  <th>Package</th>
                  <th>Status</th>
                  <th class="num">Price</th>
                </tr>
              </thead>
              <tbody>
            <?php foreach ($rows as $r) :
                $sd = (string) ($r['slot_date'] ?? '');
                if ($sd === '') {
                    $sd = '—';
                }
                ?>
                <tr>
                  <td><?= reports_escape($sd) ?></td>
                  <td><?= reports_escape($fmtTime($r['start_time'] ?? null)) ?> – <?= reports_escape($fmtTime($r['end_time'] ?? null)) ?></td>
                  <td><?= reports_escape(trim((string) ($r['user_name'] ?? '') ?: (string) ($r['user_email'] ?? '—'))) ?></td>
                  <td><?= reports_escape((string) ($r['plate_number'] ?? '—')) ?></td>
                  <td><?= reports_escape((string) ($r['package_name'] ?? '')) ?></td>
                  <td><?= reports_escape((string) ($r['booking_status'] ?? '')) ?></td>
                  <td class="num"><?= reports_format_money((float) ($r['final_price'] ?? 0)) ?></td>
                </tr>
            <?php endforeach; ?>
              </tbody>
            </table>
            <?php if (count($rows) === 0) : ?>
              <p class="report-empty">No bookings in this range.</p>
            <?php endif; ?>
            <?php
            $html = (string) ob_get_clean();
            $footnotes = 'Rows ordered by slot date and start time.';

            $push($title);
            $push($start . ' — ' . $end);
            $push('');
            $push(implode("\t", ['Slot date', 'Time start', 'Time end', 'Customer', 'Vehicle', 'Package', 'Status', 'Price']));
            foreach ($rows as $r) {
                $sd = (string) ($r['slot_date'] ?? '');
                if ($sd === '') {
                    $sd = '—';
                }
                $push(implode("\t", [
                    $sd,
                    $fmtTime($r['start_time'] ?? null),
                    $fmtTime($r['end_time'] ?? null),
                    trim((string) ($r['user_name'] ?? '') ?: (string) ($r['user_email'] ?? '—')),
                    (string) ($r['plate_number'] ?? '—'),
                    (string) ($r['package_name'] ?? ''),
                    (string) ($r['booking_status'] ?? ''),
                    (string) ($r['final_price'] ?? '0'),
                ]));
            }
            break;

        case 'sales':
            $title = $salesGrain === 'month' ? 'Monthly sales' : 'Daily sales';
            if ($salesGrain === 'month') {
                $series = reports_sales_monthly($start, $end);
            } else {
                $series = reports_sales_daily($start, $end);
            }
            $sumRev = 0.0;
            $sumTxn = 0;
            foreach ($series as $row) {
                $sumRev += (float) $row['revenue'];
                $sumTxn += (int) ($row['txn_count'] ?? 0);
            }
            ob_start();
            ?>
            <table class="table report-table">
              <thead>
                <tr>
                  <th><?= $salesGrain === 'month' ? 'Month' : 'Date' ?></th>
                  <th class="num">Paid txns</th>
                  <th class="num">Revenue</th>
                </tr>
              </thead>
              <tbody>
            <?php foreach ($series as $row) :
                $label = $salesGrain === 'month'
                    ? (string) ($row['month_start'] ?? '')
                    : (string) ($row['day'] ?? '');
                ?>
                <tr>
                  <td><?= reports_escape($label) ?></td>
                  <td class="num"><?= (int) ($row['txn_count'] ?? 0) ?></td>
                  <td class="num"><?= reports_format_money((float) ($row['revenue'] ?? 0)) ?></td>
                </tr>
            <?php endforeach; ?>
                <tr class="report-total">
                  <td><strong>Total</strong></td>
                  <td class="num"><strong><?= $sumTxn ?></strong></td>
                  <td class="num"><strong><?= reports_format_money($sumRev) ?></strong></td>
                </tr>
              </tbody>
            </table>
            <?php if (count($series) === 0) : ?>
              <p class="report-empty">No paid transactions in this range.</p>
            <?php endif; ?>
            <?php
            $html = (string) ob_get_clean();
            $footnotes = 'Revenue includes only transactions marked paid. Revenue is grouped by payment date (updated time).';

            $push($title);
            $push($start . ' — ' . $end);
            $push('');
            $push(implode("\t", ['Period', 'Paid txns', 'Revenue (numeric)']));
            foreach ($series as $row) {
                $label = $salesGrain === 'month'
                    ? (string) ($row['month_start'] ?? '')
                    : (string) ($row['day'] ?? '');
                $push(implode("\t", [
                    $label,
                    (string) (int) ($row['txn_count'] ?? 0),
                    (string) (float) ($row['revenue'] ?? 0),
                ]));
            }
            $push(implode("\t", ['TOTAL', (string) $sumTxn, (string) $sumRev]));
            break;

        case 'cancellations':
            $title = 'Cancelled slots';
            $rows = reports_cancellations_rows($start, $end);
            ob_start();
            ?>
            <table class="table report-table">
              <thead>
                <tr>
                  <th>Booking</th>
                  <th>Slot date</th>
                  <th>Time</th>
                  <th>Customer</th>
                  <th>Package</th>
                  <th class="num">Price</th>
                </tr>
              </thead>
              <tbody>
            <?php foreach ($rows as $r) : ?>
                <tr>
                  <td><?= reports_escape($shortId((string) $r['id'])) ?></td>
                  <td><?= reports_escape((string) ($r['slot_date'] ?? '—')) ?></td>
                  <td><?= reports_escape($fmtTime($r['start_time'] ?? null)) ?></td>
                  <td><?= reports_escape(trim((string) ($r['user_name'] ?? '') ?: (string) ($r['user_email'] ?? '—'))) ?></td>
                  <td><?= reports_escape((string) ($r['package_name'] ?? '')) ?></td>
                  <td class="num"><?= reports_format_money((float) ($r['final_price'] ?? 0)) ?></td>
                </tr>
            <?php endforeach; ?>
              </tbody>
            </table>
            <?php if (count($rows) === 0) : ?>
              <p class="report-empty">No cancelled bookings in this range.</p>
            <?php endif; ?>
            <?php
            $html = (string) ob_get_clean();

            $push($title);
            $push($start . ' — ' . $end);
            $push('');
            $push(implode("\t", ['Booking', 'Slot date', 'Time', 'Customer', 'Package', 'Price']));
            foreach ($rows as $r) {
                $push(implode("\t", [
                    $shortId((string) $r['id']),
                    (string) ($r['slot_date'] ?? '—'),
                    $fmtTime($r['start_time'] ?? null),
                    trim((string) ($r['user_name'] ?? '') ?: (string) ($r['user_email'] ?? '—')),
                    (string) ($r['package_name'] ?? ''),
                    (string) ($r['final_price'] ?? '0'),
                ]));
            }
            break;

        case 'packages':
            $title = 'Package-wise bookings';
            $rows = reports_package_totals($start, $end);
            ob_start();
            ?>
            <table class="table report-table">
              <thead>
                <tr>
                  <th>Package</th>
                  <th class="num">Bookings</th>
                  <th class="num">Sum price (non-cancelled)</th>
                </tr>
              </thead>
              <tbody>
            <?php foreach ($rows as $r) : ?>
                <tr>
                  <td><?= reports_escape((string) $r['package_name']) ?></td>
                  <td class="num"><?= (int) $r['booking_count'] ?></td>
                  <td class="num"><?= reports_format_money((float) $r['sum_final_price']) ?></td>
                </tr>
            <?php endforeach; ?>
              </tbody>
            </table>
            <?php if (count($rows) === 0) : ?>
              <p class="report-empty">No data in this range.</p>
            <?php endif; ?>
            <?php
            $html = (string) ob_get_clean();
            $footnotes = 'Bookings counted for any status; price sum excludes cancelled and refunded rows.';

            $push($title);
            $push($start . ' — ' . $end);
            $push('');
            $push(implode("\t", ['Package', 'Bookings', 'Sum price (non-cancelled)']));
            foreach ($rows as $r) {
                $push(implode("\t", [
                    (string) $r['package_name'],
                    (string) (int) $r['booking_count'],
                    (string) (float) $r['sum_final_price'],
                ]));
            }
            break;

        case 'summary':
            $title = $summaryGrain === 'month' ? 'Monthly summary' : 'Weekly summary';
            $rows = reports_summary_buckets($start, $end, $summaryGrain);
            ob_start();
            ?>
            <table class="table report-table">
              <thead>
                <tr>
                  <th>Period</th>
                  <th class="num">Paid revenue</th>
                  <th class="num">Paid txns</th>
                  <th class="num">Active bookings</th>
                  <th class="num">Cancellations</th>
                </tr>
              </thead>
              <tbody>
            <?php foreach ($rows as $r) : ?>
                <tr>
                  <td><?= reports_escape((string) $r['period_label']) ?></td>
                  <td class="num"><?= reports_format_money((float) $r['paid_revenue']) ?></td>
                  <td class="num"><?= (int) $r['paid_txn_count'] ?></td>
                  <td class="num"><?= (int) $r['active_bookings'] ?></td>
                  <td class="num"><?= (int) $r['cancellations'] ?></td>
                </tr>
            <?php endforeach; ?>
              </tbody>
            </table>
            <?php if (count($rows) === 0) : ?>
              <p class="report-empty">No data in this range.</p>
            <?php endif; ?>
            <?php
            $html = (string) ob_get_clean();
            $footnotes = 'Paid revenue and transaction counts use payment date. Booking and cancellation counts use service slot date (requires a linked slot).';

            $push($title);
            $push($start . ' — ' . $end);
            $push('');
            $push(implode("\t", ['Period', 'Paid revenue', 'Paid txns', 'Active bookings', 'Cancellations']));
            foreach ($rows as $r) {
                $push(implode("\t", [
                    (string) $r['period_label'],
                    (string) (float) $r['paid_revenue'],
                    (string) (int) $r['paid_txn_count'],
                    (string) (int) $r['active_bookings'],
                    (string) (int) $r['cancellations'],
                ]));
            }
            break;

        default:
            $title = 'Report';
            $html = '<p class="report-empty">Unknown report type.</p>';
            $footnotes = '';
            $push('Unknown report type.');
    }

    return [
        'title'     => $title,
        'html'      => $html,
        'footnotes' => $footnotes,
        'lines'     => $lines,
    ];
}
