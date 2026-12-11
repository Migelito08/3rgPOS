<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('customers');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('action');
    if ($act === 'save') {
        $id = (int)post('id');
        $name = post('name');
        if ($name === '') { flash('error', 'Required ang Customer / School / Company Name.'); redirect('customers.php'); }
        $custTypes = customer_types();
        $type = isset($custTypes[post('type')]) ? post('type') : 'individual';
        $tier = post('price_tier') === 'wholesale' ? 'wholesale' : 'retail';
        $limit = max(0, round((float)post('credit_limit', 0), 2));
        $data = [$name, $type, null_if_empty(post('tin')), null_if_empty(post('address')), null_if_empty(post('contact_person')),
                 null_if_empty(post('phone')), null_if_empty(post('email')), $limit, $tier, !empty($_POST['active']) ? 1 : 0];
        if ($id) {
            $data[] = $id;
            q("UPDATE customers SET name=?, type=?, tin=?, address=?, contact_person=?, phone=?, email=?, credit_limit=?, price_tier=?, active=? WHERE id=?", $data);
            log_activity('customer_edit', "Updated customer #$id: $name (credit limit " . money($limit) . ")");
            flash('success', 'Customer updated.');
        } else {
            q("INSERT INTO customers (name, type, tin, address, contact_person, phone, email, credit_limit, price_tier, active) VALUES (?,?,?,?,?,?,?,?,?,?)", $data);
            log_activity('customer_add', "Added customer: $name");
            flash('success', 'Customer added.');
        }
        redirect('customers.php');
    }
    if ($act === 'pay') {
        $cid = (int)post('customer_id');
        $amt = round((float)post('amount'), 2);
        $method = post('method', 'cash');
        if (!in_array($method, ['cash', 'gcash', 'maya', 'bank', 'card'], true)) $method = 'cash';
        $ref = null_if_empty(post('reference'));
        $notes = null_if_empty(post('notes'));
        if ($amt <= 0) { flash('error', 'Invalid payment amount.'); redirect("customers.php?view=$cid"); }
        $pdo = db(); $pdo->beginTransaction();
        try {
            $c = one("SELECT * FROM customers WHERE id = ? FOR UPDATE", [$cid]);
            if (!$c) throw new Exception('Customer not found.');
            if ($amt > (float)$c['balance'] + 0.001) throw new Exception('Sobra ang bayad sa kasalukuyang utang (' . money($c['balance']) . ').');
            q("INSERT INTO customer_payments (customer_id, amount, method, reference, notes, user_id) VALUES (?,?,?,?,?,?)",
                [$cid, $amt, $method, $ref, $notes, uid()]);
            q("UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?", [$amt, $cid]);
            log_activity('ar_payment', "{$c['name']} paid " . money($amt) . ' via ' . pm_label($method));
            $pdo->commit();
            flash('success', 'Na-record ang bayad na ' . money($amt) . ' para kay ' . $c['name'] . '.');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash('error', $ex->getMessage());
        }
        redirect("customers.php?view=$cid");
    }
}

$showForm = isset($_GET['new']) || isset($_GET['edit']);
$edit = isset($_GET['edit']) ? one("SELECT * FROM customers WHERE id = ?", [(int)get('edit')]) : null;
$viewId = (int)get('view');
$view = $viewId ? one("SELECT * FROM customers WHERE id = ?", [$viewId]) : null;
$viewSales = $view ? all("SELECT * FROM sales WHERE customer_id = ? ORDER BY id DESC LIMIT 100", [$viewId]) : [];
$viewPays = $view ? all("SELECT p.*, u.full_name FROM customer_payments p JOIN users u ON u.id = p.user_id WHERE p.customer_id = ? ORDER BY p.id DESC LIMIT 50", [$viewId]) : [];

$qs = get('q');
$onlyAr = get('ar') === '1';
$where = ['1=1']; $p = [];
if ($qs !== '') { $where[] = '(name LIKE ? OR tin LIKE ? OR phone LIKE ?)'; array_push($p, "%$qs%", "%$qs%", "%$qs%"); }
if ($onlyAr) $where[] = 'balance > 0';
$rows = all("SELECT * FROM customers WHERE " . implode(' AND ', $where) . " ORDER BY balance DESC, name", $p);
$custStats = one("SELECT COUNT(*) total, SUM(CASE WHEN balance > 0 THEN 1 ELSE 0 END) with_bal, COALESCE(SUM(balance),0) total_ar FROM customers WHERE active = 1");

