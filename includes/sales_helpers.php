<?php
require_once __DIR__ . '/functions.php';

function load_sale(int $id): ?array {
    $pdo = db();
    $st = $pdo->prepare('SELECT s.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address, u.full_name AS cashier
        FROM sales s LEFT JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = s.user_id WHERE s.id = ?');
    $st->execute([$id]); $sale = $st->fetch();
    if (!$sale) return null;
    $st = $pdo->prepare('SELECT si.*, m.name, b.batch_no FROM sale_items si JOIN medicines m ON m.id = si.medicine_id JOIN medicine_batches b ON b.id = si.batch_id WHERE si.sale_id = ? ORDER BY si.id');
    $st->execute([$id]); $items = $st->fetchAll();
    $st = $pdo->prepare("SELECT py.*, u.full_name FROM payments py JOIN users u ON u.id = py.user_id WHERE py.type = 'sale' AND py.sale_id = ? ORDER BY py.id");
    $st->execute([$id]); $pays = $st->fetchAll();
    return ['sale' => $sale, 'items' => $items, 'pays' => $pays];
}
function method_label(string $m): string {
    return ['cash' => 'Cash', 'mobile_money' => 'Mobile money', 'card' => 'Card', 'other' => 'Other'][$m] ?? ucfirst($m);
}
function can_see_sales(): bool { return can('sales.view') || can('sales.pos'); }
