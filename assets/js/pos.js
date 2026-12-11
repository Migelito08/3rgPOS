/* ============================================================
   3RG POS - Cashiering screen
   ============================================================ */
const S = {
  products: [], customers: [], cart: [], cat: '', tier: 'retail',
  customer: null, dtype: '', dval: 0, dname: '', did: '',
  method: 'cash', credit: 0, creditNo: '', lastSale: null, busy: false,
};
let keySeq = 0;

/* ---------- Data loading ---------- */
async function loadData() {
  try {
    const [p, c] = await Promise.all([api('api/pos.php?action=products'), api('api/pos.php?action=customers')]);
    S.products = p.products;
    S.customers = c.customers;
    renderChips(); renderGrid(); renderCustomers();
  } catch (e) { toast(e.message, 'error'); }
}

function stockOf(pid) { const p = S.products.find(x => x.id == pid); return p ? +p.stock_qty : 0; }
function priceFor(u) { return S.tier === 'wholesale' && +u.wholesale_price > 0 ? +u.wholesale_price : +u.retail_price; }

/* ---------- Product grid ---------- */
const SVG_CART = '<svg class="svg-ic" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>';
const SVG_PRINT = '<svg class="svg-ic" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>';

function renderChips() {
  const cats = [...new Set(S.products.map(p => p.category || 'Uncategorized'))].sort();
  $('#chips').innerHTML = `<button class="chip ${S.cat === '' ? 'active' : ''}" data-cat="">All Items</button>` +
    `<button class="chip ${S.cat === '__svc' ? 'active' : ''}" data-cat="__svc">${SVG_PRINT} Services</button>` +
    cats.map(c => `<button class="chip ${S.cat === c ? 'active' : ''}" data-cat="${esc(c)}">${esc(c)}</button>`).join('');
}
function filtered() {
  const q = $('#search').value.trim().toLowerCase();
  return S.products.filter(p => {
    if (S.cat === '__svc' && !p.is_service) return false;
    if (S.cat && S.cat !== '__svc' && (p.category || 'Uncategorized') !== S.cat) return false;
    if (!q) return true;
    return (p.name + ' ' + (p.brand || '') + ' ' + p.sku + ' ' + (p.barcode || '') + ' ' + p.units.map(u => u.barcode || '').join(' ')).toLowerCase().includes(q);
  });
}
function renderGrid() {
  const allFiltered = filtered();
  const list = allFiltered.slice(0, 120);
  const av = $('#itemAvail'); if (av) av.textContent = `${allFiltered.length} item${allFiltered.length === 1 ? '' : 's'} available`;
  if (!S.products.length) {
    $('#grid').innerHTML = '<div class="muted" style="grid-column:1/-1;padding:48px 20px;text-align:center"><div style="font-size:36px;margin-bottom:8px">📦</div><b>Wala pang naka-save na products.</b><br><small>Magdagdag muna ng items sa Product Inventory.</small><div class="mt"><a href="products.php?new=1" class="btn">＋ Add Product</a></div></div>';
    return;
  }
  $('#grid').innerHTML = list.map(p => {
    const base = p.units[0];
    const extras = p.units.slice(1);
    const low = !p.is_service && +p.stock_qty <= +p.reorder_level;
    const out = !p.is_service && +p.stock_qty <= 0;
    const mainPrice = base ? `${peso(priceFor(base))}/${esc(base.unit_name)}` : '';
    const subPrices = extras.length
      ? `<div class="p-price-sub">${extras.map(u => `<span class="u-tag" data-uid="${u.id}" title="Click para idagdag ang 1 ${esc(u.unit_name)}">${peso(priceFor(u))}/${esc(u.unit_name)}</span>`).join('')}</div>`
      : '';
    const stPill = p.is_service ? 'Service' : esc(p.stock_text);
    return `<div class="prod ${p.is_service ? 'svc' : ''} ${low ? 'low' : ''} ${out ? 'out' : ''}" data-id="${p.id}">
      <div class="p-top"><span class="p-sku">${esc(p.sku)}</span><span class="p-st">${stPill}</span></div>
      <div><div class="p-title">${esc(p.name)}</div><div class="p-cat">${esc(p.category || p.brand || (p.is_service ? 'Service' : ''))}</div></div>
      ${subPrices}
      <div class="p-foot"><span class="p-price mono">${mainPrice}</span><span class="p-cart-ic">${SVG_CART}</span></div></div>`;
  }).join('') || '<div class="muted" style="grid-column:1/-1;padding:24px;text-align:center">Walang nahanap na item.</div>';
}
function renderCustomers() {
  $('#customer').innerHTML = '<option value="">Walk-in Customer</option>' + S.customers.map(c =>
    `<option value="${c.id}">${esc(c.name)}${+c.credit_limit > 0 ? ' · Utang: ' + peso(c.balance) : ''}</option>`).join('');
  if (S.customer) $('#customer').value = S.customer.id;
}

