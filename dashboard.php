<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('dashboard');
$pageTitle = 'Dashboard';
include __DIR__ . '/inc/header.php';
$showProfit = can('cost');
?>
<div class="page-head">
  <div>
    <h1>Magandang araw, <?= e(user()['full_name']) ?></h1>
    <div class="page-sub">Live store summary · Huling update: <span id="lastUpdate">—</span></div>
  </div>
  <?php if (can('pos')): ?><a href="pos.php" class="btn btn-success"><?= ic('pos', 16) ?> Open Cashier (POS)</a><?php endif; ?>
</div>

<div class="hero-grid">
  <?php if (can('pos')): ?>
  <a href="pos.php" class="hero-card cashier">
    <div><h3>Open Cashier (POS)</h3><p>Magsimula ng benta, mag-scan ng barcode, at mag-print ng resibo</p></div>
    <span class="big-ic"><?= ic('cart', 26) ?></span>
  </a>
  <?php endif; ?>
  <?php if (can('products')): ?>
  <a href="products.php" class="hero-card products">
    <div><h3>Product Inventory</h3><p>Magdagdag o mag-edit ng products, presyo, at categories</p></div>
    <span class="big-ic"><?= ic('box', 26) ?></span>
  </a>
  <?php endif; ?>
  <?php if (can('inventory')): ?>
  <a href="inventory.php" class="hero-card stocks">
    <div><h3>Stock Levels</h3><p>Stock-In, spoilage adjustments, at low-stock monitoring</p></div>
    <span class="big-ic"><?= ic('bars', 26) ?></span>
  </a>
  <?php endif; ?>
</div>

<div class="grid g4 mb">
  <div class="stat"><div class="stat-top"><span class="lbl">Sales Today <?= can('all_sales') ? '' : '(Mine)' ?></span><span style="color:var(--primary)"><?= ic('cash', 16) ?></span></div>
    <div class="val mono" id="sToday">—</div><div class="sub text-success" id="sTodaySub">Live total</div></div>
  <div class="stat"><div class="stat-top"><span class="lbl">Transactions</span><span style="color:var(--primary)"><?= ic('receipt', 16) ?></span></div>
    <div class="val mono" id="sCount">—</div><div class="sub" id="sAvgSub">—</div></div>
  <?php if ($showProfit): ?>
  <div class="stat"><div class="stat-top"><span class="lbl">Gross Profit Today</span><span class="text-success"><?= ic('trend', 16) ?></span></div>
    <div class="val mono" id="sProfit">—</div><div class="sub text-success" id="sMarginSub">—</div></div>
  <a href="customers.php?ar=1" class="stat"><div class="stat-top"><span class="lbl">Receivables (Utang)</span><span class="text-warn"><?= ic('wallet', 16) ?></span></div>
    <div class="val mono" id="sAR">—</div><div class="sub text-warn" id="sARSub">—</div></a>
  <?php else: ?>
  <div class="stat"><div class="stat-top"><span class="lbl">Refunds Today</span><span><?= ic('receipt', 16) ?></span></div>
    <div class="val mono" id="sRefund">—</div><div class="sub">Today</div></div>
  <a href="inventory.php?filter=low" class="stat"><div class="stat-top"><span class="lbl">Low Stock Items</span><span class="text-warn"><?= ic('alert', 16) ?></span></div>
    <div class="val mono text-warn" id="sLow">—</div><div class="sub">Needs restock</div></a>
  <?php endif; ?>
</div>

<div class="grid g2">
  <div class="card">
    <div class="card-head">
      <div><h3>Sales – Last 7 Days</h3><small>Daily gross receipts</small></div>
      <b class="mono" style="color:var(--primary);font-size:15px" id="s7Total">—</b>
    </div>
    <canvas class="chart" id="chart"></canvas>
  </div>
  <div class="card p0">
    <div class="card-head" style="padding:16px 18px 0"><h3>Payment Methods Today</h3><small id="pmTxns">0 txns</small></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Method</th><th class="num">Txns</th><th class="num">Amount</th></tr></thead>
      <tbody id="tMethods"></tbody>
    </table></div>
  </div>
</div>

