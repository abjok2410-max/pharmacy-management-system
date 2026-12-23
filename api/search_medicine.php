<?php
require_once __DIR__ . '/../includes/auth.php';
require_api('sales.pos');
$pdo = db();
$q = trim($_GET['q'] ?? '');
$a = []; $w = 'm.is_active = 1';
if ($q !== '') { $w .= ' AND (m.name LIKE ? OR m.brand LIKE ?)'; $a = ["%$q%", "%$q%"]; }
$st = $pdo->prepare("SELECT m.id, m.name, m.brand, c.name AS category FROM medicines m LEFT JOIN categories c ON c.id = m.category_id
    WHERE $w AND EXISTS (SELECT 1 FROM medicine_batches b WHERE b.medicine_id = m.id AND b.quantity > 0 AND b.expiry_date >= CURDATE())
    ORDER BY m.name LIMIT 20");
$st->execute($a); $meds = $st->fetchAll();
$out = [];
if ($meds) {
    $ids = array_column($meds, 'id'); $in = implode(',', array_map('intval', $ids));
    $bs = $pdo->query("SELECT medicine_id, quantity, selling_price, expiry_date FROM medicine_batches WHERE medicine_id IN ($in) AND quantity > 0 AND expiry_date >= CURDATE() ORDER BY expiry_date, id")->fetchAll();
    $by = [];
    foreach ($bs as $b) $by[$b['medicine_id']][] = ['qty' => (int)$b['quantity'], 'price' => (float)$b['selling_price'], 'expiry' => $b['expiry_date']];
    foreach ($meds as $m) $out[] = ['id' => (int)$m['id'], 'name' => $m['name'], 'brand' => $m['brand'], 'category' => $m['category'], 'batches' => $by[$m['id']] ?? []];
}
api_json(['items' => $out]);