/* ---------- Cart ---------- */
function addProduct(p, unitId) {
  const u = p.units.find(x => x.id == unitId) || p.units.find(x => +x.is_base) || p.units[0];
  if (!u) return toast('Walang unit/presyo ang item na ito.', 'error');
  const ex = S.cart.find(l => l.product_id == p.id && l.unit_id == u.id && !p.is_service);
  if (ex) {
    ex.qty += 1;
    if (!checkStock(p.id)) { ex.qty -= 1; return; }
  } else {
    const line = { key: ++keySeq, product_id: p.id, unit_id: u.id, name: p.name, units: p.units, unit_name: u.unit_name,
      factor: +u.factor, qty: 1, price: priceFor(u), vat_status: p.vat_status, is_service: !!p.is_service, custom: false };
    S.cart.push(line);
    if (!checkStock(p.id)) { S.cart.pop(); return; }
  }
  renderCart();
}
function cartBaseQty(pid) { return S.cart.filter(l => l.product_id == pid && !l.is_service).reduce((a, l) => a + l.qty * l.factor, 0); }
function checkStock(pid) {
  const p = S.products.find(x => x.id == pid);
  if (!p || p.is_service || CFG.allow_negative) return true;
  const need = cartBaseQty(pid);
  if (need > +p.stock_qty + 0.0001) { toast(`Kulang ang stock ng ${p.name}. Available: ${p.stock_text}`, 'error'); return false; }
  return true;
}
function setQty(line, q) {
  q = Math.max(0, Number(q) || 0);
  const old = line.qty; line.qty = q;
  if (q === 0) { S.cart = S.cart.filter(l => l !== line); }
  else if (!line.custom && !checkStock(line.product_id)) line.qty = old;
  renderCart();
}
function repriceAll() {
  S.cart.forEach(l => { if (!l.custom && !l.is_service) { const u = l.units.find(x => x.id == l.unit_id); if (u) l.price = priceFor(u); } });
}

function calc() {
  const vr = CFG.vat_rate / 100, sr = CFG.senior / 100;
  let g = 0, gv = 0, ge = 0;
  S.cart.forEach(l => { const t = r2(l.qty * l.price); g += t; if (CFG.vat_registered && l.vat_status === 'vatable') gv += t; else ge += t; });
  g = r2(g);
  const r = { subtotal: g, discount: 0, vatable: 0, exempt: 0, vat: 0, total: 0, less_vat: 0 };
  if (S.dtype === 'senior' || S.dtype === 'pwd') {
    const net = r2(gv / (1 + vr) + ge), d = r2(net * sr);
    Object.assign(r, { less_vat: r2(g - net), discount: d, exempt: r2(net - d), total: r2(net - d) });
    return r;
  }
  let d = 0;
  if (S.dtype === 'percent') d = r2(g * Math.min(100, Math.max(0, S.dval)) / 100);
  if (S.dtype === 'amount') d = r2(Math.min(g, Math.max(0, S.dval)));
  const ratio = g > 0 ? 1 - d / g : 1, vi = r2(gv * ratio);
  r.discount = d; r.vatable = r2(vi / (1 + vr)); r.vat = r2(vi - r.vatable); r.total = r2(g - d); r.exempt = r2(r.total - vi);
  return r;
}

