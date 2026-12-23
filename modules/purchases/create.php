<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('purchases.manage');
$pdo = db(); $errors = [];
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
$meds = $pdo->query('SELECT m.id, m.name, m.brand, (SELECT b.selling_price FROM medicine_batches b WHERE b.medicine_id = m.id ORDER BY b.id DESC LIMIT 1) AS sp
                     FROM medicines m WHERE m.is_active = 1 ORDER BY m.name')->fetchAll();
$medMap = [];
foreach ($meds as &$m) { $m['label'] = $m['name'] . ($m['brand'] ? ' (' . $m['brand'] . ')' : ''); $medMap[(int)$m['id']] = $m; }
unset($m);

$supplierId = (int)($_POST['supplier_id'] ?? ($_GET['supplier'] ?? 0));
$date = $_POST['purchase_date'] ?? date('Y-m-d'); $notes = trim($_POST['notes'] ?? '');
$paidIn = $_POST['paid'] ?? ''; $method = $_POST['method'] ?? 'cash';
$oldRows = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) $errors[] = 'Enter a valid purchase date.';
    if (!in_array($supplierId, array_column($suppliers, 'id'))) $errors[] = 'Choose a supplier.';
    if (!in_array($method, ['cash', 'mobile_money', 'card', 'other'], true)) $method = 'cash';

    $items = []; $total = 0;
    foreach (($_POST['medicine_id'] ?? []) as $i => $mid) {
        $mid = (int)$mid; $bn = trim($_POST['batch_no'][$i] ?? ''); $exp = trim($_POST['expiry_date'][$i] ?? '');
        $qty = trim($_POST['quantity'][$i] ?? ''); $cost = trim($_POST['unit_cost'][$i] ?? ''); $sp = trim($_POST['selling_price'][$i] ?? '');
        $oldRows[] = ['id' => $mid, 'batch_no' => $bn, 'expiry_date' => $exp, 'quantity' => $qty, 'unit_cost' => $cost, 'selling_price' => $sp];
        if (!$mid && $bn === '' && $qty === '' && $cost === '') continue;     // empty row
        $n = count($items) + 1; $ok = true;
        if (!isset($medMap[$mid])) { $errors[] = "Row $n: choose a medicine from the list."; $ok = false; }
        if ($bn === '') { $errors[] = "Row $n: batch number is required."; $ok = false; }
        $ed = DateTime::createFromFormat('Y-m-d', $exp);
        if (!$ed || $ed->format('Y-m-d') !== $exp) { $errors[] = "Row $n: enter a valid expiry date."; $ok = false; }
        elseif ($exp <= date('Y-m-d')) { $errors[] = "Row $n: this batch is already expired."; $ok = false; }
        if (!ctype_digit($qty) || (int)$qty < 1) { $errors[] = "Row $n: quantity must be a whole number of 1 or more."; $ok = false; }
        if (!is_numeric($cost) || $cost < 0) { $errors[] = "Row $n: cost must be 0 or more."; $ok = false; }
        if ($sp !== '' && (!is_numeric($sp) || $sp <= 0)) { $errors[] = "Row $n: selling price must be more than 0."; $ok = false; }
        $items[] = compact('mid', 'bn', 'exp', 'qty', 'cost', 'sp');
        if ($ok) $total += (int)$qty * (float)$cost;
    }
    if (!$items) $errors[] = 'Add at least one medicine.';
    $total = round($total, 2);
    $paid = $paidIn === '' ? 0.0 : (is_numeric($paidIn) ? round((float)$paidIn, 2) : -1);
    if ($paid < 0) $errors[] = 'Amount paid must be 0 or more.';
    elseif ($paid > $total) $errors[] = 'Amount paid cannot be more than the total (' . money($total) . ').';

    if (!$errors) {
        $ref = 'PUR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $status = $paid <= 0 ? 'unpaid' : ($paid >= $total - 0.005 ? 'paid' : 'partial');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO purchases (reference_no, supplier_id, user_id, total, paid, payment_status, purchase_date, notes) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$ref, $supplierId, current_user()['id'], $total, $paid, $status, $date, $notes ?: null]);
            $pid = (int)$pdo->lastInsertId();
            $find = $pdo->prepare('SELECT id, expiry_date FROM medicine_batches WHERE medicine_id = ? AND batch_no = ? FOR UPDATE');
            foreach ($items as $it) {
                $find->execute([$it['mid'], $it['bn']]); $b = $find->fetch();
                if ($b) {
                    if ($b['expiry_date'] !== $it['exp']) throw new RuntimeException('Batch ' . $it['bn'] . ' of ' . $medMap[$it['mid']]['name'] . ' already exists with expiry ' . $b['expiry_date'] . '. Use the same expiry date or a new batch number.');
                    $pdo->prepare('UPDATE medicine_batches SET quantity = quantity + ?, purchase_price = ?, selling_price = IF(? > 0, ?, selling_price) WHERE id = ?')
                        ->execute([(int)$it['qty'], $it['cost'], (float)$it['sp'], (float)$it['sp'], $b['id']]);
                    $bid = (int)$b['id'];
                } else {
                    if ((float)$it['sp'] <= 0) throw new RuntimeException('Enter a selling price for the new batch ' . $it['bn'] . ' of ' . $medMap[$it['mid']]['name'] . '.');
                    $pdo->prepare('INSERT INTO medicine_batches (medicine_id, batch_no, expiry_date, purchase_price, selling_price, quantity) VALUES (?,?,?,?,?,?)')
                        ->execute([$it['mid'], $it['bn'], $it['exp'], $it['cost'], $it['sp'], (int)$it['qty']]);
                    $bid = (int)$pdo->lastInsertId();
                }
                $pdo->prepare('INSERT INTO purchase_items (purchase_id, medicine_id, batch_id, quantity, unit_cost, line_total) VALUES (?,?,?,?,?,?)')
                    ->execute([$pid, $it['mid'], $bid, (int)$it['qty'], $it['cost'], round((int)$it['qty'] * (float)$it['cost'], 2)]);
                log_stock($it['mid'], $bid, 'purchase', (int)$it['qty'], $ref, 'Purchase from supplier');
            }
            if ($paid > 0) $pdo->prepare("INSERT INTO payments (type, purchase_id, amount, method, user_id) VALUES ('purchase',?,?,?,?)")->execute([$pid, $paid, $method, current_user()['id']]);
            $pdo->commit();
            audit('purchase.create', $ref . ' total ' . $total);
            flash('Purchase saved and stock updated.');
            redirect('modules/purchases/view.php?id=' . $pid);
        } catch (RuntimeException $ex) {
            $pdo->rollBack(); $errors[] = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack(); $errors[] = 'Could not save the purchase. Nothing was changed. Please try again.';
        }
    }
}
$jsFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$pageTitle = 'New purchase'; $navKey = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2 mb-2"><?= e($er) ?></div><?php endforeach; ?>
<?php if (!$suppliers): ?><div class="alert alert-warning">Add a supplier first. <a href="<?= e(url('modules/suppliers/form.php')) ?>">Add supplier</a></div><?php endif; ?>
<datalist id="meds"><?php foreach ($meds as $m): ?><option value="<?= e($m['label']) ?>"><?php endforeach; ?></datalist>
<form method="post" class="panel" id="pform"><?= csrf_field() ?>
  <div class="row g-3 mb-3">
    <div class="col-md-5"><label class="form-label">Supplier</label><select class="form-select" name="supplier_id" required><option value="">Choose supplier</option>
      <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $supplierId === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label">Purchase date</label><input class="form-control" type="date" name="purchase_date" required value="<?= e($date) ?>"></div>
    <div class="col-md-4"><label class="form-label">Notes</label><input class="form-control" name="notes" maxlength="255" value="<?= e($notes) ?>"></div>
  </div>
  <div class="table-responsive"><table class="table align-middle" style="min-width:900px">
    <thead><tr><th style="width:26%">Medicine</th><th>Batch no.</th><th>Expiry</th><th style="width:90px">Qty</th><th style="width:120px">Unit cost</th><th style="width:130px">Selling price</th><th class="text-end" style="width:110px">Line total</th><th></th></tr></thead>
    <tbody id="rows"></tbody>
  </table></div>
  <button type="button" class="btn btn-sm btn-outline-secondary" id="addRow"><i class="bi bi-plus"></i> Add row</button>
  <div class="form-text">Selling price is required for a new batch. For an existing batch leave it empty to keep the current price.</div>
  <hr>
  <div class="row g-3 align-items-end">
    <div class="col-md-3"><label class="form-label">Total</label><div class="fs-4 fw-bold" id="grand">0.00</div></div>
    <div class="col-md-3"><label class="form-label">Amount paid now</label><div class="input-group"><input class="form-control" type="number" step="0.01" min="0" name="paid" id="paid" value="<?= e($paidIn) ?>"><button type="button" class="btn btn-outline-secondary" id="payAll">All</button></div></div>
    <div class="col-md-3"><label class="form-label">Payment method</label><select class="form-select" name="method">
      <?php foreach (['cash' => 'Cash', 'mobile_money' => 'Mobile money', 'card' => 'Card', 'other' => 'Other'] as $k => $l): ?><option value="<?= $k ?>" <?= $method === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3 d-grid"><button class="btn btn-primary" type="submit">Save purchase</button></div>
  </div>
  <div class="form-text mt-2">Leave "Amount paid" empty if you will pay the supplier later. You can record payments afterwards.</div>
