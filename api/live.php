<?php
// Live dashboard data (auto-refresh, multi-device)
define('IS_API', true);
require_once __DIR__ . '/../inc/auth.php';
require_perm('dashboard');

$all = can('all_sales');
$own = $all ? '' : ' AND s.user_id = ' . (int)uid();
$today = date('Y-m-d');

$t = one("SELECT COUNT(*) cnt, COALESCE(SUM(s.total),0) total, COALESCE(SUM(s.total - s.vat_amount),0) net
          FROM sales s WHERE s.status <> 'voided' AND DATE(s.created_at) = ? $own", [$today]);
$ret = one("SELECT COALESCE(SUM(r.amount),0) amt FROM sale_returns r JOIN sales s ON s.id = r.sale_id
            WHERE r.type='refund' AND DATE(r.created_at) = ? $own", [$today]);
$out = [
    'ok' => true,
    'time' => date('M d, Y h:i:s A'),
    'today_count' => (int)$t['cnt'],
    'today_sales' => (float)$t['total'],
    'today_refunds' => (float)$ret['amt'],
];

if (can('cost')) {
    $cogs = (float)val("SELECT COALESCE(SUM(i.unit_cost * (i.qty - i.returned_qty)),0) FROM sale_items i JOIN sales s ON s.id = i.sale_id
                        WHERE s.status <> 'voided' AND DATE(s.created_at) = ?", [$today]);
    $retNet = (float)val("SELECT COALESCE(SUM(ri.amount * (s.total - s.vat_amount) / NULLIF(s.total,0)),0)
                          FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.return_id JOIN sales s ON s.id = r.sale_id
                          WHERE DATE(s.created_at) = ?", [$today]);
    $out['today_profit'] = round((float)$t['net'] - $retNet - $cogs, 2);
    $netRev = (float)$t['net'] - $retNet;
    $out['today_margin'] = $netRev > 0 ? round($out['today_profit'] / $netRev * 100, 1) : 0;
}

$out['methods'] = all("SELECT payment_method m, COUNT(*) cnt, SUM(amount_due) amt FROM sales s
                       WHERE status <> 'voided' AND DATE(created_at) = ? $own GROUP BY payment_method ORDER BY amt DESC", [$today]);
foreach ($out['methods'] as &$m) $m['label'] = pm_label($m['m']);
unset($m);

// 7-day chart
$rows = [];
foreach (all("SELECT DATE(created_at) d, SUM(total) amt FROM sales s WHERE status <> 'voided'
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) $own GROUP BY DATE(created_at)") as $r) $rows[$r['d']] = (float)$r['amt'];
$out['chart'] = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $out['chart'][] = ['label' => date('D', strtotime($d)), 'value' => $rows[$d] ?? 0];
}

$out['recent'] = all("SELECT s.id, s.receipt_no, s.total, s.payment_method, s.status, s.created_at, u.full_name cashier, c.name customer
                      FROM sales s JOIN users u ON u.id = s.user_id LEFT JOIN customers c ON c.id = s.customer_id
                      WHERE 1=1 $own ORDER BY s.id DESC LIMIT 8");

if (can('inventory') || can('all_sales')) {
    $out['low_stock'] = all("SELECT id, sku, name, stock_qty, reorder_level, base_unit FROM products
                             WHERE active = 1 AND is_service = 0 AND stock_qty <= reorder_level ORDER BY (stock_qty / NULLIF(reorder_level,0)) LIMIT 10");
    $out['low_count'] = low_stock_count();
}
if ($all) {
    $out['ar_total'] = (float)val("SELECT COALESCE(SUM(balance),0) FROM customers WHERE balance > 0");
    $out['ar_count'] = (int)val("SELECT COUNT(*) FROM customers WHERE balance > 0");
}
json_out($out);
