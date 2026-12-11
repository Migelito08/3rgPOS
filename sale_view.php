<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('sales');

$id = (int)get('id');
$sale = one("SELECT s.*, u.full_name cashier, vu.full_name voider, c.name customer, c.tin, c.address cust_addr
             FROM sales s JOIN users u ON u.id = s.user_id
             LEFT JOIN users vu ON vu.id = s.voided_by
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = ?", [$id]);
if (!$sale || (!can('all_sales') && (int)$sale['user_id'] !== uid())) {
    flash('error', 'Transaction not found.');
    redirect(can('reports') ? 'reports.php' : 'dashboard.php');
}

// ---- Handle VOID / RETURN / EXCHANGE (Manager PIN required) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('action');
    $pin = post('manager_pin');
    $reason = post('reason');
    $mgr = verify_manager_pin($pin);
    if (!$mgr) {
        flash('error', 'Maling Manager PIN. Kailangan ng Manager/Admin approval.');
        redirect("sale_view.php?id=$id");
    }
    if ($reason === '') {
        flash('error', 'Ilagay ang dahilan (reason).');
        redirect("sale_view.php?id=$id");
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $s = one("SELECT * FROM sales WHERE id = ? FOR UPDATE", [$id]);
        if ($act === 'void') {
            if ($s['status'] !== 'completed') throw new Exception('Completed sales lang ang pwedeng i-void.');
            $items = all("SELECT * FROM sale_items WHERE sale_id = ?", [$id]);
            foreach ($items as $it) {
                if ($it['product_id'] && !(int)$it['is_service']) {
                    stock_move((int)$it['product_id'], (float)$it['qty'] * (float)$it['factor'], 'void', 'sale', $id, 'Void ' . $s['receipt_no']);
                }
            }
            if ($s['payment_method'] === 'charge' && $s['customer_id'] && (float)$s['amount_due'] > 0) {
                q("UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?", [$s['amount_due'], $s['customer_id']]);
            }
            if ($s['exchange_return_id']) {
                q("UPDATE sale_returns SET credit_used_sale_id = NULL WHERE id = ?", [$s['exchange_return_id']]);
            }
            q("UPDATE sales SET status = 'voided', voided_by = ?, void_reason = ?, voided_at = NOW() WHERE id = ?", [$mgr['id'], $reason, $id]);
            log_activity('void_sale', "{$s['receipt_no']} (" . money($s['total']) . ") · approved by {$mgr['full_name']} · reason: $reason");
            $pdo->commit();
            flash('success', "Na-void na ang {$s['receipt_no']} at naibalik ang stocks.");
            redirect("sale_view.php?id=$id");
        }

        if ($act === 'return') {
            if (!in_array($s['status'], ['completed', 'partial_refund'], true)) throw new Exception('Hindi na pwedeng i-refund/exchange ang transaction na ito.');
            $type = post('type') === 'exchange' ? 'exchange' : 'refund';
            $rmethod = post('refund_method', 'cash');
            if ($type === 'refund' && !in_array($rmethod, ['cash', 'gcash', 'maya', 'bank', 'charge'], true)) $rmethod = 'cash';
            if ($type === 'refund' && $rmethod === 'charge' && !$s['customer_id']) throw new Exception('Walang customer account para i-credit sa Utang.');
            $restock = !empty($_POST['restock']);
            $qtys = $_POST['ret_qty'] ?? [];

            $items = all("SELECT * FROM sale_items WHERE sale_id = ? FOR UPDATE", [$id]);
            $retLines = [];
            $retTotal = 0;
            foreach ($items as $it) {
                $rq = round((float)($qtys[$it['id']] ?? 0), 3);
                if ($rq <= 0) continue;
                $avail = round((float)$it['qty'] - (float)$it['returned_qty'], 3);
                if ($rq > $avail + 0.0001) throw new Exception("Sobra ang return qty para sa {$it['description']}. Max: " . num($avail));
                $amt = ($rq >= $avail - 0.0001 && (float)$it['returned_qty'] == 0)
                    ? (float)$it['net_amount']
                    : round((float)$it['net_amount'] * ($rq / (float)$it['qty']), 2);
                $retLines[] = ['it' => $it, 'qty' => $rq, 'amt' => $amt, 'cost' => round((float)$it['unit_cost'] * $rq, 2)];
                $retTotal = round($retTotal + $amt, 2);
            }
            if (!$retLines) throw new Exception('Pumili ng kahit isang item na ibabalik.');

            q("INSERT INTO sale_returns (sale_id, type, refund_method, amount, reason, user_id, approved_by) VALUES (?,?,?,?,?,?,?)",
                [$id, $type, $type === 'exchange' ? 'exchange' : $rmethod, $retTotal, $reason, uid(), $mgr['id']]);
            $retId = (int)$pdo->lastInsertId();
            $retNo = ref_no('RT-', $retId, 6);
            q("UPDATE sale_returns SET return_no = ? WHERE id = ?", [$retNo, $retId]);

            foreach ($retLines as $rl) {
                $it = $rl['it'];
                q("INSERT INTO sale_return_items (return_id, sale_item_id, qty, amount, cost, restocked) VALUES (?,?,?,?,?,?)",
                    [$retId, $it['id'], $rl['qty'], $rl['amt'], $rl['cost'], $restock ? 1 : 0]);
                q("UPDATE sale_items SET returned_qty = returned_qty + ? WHERE id = ?", [$rl['qty'], $it['id']]);
                if ($restock && $it['product_id'] && !(int)$it['is_service']) {
                    stock_move((int)$it['product_id'], $rl['qty'] * (float)$it['factor'], 'return', 'return', $retId, "$retNo ({$s['receipt_no']})");
                }
            }
            if ($type === 'refund' && $rmethod === 'charge' && $s['customer_id']) {
                q("UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?", [$retTotal, $s['customer_id']]);
            }

            // Update sale status
            $rem = (float)val("SELECT COALESCE(SUM(qty - returned_qty),0) FROM sale_items WHERE sale_id = ?", [$id]);
            $newStatus = $rem <= 0.0001 ? 'refunded' : 'partial_refund';
            q("UPDATE sales SET status = ? WHERE id = ?", [$newStatus, $id]);

            log_activity('return_' . $type, "$retNo for {$s['receipt_no']} · " . money($retTotal) . " · approved by {$mgr['full_name']} · reason: $reason");
            $pdo->commit();
            $extra = $type === 'exchange' ? " Gamitin ang code na $retNo sa POS Payment para ma-apply ang exchange credit." : '';
            flash('success', "Na-save ang $type ($retNo) na nagkakahalaga ng " . money($retTotal) . ".$extra");
            redirect("sale_view.php?id=$id");
        }
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('error', $ex->getMessage());
        redirect("sale_view.php?id=$id");
    }
}

