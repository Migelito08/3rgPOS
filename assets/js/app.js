/* ============================================================
   3RG POS - Common JS helpers
   ============================================================ */
const CSRF = document.querySelector('meta[name=csrf]')?.content || '';

async function api(url, data) {
  const opt = data !== undefined
    ? { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF }, body: JSON.stringify(data) }
    : { credentials: 'same-origin', headers: { 'X-CSRF': CSRF } };
  const r = await fetch(url, opt);
  let j;
  try { j = await r.json(); } catch (e) { throw new Error('Server error (' + r.status + ')'); }
  if (!j.ok) throw new Error(j.error || 'May error na nangyari.');
  return j;
}

function peso(n) {
  n = Number(n) || 0;
  return (n < 0 ? '-' : '') + '₱' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function fnum(n) { return (Math.round((Number(n) || 0) * 1000) / 1000).toLocaleString('en-PH', { maximumFractionDigits: 3 }); }
function r2(n) { return Math.round((Number(n) + Number.EPSILON) * 100) / 100; }
function esc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
function $(sel, el = document) { return el.querySelector(sel); }
function $$(sel, el = document) { return [...el.querySelectorAll(sel)]; }

function toast(msg, type = '') {
  const t = document.createElement('div');
  t.className = 'toast ' + type;
  t.textContent = msg;
  let box = document.getElementById('toasts');
  if (!box) { box = document.createElement('div'); box.id = 'toasts'; document.body.appendChild(box); }
  box.appendChild(t);
  setTimeout(() => t.remove(), type === 'error' ? 5000 : 3000);
}

function openModal(id) { const m = document.getElementById(id); if (m) { m.classList.add('open'); const f = m.querySelector('[autofocus],input:not([type=hidden]),select'); if (f) setTimeout(() => f.focus(), 50); } }
function closeModal(id) { const m = typeof id === 'string' ? document.getElementById(id) : id; if (m) m.classList.remove('open'); }

document.addEventListener('click', e => {
  const o = e.target.closest('[data-open]'); if (o) { e.preventDefault(); openModal(o.dataset.open); }
  const c = e.target.closest('[data-close]'); if (c) { e.preventDefault(); closeModal(c.closest('.modal')); }
  if (e.target.classList.contains('modal') && !e.target.dataset.static) closeModal(e.target);
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') $$('.modal.open').forEach(m => closeModal(m));
});
// Confirmation for dangerous forms / links
document.addEventListener('submit', e => {
  const f = e.target;
  if (f.dataset.confirm && !confirm(f.dataset.confirm)) e.preventDefault();
});
document.addEventListener('click', e => {
  const a = e.target.closest('a[data-confirm]');
  if (a && !confirm(a.dataset.confirm)) e.preventDefault();
});

/* Modern rounded bar chart (last bar highlighted in Royal Blue) */
function drawBars(canvas, labels, values, highlightLast = true) {
  const dpr = window.devicePixelRatio || 1;
  const w = canvas.clientWidth, h = canvas.clientHeight;
  canvas.width = w * dpr; canvas.height = h * dpr;
  const ctx = canvas.getContext('2d'); ctx.scale(dpr, dpr);
  ctx.clearRect(0, 0, w, h);
  const max = Math.max(1, ...values), pad = 16, bw = (w - pad * 2) / Math.max(1, values.length);
  ctx.font = '600 11px Inter, Segoe UI, Arial';
  values.forEach((v, i) => {
    const bh = Math.max(4, (h - 50) * (v / max)), barW = Math.min(44, bw * 0.56);
    const x = pad + i * bw + (bw - barW) / 2, y = h - 24 - bh, r = 6;
    const isLast = highlightLast && i === values.length - 1;
    ctx.fillStyle = isLast ? '#0038a8' : '#dbeafe';
    ctx.beginPath();
    ctx.moveTo(x, y + bh); ctx.lineTo(x, y + r); ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.lineTo(x + barW - r, y); ctx.quadraticCurveTo(x + barW, y, x + barW, y + r);
    ctx.lineTo(x + barW, y + bh); ctx.closePath(); ctx.fill();
    ctx.fillStyle = isLast ? '#0038a8' : '#475569'; ctx.textAlign = 'center';
    ctx.fillText(v >= 1000 ? (v / 1000).toFixed(v >= 10000 ? 1 : 2).replace(/\.00$/, '') + 'k' : Math.round(v), x + barW / 2, y - 6);
    ctx.fillStyle = isLast ? '#0f172a' : '#64748b'; ctx.fillText(labels[i], x + barW / 2, h - 7);
  });
}

/* Line-item product picker helper (Stock-In / PO / Adjustments) */
function productOptions(products, selected) {
  return '<option value="">— Pumili ng item —</option>' + products.map(p =>
    `<option value="${p.id}" ${p.id == selected ? 'selected' : ''}>${esc(p.name)} [${esc(p.sku)}]</option>`).join('');
}
function unitOptions(product, selected) {
  if (!product) return '';
  return product.units.map(u => `<option value="${u.id}" data-factor="${u.factor}" ${u.id == selected ? 'selected' : ''}>${esc(u.name)}${u.factor != 1 ? ' (' + fnum(u.factor) + ' ' + esc(product.base_unit) + ')' : ''}</option>`).join('');
}

/* Searchable product picker (type to filter instead of long dropdown) */
function initProductSearch(wrapId, products, onSelect) {
  const wrap = document.getElementById(wrapId);
  if (!wrap) return;
  const input = wrap.querySelector('.sbox-in');
  const hidden = wrap.querySelector('.sbox-val');
  const list = wrap.querySelector('.sbox-list');
  let hi = -1, matches = [];

  const render = () => {
    const q = input.value.trim().toLowerCase();
    matches = products.filter(p => !q || (p.name + ' ' + p.sku).toLowerCase().includes(q)).slice(0, 30);
    hi = matches.length ? 0 : -1;
    list.innerHTML = matches.length
      ? matches.map((p, i) => `<div class="sbox-item ${i === 0 ? 'hi' : ''}" data-id="${p.id}"><span><b>${esc(p.name)}</b> <small>[${esc(p.sku)}]</small></span><small>Stock: ${fnum(p.stock)} ${esc(p.base_unit)}</small></div>`).join('')
      : '<div class="sbox-item muted">Walang nahanap na product.</div>';
    list.classList.add('open');
  };
  const pick = (p) => {
    if (!p) return;
    hidden.value = p.id;
    input.value = `${p.name} [${p.sku}]`;
    list.classList.remove('open');
    if (onSelect) onSelect(p);
  };

  input.addEventListener('focus', render);
  input.addEventListener('input', () => { hidden.value = ''; if (onSelect) onSelect(null); render(); });
  input.addEventListener('keydown', e => {
    if (!list.classList.contains('open')) return;
    if (e.key === 'ArrowDown') { e.preventDefault(); hi = Math.min(matches.length - 1, hi + 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); hi = Math.max(0, hi - 1); }
    else if (e.key === 'Enter' && matches[hi]) { e.preventDefault(); pick(matches[hi]); return; }
    else if (e.key === 'Escape') { list.classList.remove('open'); return; }
    else return;
    $$('.sbox-item', list).forEach((el, i) => el.classList.toggle('hi', i === hi));
  });
  list.addEventListener('mousedown', e => {
    const it = e.target.closest('.sbox-item[data-id]');
    if (it) { e.preventDefault(); pick(products.find(p => p.id == it.dataset.id)); }
  });
  document.addEventListener('click', e => { if (!wrap.contains(e.target)) list.classList.remove('open'); });
  wrap.closest('form')?.addEventListener('submit', e => {
    if (!hidden.value) { e.preventDefault(); toast('Pumili muna ng product mula sa search list.', 'error'); input.focus(); render(); }
  });
  return { selectById: id => pick(products.find(p => p.id == id)) };
}
