<?php

declare(strict_types=1);

/**
 * Pure HTML renderer for an invoice. Kept independent of Dompdf so we
 * can also serve the same markup as a "preview" page later if needed.
 *
 * $data shape (all values already escaped at render time):
 *   company  : ['name','address','phone','email','ntn','logo_path',
 *               'invoice_footer','currency_symbol']
 *   invoice  : ['invoice_no','issued_at','payment_status','subtotal',
 *               'tax','tax_rate','grand_total']
 *   customer : ['full_name','email','phone']
 *   booking  : ['id','slot_date','start_time','end_time','status']
 *   package  : ['name','description']
 *   vehicle  : ['plate_number','make','model','color']
 *   payment  : ['gateway','txn_id','paid_at']  (nullable when not paid yet)
 */
function render_invoice_html(array $data): string
{
    $h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

    $c   = $data['company']  ?? [];
    $inv = $data['invoice']  ?? [];
    $cu  = $data['customer'] ?? [];
    $bk  = $data['booking']  ?? [];
    $pk  = $data['package']  ?? [];
    $vh  = $data['vehicle']  ?? [];
    $pay = $data['payment']  ?? null;

    $sym  = $c['currency_symbol'] ?? 'Rs.';
    $fmt  = static fn ($n) => number_format((float) $n, 2, '.', ',');

    $statusBadge = strtolower((string) ($inv['payment_status'] ?? ''));
    $statusColor = match ($statusBadge) {
        'paid'     => '#2e7d32',
        'refunded' => '#6a1b9a',
        default    => '#c62828',
    };
    $statusBg = match ($statusBadge) {
        'paid'     => '#e8f5e9',
        'refunded' => '#f3e5f5',
        default    => '#ffebee',
    };

    $vehicleLine = trim(implode(' ', array_filter([
        (string) ($vh['make']  ?? ''),
        (string) ($vh['model'] ?? ''),
        (string) ($vh['color'] ?? '') !== '' ? '(' . $h($vh['color']) . ')' : '',
    ])));

    ob_start();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice <?= $h($inv['invoice_no'] ?? '') ?></title>
<style>
  @page { margin: 32px 36px; }
  * { box-sizing: border-box; }
  body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
         font-size: 11.5px; color: #1d2939; margin: 0; }
  h1, h2, h3 { margin: 0; }
  .row { width: 100%; }
  .row:after { content: ""; display: table; clear: both; }
  .col-half { width: 49%; float: left; }
  .col-half + .col-half { margin-left: 2%; }
  .right { text-align: right; }
  .muted { color: #667085; font-size: 10.5px; }
  .header { padding-bottom: 14px; border-bottom: 2px solid #0a84ff; margin-bottom: 18px; }
  .brand   { color: #0a84ff; font-size: 22px; font-weight: 800; letter-spacing: 0.3px; }
  .brand-sub { color: #475467; font-size: 10.5px; margin-top: 2px; }
  .invoice-meta { font-size: 11.5px; }
  .invoice-meta div { margin-bottom: 2px; }
  .invoice-no { font-size: 14px; font-weight: 800; color: #0a84ff; }
  .badge { display: inline-block; padding: 3px 10px; border-radius: 999px;
           font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; }
  .panel { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px;
           padding: 12px 14px; margin-bottom: 14px; }
  .panel h3 { font-size: 11px; color: #6b7280; text-transform: uppercase;
              letter-spacing: 0.6px; margin-bottom: 6px; font-weight: 700; }
  table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
  table.items th { text-align: left; background: #0a84ff; color: #fff;
                   font-size: 10.5px; padding: 8px 10px; font-weight: 700;
                   text-transform: uppercase; letter-spacing: 0.4px; }
  table.items td { padding: 10px; border-bottom: 1px solid #e5e7eb;
                   vertical-align: top; }
  table.totals { width: 60%; margin-left: 40%; margin-top: 12px;
                 border-collapse: collapse; }
  table.totals td { padding: 6px 10px; }
  table.totals tr td:first-child { color: #6b7280; }
  table.totals tr td:last-child { text-align: right; font-weight: 700; }
  table.totals tr.grand td { border-top: 2px solid #0a84ff; padding-top: 10px;
                             font-size: 13px; color: #0a84ff; font-weight: 800; }
  .footer { margin-top: 22px; padding-top: 12px; border-top: 1px solid #e5e7eb;
            color: #6b7280; font-size: 10.5px; text-align: center; }
</style>
</head>
<body>

  <div class="header row">
    <div class="col-half">
      <div class="brand"><?= $h($c['name'] ?? 'Aqua Wash') ?></div>
      <div class="brand-sub"><?= $h($c['address'] ?? '') ?></div>
      <div class="brand-sub"><?= $h($c['phone'] ?? '') ?> &nbsp;·&nbsp; <?= $h($c['email'] ?? '') ?></div>
      <?php if (!empty($c['ntn'])): ?>
        <div class="brand-sub">NTN: <?= $h($c['ntn']) ?></div>
      <?php endif; ?>
    </div>
    <div class="col-half right">
      <h1 style="color:#0a84ff; font-size:26px; font-weight:800;">INVOICE</h1>
      <div class="invoice-meta">
        <div class="invoice-no"><?= $h($inv['invoice_no'] ?? '') ?></div>
        <div class="muted">Issued <?= $h($inv['issued_at'] ?? '') ?></div>
        <div style="margin-top:6px;">
          <span class="badge"
                style="background: <?= $h($statusBg) ?>; color: <?= $h($statusColor) ?>;">
            <?= $h(strtoupper((string) ($inv['payment_status'] ?? 'unpaid'))) ?>
          </span>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-half">
      <div class="panel">
        <h3>Bill to</h3>
        <div style="font-weight:700;"><?= $h($cu['full_name'] ?? '—') ?></div>
        <?php if (!empty($cu['email'])): ?>
          <div class="muted"><?= $h($cu['email']) ?></div>
        <?php endif; ?>
        <?php if (!empty($cu['phone'])): ?>
          <div class="muted"><?= $h($cu['phone']) ?></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-half">
      <div class="panel">
        <h3>Booking</h3>
        <div><strong>Date:</strong> <?= $h($bk['slot_date'] ?? '') ?></div>
        <div><strong>Time:</strong>
          <?= $h($bk['start_time'] ?? '') ?> – <?= $h($bk['end_time'] ?? '') ?>
        </div>
        <?php if (!empty($vh['plate_number'])): ?>
          <div><strong>Vehicle:</strong> <?= $h($vh['plate_number']) ?>
            <?php if ($vehicleLine !== ''): ?>
              <span class="muted">— <?= $vehicleLine /* already escaped */ ?></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <table class="items">
    <thead>
      <tr>
        <th style="width:60%;">Description</th>
        <th class="right" style="width:20%;">Unit Price</th>
        <th class="right" style="width:20%;">Amount</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>
          <div style="font-weight:700;"><?= $h($pk['name'] ?? 'Service Package') ?></div>
          <?php if (!empty($pk['description'])): ?>
            <div class="muted" style="margin-top:2px;"><?= $h($pk['description']) ?></div>
          <?php endif; ?>
        </td>
        <td class="right"><?= $h($sym) ?> <?= $fmt($inv['subtotal'] ?? 0) ?></td>
        <td class="right"><?= $h($sym) ?> <?= $fmt($inv['subtotal'] ?? 0) ?></td>
      </tr>
    </tbody>
  </table>

  <table class="totals">
    <tr>
      <td>Subtotal</td>
      <td><?= $h($sym) ?> <?= $fmt($inv['subtotal'] ?? 0) ?></td>
    </tr>
    <?php if ((float) ($inv['tax'] ?? 0) > 0): ?>
      <tr>
        <td>Tax (<?= $h($inv['tax_rate'] ?? '0') ?>%)</td>
        <td><?= $h($sym) ?> <?= $fmt($inv['tax'] ?? 0) ?></td>
      </tr>
    <?php endif; ?>
    <tr class="grand">
      <td>Grand total</td>
      <td><?= $h($sym) ?> <?= $fmt($inv['grand_total'] ?? 0) ?></td>
    </tr>
  </table>

  <?php if ($pay): ?>
    <div class="panel" style="margin-top:18px;">
      <h3>Payment</h3>
      <div>
        <strong>Method:</strong> <?= $h(ucfirst((string) ($pay['gateway'] ?? 'card'))) ?>
        <?php if (!empty($pay['paid_at'])): ?>
          &nbsp;·&nbsp; <span class="muted">Paid <?= $h($pay['paid_at']) ?></span>
        <?php endif; ?>
      </div>
      <?php if (!empty($pay['txn_id'])): ?>
        <div class="muted" style="margin-top:2px;">
          Transaction: <?= $h($pay['txn_id']) ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="footer">
    <?= $h($c['invoice_footer'] ?? 'Thank you!') ?>
  </div>

</body>
</html>
    <?php
    return (string) ob_get_clean();
}
