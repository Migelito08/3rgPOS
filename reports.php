<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('reports');

$preset = get('preset');
if ($preset === 'today') { $from = $to = date('Y-m-d'); }
elseif ($preset === 'week') { $from = date('Y-m-d', strtotime('-6 days')); $to = date('Y-m-d'); }
elseif ($preset === 'month') { $from = date('Y-m-01'); $to = date('Y-m-d'); }
else {
    $from = get('from', date('Y-m-01'));
    $to = get('to', date('Y-m-d'));
}

// Sales & COGS / Profit summary
$s = one("SELECT COUNT(*) txns, COALESCE(SUM(subtotal),0) gross, COALESCE(SUM(discount_amount),0) disc,
                 COALESCE(SUM(vat_amount),0) vat, COALESCE(SUM(total),0) total,
                 COALESCE(SUM(total - vat_amount),0) net_ex_vat
          FROM sales WHERE status <> 'voided' AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);

$refunds = (float)val("SELECT COALESCE(SUM(amount),0) FROM sale_returns WHERE type = 'refund' AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);
$refExVat = (float)val("SELECT COALESCE(SUM(ri.amount * (s.total - s.vat_amount) / NULLIF(s.total,0)),0)
                        FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.return_id JOIN sales s ON s.id = r.sale_id
                        WHERE DATE(r.created_at) BETWEEN ? AND ?", [$from, $to]);
$cogs = (float)val("SELECT COALESCE(SUM(i.unit_cost * (i.qty - i.returned_qty)),0)
                    FROM sale_items i JOIN sales s ON s.id = i.sale_id
                    WHERE s.status <> 'voided' AND DATE(s.created_at) BETWEEN ? AND ?", [$from, $to]);
$spoilage = (float)val("SELECT COALESCE(SUM(cost_value),0) FROM stock_movements WHERE type = 'adjustment' AND qty < 0 AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);

$netRev = round((float)$s['net_ex_vat'] - $refExVat, 2);
$grossProfit = round($netRev - $cogs, 2);
$margin = $netRev > 0 ? round($grossProfit / $netRev * 100, 1) : 0;

$byMethod = all("SELECT payment_method m, COUNT(*) cnt, COALESCE(SUM(amount_due),0) amt FROM sales
                 WHERE status <> 'voided' AND DATE(created_at) BETWEEN ? AND ? GROUP BY payment_method ORDER BY amt DESC", [$from, $to]);

$daily = all("SELECT DATE(created_at) d, COUNT(*) txns, COALESCE(SUM(total),0) total FROM sales
              WHERE status <> 'voided' AND DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY d", [$from, $to]);

$fast = all("SELECT p.id, p.sku, p.name, p.brand, p.base_unit, p.stock_qty,
                    SUM((i.qty - i.returned_qty) * i.factor) sold_base,
                    SUM(i.net_amount * (i.qty - i.returned_qty) / NULLIF(i.qty,0)) rev,
                    SUM((i.net_amount * (i.qty - i.returned_qty) / NULLIF(i.qty,0)) - i.unit_cost * (i.qty - i.returned_qty)) profit
             FROM sale_items i JOIN sales s ON s.id = i.sale_id JOIN products p ON p.id = i.product_id
             WHERE s.status <> 'voided' AND DATE(s.created_at) BETWEEN ? AND ?
             GROUP BY p.id ORDER BY sold_base DESC LIMIT 20", [$from, $to]);

$slowDays = max(1, (int)setting('slow_moving_days', '30'));
$slow = all("SELECT p.id, p.sku, p.name, p.brand, p.base_unit, p.stock_qty, p.cost_price,
                    COALESCE((SELECT SUM((i.qty - i.returned_qty) * i.factor) FROM sale_items i JOIN sales s ON s.id = i.sale_id
                              WHERE i.product_id = p.id AND s.status <> 'voided' AND s.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)), 0) sold_recent,
                    (SELECT MAX(s.created_at) FROM sale_items i JOIN sales s ON s.id = i.sale_id
                     WHERE i.product_id = p.id AND s.status <> 'voided') last_sold
             FROM products p
             WHERE p.active = 1 AND p.is_service = 0 AND p.stock_qty > 0
             HAVING sold_recent <= 5
             ORDER BY sold_recent ASC, p.stock_qty * p.cost_price DESC LIMIT 20", [$slowDays]);

$txns = all("SELECT s.*, u.full_name cashier, c.name customer FROM sales s JOIN users u ON u.id = s.user_id
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.id DESC LIMIT 200", [$from, $to]);

$pageTitle = 'Sales & Profit';
include __DIR__ . '/inc/header.php';
?>
<div class="card no-print">
  <form class="filters" method="get" style="margin-bottom:0">
    <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <button class="btn">Generate</button>
    <a class="btn btn-light" href="reports.php?preset=today">Today</a>
    <a class="btn btn-light" href="reports.php?preset=week">Last 7 Days</a>
    <a class="btn btn-light" href="reports.php?preset=month">This Month</a>
    <button type="button" class="btn btn-light" onclick="window.print()" style="margin-left:auto">🖨 Print Report</button>
  </form>
</div>

<div class="grid g4 mb">
  <div class="stat blue"><div class="lbl">Total Sales (<?= (int)$s['txns'] ?> txns)</div><div class="val"><?= money($s['total']) ?></div><small>Net ex-VAT: <?= money($netRev) ?></small></div>
  <div class="stat orange"><div class="lbl">Cost of Goods Sold (COGS)</div><div class="val"><?= money($cogs) ?></div><small>Spoilage/Adj: <?= money($spoilage) ?></small></div>
  <div class="stat green"><div class="lbl">Gross Profit</div><div class="val"><?= money($grossProfit) ?></div><small>Net Rev − COGS</small></div>
  <div class="stat blue"><div class="lbl">Gross Profit Margin</div><div class="val"><?= $margin ?>%</div><small>Refunds: <?= money($refunds) ?></small></div>
</div>

<div class="grid g2">
  <div class="card">
    <h3>Daily Sales (<?= e($from) ?> to <?= e($to) ?>)</h3>
    <?php if ($daily): ?><canvas class="chart" id="rChart"></canvas>
    <script>drawBars($('#rChart'), <?= json_encode(array_map(fn($d) => date('m/d', strtotime($d['d'])), $daily)) ?>, <?= json_encode(array_map(fn($d) => (float)$d['total'], $daily)) ?>);</script>
    <?php else: ?><p class="muted center">Walang benta sa napiling petsa.</p><?php endif; ?>
  </div>
  <div class="card">
    <h3>Sales by Payment Method</h3>
    <table class="table">
      <thead><tr><th>Method</th><th class="num">Txns</th><th class="num">Amount</th></tr></thead>
      <tbody>
      <?php foreach ($byMethod as $m): ?>
        <tr><td><?= e(pm_label($m['m'])) ?></td><td class="num"><?= (int)$m['cnt'] ?></td><td class="num"><b><?= money($m['amt']) ?></b></td></tr>
      <?php endforeach; if (!$byMethod): ?><tr><td colspan="3" class="center muted">Walang data.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid g2">
  <div class="card">
    <h3>🔥 Fast-Moving Items (Top 20)</h3>
    <div class="table-wrap mt"><table class="table">
      <thead><tr><th>Product</th><th class="num">Sold</th><th class="num">Revenue</th><th class="num">Profit</th><th class="num">Stock</th></tr></thead>
      <tbody>
      <?php foreach ($fast as $f): ?>
        <tr><td><b><?= e($f['name']) ?></b><br><small><?= e($f['sku']) ?></small></td>
          <td class="num"><b><?= num($f['sold_base']) ?></b> <?= e($f['base_unit']) ?></td>
          <td class="num"><?= money($f['rev']) ?></td><td class="num text-success"><?= money($f['profit']) ?></td>
          <td class="num"><?= num($f['stock_qty']) ?></td></tr>
      <?php endforeach; if (!$fast): ?><tr><td colspan="5" class="center muted">Wala pang sales sa period na ito.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <h3>🐢 Slow-Moving Items (Last <?= $slowDays ?> Days)</h3>
    <div class="table-wrap mt"><table class="table">
      <thead><tr><th>Product</th><th class="num">Sold (<?= $slowDays ?>d)</th><th class="num">On Hand</th><th class="num">Tied Capital</th><th>Last Sold</th></tr></thead>
      <tbody>
      <?php foreach ($slow as $sl): ?>
        <tr><td><b><?= e($sl['name']) ?></b><br><small><?= e($sl['sku']) ?></small></td>
          <td class="num"><?= num($sl['sold_recent']) ?> <?= e($sl['base_unit']) ?></td>
          <td class="num"><?= num($sl['stock_qty']) ?> <?= e($sl['base_unit']) ?></td>
          <td class="num"><?= money((float)$sl['stock_qty'] * (float)$sl['cost_price']) ?></td>
          <td class="nowrap muted"><?= $sl['last_sold'] ? e(date('M d, Y', strtotime($sl['last_sold']))) : 'Never' ?></td></tr>
      <?php endforeach; if (!$slow): ?><tr><td colspan="5" class="center muted">Walang slow-moving items.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>

<div class="card">
  <h3>🧾 Sales Transactions (<?= count($txns) ?>)</h3>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Receipt #</th><th>Date/Time</th><th>Customer</th><th>Cashier</th><th>Payment</th><th class="num">Total</th><th>Status</th><th class="no-print"></th></tr></thead>
    <tbody>
    <?php foreach ($txns as $r): ?>
      <tr>
        <td><a href="sale_view.php?id=<?= $r['id'] ?>"><b><?= e($r['receipt_no']) ?></b></a></td>
        <td class="nowrap"><?= e(date('M d, Y h:i A', strtotime($r['created_at']))) ?></td>
        <td><?= e($r['customer'] ?? 'Walk-in') ?></td>
        <td><?= e($r['cashier']) ?></td>
        <td><?= e(pm_label($r['payment_method'])) ?><?= $r['payment_ref'] ? '<br><small>' . e($r['payment_ref']) . '</small>' : '' ?></td>
        <td class="num"><?= money($r['total']) ?></td>
        <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(str_replace('_', ' ', $r['status'])) ?></span></td>
        <td class="actions no-print"><a class="btn btn-sm btn-light" href="sale_view.php?id=<?= $r['id'] ?>">View / Void</a>
          <a class="btn btn-sm btn-light" target="_blank" href="receipt.php?id=<?= $r['id'] ?>&w=80">🖨</a></td>
      </tr>
    <?php endforeach; if (!$txns): ?><tr><td colspan="8" class="center muted">Walang transactions sa napiling petsa.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