</form>
<?php
$extraScripts = '<script>
const meds = ' . json_encode(array_values($meds), $jsFlags) . ';
const old = ' . json_encode($oldRows, $jsFlags) . ';
const byLabel = {}; const byId = {}; meds.forEach(m => { byLabel[m.label] = m; byId[m.id] = m; });
const rows = document.getElementById("rows");
function addRow(v) {
  v = v || {};
  const tr = document.createElement("tr");
  tr.innerHTML = `<td><input class="form-control form-control-sm med" list="meds" placeholder="Type to search" autocomplete="off"><input type="hidden" name="medicine_id[]"></td>
  <td><input class="form-control form-control-sm" name="batch_no[]" maxlength="60"></td>
  <td><input type="date" class="form-control form-control-sm" name="expiry_date[]"></td>
  <td><input type="number" min="1" class="form-control form-control-sm qty" name="quantity[]"></td>
  <td><input type="number" step="0.01" min="0" class="form-control form-control-sm cost" name="unit_cost[]"></td>
  <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="selling_price[]"></td>
  <td class="text-end line">0.00</td><td><button type="button" class="btn btn-sm btn-outline-danger rm" aria-label="Remove row">&times;</button></td>`;
  rows.appendChild(tr);
  const f = tr.querySelectorAll("input");
  if (v.id && byId[v.id]) { f[0].value = byId[v.id].label; f[1].value = v.id; }
  f[2].value = v.batch_no || ""; f[3].value = v.expiry_date || ""; f[4].value = v.quantity || ""; f[5].value = v.unit_cost || ""; f[6].value = v.selling_price || "";
}
function totals() {
  let g = 0;
  rows.querySelectorAll("tr").forEach(tr => {
    const l = (parseFloat(tr.querySelector(".qty").value) || 0) * (parseFloat(tr.querySelector(".cost").value) || 0);
    tr.querySelector(".line").textContent = l.toFixed(2); g += l;
  });
  document.getElementById("grand").textContent = g.toFixed(2); return g;
}
rows.addEventListener("input", e => {
  if (e.target.classList.contains("med")) {
    const tr = e.target.closest("tr"), m = byLabel[e.target.value];
    tr.querySelector("input[name=\"medicine_id[]\"]").value = m ? m.id : "";
    const sp = tr.querySelector("input[name=\"selling_price[]\"]");
    if (m && m.sp && !sp.value) sp.value = m.sp;
  }
  totals();
});
rows.addEventListener("click", e => { if (e.target.classList.contains("rm")) { e.target.closest("tr").remove(); if (!rows.children.length) addRow(); totals(); } });
document.getElementById("addRow").addEventListener("click", () => addRow());
document.getElementById("payAll").addEventListener("click", () => { document.getElementById("paid").value = totals().toFixed(2); });
(old.length ? old : [{}]).forEach(addRow); totals();
</script>';
include __DIR__ . '/../../includes/footer.php'; ?>
