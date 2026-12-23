<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('reports.view');
$pdo = db(); $cur = setting('currency', 'TZS');
$today = date('Y-m-d'); $nearDays = (int)setting('near_expiry_days', '90');
$tabs = ['sales' => 'Sales', 'profit' => 'Profit', 'best' => 'Best-selling', 'purchases' => 'Purchases', 'stock' => 'Stock', 'expiry' => 'Expiry', 'payments' => 'Payments'];
$tab = array_key_exists($_GET['tab'] ?? '', $tabs) ? $_GET['tab'] : 'sales';

$okDate = function ($d) { $x = DateTime::createFromFormat('Y-m-d', (string)$d); return $x && $x->format('Y-m-d') === $d; };
$from = $okDate($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to = $okDate($_GET['to'] ?? '') ? $_GET['to'] : $today;
if ($from > $to) [$from, $to] = [$to, $from];
$toEx = date('Y-m-d', strtotime("$to +1 day"));
$group = in_array($_GET['group'] ?? '', ['day', 'week', 'month'], true) ? $_GET['group'] : 'day';
$g = ['day' => 'DATE(s.created_at)', 'week' => 'DATE_SUB(DATE(s.created_at), INTERVAL WEEKDAY(s.created_at) DAY)', 'month' => "DATE_FORMAT(s.created_at, '%Y-%m')"][$group];
$gLabel = ['day' => 'Date', 'week' => 'Week starting (Monday)', 'month' => 'Month'][$group];
$rng = [$from, $toEx];

function sum_row(array $rows, array $sumIdx, int $ncols): array {
    $t = array_fill(0, $ncols, ''); $t[0] = 'Total';
    foreach ($sumIdx as $i) $t[$i] = array_sum(array_map(fn($r) => (float)$r[$i], $rows));
    return $t;
}
$tables = []; $note = '';

if ($tab === 'sales') {
    $st = $pdo->prepare("SELECT $g AS period, COUNT(*), SUM(s.subtotal), SUM(s.discount), SUM(s.tax), SUM(s.total), SUM(s.paid), SUM(s.total - s.paid)
        FROM sales s WHERE s.created_at >= ? AND s.created_at < ? GROUP BY period ORDER BY period DESC");
    $st->execute($rng); $rows = $st->fetchAll(PDO::FETCH_NUM);
    $cols = [[$gLabel, 'text'], ['Invoices', 'int'], ['Subtotal', 'money'], ['Discount', 'money'], ['Tax', 'money'], ['Total sales', 'money'], ['Paid', 'money'], ['Unpaid', 'money']];
    $tables[] = ['title' => 'Sales by ' . $group, 'cols' => $cols, 'rows' => $rows, 'totals' => sum_row($rows, [1, 2, 3, 4, 5, 6, 7], 8)];
} elseif ($tab === 'profit') {
    $st = $pdo->prepare("SELECT $g AS period, COUNT(*), SUM(s.subtotal - s.discount), SUM(s.subtotal - s.discount - s.profit), SUM(s.profit)
        FROM sales s WHERE s.created_at >= ? AND s.created_at < ? GROUP BY period ORDER BY period DESC");
    $st->execute($rng); $rows = $st->fetchAll(PDO::FETCH_NUM);
    foreach ($rows as &$r) $r[] = $r[2] > 0 ? $r[4] / $r[2] * 100 : 0;
    unset($r);
    $tot = sum_row($rows, [1, 2, 3, 4], 6); $tot[5] = $tot[2] > 0 ? $tot[4] / $tot[2] * 100 : 0;
    $tables[] = ['title' => 'Profit by ' . $group, 'cols' => [[$gLabel, 'text'], ['Invoices', 'int'], ['Revenue (after discount)', 'money'], ['Cost of medicines', 'money'], ['Profit', 'money'], ['Margin', 'pct']], 'rows' => $rows, 'totals' => $tot];
    $note = 'Revenue is the sales amount after discount and before tax. Cost uses the purchase price of the batch that was sold.';
} elseif ($tab === 'best') {
    $st = $pdo->prepare('SELECT m.name, m.brand, SUM(si.quantity) q, SUM(si.line_total) rev, SUM(si.line_total - si.quantity * si.unit_cost) pr
        FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN medicines m ON m.id = si.medicine_id
        WHERE s.created_at >= ? AND s.created_at < ? GROUP BY m.id, m.name, m.brand ORDER BY q DESC, rev DESC LIMIT 50');
    $st->execute($rng); $rows = []; $i = 0;
    foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) { $i++; $rows[] = [$i, $r[0], $r[1] ?? '', $r[2], $r[3], $r[4]]; }
    $tables[] = ['title' => 'Top 50 medicines by quantity sold', 'cols' => [['#', 'int'], ['Medicine', 'text'], ['Brand', 'text'], ['Quantity sold', 'int'], ['Sales', 'money'], ['Gross profit', 'money']], 'rows' => $rows, 'totals' => null];
    $note = 'Gross profit is before any discount given on the invoice.';
} elseif ($tab === 'purchases') {
    $st = $pdo->prepare('SELECT s.name, COUNT(p.id), SUM(p.total), SUM(p.paid), SUM(p.total - p.paid) FROM purchases p JOIN suppliers s ON s.id = p.supplier_id
        WHERE p.purchase_date >= ? AND p.purchase_date <= ? GROUP BY s.id, s.name ORDER BY SUM(p.total) DESC');
    $st->execute([$from, $to]); $rows = $st->fetchAll(PDO::FETCH_NUM);
    $tables[] = ['title' => 'Purchases by supplier', 'cols' => [['Supplier', 'text'], ['Purchases', 'int'], ['Total', 'money'], ['Paid', 'money'], ['Still owed', 'money']], 'rows' => $rows, 'totals' => sum_row($rows, [1, 2, 3, 4], 5)];
    $st = $pdo->prepare('SELECT m.name, SUM(pi.quantity), SUM(pi.line_total) FROM purchase_items pi JOIN purchases p ON p.id = pi.purchase_id JOIN medicines m ON m.id = pi.medicine_id
        WHERE p.purchase_date >= ? AND p.purchase_date <= ? GROUP BY m.id, m.name ORDER BY SUM(pi.line_total) DESC LIMIT 50');
    $st->execute([$from, $to]); $rows = $st->fetchAll(PDO::FETCH_NUM);
    $tables[] = ['title' => 'Medicines purchased (top 50 by cost)', 'cols' => [['Medicine', 'text'], ['Quantity', 'int'], ['Cost', 'money']], 'rows' => $rows, 'totals' => null];
} elseif ($tab === 'stock') {
    $rows = []; $note = 'Stock report is as of now and ignores the date range.';
    foreach ($pdo->query('SELECT m.name, m.brand, c.name, COALESCE(SUM(b.quantity),0), m.min_stock, COALESCE(SUM(b.quantity * b.purchase_price),0), COALESCE(SUM(b.quantity * b.selling_price),0)
        FROM medicines m LEFT JOIN categories c ON c.id = m.category_id LEFT JOIN medicine_batches b ON b.medicine_id = m.id WHERE m.is_active = 1 GROUP BY m.id, c.name ORDER BY m.name')->fetchAll(PDO::FETCH_NUM) as $r) {
        $status = $r[3] <= 0 ? 'Out of stock' : ($r[3] <= $r[4] ? 'Low' : 'OK');
        $rows[] = [$r[0], $r[1] ?? '', $r[2] ?? '', $r[3], $r[4], $status, $r[5], $r[6]];
    }
    $tot = sum_row($rows, [3, 6, 7], 8);
    $tables[] = ['title' => 'Stock report (active medicines)', 'cols' => [['Medicine', 'text'], ['Brand', 'text'], ['Category', 'text'], ['In stock', 'int'], ['Minimum', 'int'], ['Status', 'text'], ['Value at cost', 'money'], ['Value at selling price', 'money']], 'rows' => $rows, 'totals' => $tot];
} elseif ($tab === 'expiry') {
    $limit = date('Y-m-d', strtotime("+$nearDays days")); $rows = [];
    $note = "Shows expired batches and batches that expire within $nearDays days (change this in Settings). Stock report ignores the date range.";
    $st = $pdo->prepare('SELECT m.name, b.batch_no, b.expiry_date, b.quantity, b.quantity * b.purchase_price FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id
        WHERE b.quantity > 0 AND b.expiry_date <= ? ORDER BY b.expiry_date, m.name');
    $st->execute([$limit]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) {
        $left = (int)((strtotime($r[2]) - strtotime($today)) / 86400);
        $rows[] = [$r[0], $r[1], $r[2], $left, $left < 0 ? 'Expired' : 'Near expiry', $r[3], $r[4]];
    }
    $tables[] = ['title' => 'Expired and near-expiry stock', 'cols' => [['Medicine', 'text'], ['Batch', 'text'], ['Expiry date', 'text'], ['Days left', 'int'], ['Status', 'text'], ['Quantity', 'int'], ['Value at cost', 'money']], 'rows' => $rows, 'totals' => sum_row($rows, [5, 6], 7)];
} else {
    foreach (['sale' => 'Money received from customers', 'purchase' => 'Money paid to suppliers'] as $type => $title) {
        $st = $pdo->prepare('SELECT method, COUNT(*), SUM(amount) FROM payments WHERE type = ? AND paid_at >= ? AND paid_at < ? GROUP BY method ORDER BY SUM(amount) DESC');
        $st->execute([$type, $from, $toEx]); $rows = [];
        foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) $rows[] = [ucfirst(str_replace('_', ' ', $r[0])), $r[1], $r[2]];
        $tables[] = ['title' => $title, 'cols' => [['Method', 'text'], ['Payments', 'int'], ['Amount', 'money']], 'rows' => $rows, 'totals' => sum_row($rows, [1, 2], 3)];
    }
    $rows = $pdo->query('SELECT c.name, c.phone, COUNT(s.id), SUM(s.total - s.paid) FROM sales s JOIN customers c ON c.id = s.customer_id WHERE s.total - s.paid > 0.005 GROUP BY c.id, c.name, c.phone ORDER BY SUM(s.total - s.paid) DESC')->fetchAll(PDO::FETCH_NUM);
    foreach ($rows as &$r) $r[1] = $r[1] ?? '';
    unset($r);
    $tables[] = ['title' => 'Customers who owe (now)', 'cols' => [['Customer', 'text'], ['Phone', 'text'], ['Open invoices', 'int'], ['Balance', 'money']], 'rows' => $rows, 'totals' => sum_row($rows, [2, 3], 4)];
    $rows = $pdo->query('SELECT s.name, s.phone, COUNT(p.id), SUM(p.total - p.paid) FROM purchases p JOIN suppliers s ON s.id = p.supplier_id WHERE p.total - p.paid > 0.005 GROUP BY s.id, s.name, s.phone ORDER BY SUM(p.total - p.paid) DESC')->fetchAll(PDO::FETCH_NUM);
    foreach ($rows as &$r) $r[1] = $r[1] ?? '';
    unset($r);
    $tables[] = ['title' => 'Suppliers you owe (now)', 'cols' => [['Supplier', 'text'], ['Phone', 'text'], ['Open purchases', 'int'], ['Balance', 'money']], 'rows' => $rows, 'totals' => sum_row($rows, [2, 3], 4)];
    $note = 'Money received and paid depends on the date range. The lists of who owes and who is owed are as of now.';
}

$noRange = in_array($tab, ['stock', 'expiry'], true);

// ---- CSV export ----
if (isset($_GET['export'])) {
    $safe = function ($v, $type) {
        if ($type === 'money') return number_format((float)$v, 2, '.', '');
        if ($type === 'pct') return number_format((float)$v, 1, '.', '');
        $v = (string)$v; return ($v !== '' && strpos("=+-@", $v[0]) !== false) ? "'" . $v : $v;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="report-' . $tab . '-' . $from . '-to-' . $to . '.csv"');
    echo "\xEF\xBB\xBF"; $o = fopen('php://output', 'w');
    fputcsv($o, [setting('pharmacy_name'), $tabs[$tab] . ' report', $noRange ? 'As of ' . $today : "$from to $to"], ',', '"', '\\');
    foreach ($tables as $t) {
        fputcsv($o, [], ',', '"', '\\'); fputcsv($o, [$t['title']], ',', '"', '\\');
        fputcsv($o, array_map(fn($c) => $c[0] . ($c[1] === 'money' ? " ($cur)" : ''), $t['cols']), ',', '"', '\\');
        foreach ($t['rows'] as $r) fputcsv($o, array_map(fn($v, $c) => $safe($v, $c[1]), $r, $t['cols']), ',', '"', '\\');
        if ($t['totals']) fputcsv($o, array_map(fn($v, $c) => $v === '' ? '' : $safe($v, $c[1]), $t['totals'], $t['cols']), ',', '"', '\\');
    }
    fclose($o); exit;
}

$fmt = function ($v, $type) {
    if ($type === 'money') return number_format((float)$v, 2);
    if ($type === 'int') return number_format((float)$v);
    if ($type === 'pct') return number_format((float)$v, 1) . '%';
    return e($v);
};
$qs = fn(array $x) => '?' . http_build_query(array_merge(['tab' => $tab, 'from' => $from, 'to' => $to, 'group' => $group], $x));
$quick = [
    'Today' => [$today, $today], 'Last 7 days' => [date('Y-m-d', strtotime('-6 day')), $today],
    'This month' => [date('Y-m-01'), $today], 'Last month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    'This year' => [date('Y-01-01'), $today],
];
$pageTitle = 'Reports'; $navKey = 'reports';
include __DIR__ . '/../../includes/header.php';
?>
<ul class="nav nav-pills mb-3 no-print">
  <?php foreach ($tabs as $k => $l): ?><li class="nav-item"><a class="nav-link py-1 <?= $tab === $k ? 'active' : '' ?>" style="<?= $tab === $k ? 'background:var(--pine)' : '' ?>" href="<?= e($qs(['tab' => $k])) ?>"><?= e($l) ?></a></li><?php endforeach; ?>
</ul>
<form method="get" class="panel mb-3 no-print">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="row g-2 align-items-end">
    <?php if (!$noRange): ?>
      <div class="col-6 col-md-2"><label class="form-label small mb-1">From</label><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small mb-1">To</label><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div>
    <?php endif; ?>
    <?php if (in_array($tab, ['sales', 'profit'], true)): ?>
      <div class="col-6 col-md-2"><label class="form-label small mb-1">Group by</label><select class="form-select" name="group"><?php foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $k => $l): ?><option value="<?= $k ?>" <?= $group === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <?php if (!$noRange || in_array($tab, ['sales', 'profit'], true)): ?><div class="col-6 col-md-2 d-grid"><button class="btn btn-outline-primary">Show report</button></div><?php endif; ?>
    <div class="col d-flex gap-2 justify-content-md-end">
      <a class="btn btn-outline-secondary" href="<?= e($qs(['export' => 1])) ?>"><i class="bi bi-filetype-csv"></i> Export CSV</a>
      <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
    </div>
  </div>
  <?php if (!$noRange): ?><div class="d-flex flex-wrap gap-2 mt-2"><?php foreach ($quick as $l => [$a, $b]): ?><a class="btn btn-sm btn-light border" href="<?= e($qs(['from' => $a, 'to' => $b])) ?>"><?= e($l) ?></a><?php endforeach; ?></div><?php endif; ?>
</form>

<div class="d-none d-print-block mb-3"><h2 class="h5 mb-0"><?= e(setting('pharmacy_name')) ?></h2><div><?= e($tabs[$tab]) ?> report &middot; <?= $noRange ? 'As of ' . e($today) : e($from) . ' to ' . e($to) ?></div></div>
<?php if ($note): ?><div class="small text-muted mb-2"><?= e($note) ?></div><?php endif; ?>

<?php foreach ($tables as $t): ?>
<div class="panel p-0 table-responsive mb-4">
  <div class="px-3 pt-3"><h2 class="h6 mb-2"><?= e($t['title']) ?></h2></div>
  <table class="table table-sm table-hover align-middle mb-0">
    <thead><tr><?php foreach ($t['cols'] as [$label, $type]): ?><th class="<?= $type === 'text' ? '' : 'text-end' ?>"><?= e($label) ?><?= $type === 'money' ? ' <span class="text-muted fw-normal">(' . e($cur) . ')</span>' : '' ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($t['rows'] as $r): ?><tr><?php foreach ($t['cols'] as $i => [$label, $type]): ?><td class="<?= $type === 'text' ? '' : 'text-end' ?>"><?= $fmt($r[$i], $type) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    <?php if (!$t['rows']): ?><tr><td colspan="<?= count($t['cols']) ?>" class="text-center text-muted py-4">No data for this report.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($t['totals'] && $t['rows']): ?><tfoot><tr class="fw-bold"><?php foreach ($t['cols'] as $i => [$label, $type]): ?><td class="<?= $type === 'text' ? '' : 'text-end' ?>"><?= $t['totals'][$i] === '' ? '' : $fmt($t['totals'][$i], $type) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
  </table>
</div>
<?php endforeach; ?>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