function renderCart() {
  const el = $('#cart');
  if (!S.cart.length) {
    el.innerHTML = '<div class="cart-empty">🛒<br>Walang laman ang cart.<br><small>I-scan ang barcode o i-click ang item.</small></div>';
  } else {
    el.innerHTML = S.cart.map(l => {
      const unitSel = (!l.custom && l.units.length > 1)
        ? `<select data-k="${l.key}" class="u-sel">${l.units.map(u => `<option value="${u.id}" ${u.id == l.unit_id ? 'selected' : ''}>${esc(u.unit_name)}${+u.factor !== 1 ? ' (' + fnum(u.factor) + ')' : ''}</option>`).join('')}</select>`
        : `<span>/ ${esc(l.unit_name)}</span>`;
      const priceEl = (l.is_service || l.custom)
        ? `<input type="number" class="price" data-k="${l.key}" value="${l.price}" step="0.01" min="0" title="Price">`
        : `<span>${peso(l.price)}</span>`;
      return `<div class="cline">
        <div class="info"><div class="nm">${esc(l.name)}</div><div class="subp">${priceEl} ${unitSel} <button class="rm" data-k="${l.key}" title="Remove">✕</button></div></div>
        <div class="qty"><button data-k="${l.key}" data-d="-1">−</button><input type="number" data-k="${l.key}" class="q-in" value="${l.qty}" min="0" step="any"><button data-k="${l.key}" data-d="1">+</button></div>
        <div class="lt">${peso(l.qty * l.price)}</div></div>`;
    }).join('');
  }
  renderTotals();
}
function renderTotals() {
  const t = calc();
  const dLabel = { senior: 'Senior Citizen', pwd: 'PWD', percent: `Discount (${S.dval}%)`, amount: 'Discount' }[S.dtype] || '';
  let h = `<div class="row"><span>Subtotal (${S.cart.reduce((a, l) => a + l.qty, 0)} items)</span><span>${peso(t.subtotal)}</span></div>`;
  if (t.less_vat) h += `<div class="row"><span>Less VAT</span><span>-${peso(t.less_vat)}</span></div>`;
  if (t.discount) h += `<div class="row text-danger"><span>${dLabel} <a href="#" id="rmDisc">✕</a></span><span>-${peso(t.discount)}</span></div>`;
  if (CFG.vat_registered) h += `<div class="row muted"><span>VATable ${peso(t.vatable)} · VAT ${peso(t.vat)}</span><span>Exempt ${peso(t.exempt)}</span></div>`;
  h += `<div class="row grand"><span>TOTAL</span><span>${peso(t.total)}</span></div>`;
  $('#totals').innerHTML = h;
  $('#payAmt').textContent = peso(t.total);
  const cc = $('#cartCount'); if (cc) cc.textContent = S.cart.reduce((a, l) => a + l.qty, 0);
  const rd = $('#rmDisc'); if (rd) rd.onclick = e => { e.preventDefault(); S.dtype = ''; S.dval = 0; renderTotals(); };
}

/* ---------- Search / barcode ---------- */
function findByCode(code) {
  code = code.trim().toLowerCase(); if (!code) return null;
  for (const p of S.products) {
    for (const u of p.units) if (u.barcode && u.barcode.toLowerCase() === code) return { p, unitId: u.id };
    if ((p.barcode && p.barcode.toLowerCase() === code) || p.sku.toLowerCase() === code) return { p, unitId: null };
  }
  return null;
}

