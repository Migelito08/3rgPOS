<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('inventory');

$showCost = can('cost');

// ---- Built-in Stock-In & Stock Adjustment / Spoilage ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('action');
    $pid = (int)post('product_id');
    $uidSel = (int)post('unit_id');
    $qty = round((float)post('qty'), 3);

    if ($act === 'stock_in' && $pid && $qty > 0) {
        $unitCost = max(0, round((float)post('unit_cost', 0), 4));
        $note = post('note');
        $pdo = db(); $pdo->beginTransaction();
        try {
            $p = one("SELECT * FROM products WHERE id = ? AND is_service = 0 FOR UPDATE", [$pid]);
            if (!$p) throw new Exception('Invalid product.');
            $u = one("SELECT * FROM product_units WHERE id = ? AND product_id = ?", [$uidSel, $pid]);
            if (!$u) $u = ['unit_name' => $p['base_unit'], 'factor' => 1];
            $baseQty = round($qty * (float)$u['factor'], 3);
            if ($unitCost > 0) {
                $unitBaseCost = $unitCost / max(0.0001, (float)$u['factor']);
                $oldQty = max(0, (float)$p['stock_qty']);
                $newCost = ($oldQty + $baseQty) > 0
                    ? round(($oldQty * (float)$p['cost_price'] + $baseQty * $unitBaseCost) / ($oldQty + $baseQty), 4)
                    : round($unitBaseCost, 4);
                q("UPDATE products SET cost_price = ? WHERE id = ?", [$newCost, $pid]);
            }
            $costVal = round($qty * $unitCost, 2);
            stock_move($pid, $baseQty, 'stock_in', 'stock_in', null,
                "+{$qty} {$u['unit_name']} (= {$baseQty} {$p['base_unit']})" . ($note ? " · $note" : ''), $costVal);
            log_activity('stock_in', "{$p['sku']} ({$p['name']}): +$qty {$u['unit_name']} (+$baseQty {$p['base_unit']})");
            $pdo->commit();
            flash('success', "Naidagdag ang +$qty {$u['unit_name']} (=" . num($baseQty) . " {$p['base_unit']}) sa {$p['name']}.");
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash('error', $ex->getMessage());
        }
        redirect('inventory.php');
    }

    if ($act === 'adjust' && $pid && $qty > 0) {
        $adjTypes = adjust_types();
        $type = post('type');
        $dir = post('direction') === 'add' && $type === 'count_correction' ? 1 : -1;
        $reason = post('reason');
        if (!isset($adjTypes[$type])) { flash('error', 'Invalid adjustment type.'); redirect('inventory.php'); }
        $pdo = db(); $pdo->beginTransaction();
        try {
            $p = one("SELECT * FROM products WHERE id = ? AND is_service = 0 FOR UPDATE", [$pid]);
            if (!$p) throw new Exception('Invalid product.');
            $u = one("SELECT * FROM product_units WHERE id = ? AND product_id = ?", [$uidSel, $pid]);
            if (!$u) $u = ['unit_name' => $p['base_unit'], 'factor' => 1];
            $baseQty = round($dir * $qty * (float)$u['factor'], 3);
            $costVal = round(abs($baseQty) * (float)$p['cost_price'], 2);
            stock_move($pid, $baseQty, 'adjustment', 'adjustment', null,
                $adjTypes[$type] . ($reason ? ": $reason" : ''), $costVal);
            log_activity('stock_adjust', "{$p['sku']} ({$p['name']}): " . ($baseQty > 0 ? '+' : '') . num($baseQty) . " {$p['base_unit']} · {$adjTypes[$type]}");
            $pdo->commit();
            flash('success', "Na-adjust ang stock ng {$p['name']} (" . ($baseQty > 0 ? '+' : '') . num($baseQty) . " {$p['base_unit']}).");
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash('error', $ex->getMessage());
        }
        redirect('inventory.php');
    }
}

