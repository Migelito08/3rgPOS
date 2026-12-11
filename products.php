<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('products');

$showCost = can('cost');

function generate_sku(bool $isService = false): string
{
    $prefix = $isService ? 'SVC-' : '3RG-';
    $next = (int)val("SELECT COALESCE(MAX(id), 0) + 1 FROM products");
    do {
        $sku = $prefix . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
        $exists = val("SELECT id FROM products WHERE sku = ?", [$sku]);
        $next++;
    } while ($exists);
    return $sku;
}

// ---- Instant AJAX add category ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && get('ajax') === 'add_cat') {
    $in = input();
    $cname = trim((string)($in['name'] ?? ''));
    if ($cname === '') fail('Ilagay ang category name.');
    $ex = one("SELECT id, name FROM categories WHERE name = ?", [$cname]);
    if ($ex) json_out(['ok' => true, 'id' => (int)$ex['id'], 'name' => $ex['name'], 'existed' => true]);
    q("INSERT INTO categories (name) VALUES (?)", [$cname]);
    $cid = (int)db()->lastInsertId();
    log_activity('category_add', "Added category: $cname");
    json_out(['ok' => true, 'id' => $cid, 'name' => $cname, 'existed' => false]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('action');

    if ($act === 'cat_add') {
        $cname = post('cat_name');
        if ($cname === '') { flash('error', 'Ilagay ang category name.'); redirect('products.php'); }
        try {
            q("INSERT INTO categories (name) VALUES (?)", [$cname]);
            log_activity('category_add', "Added category: $cname");
            flash('success', "Category \"$cname\" added.");
        } catch (Throwable $ex) {
            flash('error', "May category na na \"$cname\".");
        }
        redirect('products.php');
    }
    if ($act === 'cat_rename') {
        $cid = (int)post('cat_id');
        $cname = post('cat_name');
        if ($cid && $cname !== '') {
            try {
                q("UPDATE categories SET name = ? WHERE id = ?", [$cname, $cid]);
                log_activity('category_edit', "Renamed category #$cid to $cname");
                flash('success', "Category updated to \"$cname\".");
            } catch (Throwable $ex) {
                flash('error', 'Hindi ma-rename (baka duplicate ang pangalan).');
            }
        }
        redirect('products.php');
    }
    if ($act === 'cat_delete') {
        $cid = (int)post('cat_id');
        if ($cid) {
            q("DELETE FROM categories WHERE id = ?", [$cid]);
            log_activity('category_delete', "Deleted category #$cid");
            flash('success', 'Category deleted.');
        }
        redirect('products.php');
    }

    if ($act === 'save') {
        $id = (int)post('id');
        $sku = post('sku');
        $barcode = null_if_empty(post('barcode'));
        $name = post('name');
        $brand = null_if_empty(post('brand'));
        $catId = (int)post('category_id') ?: null;
        $baseUnit = post('base_unit', 'piece') ?: 'piece';
        $baseUnitId = (int)post('base_unit_id');
        $baseRetail = max(0, round((float)post('retail_price', 0), 2));
        $baseWholesale = max(0, round((float)post('wholesale_price', 0), 2));
        $reorder = max(0, (float)post('reorder_level', 0));
        $vat = post('vat_status') === 'exempt' ? 'exempt' : 'vatable';
        $isSvc = !empty($_POST['is_service']) ? 1 : 0;
        $active = !empty($_POST['active']) ? 1 : 0;

        if ($name === '') {
            flash('error', 'Required ang Product Name.');
            redirect('products.php' . ($id ? "?edit=$id" : '?new=1'));
        }

        $units = [[
            'id' => $baseUnitId, 'name' => $baseUnit, 'factor' => 1,
            'retail' => $baseRetail, 'wholesale' => $baseWholesale, 'barcode' => $barcode,
        ]];
        $uIds = $_POST['u_id'] ?? [];
        $uNames = $_POST['u_name'] ?? [];
        $uFactors = $_POST['u_factor'] ?? [];
        $uRetails = $_POST['u_retail'] ?? [];
        $uWholes = $_POST['u_wholesale'] ?? [];
        foreach ($uNames as $i => $un) {
            $un = trim((string)$un);
            if ($un === '') continue;
            $units[] = [
                'id' => (int)($uIds[$i] ?? 0),
                'name' => $un,
                'factor' => max(0.001, (float)($uFactors[$i] ?? 1)),
                'retail' => max(0, round((float)($uRetails[$i] ?? 0), 2)),
                'wholesale' => max(0, round((float)($uWholes[$i] ?? 0), 2)),
                'barcode' => null,
            ];
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($sku === '') $sku = generate_sku((bool)$isSvc);

            if ($id) {
                $old = one("SELECT * FROM products WHERE id = ?", [$id]);
                $cost = $showCost ? max(0, (float)post('cost_price', 0)) : (float)$old['cost_price'];
                q("UPDATE products SET sku=?, barcode=?, name=?, brand=?, category_id=?, base_unit=?, cost_price=?, reorder_level=?, vat_status=?, is_service=?, active=? WHERE id=?",
                    [$sku, $barcode, $name, $brand, $catId, $baseUnit, $cost, $reorder, $vat, $isSvc, $active, $id]);
                $keepIds = [];
                foreach ($units as $idx => $u) {
                    if ($u['id']) {
                        q("UPDATE product_units SET unit_name=?, factor=?, retail_price=?, wholesale_price=?, barcode=?, is_base=? WHERE id=? AND product_id=?",
                            [$u['name'], $u['factor'], $u['retail'], $u['wholesale'], $u['barcode'], $idx === 0 ? 1 : 0, $u['id'], $id]);
                        $keepIds[] = $u['id'];
                    } else {
                        q("INSERT INTO product_units (product_id, unit_name, factor, retail_price, wholesale_price, barcode, is_base) VALUES (?,?,?,?,?,?,?)",
                            [$id, $u['name'], $u['factor'], $u['retail'], $u['wholesale'], $u['barcode'], $idx === 0 ? 1 : 0]);
                        $keepIds[] = (int)$pdo->lastInsertId();
                    }
                }
                if ($keepIds) {
                    $in = implode(',', array_map('intval', $keepIds));
                    q("DELETE FROM product_units WHERE product_id = ? AND id NOT IN ($in)", [$id]);
                }
                log_activity('product_edit', "Edited $sku ($name) · " . money($baseRetail));
            } else {
                $cost = $showCost ? max(0, (float)post('cost_price', 0)) : 0;
                $initStock = $isSvc ? 0 : max(0, (float)post('initial_stock', 0));
                q("INSERT INTO products (sku, barcode, name, brand, category_id, base_unit, cost_price, stock_qty, reorder_level, vat_status, is_service, active)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
                    [$sku, $barcode, $name, $brand, $catId, $baseUnit, $cost, $initStock, $reorder, $vat, $isSvc, $active]);
                $id = (int)$pdo->lastInsertId();
                foreach ($units as $idx => $u) {
                    q("INSERT INTO product_units (product_id, unit_name, factor, retail_price, wholesale_price, barcode, is_base) VALUES (?,?,?,?,?,?,?)",
                        [$id, $u['name'], $u['factor'], $u['retail'], $u['wholesale'], $u['barcode'], $idx === 0 ? 1 : 0]);
                }
                if (!$isSvc && $initStock > 0) {
                    q("INSERT INTO stock_movements (product_id, type, qty, balance_after, cost_value, ref_type, note, user_id) VALUES (?,?,?,?,?,?,?,?)",
                        [$id, 'initial', $initStock, $initStock, round($initStock * $cost, 2), 'initial', 'Initial stock', uid()]);
                }
                log_activity('product_add', "Added $sku ($name)");
            }
            $pdo->commit();
            flash('success', "Na-save ang product: $name (SKU: $sku)");
            redirect('products.php');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash('error', 'Error: ' . $ex->getMessage());
            redirect('products.php' . ($id ? "?edit=$id" : '?new=1'));
        }
    }
}