$pageTitle = 'Customers / Utang';
include __DIR__ . '/inc/header.php';
?>
<div class="page-head">
  <div>
    <h1>Customers & B2B Accounts (Utang / AR)</h1>
    <div class="page-sub">Subaybayan ang credit limit, wholesale tier, at natitirang balanse ng mga suki.</div>
  </div>
  <a href="customers.php?new=1" class="btn"><?= ic('userplus', 15) ?> Add Customer</a>
</div>

<div class="grid g3 mb">
  <div class="stat red"><div class="lbl">Total Accounts Receivable (Utang)</div><div class="val"><?= money($custStats['total_ar']) ?></div></div>
  <div class="stat"><div class="lbl">Accounts with Balance</div><div class="val"><?= (int)$custStats['with_bal'] ?></div></div>
  <div class="stat blue"><div class="lbl">Total Registered Accounts</div><div class="val"><?= (int)$custStats['total'] ?></div></div>
</div>

<?php if ($view): ?>
<div class="card">
  <div class="card-head">
    <div><h3>👤 <?= e($view['name']) ?> <span class="badge"><?= e(customer_types()[$view['type']] ?? $view['type']) ?></span></h3>
      <small>TIN: <?= e($view['tin'] ?? '—') ?> · Address: <?= e($view['address'] ?? '—') ?> · Pricing: <b><?= e(ucfirst($view['price_tier'])) ?></b></small></div>
    <div class="actions">
      <?php if ((float)$view['balance'] > 0): ?><button class="btn btn-success btn-sm" data-open="arModal">💵 Receive Payment</button><?php endif; ?>
      <a class="btn btn-sm btn-light" href="customers.php?edit=<?= $view['id'] ?>">Edit</a>
      <a class="btn btn-sm btn-light" href="customers.php">✕ Close</a>
    </div>
  </div>
  <div class="grid g3 mb">
    <div class="stat blue"><div class="lbl">Credit Limit</div><div class="val"><?= money($view['credit_limit']) ?></div></div>
    <div class="stat red"><div class="lbl">Current Balance (Utang)</div><div class="val"><?= money($view['balance']) ?></div></div>
    <div class="stat green"><div class="lbl">Available Credit</div><div class="val"><?= money(max(0, (float)$view['credit_limit'] - (float)$view['balance'])) ?></div></div>
  </div>
  <div class="grid g2">
    <div>
      <h4>Purchase History</h4>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Receipt #</th><th>Date</th><th>Method</th><th class="num">Total</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($viewSales as $s): ?>
          <tr><td><a href="sale_view.php?id=<?= $s['id'] ?>"><b><?= e($s['receipt_no']) ?></b></a></td><td class="nowrap"><?= e(date('M d, Y', strtotime($s['created_at']))) ?></td>
            <td><?= e(pm_label($s['payment_method'])) ?></td><td class="num"><?= money($s['total']) ?></td><td><span class="badge badge-<?= e($s['status']) ?>"><?= e($s['status']) ?></span></td></tr>
        <?php endforeach; if (!$viewSales): ?><tr><td colspan="5" class="center muted">Wala pang purchase history.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
    <div>
      <h4>Payment History (Bayad sa Utang)</h4>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Date</th><th>Method / Ref</th><th class="num">Amount</th><th>By</th></tr></thead>
        <tbody>
        <?php foreach ($viewPays as $py): ?>
          <tr><td class="nowrap"><?= e($py['created_at']) ?></td><td><?= e(pm_label($py['method'])) ?><?= $py['reference'] ? ' · ' . e($py['reference']) : '' ?></td>
            <td class="num text-success"><b><?= money($py['amount']) ?></b></td><td><?= e($py['full_name']) ?></td></tr>
        <?php endforeach; if (!$viewPays): ?><tr><td colspan="4" class="center muted">Wala pang bayad.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>

<!-- Receive AR Payment Modal -->
<div class="modal" id="arModal"><div class="modal-box">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="customer_id" value="<?= $view['id'] ?>">
    <div class="modal-head"><h3>💵 Receive Payment — <?= e($view['name']) ?></h3><button type="button" class="x" data-close>×</button></div>
    <div class="modal-body">
      <p>Current Balance: <b class="text-danger"><?= money($view['balance']) ?></b></p>
      <div class="form-row"><label>Amount Paid (₱) *</label><input type="number" name="amount" step="0.01" min="0.01" max="<?= (float)$view['balance'] ?>" value="<?= (float)$view['balance'] ?>" required></div>
      <div class="form-row"><label>Payment Method</label><select name="method"><option value="cash">Cash</option><option value="gcash">GCash</option><option value="maya">Maya</option><option value="bank">Bank Transfer</option><option value="card">Card</option></select></div>
      <div class="form-row"><label>Reference # (if non-cash)</label><input type="text" name="reference"></div>
      <div class="form-row"><label>Notes</label><input type="text" name="notes"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-success">✔ Record Payment</button></div>
  </form>
