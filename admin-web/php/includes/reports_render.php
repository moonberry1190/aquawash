<?php

declare(strict_types=1);

require_once __DIR__ . '/settings_repo.php';

/**
 * Money label consistent with other admin screens (PKR).
 */
function reports_format_money(float $n): string
{
    return 'Rs. ' . number_format($n, 0, '.', ',');
}

function reports_escape(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/**
 * Build HTML fragment (table) for PDF or on-screen preview.
 */
function reports_html_wrap(string $title, string $subtitle, string $innerTable, string $footnotes = ''): string
{
    $name = reports_escape((string) (settings_company_config()['name'] ?? 'Admin'));

    return '<!DOCTYPE html><html><head><meta charset="utf-8"/>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#0f172a;margin:24px;}
h1{font-size:18px;margin:0 0 4px 0;}
.sub{color:#64748b;font-size:11px;margin:0 0 16px 0;}
table{width:100%;border-collapse:collapse;margin-top:8px;}
th,td{border:1px solid #e5e7eb;padding:6px 8px;text-align:left;}
th{background:#f1f5f9;font-weight:700;}
tr:nth-child(even) td{background:#f8fafc;}
.foot{font-size:9px;color:#64748b;margin-top:14px;line-height:1.4;}
.num{text-align:right;}
</style></head><body>
<h1>' . reports_escape($title) . '</h1>
<p class="sub">' . reports_escape($subtitle) . ' · ' . reports_escape($name) . '</p>
' . $innerTable . '
' . ($footnotes !== '' ? '<p class="foot">' . $footnotes . '</p>' : '') . '
</body></html>';
}