$filter = get('filter');
$qs = get('q');
$catF = (int)get('cat');

$where = ['p.active = 1', 'p.is_service = 0'];
$p = [];
if ($filter === 'low') $where[] = 'p.stock_qty <= p.reorder_level AND p.stock_qty > 0';
if ($filter === 'out') $where[] = 'p.stock_qty <= 0';
if ($qs !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.brand LIKE ?)'; array_push($p, "%$qs%", "%$qs%", "%$qs%"); }
if ($catF) { $where[] = 'p.category_id = ?'; $p[] = $catF; }

$rows = all("SELECT p.*, c.name cat_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
             WHERE " . implode(' AND ', $where) . " ORDER BY (p.stock_qty <= p.reorder_level) DESC, p.name", $p);
$unitMap = [];
foreach (all("SELECT * FROM product_units ORDER BY factor") as $u) $unitMap[$u['product_id']][] = $u;

$totalValue = 0;
foreach ($rows as $r) $totalValue += (float)$r['stock_qty'] * (float)$r['cost_price'];

$invStats = one("SELECT COUNT(*) total,
                        SUM(CASE WHEN stock_qty > reorder_level THEN 1 ELSE 0 END) ok_cnt,
                        SUM(CASE WHEN stock_qty > 0 AND stock_qty <= reorder_level THEN 1 ELSE 0 END) low_cnt,
                        SUM(CASE WHEN stock_qty <= 0 THEN 1 ELSE 0 END) out_cnt
                 FROM products WHERE active = 1 AND is_service = 0");

$histId = (int)get('history');
$histProd = $histId ? one("SELECT * FROM products WHERE id = ?", [$histId]) : null;
$histRows = $histProd ? all("SELECT m.*, u.full_name FROM stock_movements m LEFT JOIN users u ON u.id = m.user_id WHERE m.product_id = ? ORDER BY m.id DESC LIMIT 100", [$histId]) : [];

$cats = category_list();
$prodsJs = products_for_js($showCost);
$adjTypes = adjust_types();

$pageTitle = 'Stock Levels';
include __DIR__ . '/inc/header.php';
?>
<div class="page-head">
  <div class="page-head-left">
    <h1>Stock Levels</h1>
    <div class="seg-tabs">
      <?php if (can('products')): ?><a href="products.php">Catalog & Pricing</a><?php endif; ?>
      <a href="inventory.php" class="active">Stock Levels</a>
    </div>
  </div>
  <div class="actions">
    <button class="btn btn-success" data-open="stockInModal"><?= ic('plus', 15) ?> Stock-In</button>
    <button class="btn btn-light" data-open="adjustModal"><?= ic('alert', 15) ?> Adjust / Spoilage</button>
  </div>
</div>

<div class="grid g4 mb">
  <a href="inventory.php" class="stat"><div class="lbl">Active Products</div><div class="val"><?= (int)$invStats['total'] ?></div></a>
  <a href="inventory.php" class="stat green"><div class="lbl">In Stock (OK)</div><div class="val"><?= (int)$invStats['ok_cnt'] ?></div></a>
  <a href="inventory.php?filter=low" class="stat orange"><div class="lbl">Low Stock</div><div class="val"><?= (int)$invStats['low_cnt'] ?></div></a>
  <a href="inventory.php?filter=out" class="stat red"><div class="lbl">Out of Stock</div><div class="val"><?= (int)$invStats['out_cnt'] ?></div></a>
</div>

<?php if ($histProd): ?>
<div class="card">
  <div class="card-head"><h3>📋 Stock History: <?= e($histProd['name']) ?> (<?= num($histProd['stock_qty']) ?> <?= e($histProd['base_unit']) ?>)</h3>
    <a class="btn btn-sm btn-light" href="inventory.php">✕ Close</a></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Date/Time</th><th>Type</th><th class="num">Change (<?= e($histProd['base_unit']) ?>)</th><th class="num">Balance After</th><th>Note</th><th>User</th></tr></thead>
    <tbody>
    <?php foreach ($histRows as $m): ?>
      <tr><td class="nowrap"><?= e($m['created_at']) ?></td><td><span class="badge"><?= e($m['type']) ?></span></td>
        <td class="num <?= (float)$m['qty'] < 0 ? 'text-danger' : 'text-success' ?>"><b><?= (float)$m['qty'] > 0 ? '+' : '' ?><?= num($m['qty']) ?></b></td>
        <td class="num"><?= num($m['balance_after']) ?></td><td><?= e($m['note']) ?></td><td><?= e($m['full_name'] ?? 'System') ?></td></tr>
    <?php endforeach; if (!$histRows): ?><tr><td colspan="6" class="center muted">Wala pang movements.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<div class="card p0">
  <form class="toolbar" method="get">
    <div class="filters" style="flex:1">
      <div class="search-wrap"><span class="s-ic"><?= ic('search', 15) ?></span><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search item, SKU, brand..."></div>
      <select name="cat" onchange="this.form.submit()"><option value="">All Categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $catF === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <select name="filter" onchange="this.form.submit()">
        <option value="">All Stock</option>
        <option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>⚠ Low Stock</option>
        <option value="out" <?= $filter === 'out' ? 'selected' : '' ?>>🔴 Out of Stock</option>
      </select>
      <button class="btn btn-light btn-sm">Filter</button>
    </div>
    <?php if ($showCost): ?><small>Total Value: <b class="mono"><?= money($totalValue) ?></b></small><?php endif; ?>
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>SKU</th><th>Product</th><th>UOM Breakdown</th><th class="num">Total (Base)</th><th class="num">Reorder Lvl</th><?php if ($showCost): ?><th class="num">Stock Value</th><?php endif; ?><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $us = $unitMap[$r['id']] ?? [];
      $out = (float)$r['stock_qty'] <= 0;
      $low = !$out && (float)$r['stock_qty'] <= (float)$r['reorder_level']; ?>
      <tr class="<?= $out ? 'row-out' : ($low ? 'row-low' : '') ?>">
        <td><b><?= e($r['sku']) ?></b></td>
        <td><b><?= e($r['name']) ?></b><?= $r['brand'] ? '<br><small>' . e($r['brand']) . '</small>' : '' ?></td>
        <td><b><?= e(stock_breakdown((float)$r['stock_qty'], $us, $r['base_unit'])) ?></b></td>
        <td class="num"><?= num($r['stock_qty']) ?> <?= e($r['base_unit']) ?></td>
        <td class="num"><?= num($r['reorder_level']) ?> <?= e($r['base_unit']) ?></td>
        <?php if ($showCost): ?><td class="num"><?= money((float)$r['stock_qty'] * (float)$r['cost_price']) ?></td><?php endif; ?>
        <td><?= $out ? '<span class="badge badge-danger">Out of Stock</span>' : ($low ? '<span class="badge badge-low">Low Stock</span>' : '<span class="badge badge-success">OK</span>') ?></td>
        <td class="actions nowrap">
          <button type="button" class="btn btn-sm btn-success" onclick="quickStockIn(<?= $r['id'] ?>)" title="Add stock">＋ In</button>
          <button type="button" class="btn btn-sm btn-warn" onclick="quickAdjust(<?= $r['id'] ?>)" title="Adjust / spoilage">− Adj</button>
          <a class="btn btn-sm btn-light" href="inventory.php?history=<?= $r['id'] ?>">History</a>
        </td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="<?= $showCost ? 8 : 7 ?>" class="center muted">Walang items. Magdagdag muna sa Product Inventory.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<!-- Stock-In Modal -->
<div class="modal" id="stockInModal"><div class="modal-box">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="stock_in">
    <div class="modal-head"><h3>📥 Stock-In (Add Stock)</h3><button type="button" class="x" data-close>×</button></div>
    <div class="modal-body">
      <div class="form-row"><label>Product *</label>
        <div class="sbox" id="siSearch">
          <input type="hidden" name="product_id" class="sbox-val" id="siProd">
          <input type="search" class="sbox-in" placeholder="🔍 I-type ang product name, brand, o SKU..." autocomplete="off">
          <div class="sbox-list"></div>
        </div>
      </div>
      <div class="form-grid">
        <div><label>Unit (UOM)</label><select name="unit_id" id="siUnit"></select></div>
        <div><label>Quantity *</label><input type="number" name="qty" id="siQty" step="any" min="0.001" value="1" required></div>
      </div>
      <p class="muted" id="siConv" style="margin:6px 0 12px"></p>
      <?php if ($showCost): ?><div class="form-row"><label>Supplier Cost per Unit (₱, optional)</label><input type="number" name="unit_cost" id="siCost" step="0.0001" min="0" value="0"></div><?php endif; ?>
      <div class="form-row"><label>DR # / Supplier / Notes</label><input type="text" name="note" placeholder="e.g. DR-1024, delivery"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-success">✔ Save Stock-In</button></div>
  </form>
</div></div>

<!-- Stock Adjustment / Spoilage Modal -->
<div class="modal" id="adjustModal"><div class="modal-box">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="adjust">
    <div class="modal-head"><h3>⚠ Stock Adjustment / Spoilage</h3><button type="button" class="x" data-close>×</button></div>
    <div class="modal-body">
      <div class="form-row"><label>Product *</label>
        <div class="sbox" id="adSearch">
          <input type="hidden" name="product_id" class="sbox-val" id="adProd">
          <input type="search" class="sbox-in" placeholder="🔍 I-type ang product name, brand, o SKU..." autocomplete="off">
          <div class="sbox-list"></div>
        </div>
      </div>
      <div class="form-grid">
        <div><label>Unit (UOM)</label><select name="unit_id" id="adUnit"></select></div>
        <div><label>Quantity *</label><input type="number" name="qty" step="any" min="0.001" value="1" required></div>
        <div><label>Type *</label><select name="type" id="adType">
          <?php foreach ($adjTypes as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div id="adDirWrap" style="display:none"><label>Direction</label><select name="direction"><option value="deduct">Deduct (−)</option><option value="add">Add (+)</option></select></div>
      </div>
      <div class="form-row mt"><label>Reason / Remarks</label><input type="text" name="reason" placeholder="e.g. Nasira, nabasa, ginamit sa tindahan"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-warn">Save Adjustment</button></div>
  </form>
</div></div>

<script>
const PRODS = <?= json_encode($prodsJs) ?>;
let curSiProd = null;
function syncSi() {
  const f = +($('#siUnit').selectedOptions[0]?.dataset.factor || 1);
  const q = +$('#siQty').value || 0;
  $('#siConv').textContent = curSiProd ? `Auto-convert: +${fnum(q * f)} ${curSiProd.base_unit}` : '';
}
const siPicker = initProductSearch('siSearch', PRODS, p => {
  curSiProd = p;
  $('#siUnit').innerHTML = unitOptions(p);
  syncSi();
});
$('#siUnit').onchange = syncSi; $('#siQty').oninput = syncSi;

const adPicker = initProductSearch('adSearch', PRODS, p => {
  $('#adUnit').innerHTML = unitOptions(p);
});
$('#adType').onchange = () => $('#adDirWrap').style.display = $('#adType').value === 'count_correction' ? '' : 'none';

function quickStockIn(pid) { openModal('stockInModal'); siPicker?.selectById(pid); setTimeout(() => $('#siQty').focus(), 80); }
function quickAdjust(pid) { openModal('adjustModal'); adPicker?.selectById(pid); }
</script>
<?php include __DIR__ . '/inc/footer.php'; ?>