/* ---------- Payment ---------- */
function openPay() {
  if (!S.cart.length) return toast('Walang laman ang cart.', 'warn');
  if (S.cart.some(l => l.qty <= 0)) return toast('May item na 0 ang quantity.', 'warn');
  S.credit = 0; S.creditNo = ''; $('#pXno').value = '';
  $('#pmGrid').innerHTML = Object.entries(CFG.methods).map(([k, v]) => `<button class="pm-btn ${k === S.method ? 'active' : ''}" data-m="${k}">${esc(v)}</button>`).join('');
  $('#pTender').value = ''; $('#pRefNo').value = '';
  updatePay();
  openModal('payModal');
  setTimeout(() => (S.method === 'cash' ? $('#pTender') : $('#pRefNo')).focus(), 80);
}
function amountDue() { return r2(Math.max(0, calc().total - S.credit)); }
function updatePay() {
  const due = amountDue();
  $('#pDue').textContent = peso(due);
  $('#pCreditNote').textContent = S.credit ? `Exchange credit ${S.creditNo}: -${peso(S.credit)}` : '';
  $$('.pm-btn').forEach(b => b.classList.toggle('active', b.dataset.m === S.method));
  $('#pCash').style.display = S.method === 'cash' ? '' : 'none';
  $('#pRef').style.display = ['gcash', 'maya', 'bank', 'card'].includes(S.method) ? '' : 'none';
  const ch = $('#pCharge');
  if (S.method === 'charge') {
    ch.style.display = '';
    if (!S.customer) ch.innerHTML = '⚠ Pumili muna ng <b>Customer</b> (B2B account) sa itaas ng cart para sa Charge/Utang.';
    else {
      const avail = +S.customer.credit_limit - +S.customer.balance;
      ch.innerHTML = `<b>${esc(S.customer.name)}</b><br>Credit Limit: ${peso(S.customer.credit_limit)} · Balance: ${peso(S.customer.balance)} · Available: <b>${peso(avail)}</b>` +
        (due > avail ? '<br><span class="text-danger">⚠ Lampas sa credit limit!</span>' : '');
    }
  } else ch.style.display = 'none';
  const qc = [due, 20, 50, 100, 200, 500, 1000].filter((v, i, a) => i === 0 || (v >= due && a.indexOf(v) === i));
  const rounds = [Math.ceil(due / 50) * 50, Math.ceil(due / 100) * 100].filter(v => v > due);
  $('#quickCash').innerHTML = [...new Set([due, ...rounds, ...qc.slice(1)])].slice(0, 6)
    .map((v, i) => `<button class="btn btn-light btn-sm" data-cash="${v}">${i === 0 ? 'Exact ' : ''}${peso(v)}</button>`).join('');
  const tend = Number($('#pTender').value) || 0;
  $('#pChange').textContent = peso(Math.max(0, tend - due));
  $('#pChange').className = tend && tend < due ? 'text-danger' : 'text-success';
}
async function confirmPay() {
  if (S.busy) return;
  const due = amountDue();
  if (S.method === 'cash' && (Number($('#pTender').value) || 0) + 0.001 < due) return toast('Kulang ang cash tendered.', 'error');
  if (['gcash', 'maya', 'bank', 'card'].includes(S.method) && due > 0 && !$('#pRefNo').value.trim()) return toast('Ilagay ang reference number.', 'error');
  if (S.method === 'charge' && !S.customer) return toast('Pumili ng customer para sa Charge.', 'error');
  const payload = {
    items: S.cart.map(l => ({ product_id: l.custom ? null : l.product_id, unit_id: l.unit_id, qty: l.qty, price: l.price, description: l.name, vat_status: l.vat_status })),
    customer_id: S.customer ? S.customer.id : null, tier: S.tier,
    discount_type: S.dtype, discount_value: S.dval, discount_name: S.dname, discount_id_no: S.did,
    payment_method: S.method, payment_ref: $('#pRefNo').value.trim(), tendered: Number($('#pTender').value) || 0,
    exchange_return_no: S.creditNo, notes: $('#pNotes').value.trim(),
  };
  S.busy = true; $('#pConfirm').disabled = true;
  try {
    const r = await api('api/pos.php?action=checkout', payload);
    S.lastSale = r;
    closeModal('payModal');
    $('#dRcpt').textContent = r.receipt_no;
    $('#dChange').textContent = peso(r.change);
    openModal('doneModal');
    setTimeout(() => $('#btnNew').focus(), 100);
    (r.low_stock || []).forEach(p => toast(`⚠ Low stock: ${p.name} (${p.stock_text} na lang)`, 'warn'));
    loadData();
  } catch (e) { toast(e.message, 'error'); }
  finally { S.busy = false; $('#pConfirm').disabled = false; }
}
function newSale() {
  S.cart = []; S.dtype = ''; S.dval = 0; S.dname = ''; S.did = ''; S.credit = 0; S.creditNo = '';
  S.customer = null; S.tier = 'retail'; S.method = 'cash'; $('#pNotes').value = '';
  $$('.tier button').forEach(b => b.classList.toggle('active', b.dataset.tier === 'retail'));
  renderCustomers(); renderCart(); renderGrid();
  closeModal('doneModal'); $('#search').value = ''; $('#search').focus();
}
function printReceipt(w) { if (S.lastSale) window.open(`receipt.php?id=${S.lastSale.sale_id}&w=${w}&auto=1`, '_blank', 'width=420,height=700'); }

