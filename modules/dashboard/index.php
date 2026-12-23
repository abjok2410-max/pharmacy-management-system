<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('dashboard.view');
$pdo = db();
$seeProfit = can('reports.view');
$nearDays = (int)setting('near_expiry_days', '90');

$row = $pdo->query('SELECT COALESCE(SUM(total),0) AS s, COALESCE(SUM(profit),0) AS p FROM sales WHERE DATE(created_at)=CURDATE()')->fetch();
$totalMeds = (int)$pdo->query('SELECT COUNT(*) FROM medicines WHERE is_active=1')->fetchColumn();
$low = (int)$pdo->query('SELECT COUNT(*) FROM (SELECT m.id FROM medicines m LEFT JOIN medicine_batches b ON b.medicine_id=m.id WHERE m.is_active=1 GROUP BY m.id, m.min_stock HAVING COALESCE(SUM(b.quantity),0) <= m.min_stock) t')->fetchColumn();
$st = $pdo->prepare('SELECT COUNT(*) FROM medicine_batches WHERE quantity>0 AND expiry_date <= (CURDATE() + INTERVAL ? DAY)');
$st->execute([$nearDays]); $expiring = (int)$st->fetchColumn();
$unpaid = (int)$pdo->query("SELECT COUNT(*) FROM sales WHERE payment_status <> 'paid'")->fetchColumn();

// Last 30 days for the chart (missing days filled with 0)
$map = [];
foreach ($pdo->query('SELECT DATE(created_at) d, SUM(total) t, SUM(profit) p FROM sales WHERE created_at >= (CURDATE() - INTERVAL 29 DAY) GROUP BY DATE(created_at)') as $r) $map[$r['d']] = $r;
$days = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $days[] = ['d' => date('d M', strtotime($d)), 'sales' => round((float)($map[$d]['t'] ?? 0), 2), 'profit' => round((float)($map[$d]['p'] ?? 0), 2)];
}

$pageTitle = 'Dashboard'; $navKey = 'dashboard';
include __DIR__ . '/../../includes/header.php';
$cards = [["Today's sales", money($row['s']), 'good', null]];
if ($seeProfit) $cards[] = ["Today's profit", money($row['p']), 'good', null];
$cards[] = ['Total medicines', $totalMeds, '', null];
$cards[] = ['Low-stock medicines', $low, $low ? 'warn' : '', can('inventory.view') ? 'modules/inventory/index.php?tab=low' : null];
$cards[] = ['Expired / near-expiry batches', $expiring, $expiring ? 'danger' : '', can('inventory.view') ? 'modules/inventory/index.php?tab=near' : null];
$cards[] = ['Unpaid / partial payments', $unpaid, $unpaid ? 'warn' : '', null];
?>
<div class="row g-3 mb-4">
<?php foreach ($cards as [$label, $val, $cls, $link]): ?>
  <div class="col-6 col-xl-4"><?php if ($link): ?><a class="text-decoration-none text-reset d-block h-100" href="<?= e(url($link)) ?>"><?php endif; ?>
    <div class="stat <?= e($cls) ?>"><div class="label"><?= e($label) ?></div><div class="value"><?= e($val) ?></div></div>
  <?php if ($link): ?></a><?php endif; ?></div>
<?php endforeach; ?>
</div>
<div class="panel">
  <div class="d-flex align-items-center mb-2"><h2 class="h6 mb-0">Sales chart</h2>
    <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Range">
      <button type="button" class="btn btn-outline-secondary" data-days="7">7 days</button>
      <button type="button" class="btn btn-outline-secondary active" data-days="30">30 days</button></div></div>
  <div style="position:relative;height:300px"><canvas id="salesChart" aria-label="Sales for the last days" role="img"></canvas></div>
</div>
<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script><script>
const DATA = ' . json_encode($days) . ', SHOW_PROFIT = ' . ($seeProfit ? 'true' : 'false') . ', CUR = ' . json_encode(setting('currency', 'TZS'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
let chart;
function draw(n) {
  const d = DATA.slice(-n);
  const sets = [{type: "bar", label: "Sales", data: d.map(x => x.sales), backgroundColor: "#2e9e7b", borderRadius: 4}];
  if (SHOW_PROFIT) sets.push({type: "line", label: "Profit", data: d.map(x => x.profit), borderColor: "#12403a", backgroundColor: "#12403a", tension: .25, pointRadius: n > 14 ? 0 : 3});
  if (chart) chart.destroy();
  chart = new Chart(document.getElementById("salesChart"), {data: {labels: d.map(x => x.d), datasets: sets},
    options: {responsive: true, maintainAspectRatio: false, interaction: {mode: "index", intersect: false},
      scales: {y: {beginAtZero: true, ticks: {callback: v => v.toLocaleString()}}},
      plugins: {tooltip: {callbacks: {label: c => c.dataset.label + ": " + CUR + " " + c.parsed.y.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}}}}});
}
document.querySelectorAll("[data-days]").forEach(b => b.addEventListener("click", () => {
  document.querySelectorAll("[data-days]").forEach(x => x.classList.remove("active")); b.classList.add("active"); draw(parseInt(b.dataset.days, 10));
}));
draw(30);
</script>';
include __DIR__ . '/../../includes/footer.php'; ?>