<div class="grid g2">
  <div class="card p0">
    <div class="card-head" style="padding:16px 18px 0"><h3>Recent Transactions</h3><?php if (can('reports')): ?><a href="reports.php" style="font-size:13px;font-weight:600">View all</a><?php endif; ?></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Receipt</th><th>Customer</th><th>Method</th><th class="num">Total</th><th>Status</th></tr></thead>
      <tbody id="tRecent"></tbody>
    </table></div>
  </div>
  <?php if (can('inventory') || can('all_sales')): ?>
  <div class="card">
    <div class="card-head"><h3 style="display:flex;align-items:center;gap:6px"><span class="text-warn"><?= ic('alert', 16) ?></span> Low-Stock Alerts</h3><a href="inventory.php?filter=low" style="font-size:13px;font-weight:600">View all</a></div>
    <div id="tLow"><div class="muted center" style="padding:20px">Loading...</div></div>
  </div>
  <?php endif; ?>
</div>

<script>
async function loadLive() {
  try {
    const d = await api('api/live.php');
    $('#lastUpdate').textContent = d.time;
    $('#sToday').textContent = peso(d.today_sales);
    $('#sCount').textContent = d.today_count;
    $('#sAvgSub').textContent = d.today_count ? `Avg. ${peso(d.today_sales / d.today_count)} per receipt` : 'Wala pang benta ngayon';
    if ($('#sProfit')) {
      $('#sProfit').textContent = peso(d.today_profit);
      $('#sMarginSub').textContent = `${d.today_margin ?? 0}% margin`;
    }
    if ($('#sAR')) {
      $('#sAR').textContent = peso(d.ar_total);
      $('#sARSub').textContent = `${d.ar_count ?? 0} active B2B / utang accounts`;
    }
    if ($('#sRefund')) $('#sRefund').textContent = peso(d.today_refunds);
    if ($('#sLow')) $('#sLow').textContent = d.low_count ?? '—';

    const sum7 = d.chart.reduce((a, c) => a + c.value, 0);
    $('#s7Total').textContent = peso(sum7);
    drawBars($('#chart'), d.chart.map(c => c.label), d.chart.map(c => c.value), true);

    $('#pmTxns').textContent = `${d.today_count} txns`;
    $('#tMethods').innerHTML = d.methods.length ? d.methods.map(m => `<tr><td><b>${esc(m.label)}</b></td><td class="num mono">${m.cnt}</td>
      <td class="num mono ${m.m === 'charge' ? 'text-warn' : ''}"><b>${peso(m.amt)}</b></td></tr>`).join('')
      : '<tr><td colspan="3" class="muted center">Wala pang benta ngayong araw.</td></tr>';

    $('#tRecent').innerHTML = d.recent.map(s => `<tr>
      <td><a href="sale_view.php?id=${s.id}" class="mono"><b>#${esc(s.receipt_no)}</b></a></td>
      <td>${esc(s.customer || 'Walk-in Customer')}</td>
      <td>${esc(s.payment_method)}</td>
      <td class="num mono"><b>${peso(s.total)}</b></td>
      <td><span class="badge ${s.payment_method === 'charge' && s.status === 'completed' ? 'badge-charge' : 'badge-' + s.status}">${s.payment_method === 'charge' && s.status === 'completed' ? 'Charge' : (s.status === 'completed' ? 'Paid' : s.status.replace('_',' '))}</span></td></tr>`).join('')
      || '<tr><td colspan="5" class="muted center">Wala pang transactions.</td></tr>';

    if ($('#tLow')) {
      const lows = d.low_stock || [];
      $('#tLow').innerHTML = lows.length ? lows.map(p => `<div class="low-item">
        <div><b>${esc(p.name)}</b><br><small class="mono">${esc(p.sku)} · Reorder at ${fnum(p.reorder_level)} ${esc(p.base_unit)}</small></div>
        <span class="badge ${+p.stock_qty <= 0 ? 'badge-out' : 'badge-low'}">${fnum(p.stock_qty)} ${esc(p.base_unit)} left</span></div>`).join('')
        : '<div class="muted center" style="padding:20px">✅ Lahat ng items ay sapat ang stock.</div>';
    }
  } catch (e) { toast(e.message, 'error'); }
}
loadLive(); setInterval(loadLive, 30000);
</script>
<?php include __DIR__ . '/inc/footer.php'; ?>
