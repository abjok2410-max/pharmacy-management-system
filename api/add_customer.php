<?php
require_once __DIR__ . '/../includes/auth.php';
require_api('sales.pos');
api_csrf();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$name = trim($in['name'] ?? ''); $phone = trim($in['phone'] ?? '');
if ($name === '' || mb_strlen($name) > 120) api_json(['error' => 'Enter the customer name.'], 422);
if ($phone !== '' && !preg_match('/^[0-9+\s\-()]{6,30}$/', $phone)) api_json(['error' => 'Phone may contain only digits, spaces, + - ( ).'], 422);
if ($phone !== '') {
    $x = db()->prepare('SELECT id FROM customers WHERE phone = ?'); $x->execute([$phone]);
    if ($x->fetch()) api_json(['error' => 'A customer with this phone already exists. Select them from the list.'], 422);
}
db()->prepare('INSERT INTO customers (name, phone) VALUES (?,?)')->execute([$name, $phone ?: null]);
$id = (int)db()->lastInsertId();
audit('customer.save', $name);
api_json(['id' => $id, 'label' => $name . ($phone ? ' (' . $phone . ')' : '')]);
