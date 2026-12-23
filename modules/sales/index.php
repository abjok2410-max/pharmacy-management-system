<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login('sales.pos');
$pdo = db();
$custs = [];
foreach ($pdo->query('SELECT id, name, phone FROM customers ORDER BY name LIMIT 3000') as $c) $custs[] = ['id' => (int)$c['id'], 'label' => $c['name'] . ($c['phone'] ? ' (' . $c['phone'] . ')' : '')];
$taxRate = (float)setting('tax_rate', '0');
$jf = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$pageTitle = 'Sales / POS'; $navKey = 'sales';
include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if (can('sales.view')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modules/sales/list.php')) ?>"><i class="bi bi-receipt"></i> Sales history</a><?php endif; ?>
</div>
<datalist id="custlist"><?php foreach ($custs as $c): ?><option value="<?= e($c['label']) ?>"><?php endforeach; ?></datalist>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="panel">
      <div class="input-group mb-2"><span class="input-group-text"><i class="bi bi-search"></i></span>
        <input id="search" class="form-control form-control-lg" placeholder="Search medicine name or brand" autocomplete="off" autofocus></div>
      <div class="form-text mb-2">Press Enter to add the first result. Only medicines with unexpired stock are listed.</div>
      <div id="results" class="list-group" style="max-height:62vh;overflow:auto"></div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="panel">
      <h2 class="h6">Cart</h2>
      <div class="table-responsive"><table class="table table-sm align-middle mb-2">
        <thead><tr><th>Medicine</th><th style="width:118px">Qty</th><th class="text-end">Total</th><th></th></tr></thead>
        <tbody id="cart"><tr><td colspan="4" class="text-center text-muted py-3">Cart is empty</td></tr></tbody></table></div>

      <label class="form-label small mb-1">Customer (leave empty for walk-in)</label>
      <div class="input-group mb-2"><input id="cust" class="form-control" list="custlist" placeholder="Search customer name or phone" autocomplete="off">
        <button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#custModal">New</button></div>
      <div id="custWarn" class="small text-danger mb-2 d-none">Choose a customer from the list, or clear the box for walk-in.</div>

      <div class="row g-2 mb-2">
        <div class="col-7"><label class="form-label small mb-1">Discount</label>
          <div class="input-group"><input id="discVal" type="number" min="0" step="0.01" class="form-control" value="0">
          <select id="discType" class="form-select" style="max-width:90px"><option value="amount"><?= e(setting('currency', 'TZS')) ?></option><option value="percent">%</option></select></div></div>
        <div class="col-5 d-flex align-items-end"><?php if ($taxRate > 0): ?><label class="form-check mb-2"><input id="taxChk" class="form-check-input" type="checkbox" checked> <span class="form-check-label">Tax <?= e(rtrim(rtrim(number_format($taxRate, 2), '0'), '.')) ?>%</span></label><?php else: ?><input id="taxChk" type="checkbox" hidden><?php endif; ?></div>
      </div>

      <dl class="row mb-2 small">
        <dt class="col-6 fw-normal">Subtotal</dt><dd class="col-6 text-end mb-1" id="tSub">0.00</dd>
        <dt class="col-6 fw-normal">Discount</dt><dd class="col-6 text-end mb-1" id="tDisc">0.00</dd>
        <dt class="col-6 fw-normal">Tax</dt><dd class="col-6 text-end mb-1" id="tTax">0.00</dd>
        <dt class="col-6 fs-5">Total</dt><dd class="col-6 text-end fs-5 fw-bold mb-1" id="tTotal">0.00</dd>
      </dl>

      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label small mb-1">Payment method</label><select id="method" class="form-select">
          <option value="cash">Cash</option><option value="mobile_money">Mobile money</option><option value="card">Card</option><option value="other">Other</option></select></div>
        <div class="col-6"><label class="form-label small mb-1">Amount received</label><input id="paid" type="number" min="0" step="0.01" class="form-control"></div>
      </div>
      <div id="payInfo" class="small mb-2"></div>
      <input id="notes" class="form-control form-control-sm mb-3" maxlength="250" placeholder="Note (optional)">
      <div id="err" class="alert alert-danger py-2 d-none"></div>
      <button id="submit" class="btn btn-primary w-100 btn-lg" disabled>Complete sale</button>
    </div>
  </div>
</div>

<div class="modal fade" id="custModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title h6">New customer</h2><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body"><div id="cErr" class="alert alert-danger py-2 d-none"></div>
    <label class="form-label">Name</label><input id="cName" class="form-control mb-3" maxlength="120">
    <label class="form-label">Phone</label><input id="cPhone" class="form-control" maxlength="30"></div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="cSave" class="btn btn-primary">Save customer</button></div>
</div></div></div>
<?php
$extraScripts = '<script>
const CUR = ' . json_encode(setting('currency', 'TZS'), $jf) . ', TAX = ' . json_encode($taxRate) . ', CSRF = ' . json_encode(csrf_token()) . ';
const custs = ' . json_encode($custs, $jf) . ', BASE = ' . json_encode(url(''), $jf) . ';
const custByLabel = {}; custs.forEach(c => custByLabel[c.label] = c.id);
const $ = id => document.getElementById(id);
const cart = {};            // medicine id -> {id, name, qty, batches:[{qty, price}]}
let paidTouched = false, timer = null, lastResults = [];
const fmt = n => CUR + " " + (Math.round(n * 100) / 100).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
const r2 = n => Math.round(n * 100) / 100;
const stockOf = it => it.batches.reduce((s, b) => s + b.qty, 0);
function alloc(it) { let need = it.qty, t = 0; for (const b of it.batches) { if (need <= 0) break; const k = Math.min(need, b.qty); t += k * b.price; need -= k; } return r2(t); }
function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }

async function search() {
  const q = $("search").value.trim();
  try {
    const r = await fetch(BASE + "api/search_medicine.php?q=" + encodeURIComponent(q), {credentials: "same-origin"});
    const d = await r.json();
    if (!r.ok) { showResultsMsg(d.error || "Search failed."); return; }
    lastResults = d.items; renderResults();
  } catch (e) { showResultsMsg("Could not reach the server."); }
}
function showResultsMsg(m) { const box = $("results"); box.replaceChildren(el("div", "text-muted p-3", m)); }
function renderResults() {
  const box = $("results"); box.replaceChildren();
  if (!lastResults.length) { showResultsMsg("No medicine in stock matches your search."); return; }
  lastResults.forEach(m => {
    const b = el("button", "list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2"); b.type = "button";
    const left = el("div"); left.append(el("div", "fw-semibold", m.name), el("div", "small text-muted", [m.brand, m.category].filter(Boolean).join(" | ")));
    const right = el("div", "text-end"); right.append(el("div", "fw-semibold", fmt(m.batches[0].price)), el("div", "small text-muted", "In stock: " + m.batches.reduce((s, x) => s + x.qty, 0)));
    b.append(left, right); b.addEventListener("click", () => add(m)); box.append(b);
  });
}
function add(m) {
  if (cart[m.id]) { cart[m.id].batches = m.batches; if (cart[m.id].qty < stockOf(cart[m.id])) cart[m.id].qty++; }
  else cart[m.id] = {id: m.id, name: m.name, qty: 1, batches: m.batches};
  $("search").value = ""; render(); $("search").focus(); search();
}
function renderCart() {
  const body = $("cart"); body.replaceChildren(); const items = Object.values(cart);
  if (!items.length) { const tr = el("tr"); const td = el("td", "text-center text-muted py-3", "Cart is empty"); td.colSpan = 4; tr.append(td); body.append(tr); return; }
  items.forEach(it => {
    const tr = el("tr"); const max = stockOf(it);
    const n = el("td"); n.append(el("div", "fw-semibold", it.name), el("div", "small text-muted", "@ " + fmt(alloc(it) / it.qty) + " | stock " + max));
    const q = el("td"); const g = el("div", "input-group input-group-sm");
    const minus = el("button", "btn btn-outline-secondary", "-"); minus.type = "button";
    const inp = el("input", "form-control text-center"); inp.type = "number"; inp.min = 1; inp.max = max; inp.value = it.qty;
    const plus = el("button", "btn btn-outline-secondary", "+"); plus.type = "button";
    minus.addEventListener("click", () => setQty(it, it.qty - 1)); plus.addEventListener("click", () => setQty(it, it.qty + 1));
    inp.addEventListener("change", () => setQty(it, parseInt(inp.value, 10)));
    g.append(minus, inp, plus); q.append(g);
    const t = el("td", "text-end", fmt(alloc(it)));
    const x = el("td"); const rm = el("button", "btn btn-sm btn-outline-danger", "x"); rm.type = "button"; rm.setAttribute("aria-label", "Remove"); rm.addEventListener("click", () => { delete cart[it.id]; render(); }); x.append(rm);
    tr.append(n, q, t, x); body.append(tr);
  });
}
function setQty(it, v) { if (!v || v < 1) v = 1; v = Math.min(v, stockOf(it)); it.qty = v; render(); }
function calc() {
  let sub = 0; Object.values(cart).forEach(it => sub += alloc(it)); sub = r2(sub);
  const dv = parseFloat($("discVal").value) || 0;
  let disc = $("discType").value === "percent" ? r2(sub * Math.min(dv, 100) / 100) : Math.min(dv, sub);
  disc = Math.max(0, disc); const taxable = r2(sub - disc);
  const tax = $("taxChk").checked ? r2(taxable * TAX / 100) : 0;
  return {sub, disc, tax, total: r2(taxable + tax)};
}
function customerState() { const v = $("cust").value.trim(); if (!v) return {id: 0, ok: true}; const id = custByLabel[v]; return {id: id || 0, ok: !!id}; }
function render() {
  renderCart(); const c = calc();
  $("tSub").textContent = fmt(c.sub); $("tDisc").textContent = "- " + fmt(c.disc); $("tTax").textContent = fmt(c.tax); $("tTotal").textContent = fmt(c.total);
  if (!paidTouched) $("paid").value = c.total ? c.total.toFixed(2) : "";
  const paid = parseFloat($("paid").value) || 0, cu = customerState(), info = $("payInfo");
  $("custWarn").classList.toggle("d-none", cu.ok);
  let canSubmit = Object.keys(cart).length > 0 && cu.ok;
  if (!Object.keys(cart).length) info.textContent = "";
  else if (paid >= c.total) { info.className = "small mb-2 text-success"; info.textContent = "Change to give back: " + fmt(paid - c.total); }
  else { info.className = "small mb-2 text-danger"; info.textContent = "Balance owed: " + fmt(c.total - paid) + (cu.id ? " (will be added to the customer account)" : " - select a customer to sell on credit"); if (!cu.id) canSubmit = false; }
  $("submit").disabled = !canSubmit;
}
$("search").addEventListener("input", () => { clearTimeout(timer); timer = setTimeout(search, 200); });
$("search").addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); if (lastResults.length) add(lastResults[0]); } });
["discVal", "discType", "taxChk", "cust"].forEach(id => $(id).addEventListener("input", render));
$("paid").addEventListener("input", () => { paidTouched = true; render(); });
$("submit").addEventListener("click", async () => {
  const btn = $("submit"), err = $("err"); err.classList.add("d-none"); btn.disabled = true; btn.textContent = "Saving...";
  const body = {items: Object.values(cart).map(i => ({id: i.id, qty: i.qty})), customer_id: customerState().id, discount_type: $("discType").value,
    discount_value: parseFloat($("discVal").value) || 0, apply_tax: $("taxChk").checked, method: $("method").value, paid: parseFloat($("paid").value) || 0, notes: $("notes").value};
  try {
    const r = await fetch(BASE + "api/save_sale.php", {method: "POST", credentials: "same-origin", headers: {"Content-Type": "application/json", "X-CSRF-Token": CSRF}, body: JSON.stringify(body)});
    const d = await r.json();
    if (r.ok && d.ok) { window.location = BASE + "modules/sales/invoice.php?id=" + d.sale_id + "&new=1"; return; }
    err.textContent = d.error || "Could not save the sale."; err.classList.remove("d-none");
  } catch (e) { err.textContent = "Could not reach the server. Check your connection and try again."; err.classList.remove("d-none"); }
  btn.textContent = "Complete sale"; render();
});
$("cSave").addEventListener("click", async () => {
  const err = $("cErr"); err.classList.add("d-none");
  try {
    const r = await fetch(BASE + "api/add_customer.php", {method: "POST", credentials: "same-origin", headers: {"Content-Type": "application/json", "X-CSRF-Token": CSRF}, body: JSON.stringify({name: $("cName").value, phone: $("cPhone").value})});
    const d = await r.json();
    if (!r.ok) { err.textContent = d.error || "Could not save."; err.classList.remove("d-none"); return; }
    custByLabel[d.label] = d.id; const o = document.createElement("option"); o.value = d.label; $("custlist").append(o);
    $("cust").value = d.label; $("cName").value = ""; $("cPhone").value = ""; bootstrap.Modal.getInstance($("custModal")).hide(); render();
  } catch (e) { err.textContent = "Could not reach the server."; err.classList.remove("d-none"); }
});
search(); render();
</script>';
include __DIR__ . '/../../includes/footer.php'; ?>
