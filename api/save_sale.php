<?php
require_once __DIR__ . '/../includes/auth.php';
require_api('sales.pos');
api_csrf();
$pdo = db();
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) api_json(['error' => 'Invalid request.'], 400);

// 1. Merge cart lines
$want = [];
foreach (($in['items'] ?? []) as $it) {
    $mid = (int)($it['id'] ?? 0); $q = (int)($it['qty'] ?? 0);
    if ($mid < 1 || $q < 1) api_json(['error' => 'Each item needs a medicine and a quantity of 1 or more.'], 422);
    $want[$mid] = ($want[$mid] ?? 0) + $q;
}
if (!$want) api_json(['error' => 'The cart is empty.'], 422);

$customerId = (int)($in['customer_id'] ?? 0) ?: null;
if ($customerId) { $x = $pdo->prepare('SELECT id FROM customers WHERE id = ?'); $x->execute([$customerId]); if (!$x->fetch()) api_json(['error' => 'Customer not found.'], 422); }
$method = $in['method'] ?? 'cash';
if (!in_array($method, ['cash', 'mobile_money', 'card', 'other'], true)) $method = 'cash';
$discType = ($in['discount_type'] ?? 'amount') === 'percent' ? 'percent' : 'amount';
$discVal = is_numeric($in['discount_value'] ?? 0) ? (float)$in['discount_value'] : -1;
if ($discVal < 0) api_json(['error' => 'Discount must be 0 or more.'], 422);
if ($discType === 'percent' && $discVal > 100) api_json(['error' => 'Discount cannot be more than 100%.'], 422);
$paidIn = is_numeric($in['paid'] ?? 0) ? round((float)$in['paid'], 2) : -1;
if ($paidIn < 0) api_json(['error' => 'Amount received must be 0 or more.'], 422);
$notes = mb_substr(trim($in['notes'] ?? ''), 0, 250);
$taxRate = (float)setting('tax_rate', '0'); $applyTax = !empty($in['apply_tax']) && $taxRate > 0;

$pdo->beginTransaction();
try {
    // 2. Allocate stock: earliest expiry first, each batch at its own price. Rows are locked so stock cannot be oversold.
    $lines = []; $subtotal = 0.0; $cost = 0.0;
    $mq = $pdo->prepare('SELECT name, is_active FROM medicines WHERE id = ?');
    $bq = $pdo->prepare('SELECT id, quantity, selling_price, purchase_price FROM medicine_batches WHERE medicine_id = ? AND quantity > 0 AND expiry_date >= CURDATE() ORDER BY expiry_date, id FOR UPDATE');
    foreach ($want as $mid => $need) {
        $mq->execute([$mid]); $m = $mq->fetch();
        if (!$m || !$m['is_active']) throw new RuntimeException('A medicine in the cart is no longer available.');
        $bq->execute([$mid]); $left = $need; $have = 0;
        foreach ($bq->fetchAll() as $b) {
            $have += (int)$b['quantity'];
            if ($left <= 0) continue;
            $take = min($left, (int)$b['quantity']); $left -= $take;
            $lines[] = ['mid' => $mid, 'bid' => (int)$b['id'], 'qty' => $take, 'price' => (float)$b['selling_price'], 'cost' => (float)$b['purchase_price']];
            $subtotal += $take * (float)$b['selling_price']; $cost += $take * (float)$b['purchase_price'];
        }
        if ($left > 0) throw new RuntimeException('Not enough stock for ' . $m['name'] . '. Available: ' . $have . ', requested: ' . $need . '.');
    }
    $subtotal = round($subtotal, 2);
    $discount = $discType === 'percent' ? round($subtotal * $discVal / 100, 2) : round($discVal, 2);
    if ($discount > $subtotal + 0.005) throw new RuntimeException('Discount cannot be more than the subtotal.');
    $taxable = round($subtotal - $discount, 2);
    $tax = $applyTax ? round($taxable * $taxRate / 100, 2) : 0.0;
    $total = round($taxable + $tax, 2);
    $profit = round($taxable - $cost, 2);

    // 3. Payment rules
    $paid = min($paidIn, $total);
    if ($paid < $total - 0.005 && !$customerId) throw new RuntimeException('Select a customer for a sale that is not fully paid.');
    $status = $paid >= $total - 0.005 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');

    // 4. Save
    $tmp = 'TMP' . bin2hex(random_bytes(8));
    $pdo->prepare('INSERT INTO sales (invoice_no, customer_id, user_id, subtotal, discount, tax, total, paid, profit, payment_method, payment_status, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$tmp, $customerId, current_user()['id'], $subtotal, $discount, $tax, $total, $paid, $profit, $method, $status, $notes ?: null]);
    $sid = (int)$pdo->lastInsertId();
    $inv = 'INV-' . str_pad((string)$sid, 6, '0', STR_PAD_LEFT);
    $pdo->prepare('UPDATE sales SET invoice_no = ? WHERE id = ?')->execute([$inv, $sid]);
    $ins = $pdo->prepare('INSERT INTO sale_items (sale_id, medicine_id, batch_id, quantity, unit_price, unit_cost, line_total) VALUES (?,?,?,?,?,?,?)');
    $upd = $pdo->prepare('UPDATE medicine_batches SET quantity = quantity - ? WHERE id = ? AND quantity >= ?');
    foreach ($lines as $l) {
        $ins->execute([$sid, $l['mid'], $l['bid'], $l['qty'], $l['price'], $l['cost'], round($l['qty'] * $l['price'], 2)]);
        $upd->execute([$l['qty'], $l['bid'], $l['qty']]);
        if ($upd->rowCount() !== 1) throw new RuntimeException('Stock changed while saving. Please try again.');
        log_stock($l['mid'], $l['bid'], 'sale', -$l['qty'], $inv, null);
    }
    if ($paid > 0) $pdo->prepare("INSERT INTO payments (type, sale_id, amount, method, user_id) VALUES ('sale',?,?,?,?)")->execute([$sid, $paid, $method, current_user()['id']]);
    $pdo->commit();
    audit('sale.create', $inv . ' total ' . $total);
    api_json(['ok' => true, 'sale_id' => $sid, 'invoice_no' => $inv]);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    api_json(['error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    api_json(['error' => 'Could not save the sale. Nothing was changed. Please try again.'], 500);
}
