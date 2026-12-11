<?php
// POS API: products, customers, checkout, exchange lookup
define('IS_API', true);
require_once __DIR__ . '/../inc/auth.php';
require_perm('pos');

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'products':
        $prods = all("SELECT p.id, p.sku, p.barcode, p.name, p.brand, p.base_unit, p.stock_qty, p.reorder_level, p.vat_status,
                             p.is_service, c.name category
                      FROM products p LEFT JOIN categories c ON c.id = p.category_id
                      WHERE p.active = 1 ORDER BY p.is_service, p.name");
        $units = [];
        foreach (all("SELECT id, product_id, unit_name, factor, retail_price, wholesale_price, barcode, is_base FROM product_units ORDER BY factor, id") as $u) {
            $u['id'] = (int)$u['id'];
            $u['is_base'] = (int)$u['is_base'];
            $units[$u['product_id']][] = $u;
        }
        foreach ($prods as &$p) {
            $p['id'] = (int)$p['id'];
            $p['is_service'] = (int)$p['is_service'];
            $p['units'] = $units[$p['id']] ?? [];
            $p['stock_text'] = $p['is_service'] ? '' : stock_breakdown((float)$p['stock_qty'], $p['units'], $p['base_unit']);
        }
        json_out(['ok' => true, 'products' => array_values(array_filter($prods, fn($p) => $p['units']))]);

    case 'customers':
        json_out(['ok' => true, 'customers' => all("SELECT id, name, type, tin, credit_limit, balance, price_tier FROM customers WHERE active = 1 ORDER BY name")]);

    case 'exchange_lookup':
        $r = one("SELECT return_no, amount, credit_used_sale_id FROM sale_returns WHERE return_no = ? AND type = 'exchange'", [trim($_GET['no'] ?? '')]);
        if (!$r) fail('Exchange return number not found.');
        if ($r['credit_used_sale_id']) fail('Nagamit na ang exchange credit na ito.');
        json_out(['ok' => true, 'return_no' => $r['return_no'], 'amount' => (float)$r['amount']]);

    case 'checkout':
        $in = input();
        $items = $in['items'] ?? [];
        if (!is_array($items) || !$items) fail('Walang laman ang cart.');
        $tier = ($in['tier'] ?? '') === 'wholesale' ? 'wholesale' : 'retail';
        $vatReg = setting('vat_registered', '1') === '1';
        $method = (string)($in['payment_method'] ?? 'cash');
        $methods = payment_methods();
        if (!isset($methods[$method])) fail('Invalid payment method.');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $lines = [];
            $need = [];
            foreach ($items as $it) {
                $qty = round((float)($it['qty'] ?? 0), 3);
                if ($qty <= 0) throw new Exception('Invalid quantity.');
                if (!empty($it['product_id'])) {
                    $p = one("SELECT * FROM products WHERE id = ? AND active = 1 FOR UPDATE", [(int)$it['product_id']]);
                    if (!$p) throw new Exception('Product not found / inactive.');
                    $u = one("SELECT * FROM product_units WHERE id = ? AND product_id = ?", [(int)($it['unit_id'] ?? 0), $p['id']]);
                    if (!$u) throw new Exception('Invalid unit para sa ' . $p['name']);
                    if ((int)$p['is_service']) {
                        $price = round((float)($it['price'] ?? $u['retail_price']), 2);
                        if ($price < 0) throw new Exception('Invalid price.');
                    } else {
                        $price = ($tier === 'wholesale' && (float)$u['wholesale_price'] > 0) ? (float)$u['wholesale_price'] : (float)$u['retail_price'];
                        $need[$p['id']] = ($need[$p['id']] ?? 0) + $qty * (float)$u['factor'];
                    }
                    $lines[] = [
                        'product_id' => (int)$p['id'], 'unit_id' => (int)$u['id'], 'description' => $p['name'] . ($p['brand'] ? ' - ' . $p['brand'] : ''),
                        'unit_name' => $u['unit_name'], 'qty' => $qty, 'factor' => (float)$u['factor'], 'unit_price' => $price,
                        'line_total' => round($qty * $price, 2), 'unit_cost' => round((float)$p['cost_price'] * (float)$u['factor'], 4),
                        'vat_status' => $vatReg ? $p['vat_status'] : 'exempt', 'is_service' => (int)$p['is_service'],
                    ];
                } else {
                    $desc = trim((string)($it['description'] ?? ''));
                    $price = round((float)($it['price'] ?? 0), 2);
                    if ($desc === '' || $price < 0) throw new Exception('Invalid custom item.');
                    $lines[] = [
                        'product_id' => null, 'unit_id' => null, 'description' => mb_substr($desc, 0, 200), 'unit_name' => 'svc',
                        'qty' => $qty, 'factor' => 1, 'unit_price' => $price, 'line_total' => round($qty * $price, 2), 'unit_cost' => 0,
                        'vat_status' => ($vatReg && ($it['vat_status'] ?? 'vatable') === 'vatable') ? 'vatable' : 'exempt', 'is_service' => 1,
                    ];
                }
            }

            if (setting('allow_negative_stock', '0') !== '1') {
                foreach ($need as $pid => $qn) {
                    $p = one("SELECT name, stock_qty, base_unit FROM products WHERE id = ?", [$pid]);
                    if ((float)$p['stock_qty'] < $qn - 0.0001) {
                        throw new Exception("Kulang ang stock: {$p['name']} (available: " . num($p['stock_qty']) . " {$p['base_unit']}, kailangan: " . num($qn) . ")");
                    }
                }
            }

            $dtype = in_array($in['discount_type'] ?? '', ['senior', 'pwd', 'percent', 'amount'], true) ? $in['discount_type'] : '';
            $dval = (float)($in['discount_value'] ?? 0);
            $dname = trim((string)($in['discount_name'] ?? ''));
            $didno = trim((string)($in['discount_id_no'] ?? ''));
            if (in_array($dtype, ['senior', 'pwd'], true) && $didno === '') throw new Exception('Ilagay ang Senior/PWD ID number.');
            $t = calc_totals($lines, $dtype, $dval);

            // Exchange credit
            $credit = 0; $retId = null;
            $xno = trim((string)($in['exchange_return_no'] ?? ''));
            if ($xno !== '') {
                $r = one("SELECT * FROM sale_returns WHERE return_no = ? AND type = 'exchange' FOR UPDATE", [$xno]);
                if (!$r) throw new Exception('Exchange return number not found.');
                if ($r['credit_used_sale_id']) throw new Exception('Nagamit na ang exchange credit na ito.');
                $credit = (float)$r['amount'];
                $retId = (int)$r['id'];
                if ($credit > $t['total'] + 0.001) throw new Exception('Ang total ng bagong items ay dapat hindi bababa sa exchange credit (' . money($credit) . ').');
            }
            $due = round($t['total'] - $credit, 2);

            $custId = !empty($in['customer_id']) ? (int)$in['customer_id'] : null;
            $cust = null;
            if ($custId) {
                $cust = one("SELECT * FROM customers WHERE id = ? AND active = 1 FOR UPDATE", [$custId]);
                if (!$cust) throw new Exception('Customer not found.');
            }
            $ref = trim((string)($in['payment_ref'] ?? ''));
            $tendered = $due; $change = 0;
            if ($method === 'cash') {
                $tendered = round((float)($in['tendered'] ?? 0), 2);
                if ($tendered + 0.001 < $due) throw new Exception('Kulang ang cash tendered.');
                $change = round($tendered - $due, 2);
            } elseif ($method === 'charge') {
                if (!$cust) throw new Exception('Pumili ng customer para sa Charge/Utang.');
                if ((float)$cust['credit_limit'] <= 0) throw new Exception('Walang credit line ang customer na ito. I-set ang credit limit sa Customers page.');
                if ((float)$cust['balance'] + $due > (float)$cust['credit_limit'] + 0.001) {
                    throw new Exception('Lampas sa credit limit. Available credit: ' . money((float)$cust['credit_limit'] - (float)$cust['balance']));
                }
            } else {
                if ($ref === '' && $due > 0) throw new Exception('Ilagay ang Reference Number.');
            }

            q("INSERT INTO sales (customer_id, user_id, price_tier, subtotal, discount_type, discount_value, discount_amount, discount_name, discount_id_no,
                    vatable_sales, vat_exempt_sales, vat_amount, total, exchange_credit, exchange_return_id, amount_due, tendered, change_amount,
                    payment_method, payment_ref, notes)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [
                $custId, uid(), $tier, $t['subtotal'], $dtype ?: null, $dval, $t['discount'], $dname ?: null, $didno ?: null,
                $t['vatable'], $t['exempt'], $t['vat'], $t['total'], $credit, $retId, $due, $tendered, $change,
                $method, $ref ?: null, mb_substr(trim((string)($in['notes'] ?? '')), 0, 255) ?: null,
            ]);
            $saleId = (int)$pdo->lastInsertId();
            $receipt = ref_no(setting('receipt_prefix', 'OR-'), $saleId, 8);
            q("UPDATE sales SET receipt_no = ? WHERE id = ?", [$receipt, $saleId]);

            // allocate discount per line (for refunds & reports)
            $allocated = 0; $n = count($lines);
            foreach ($lines as $i => $l) {
                $net = $t['subtotal'] > 0 ? round($l['line_total'] / $t['subtotal'] * $t['total'], 2) : 0;
                if ($i === $n - 1) $net = round($t['total'] - $allocated, 2);
                $allocated += $net;
                q("INSERT INTO sale_items (sale_id, product_id, unit_id, description, unit_name, qty, factor, unit_price, line_total, discount, net_amount, unit_cost, vat_status, is_service)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [
                    $saleId, $l['product_id'], $l['unit_id'], $l['description'], $l['unit_name'], $l['qty'], $l['factor'], $l['unit_price'],
                    $l['line_total'], round($l['line_total'] - $net, 2), $net, $l['unit_cost'], $l['vat_status'], $l['is_service'],
                ]);
                if ($l['product_id'] && !$l['is_service']) {
                    stock_move($l['product_id'], -$l['qty'] * $l['factor'], 'sale', 'sale', $saleId, $receipt);
                }
            }
            if ($method === 'charge' && $due > 0) q("UPDATE customers SET balance = balance + ? WHERE id = ?", [$due, $custId]);
            if ($retId) q("UPDATE sale_returns SET credit_used_sale_id = ? WHERE id = ?", [$saleId, $retId]);

            log_activity('sale', "$receipt · " . money($t['total']) . ' · ' . pm_label($method) . ($dtype ? " · discount: $dtype" : ''));
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            fail($ex->getMessage());
        }

        // Low-stock alerts
        $low = [];
        foreach (array_keys($need) as $pid) {
            $p = one("SELECT id, name, stock_qty, reorder_level, base_unit FROM products WHERE id = ? AND stock_qty <= reorder_level", [$pid]);
            if ($p) $low[] = ['name' => $p['name'], 'stock_text' => stock_breakdown((float)$p['stock_qty'], product_units($pid), $p['base_unit'])];
        }
        json_out(['ok' => true, 'sale_id' => $saleId, 'receipt_no' => $receipt, 'total' => $t['total'], 'change' => $change, 'low_stock' => $low]);

    default:
        fail('Unknown action');
}