/* ---------- Events ---------- */
document.addEventListener('DOMContentLoaded', () => {
  loadData(); renderCart();

  $('#search').addEventListener('input', renderGrid);
  $('#search').addEventListener('keydown', e => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const v = e.target.value;
    const hit = findByCode(v);
    if (hit) { addProduct(hit.p, hit.unitId); e.target.value = ''; renderGrid(); return; }
    const list = filtered();
    if (list.length === 1) { addProduct(list[0]); e.target.value = ''; renderGrid(); }
    else if (!list.length) toast('Walang item na tugma sa "' + v + '"', 'warn');
  });
  $('#btnReload').onclick = () => { loadData(); toast('Products reloaded'); };
  $('#chips').addEventListener('click', e => { const c = e.target.closest('.chip'); if (!c) return; S.cat = c.dataset.cat; renderChips(); renderGrid(); });
  $('#grid').addEventListener('click', e => {
    const el = e.target.closest('.prod'); if (!el) return;
    const p = S.products.find(x => x.id == el.dataset.id); if (!p) return;
    const tag = e.target.closest('.u-tag[data-uid]');
    addProduct(p, tag ? tag.dataset.uid : null);
  });

  $('#cart').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    const l = S.cart.find(x => x.key == b.dataset.k); if (!l) return;
    if (b.classList.contains('rm')) { S.cart = S.cart.filter(x => x !== l); renderCart(); }
    else if (b.dataset.d) setQty(l, l.qty + Number(b.dataset.d));
  });
  $('#cart').addEventListener('change', e => {
    const t = e.target, l = S.cart.find(x => x.key == t.dataset.k); if (!l) return;
    if (t.classList.contains('q-in')) setQty(l, t.value);
    else if (t.classList.contains('price')) { l.price = Math.max(0, Number(t.value) || 0); renderCart(); }
    else if (t.classList.contains('u-sel')) {
      const u = l.units.find(x => x.id == t.value), old = { ...l };
      Object.assign(l, { unit_id: u.id, unit_name: u.unit_name, factor: +u.factor, price: priceFor(u) });
      if (!checkStock(l.product_id)) Object.assign(l, old);
      renderCart();
    }
  });

  $('#customer').addEventListener('change', e => {
    S.customer = S.customers.find(c => c.id == e.target.value) || null;
    if (S.customer && S.customer.price_tier === 'wholesale' && S.tier !== 'wholesale') {
      S.tier = 'wholesale'; $$('.tier button').forEach(b => b.classList.toggle('active', b.dataset.tier === 'wholesale'));
      repriceAll(); renderCart(); renderGrid(); toast('Wholesale pricing applied para sa ' + S.customer.name);
    }
  });
  $$('.tier button').forEach(b => b.onclick = () => {
    S.tier = b.dataset.tier; $$('.tier button').forEach(x => x.classList.toggle('active', x === b));
    repriceAll(); renderCart(); renderGrid();
  });

  // custom item
  $('#cAdd').onclick = () => {
    const d = $('#cDesc').value.trim(), p = Number($('#cPrice').value), q = Number($('#cQty').value) || 1;
    if (!d) return toast('Ilagay ang description.', 'error');
    if (!(p >= 0) || $('#cPrice').value === '') return toast('Ilagay ang presyo.', 'error');
    S.cart.push({ key: ++keySeq, product_id: null, unit_id: null, name: d, units: [], unit_name: 'svc', factor: 1, qty: q, price: p, vat_status: $('#cVat').value, is_service: true, custom: true });
    $('#cDesc').value = ''; $('#cPrice').value = ''; $('#cQty').value = 1;
    closeModal('customModal'); renderCart();
  };

  // discount
  const syncDisc = () => {
    const t = $('#dType').value;
    $('#dValRow').style.display = ['percent', 'amount'].includes(t) ? '' : 'none';
    $('#dIdRow').style.display = ['senior', 'pwd'].includes(t) ? '' : 'none';
  };
  $('#dType').onchange = syncDisc;
  $('#btnDiscount').onclick = () => { $('#dType').value = S.dtype; $('#dVal').value = S.dval || ''; $('#dName').value = S.dname; $('#dId').value = S.did; syncDisc(); openModal('discModal'); };
  $('#dApply').onclick = () => {
    const t = $('#dType').value;
    if (['senior', 'pwd'].includes(t) && !$('#dId').value.trim()) return toast('Ilagay ang SC/PWD ID number.', 'error');
    S.dtype = t; S.dval = Number($('#dVal').value) || 0; S.dname = $('#dName').value.trim(); S.did = $('#dId').value.trim();
    closeModal('discModal'); renderTotals();
  };
  $('#btnClear').onclick = () => { if (S.cart.length && confirm('I-clear ang cart?')) { S.cart = []; S.dtype = ''; renderCart(); } };

  // payment
  $('#btnPay').onclick = openPay;
  $('#pmGrid').addEventListener('click', e => { const b = e.target.closest('.pm-btn'); if (b) { S.method = b.dataset.m; updatePay(); } });
  $('#quickCash').addEventListener('click', e => { const b = e.target.closest('[data-cash]'); if (b) { $('#pTender').value = b.dataset.cash; updatePay(); } });
  $('#pTender').addEventListener('input', updatePay);
  $('#pTender').addEventListener('keydown', e => { if (e.key === 'Enter') confirmPay(); });
  $('#pRefNo').addEventListener('keydown', e => { if (e.key === 'Enter') confirmPay(); });
  $('#pConfirm').onclick = confirmPay;
  $('#pXcheck').onclick = async () => {
    const no = $('#pXno').value.trim(); if (!no) return;
    try {
      const r = await api('api/pos.php?action=exchange_lookup&no=' + encodeURIComponent(no));
      if (r.amount > calc().total + 0.001) return toast(`Ang total ng bagong items ay dapat ≥ exchange credit (${peso(r.amount)}).`, 'error');
      S.credit = +r.amount; S.creditNo = r.return_no; updatePay(); toast('Exchange credit applied: ' + peso(r.amount), 'success');
    } catch (e) { toast(e.message, 'error'); }
  };

  // success
  $('#pr58').onclick = () => printReceipt(58);
  $('#pr80').onclick = () => printReceipt(80);
  $('#prInv').onclick = () => S.lastSale && window.open('invoice.php?id=' + S.lastSale.sale_id, '_blank');
  $('#btnNew').onclick = newSale;

  // keyboard shortcuts
  document.addEventListener('keydown', e => {
    if (e.key === 'F2') { e.preventDefault(); $('#search').focus(); $('#search').select(); }
    if (e.key === 'F8') { e.preventDefault(); $('#btnDiscount').click(); }
    if (e.key === 'F9') { e.preventDefault(); if (!$('#payModal').classList.contains('open')) openPay(); else confirmPay(); }
    if (e.key === 'Enter' && $('#doneModal').classList.contains('open')) { e.preventDefault(); newSale(); }
  });
});