$cats = all("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) item_cnt FROM categories c ORDER BY c.name");
$showForm = isset($_GET['new']) || isset($_GET['edit']);
$edit = isset($_GET['edit']) ? one("SELECT * FROM products WHERE id = ?", [(int)get('edit')]) : null;
$editUnits = $edit ? product_units((int)$edit['id']) : [];
$baseU = $editUnits[0] ?? ['id' => 0, 'unit_name' => 'piece', 'retail_price' => '', 'wholesale_price' => ''];
$extraUnits = array_slice($editUnits, 1);
$nextSkuPreview = generate_sku(false);

$qs = get('q');
$catF = (int)get('cat');
$typeF = get('type');
$where = ['1=1']; $p = [];
if ($qs !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? OR p.brand LIKE ?)'; array_push($p, "%$qs%", "%$qs%", "%$qs%", "%$qs%"); }
if ($catF) { $where[] = 'p.category_id = ?'; $p[] = $catF; }
if ($typeF === 'goods') $where[] = 'p.is_service = 0';
if ($typeF === 'service') $where[] = 'p.is_service = 1';

$rows = all("SELECT p.*, c.name cat_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
             WHERE " . implode(' AND ', $where) . " ORDER BY p.active DESC, p.is_service, p.name", $p);
$unitMap = [];
foreach (all("SELECT * FROM product_units ORDER BY factor, id") as $u) $unitMap[$u['product_id']][] = $u;

$invStats = one("SELECT COUNT(*) total,
                        SUM(CASE WHEN is_service = 0 THEN 1 ELSE 0 END) goods,
                        SUM(CASE WHEN is_service = 1 THEN 1 ELSE 0 END) svcs,
                        SUM(CASE WHEN is_service = 0 AND stock_qty <= reorder_level THEN 1 ELSE 0 END) low_cnt
                 FROM products WHERE active = 1");

$pageTitle = $showForm ? ($edit ? 'Edit Product' : 'Add New Product') : 'Product Inventory';
$hideTopNav = $showForm;
include __DIR__ . '/inc/header.php';
?>

<?php if ($showForm): ?>
<form method="post" id="prodForm">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <input type="hidden" name="base_unit_id" value="<?= (int)$baseU['id'] ?>">

  <div class="editor-bar">
    <div class="page-head-left">
      <a href="products.php" class="btn btn-light btn-sm"><?= ic('arrowl', 14) ?> Back to Inventory</a>
      <div>
        <div style="font-weight:800;font-size:15.5px;line-height:1.2"><?= $edit ? 'Edit Product' : 'Add New Product' ?></div>
        <div style="font-size:11.5px;color:var(--muted)"><?= e(setting('store_name', '3RG POS')) ?> &amp; Inventory</div>
      </div>
    </div>
    <div class="actions">
      <a href="products.php" class="btn btn-light">Cancel</a>
      <button class="btn btn-success"><?= ic('save', 15) ?> Save Product</button>
    </div>
  </div>

  <div class="page-wrap">
  <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?>
    <div class="alert alert-<?= e($t) ?>"><?= e($m) ?></div>
  <?php endforeach; unset($_SESSION['flash']); ?>
  <div class="prod-editor">
    <!-- LEFT COLUMN: Form Cards -->
    <div>
      <div class="card">
        <div class="card-head">
          <div><h3>1. Basic Details</h3><small>Pangalan ng produkto at kategorya para madaling mahanap sa Cashier</small></div>
          <small style="color:var(--primary);font-weight:600">* Required</small>
        </div>
        <div class="grid g2">
          <div><label>Product Name *</label><input type="text" name="name" id="fName" required autofocus value="<?= e($edit['name'] ?? '') ?>" placeholder="e.g. Gtech Sign Pen 0.5mm"></div>
          <div><label>Category</label>
            <div style="display:flex;gap:6px">
              <select name="category_id" id="catSelect"><option value="">— None —</option>
                <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= ($edit['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
              <button type="button" class="btn btn-light btn-sm" id="btnQuickCat" title="Magdagdag ng category">＋</button>
            </div>
          </div>
          <div><label>Brand (optional)</label><input type="text" name="brand" value="<?= e($edit['brand'] ?? '') ?>" placeholder="e.g. Pilot, Mongol, Cattleya"></div>
          <div>
            <label>Base Unit *</label>
            <div class="unit-inline">
              <input type="text" name="base_unit" id="fUnit" required value="<?= e($edit['base_unit'] ?? 'piece') ?>" placeholder="piece">
              <div class="unit-chips">
                <?php foreach (['piece', 'pack', 'box', 'ream'] as $qu): ?>
                  <button type="button" class="unit-chip" onclick="$('#fUnit').value='<?= $qu ?>';syncPreview()"><?= $qu ?></button>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><div><h3>2. Pricing & Stock</h3><small>Presyo ng benta, puhunan para sa gross profit, at low-stock alert</small></div></div>
        <div class="grid <?= $edit ? 'g3' : 'g4' ?>">
          <div><label>Presyo / Retail (₱) *</label><input type="number" name="retail_price" id="fRetail" step="0.01" min="0" required value="<?= e($baseU['retail_price']) ?>" placeholder="0.00" class="mono"></div>
          <?php if ($showCost): ?>
            <div><label>Puhunan / Cost (₱)</label><input type="number" name="cost_price" id="fCost" step="0.0001" min="0" value="<?= e($edit['cost_price'] ?? '0') ?>" class="mono"></div>
          <?php endif; ?>
          <?php if (!$edit): ?>
            <div><label>Panimulang Stock</label><input type="number" name="initial_stock" id="fStock" step="any" min="0" value="0" class="mono"></div>
          <?php endif; ?>
          <div><label>Min. Stock Alert</label><input type="number" name="reorder_level" id="fMin" step="any" min="0" value="<?= e($edit['reorder_level'] ?? '10') ?>" class="mono"></div>
        </div>
      </div>

      <details class="acc" <?= $extraUnits ? 'open' : '' ?>>
        <summary><span style="display:inline-flex;align-items:center;gap:8px"><?= ic('box', 16) ?> Bultuhan / Extra Units (Pack, Box, Ream) <small class="muted" style="font-weight:400">— optional</small></span></summary>
        <div class="acc-body">
          <div class="table-wrap mt"><table class="table unit-rows">
            <thead><tr><th>Unit (Box/Pack/Ream)</th><th>Laman (ilang piece)</th><th>Presyo (₱)</th><th>Wholesale (₱)</th><th></th></tr></thead>
            <tbody id="uBody">
            <?php foreach ($extraUnits as $u): ?>
              <tr>
                <td><input type="hidden" name="u_id[]" value="<?= (int)$u['id'] ?>"><input type="text" name="u_name[]" value="<?= e($u['unit_name']) ?>" required></td>
                <td><input type="number" name="u_factor[]" step="any" min="0.001" value="<?= e($u['factor']) ?>" required></td>
                <td><input type="number" name="u_retail[]" step="0.01" min="0" value="<?= e($u['retail_price']) ?>" required></td>
                <td><input type="number" name="u_wholesale[]" step="0.01" min="0" value="<?= e($u['wholesale_price']) ?>"></td>
                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">✕</button></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <button type="button" class="btn btn-light btn-sm mt" onclick="addUnitRow()">＋ Add Pack / Box / Ream</button>
        </div>
      </details>

      <details class="acc">
        <summary><span style="display:inline-flex;align-items:center;gap:8px"><?= ic('sliders', 16) ?> More Options (SKU, Barcode, Wholesale, Tax, Service) <small class="muted" style="font-weight:400">— optional</small></span></summary>
        <div class="acc-body">
          <div class="grid g2 mt">
            <div><label>SKU / Item Code (auto-generate if blank)</label><input type="text" name="sku" id="fSku" value="<?= e($edit['sku'] ?? '') ?>" placeholder="Auto: <?= e($nextSkuPreview) ?>"></div>
            <div><label>Barcode</label><input type="text" name="barcode" value="<?= e($edit['barcode'] ?? '') ?>" placeholder="Optional"></div>
            <div><label>Wholesale Price / base unit (₱)</label><input type="number" name="wholesale_price" step="0.01" min="0" value="<?= e($baseU['wholesale_price'] ?: '0') ?>"></div>
            <div><label>Tax Status</label><select name="vat_status">
              <option value="vatable" <?= ($edit['vat_status'] ?? 'vatable') === 'vatable' ? 'selected' : '' ?>>VATable</option>
              <option value="exempt" <?= ($edit['vat_status'] ?? '') === 'exempt' ? 'selected' : '' ?>>VAT-Exempt</option></select></div>
          </div>
          <div class="actions mt">
            <label class="check"><input type="checkbox" name="is_service" id="fSvc" value="1" <?= !empty($edit['is_service']) ? 'checked' : '' ?>> Service item (photocopy, print, lamination)</label>
            <label class="check"><input type="checkbox" name="active" value="1" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active</label>
          </div>
        </div>
      </details>
    </div>

    <!-- RIGHT COLUMN: Live Profit Summary + Live Cashier POS Tile Preview -->
    <div>
      <?php if ($showCost): ?>
      <div class="card">
        <div class="card-head"><h3>Profit Summary</h3><span class="text-success"><?= ic('trend', 16) ?></span></div>
        <div class="profit-grid">
          <div class="profit-box"><div class="lbl">Profit / Unit</div><div class="v text-success" id="pvProfit">₱0.00</div></div>
          <div class="profit-box"><div class="lbl">Margin</div><div class="v" style="color:var(--primary)" id="pvMargin">0.0%</div></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:13px;padding-top:8px;border-top:1px solid #f1f5f9">
          <span class="muted">Initial Stock Value (Cost)</span>
          <b class="mono" id="pvStockVal">₱0.00</b>
        </div>
      </div>
      <?php endif; ?>

      <div class="card">
        <div class="card-head"><small style="font-weight:700;text-transform:uppercase;letter-spacing:.5px">Cashier POS Tile Preview</small><small>Live</small></div>
        <div class="prod" id="pvTile" style="cursor:default;pointer-events:none">
          <div class="p-top"><span class="p-sku" id="pvSku"><?= e($edit['sku'] ?? $nextSkuPreview) ?></span><span class="p-st" id="pvSt">0 piece</span></div>
          <div><div class="p-title" id="pvName"><?= e($edit['name'] ?? 'Product Name') ?></div><div class="p-cat" id="pvCat">Uncategorized</div></div>
          <div class="p-foot"><span class="p-price mono" id="pvPrice">₱0.00/piece</span><span class="p-cart-ic"><?= ic('cart', 15) ?></span></div>
        </div>
      </div>
    </div>
  </div>
  </div>
</form>

<script>
const AUTO_SKU = <?= json_encode($nextSkuPreview) ?>;
const EDIT_STOCK = <?= (float)($edit['stock_qty'] ?? 0) ?>;
function syncPreview() {
  const name = $('#fName').value.trim() || 'Product Name';
  const unit = $('#fUnit').value.trim() || 'piece';
  const retail = +$('#fRetail').value || 0;
  const cost = $('#fCost') ? (+$('#fCost').value || 0) : 0;
  const stock = $('#fStock') ? (+$('#fStock').value || 0) : EDIT_STOCK;
  const min = +$('#fMin').value || 0;
  const isSvc = $('#fSvc')?.checked;
  const sku = $('#fSku')?.value.trim() || AUTO_SKU;
  const catText = $('#catSelect').selectedOptions[0]?.textContent || 'Uncategorized';

  $('#pvSku').textContent = sku;
  $('#pvName').textContent = name;
  $('#pvCat').textContent = catText === '— None —' ? (isSvc ? 'Service' : 'General') : catText;
  $('#pvPrice').textContent = `${peso(retail)}/${unit}`;
  $('#pvSt').textContent = isSvc ? 'Service' : `${fnum(stock)} ${unit}`;
  const tile = $('#pvTile');
  tile.className = 'prod' + (isSvc ? ' svc' : (stock <= 0 ? ' out' : (stock <= min ? ' low' : '')));

  if ($('#pvProfit')) {
    const prof = retail - cost;
    const marg = retail > 0 ? (prof / retail * 100) : 0;
    $('#pvProfit').textContent = peso(prof);
    $('#pvMargin').textContent = marg.toFixed(1) + '%';
    $('#pvStockVal').textContent = peso(stock * cost);
  }
}
['#fName', '#fUnit', '#fRetail', '#fCost', '#fStock', '#fMin', '#fSku', '#catSelect', '#fSvc'].forEach(sel => {
  const el = $(sel); if (el) { el.addEventListener('input', syncPreview); el.addEventListener('change', syncPreview); }
});
syncPreview();

function addUnitRow() {
  const tr = document.createElement('tr');
  tr.innerHTML = `<td><input type="hidden" name="u_id[]" value="0"><input type="text" name="u_name[]" placeholder="Box / Pack / Ream" required></td>
    <td><input type="number" name="u_factor[]" step="any" min="0.001" placeholder="e.g. 12" required></td>
    <td><input type="number" name="u_retail[]" step="0.01" min="0" placeholder="0.00" required></td>
    <td><input type="number" name="u_wholesale[]" step="0.01" min="0" value="0"></td>
    <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">✕</button></td>`;
  $('#uBody').appendChild(tr);
}
$('#btnQuickCat').onclick = async () => {
  const name = prompt('Ilagay ang pangalan ng bagong Product Category:');
  if (!name || !name.trim()) return;
  try {
    const r = await api('products.php?ajax=add_cat', { name: name.trim() });
    const sel = $('#catSelect');
    if (![...sel.options].some(o => o.value == r.id)) {
      const opt = document.createElement('option');
      opt.value = r.id; opt.textContent = r.name;
      sel.appendChild(opt);
    }
    sel.value = r.id;
    syncPreview();
    toast(`Category "${r.name}" added & selected!`, 'success');
  } catch (e) { toast(e.message, 'error'); }
};
</script>

<?php else: ?>
<div class="page-head">
  <div class="page-head-left">
    <h1>Product Inventory</h1>
    <div class="seg-tabs">
      <a href="products.php" class="active">Catalog & Pricing</a>
      <?php if (can('inventory')): ?><a href="inventory.php">Stock Levels</a><?php endif; ?>
    </div>
  </div>
  <div class="actions">
    <button class="btn btn-light" data-open="catModal"><?= ic('tag', 15) ?> Categories (<?= count($cats) ?>)</button>
    <a href="products.php?new=1" class="btn"><?= ic('plus', 15) ?> Add Product</a>
  </div>
</div>

<div class="grid g4 mb">
  <div class="stat"><div class="lbl">Total Active Items</div><div class="val"><?= (int)$invStats['total'] ?></div></div>
  <div class="stat green"><div class="lbl">Inventory Goods</div><div class="val"><?= (int)$invStats['goods'] ?></div></div>
  <div class="stat blue"><div class="lbl">Services</div><div class="val"><?= (int)$invStats['svcs'] ?></div></div>
  <a href="inventory.php?filter=low" class="stat orange"><div class="lbl">Low / Out of Stock</div><div class="val"><?= (int)$invStats['low_cnt'] ?></div></a>
</div>

<div class="card p0">
  <form class="toolbar" method="get">
    <div class="filters" style="flex:1">
      <div class="search-wrap"><span class="s-ic"><?= ic('search', 15) ?></span><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search name, SKU, barcode..."></div>
      <select name="cat" onchange="this.form.submit()"><option value="">All Categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $catF === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <select name="type" onchange="this.form.submit()"><option value="">All Types</option><option value="goods" <?= $typeF === 'goods' ? 'selected' : '' ?>>Inventory Items</option><option value="service" <?= $typeF === 'service' ? 'selected' : '' ?>>Services</option></select>
      <button class="btn btn-light btn-sm">Filter</button>
    </div>
    <small>Showing <?= count($rows) ?> of <?= (int)$invStats['total'] ?> items</small>
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>SKU / Barcode</th><th>Product</th><th>Category</th><th class="num">Presyo</th><?php if ($showCost): ?><th class="num">Puhunan</th><?php endif; ?><th class="num">Stock</th><th>Status</th><th class="right">Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $us = $unitMap[$r['id']] ?? [];
      $out = !$r['is_service'] && (float)$r['stock_qty'] <= 0;
      $low = !$r['is_service'] && !$out && (float)$r['stock_qty'] <= (float)$r['reorder_level']; ?>
      <tr class="<?= !$r['active'] ? 'muted' : '' ?>">
        <td class="mono"><b><?= e($r['sku']) ?></b><?= $r['barcode'] ? '<br><small>' . e($r['barcode']) . '</small>' : '' ?></td>
        <td><b><?= e($r['name']) ?></b><?= $r['brand'] ? '<br><small>' . e($r['brand']) . '</small>' : '' ?></td>
        <td class="muted"><?= e($r['cat_name'] ?? '—') ?></td>
        <td class="num mono"><?php foreach ($us as $u): ?>
          <div><b style="color:var(--primary)"><?= money($u['retail_price']) ?></b><small>/<?= e($u['unit_name']) ?></small></div>
        <?php endforeach; ?></td>
        <?php if ($showCost): ?><td class="num mono muted"><?= money($r['cost_price']) ?>/<?= e($r['base_unit']) ?></td><?php endif; ?>
        <td class="num mono <?= $out ? 'text-danger' : ($low ? 'text-warn' : '') ?>">
          <?= $r['is_service'] ? '<span class="muted">Service</span>' : '<b>' . e(stock_breakdown((float)$r['stock_qty'], $us, $r['base_unit'])) . '</b>' ?></td>
        <td>
          <?php if (!$r['active']): ?><span class="badge">Inactive</span>
          <?php elseif ($r['is_service']): ?><span class="badge badge-info">Service</span>
          <?php elseif ($out): ?><span class="badge badge-out">Out of Stock</span>
          <?php elseif ($low): ?><span class="badge badge-low">Low Stock</span>
          <?php else: ?><span class="badge badge-success">In Stock</span><?php endif; ?>
        </td>
        <td class="right"><a class="btn btn-sm btn-light" href="products.php?edit=<?= $r['id'] ?>">Edit</a></td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="<?= $showCost ? 8 : 7 ?>" class="center muted" style="padding:28px">Wala pang products. I-click ang <b>+ Add Product</b> para magdagdag.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<!-- Manage Categories Modal -->
<div class="modal" id="catModal"><div class="modal-box">
  <div class="modal-head"><h3>🏷 Product Categories</h3><button type="button" class="x" data-close>×</button></div>
  <div class="modal-body">
    <form method="post" style="display:flex;gap:8px;margin-bottom:14px">
      <?= csrf_field() ?><input type="hidden" name="action" value="cat_add">
      <input type="text" name="cat_name" required placeholder="Bagong category (e.g. School Supplies, Paper)">
      <button class="btn btn-success">＋ Add</button>
    </form>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Category Name</th><th class="num">Items</th><th class="right">Action</th></tr></thead>
      <tbody>
      <?php foreach ($cats as $c): ?>
        <tr>
          <td>
            <form method="post" style="display:flex;gap:6px;align-items:center">
              <?= csrf_field() ?><input type="hidden" name="action" value="cat_rename"><input type="hidden" name="cat_id" value="<?= $c['id'] ?>">
              <input type="text" name="cat_name" value="<?= e($c['name']) ?>" required style="min-width:140px">
              <button class="btn btn-sm btn-light" title="Save rename">💾</button>
            </form>
          </td>
          <td class="num"><?= (int)$c['item_cnt'] ?></td>
          <td class="right">
            <form method="post" style="display:inline" data-confirm="Delete category '<?= e($c['name']) ?>'?">
              <?= csrf_field() ?><input type="hidden" name="action" value="cat_delete"><input type="hidden" name="cat_id" value="<?= $c['id'] ?>">
              <button class="btn btn-sm btn-danger">✕</button>
            </form>
          </td>
        </tr>
      <?php endforeach; if (!$cats): ?><tr><td colspan="3" class="center muted">Wala pang categories. Magdagdag sa itaas.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Close</button></div>
</div></div>
<?php include __DIR__ . '/inc/footer.php'; ?>