</div></div>
<?php endif; ?>

<?php if ($showForm): ?>
<div class="card">
  <div class="card-head"><h3><?= $edit ? 'Edit Customer' : '✚ New Customer / B2B Account' ?></h3><a class="btn btn-sm btn-light" href="customers.php">Cancel</a></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div class="span2"><label>Customer / School / Company Name *</label><input type="text" name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
      <div><label>Type</label><select name="type">
        <?php foreach (customer_types() as $k => $v): ?><option value="<?= $k ?>" <?= ($edit['type'] ?? 'individual') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
      <div><label>TIN (para sa Sales Invoice)</label><input type="text" name="tin" value="<?= e($edit['tin'] ?? '') ?>" placeholder="000-000-000-000"></div>
      <div class="span2"><label>Business / School Address</label><input type="text" name="address" value="<?= e($edit['address'] ?? '') ?>"></div>
      <div><label>Contact Person</label><input type="text" name="contact_person" value="<?= e($edit['contact_person'] ?? '') ?>"></div>
      <div><label>Phone</label><input type="text" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
      <div><label>Email</label><input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
      <div><label>Credit Limit (₱, 0 = cash only)</label><input type="number" name="credit_limit" step="0.01" min="0" value="<?= e($edit['credit_limit'] ?? '0') ?>"></div>
      <div><label>Default Price Tier</label><select name="price_tier">
        <option value="retail" <?= ($edit['price_tier'] ?? 'retail') === 'retail' ? 'selected' : '' ?>>Retail (Tingi)</option>
        <option value="wholesale" <?= ($edit['price_tier'] ?? '') === 'wholesale' ? 'selected' : '' ?>>Wholesale (Bultuhan)</option></select></div>
    </div>
    <label class="check mt"><input type="checkbox" name="active" value="1" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active</label>
    <button class="btn btn-success mt">💾 Save Customer</button>
  </form>
</div>
<?php endif; ?>

<div class="card p0">
  <form class="toolbar" method="get">
    <div class="filters" style="flex:1">
      <div class="search-wrap"><span class="s-ic"><?= ic('search', 15) ?></span><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search name, TIN, phone..."></div>
      <label class="check check-pill"><input type="checkbox" name="ar" value="1" <?= $onlyAr ? 'checked' : '' ?> onchange="this.form.submit()"> May Utang lang</label>
    </div>
    <small><?= count($rows) ?> accounts</small>
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Name / Company</th><th>Type</th><th>TIN / Contact</th><th>Tier</th><th class="num">Credit Limit</th><th class="num">Balance (Utang)</th><th class="right">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $hasBal = (float)$r['balance'] > 0; $isB2b = $r['type'] !== 'individual'; ?>
      <tr>
        <td><b><?= e($r['name']) ?></b><?= $r['address'] ? '<br><small>' . e($r['address']) . '</small>' : '' ?></td>
        <td><span class="badge <?= $isB2b ? 'badge-b2b' : '' ?>"><?= e(customer_types()[$r['type']] ?? $r['type']) ?></span></td>
        <td class="mono" style="font-size:12.5px"><?= $r['tin'] ? 'TIN ' . e($r['tin']) : '—' ?><?= $r['phone'] ? '<br><small>' . e($r['phone']) . '</small>' : '' ?></td>
        <td><?= e(ucfirst($r['price_tier'])) ?></td>
        <td class="num mono"><?= money($r['credit_limit']) ?></td>
        <td class="num mono <?= $hasBal ? 'text-danger' : 'text-success' ?>"><b><?= money($r['balance']) ?></b></td>
        <td class="right nowrap">
          <a class="btn btn-sm <?= $hasBal ? 'btn-success' : 'btn-light' ?>" href="customers.php?view=<?= $r['id'] ?>">Ledger / Pay</a>
          <a class="btn btn-sm btn-light" href="customers.php?edit=<?= $r['id'] ?>">Edit</a>
        </td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="center muted" style="padding:28px">Wala pang customers. I-click ang <b>+ Add Customer</b> para magdagdag.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