$items = all("SELECT * FROM sale_items WHERE sale_id = ?", [$id]);
$returns = all("SELECT r.*, u.full_name by_user, m.full_name approver FROM sale_returns r
                JOIN users u ON u.id = r.user_id JOIN users m ON m.id = r.approved_by
                WHERE r.sale_id = ? ORDER BY r.id DESC", [$id]);
$hasReturnable = in_array($sale['status'], ['completed', 'partial_refund'], true);

$pageTitle = 'Sale ' . $sale['receipt_no'];
$active = 'reports.php';
include __DIR__ . '/inc/header.php';
?>
<div class="card-head">
  <div>
    <h2><?= e($sale['receipt_no']) ?> <span class="badge badge-<?= e($sale['status']) ?>"><?= e(str_replace('_', ' ', $sale['status'])) ?></span></h2>
    <small><?= e(date('M d, Y h:i A', strtotime($sale['created_at']))) ?> · Cashier: <?= e($sale['cashier']) ?> · Tier: <?= e(ucfirst($sale['price_tier'])) ?></small>
  </div>
  <div class="actions">
    <a class="btn btn-light" href="<?= can('reports') ? 'reports.php' : 'dashboard.php' ?>">← Back</a>
    <a class="btn btn-light" target="_blank" href="receipt.php?id=<?= $id ?>&w=58&auto=1">🖨 58mm</a>
    <a class="btn btn-light" target="_blank" href="receipt.php?id=<?= $id ?>&w=80&auto=1">🖨 80mm</a>
    <a class="btn btn-light" target="_blank" href="invoice.php?id=<?= $id ?>">📄 Sales Invoice</a>
    <?php if ($hasReturnable): ?><button class="btn btn-warn" data-open="retModal">↩ Return / Exchange</button><?php endif; ?>
    <?php if ($sale['status'] === 'completed'): ?><button class="btn btn-danger" data-open="voidModal">✕ Void Sale</button><?php endif; ?>
  </div>
</div>

<?php if ($sale['status'] === 'voided'): ?>
  <div class="alert alert-danger"><b>VOIDED</b> by <?= e($sale['voider']) ?> on <?= e($sale['voided_at']) ?> — Reason: <?= e($sale['void_reason']) ?></div>
<?php endif; ?>

<div class="grid g2">
  <div class="card">
    <h3>Transaction Info</h3>
    <table class="table">
      <tr><td class="muted">Customer</td><td><b><?= e($sale['customer'] ?? 'Walk-in Customer') ?></b><?= $sale['tin'] ? '<br><small>TIN: ' . e($sale['tin']) . '</small>' : '' ?></td></tr>
      <tr><td class="muted">Payment Method</td><td><?= e(pm_label($sale['payment_method'])) ?><?= $sale['payment_ref'] ? ' · Ref: <b>' . e($sale['payment_ref']) . '</b>' : '' ?></td></tr>
      <?php if ($sale['discount_type']): ?>
        <tr><td class="muted">Discount</td><td><?= e(strtoupper($sale['discount_type'])) ?> <?= $sale['discount_name'] ? '· ' . e($sale['discount_name']) : '' ?> <?= $sale['discount_id_no'] ? '(ID: ' . e($sale['discount_id_no']) . ')' : '' ?></td></tr>
      <?php endif; ?>
      <?php if ($sale['notes']): ?><tr><td class="muted">Notes</td><td><?= e($sale['notes']) ?></td></tr><?php endif; ?>
    </table>
  </div>
  <div class="card">
    <h3>Totals</h3>
    <table class="table">
      <tr><td class="muted">Subtotal</td><td class="num"><?= money($sale['subtotal']) ?></td></tr>
      <?php if ((float)$sale['discount_amount'] > 0): ?><tr><td class="muted">Discount</td><td class="num text-danger">-<?= money($sale['discount_amount']) ?></td></tr><?php endif; ?>
      <tr><td class="muted">VATable / VAT (<?= e(setting('vat_rate', '12')) ?>%)</td><td class="num"><?= money($sale['vatable_sales']) ?> / <?= money($sale['vat_amount']) ?></td></tr>
      <tr><td class="muted">VAT-Exempt Sales</td><td class="num"><?= money($sale['vat_exempt_sales']) ?></td></tr>
      <tr><td><b>GRAND TOTAL</b></td><td class="num"><b><?= money($sale['total']) ?></b></td></tr>
      <?php if ((float)$sale['exchange_credit'] > 0): ?><tr><td class="muted">Less Exchange Credit</td><td class="num">-<?= money($sale['exchange_credit']) ?></td></tr><?php endif; ?>
      <tr><td class="muted">Tendered / Sukli</td><td class="num"><?= money($sale['tendered']) ?> / <?= money($sale['change_amount']) ?></td></tr>
    </table>
  </div>
</div>

<div class="card">
  <h3>Items Sold</h3>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Item</th><th>Unit</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Discount</th><th class="num">Net</th><th class="num">Returned</th><?php if (can('cost')): ?><th class="num">Cost</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr>
        <td><b><?= e($it['description']) ?></b><?= $it['is_service'] ? ' <span class="badge">Service</span>' : '' ?></td>
        <td><?= e($it['unit_name']) ?></td>
        <td class="num"><?= num($it['qty']) ?></td>
        <td class="num"><?= money($it['unit_price']) ?></td>
        <td class="num"><?= money($it['discount']) ?></td>
        <td class="num"><b><?= money($it['net_amount']) ?></b></td>
        <td class="num"><?= (float)$it['returned_qty'] > 0 ? '<span class="text-danger">' . num($it['returned_qty']) . '</span>' : '—' ?></td>
        <?php if (can('cost')): ?><td class="num muted"><?= money((float)$it['unit_cost'] * (float)$it['qty']) ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<?php if ($returns): ?>
<div class="card">
  <h3>Returns / Exchanges History</h3>
  <table class="table">
    <thead><tr><th>Return #</th><th>Date</th><th>Type</th><th>Method</th><th class="num">Amount</th><th>Reason</th><th>Approved By</th></tr></thead>
    <tbody>
    <?php foreach ($returns as $r): ?>
      <tr><td><b><?= e($r['return_no']) ?></b></td><td><?= e($r['created_at']) ?></td><td><span class="badge badge-info"><?= e($r['type']) ?></span></td>
        <td><?= e(pm_label($r['refund_method'])) ?></td><td class="num"><?= money($r['amount']) ?></td><td><?= e($r['reason']) ?></td><td><?= e($r['approver']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- Void Modal -->
<div class="modal" id="voidModal"><div class="modal-box">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="void">
    <div class="modal-head"><h3>✕ Void <?= e($sale['receipt_no']) ?></h3><button type="button" class="x" data-close>×</button></div>
    <div class="modal-body">
      <div class="alert alert-warn">Ibabalik sa inventory ang lahat ng items at mababawas ang benta sa reports.</div>
      <div class="form-row"><label>Reason *</label><input type="text" name="reason" required placeholder="e.g. Maling entry, customer cancelled"></div>
      <div class="form-row"><label>Manager / Admin PIN *</label><input type="password" name="manager_pin" required autocomplete="off" placeholder="Ilagay ang Manager PIN"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-danger">Confirm Void</button></div>
  </form>
</div></div>

<!-- Return / Exchange Modal -->
<div class="modal" id="retModal"><div class="modal-box wide">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="return">
    <div class="modal-head"><h3>↩ Return / Exchange — <?= e($sale['receipt_no']) ?></h3><button type="button" class="x" data-close>×</button></div>
    <div class="modal-body">
      <div class="form-grid mb">
        <div><label>Type</label><select name="type" id="retType" onchange="$('#rmWrap').style.display=this.value==='refund'?'':'none'">
          <option value="refund">Refund (Ibalik ang bayad)</option><option value="exchange">Exchange (Store credit sa POS)</option></select></div>
        <div id="rmWrap"><label>Refund Method</label><select name="refund_method">
          <option value="cash">Cash</option><option value="gcash">GCash</option><option value="maya">Maya</option><option value="bank">Bank Transfer</option>
          <?php if ($sale['customer_id']): ?><option value="charge">Deduct from Utang Balance</option><?php endif; ?>
        </select></div>
        <div style="display:flex;align-items:flex-end"><label class="check"><input type="checkbox" name="restock" value="1" checked> Ibalik sa stock (Restock)</label></div>
      </div>
      <table class="table mb">
        <thead><tr><th>Item</th><th class="num">Sold</th><th class="num">Returnable</th><th class="num" style="width:110px">Return Qty</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): $avail = round((float)$it['qty'] - (float)$it['returned_qty'], 3); if ($avail <= 0) continue; ?>
          <tr><td><?= e($it['description']) ?> <small>(<?= e($it['unit_name']) ?>)</small></td>
            <td class="num"><?= num($it['qty']) ?></td><td class="num"><?= num($avail) ?></td>
            <td><input type="number" name="ret_qty[<?= $it['id'] ?>]" min="0" max="<?= $avail ?>" step="any" value="0"></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="form-grid">
        <div><label>Reason *</label><input type="text" name="reason" required placeholder="e.g. Defective, wrong size/item"></div>
        <div><label>Manager / Admin PIN *</label><input type="password" name="manager_pin" required autocomplete="off"></div>
      </div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-warn">Process Return</button></div>
  </form>
</div></div>
<?php include __DIR__ . '/inc/footer.php'; ?>
