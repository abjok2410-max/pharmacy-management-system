<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/sales_helpers.php';
require_once __DIR__ . '/../../includes/simplepdf.php';
require_login();
if (!can_see_sales()) { http_response_code(403); exit('403'); }
$data = load_sale((int)($_GET['id'] ?? 0));
if (!$data) { http_response_code(404); exit('Sale not found.'); }
['sale' => $s, 'items' => $items] = $data;
$cur = setting('currency', 'TZS');
$m = fn($n) => $cur . ' ' . number_format((float)$n, 2);
$pdf = new SimplePdf();
$L = 40; $R = 555; $gray = [0.4, 0.4, 0.4]; $pine = [0.07, 0.25, 0.23];

$y = 50;
$pdf->text($L, $y, $pdf->fit(setting('pharmacy_name'), 330, 17, true), 17, true, 'L', $pine);
$pdf->text($R, $y, 'INVOICE', 20, true, 'R', $pine);
$y += 16;
foreach (array_filter([setting('address'), setting('phone') ? 'Tel: ' . setting('phone') : '', setting('whatsapp') ? 'WhatsApp: ' . setting('whatsapp') : '']) as $line) { $pdf->text($L, $y, $pdf->fit($line, 330, 9), 9, false, 'L', $gray); $y += 12; }
$pdf->text($R, 66, $s['invoice_no'], 10, true, 'R'); $pdf->text($R, 79, substr($s['created_at'], 0, 16), 9, false, 'R', $gray);
$y = max($y, 95) + 10;

$pdf->text($L, $y, 'Bill to', 9, false, 'L', $gray); $pdf->text($R, $y, 'Served by', 9, false, 'R', $gray); $y += 13;
$pdf->text($L, $y, $s['customer_name'] ?? 'Walk-in customer', 11, true); $pdf->text($R, $y, $s['cashier'], 10, false, 'R'); $y += 13;
if ($s['customer_phone']) { $pdf->text($L, $y, $s['customer_phone'], 9, false, 'L', $gray); $y += 12; }
$y += 12;

$header = function (float $y) use ($pdf, $L, $R) {
    $pdf->rect($L, $y - 11, $R - $L, 18, [0.9, 0.94, 0.93]);
    $pdf->text($L + 4, $y + 1, 'Medicine', 9, true); $pdf->text(300, $y + 1, 'Batch', 9, true);
    $pdf->text(395, $y + 1, 'Qty', 9, true, 'R'); $pdf->text(475, $y + 1, 'Price', 9, true, 'R'); $pdf->text($R - 4, $y + 1, 'Total', 9, true, 'R');
};
$header($y); $y += 20;
foreach ($items as $i) {
    if ($y > 770) { $pdf->newPage(); $y = 55; $header($y); $y += 20; }
    $pdf->text($L + 4, $y, $pdf->fit($i['name'], 245, 10), 10);
    $pdf->text(300, $y, $pdf->fit($i['batch_no'], 70, 9), 9, false, 'L', $gray);
    $pdf->text(395, $y, (string)(int)$i['quantity'], 10, false, 'R');
    $pdf->text(475, $y, number_format((float)$i['unit_price'], 2), 10, false, 'R');
    $pdf->text($R - 4, $y, number_format((float)$i['line_total'], 2), 10, false, 'R');
    $y += 5; $pdf->line($L, $y, $R, $y, 0.4, [0.88, 0.88, 0.88]); $y += 13;
}
if ($y > 650) { $pdf->newPage(); $y = 55; }
$y += 6; $bal = round($s['total'] - $s['paid'], 2);
$row = function (string $label, string $val, bool $bold = false, array $rgb = [0, 0, 0], float $size = 10) use ($pdf, &$y, $R) {
    $pdf->text(380, $y, $label, $size, $bold, 'L', $rgb); $pdf->text($R - 4, $y, $val, $size, $bold, 'R', $rgb); $y += $size + 5;
};
$row('Subtotal', $m($s['subtotal']));
if ($s['discount'] > 0) $row('Discount', '- ' . $m($s['discount']));
if ($s['tax'] > 0) $row('Tax', $m($s['tax']));
$pdf->line(380, $y - 6, $R, $y - 6, 0.6, [0.5, 0.5, 0.5]); $y += 4;
$row('Total', $m($s['total']), true, $pine, 12);
$row('Paid (' . method_label($s['payment_method']) . ')', $m($s['paid']));
if ($bal > 0.005) $row('Balance due', $m($bal), true, [0.78, 0.22, 0.18]);
$row('Status', ucfirst($s['payment_status']));
if ($s['notes']) { $y += 8; $pdf->text($L, $y, 'Note: ' . $pdf->fit($s['notes'], 480, 9), 9, false, 'L', $gray); }
if (setting('receipt_footer')) $pdf->text(($L + $R) / 2, 810, $pdf->fit(str_replace(["\r", "\n"], ' ', setting('receipt_footer')), 500, 9), 9, false, 'C', $gray);
$pdf->output($s['invoice_no'] . '.pdf');
