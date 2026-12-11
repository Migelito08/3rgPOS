<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('pos');
$pageTitle = 'Cashier';
$bodyClass = 'pos-page';

$cfg = [
    'vat_registered' => setting('vat_registered', '1') === '1',
    'vat_rate' => (float)setting('vat_rate', '12'),
    'senior' => (float)setting('senior_discount', '20'),
    'allow_negative' => setting('allow_negative_stock', '0') === '1',
    'methods' => payment_methods(),
];
$scripts = ['assets/js/pos.js'];
include __DIR__ . '/inc/header.php';
?>
<script>const CFG = <?= json_encode($cfg) ?>;</script>
<div class="pos">
  <!-- LEFT: products -->
  <section class="pos-left">
    <div class="pos-search">
      <div class="pos-search-in">
        <span class="s-ic"><?= ic('barcode', 18) ?></span>
        <input type="search" id="search" placeholder="Scan barcode o i-type ang product name / SKU..." autocomplete="off" autofocus>
        <span class="f2-tag">F2</span>
      </div>
      <button class="btn btn-light" data-open="customModal" title="Add photocopy, print, custom item"><?= ic('plusc', 15) ?> Service</button>
      <button class="btn btn-light" id="btnReload" title="Reload products" style="padding:9px 11px"><?= ic('refresh', 15) ?></button>
    </div>
    <div class="chips-bar">
      <div class="chips" id="chips"></div>
      <small id="itemAvail" class="nowrap"></small>
    </div>
    <div class="prod-grid" id="grid"><div class="muted">Loading products...</div></div>
  </section>

  <!-- RIGHT: cart -->
  <section class="pos-right">
    <div class="cart-top">
      <h3><?= ic('receipt', 16) ?> Current Sale <span class="cart-count" id="cartCount">0</span></h3>
      <button class="btn btn-sm btn-light" id="btnClear" style="border:0;color:var(--muted)"><?= ic('clear', 14) ?> Clear</button>
    </div>
    <div class="cart-head">
      <select id="customer"><option value="">Walk-in Customer</option></select>
      <div class="tier" title="Price tier">
        <button data-tier="retail" class="active">Tingi</button><button data-tier="wholesale">Bultuhan</button>
      </div>
    </div>
    <div class="cart" id="cart"></div>
    <div class="totals" id="totals"></div>
    <div class="pos-actions">
      <button class="btn btn-light" data-open="customModal"><?= ic('plus', 14) ?> Custom</button>
      <button class="btn btn-light" id="btnDiscount"><?= ic('percent', 14) ?> SC-PWD <span class="kbd">F8</span></button>
      <button class="btn btn-success btn-lg btn-pay" id="btnPay"><span style="display:inline-flex;align-items:center;gap:8px"><?= ic('cash', 18) ?> PAY <span id="payAmt" class="mono">₱0.00</span></span><span class="kbd">F9</span></button>
    </div>
  </section>
</div>

<!-- Custom / Service item -->
<div class="modal" id="customModal"><div class="modal-box">
  <div class="modal-head"><h3>✚ Service / Custom Item</h3><button class="x" data-close>×</button></div>
  <div class="modal-body">
    <p class="muted" style="margin-top:0">Para sa non-inventory items: photocopy, printing, lamination, bookbinding, atbp.</p>
    <div class="form-row"><label>Description</label><input type="text" id="cDesc" placeholder="e.g. Photocopy Long B&W, Encoding, Layout"></div>
    <div class="form-grid">
      <div><label>Price (₱)</label><input type="number" id="cPrice" step="0.01" min="0"></div>
      <div><label>Qty</label><input type="number" id="cQty" value="1" step="1" min="1"></div>
      <div><label>Tax</label><select id="cVat"><option value="vatable">VATable</option><option value="exempt">VAT-Exempt</option></select></div>
    </div>
  </div>
  <div class="modal-foot"><button class="btn btn-light" data-close>Cancel</button><button class="btn" id="cAdd">Add to Cart</button></div>
</div></div>

<!-- Discount -->
<div class="modal" id="discModal"><div class="modal-box">
  <div class="modal-head"><h3>％ Apply Discount</h3><button class="x" data-close>×</button></div>
  <div class="modal-body">
    <div class="form-row"><label>Discount Type</label>
      <select id="dType">
        <option value="">No Discount</option>
        <option value="senior">Senior Citizen (VAT-exempt + <?= e(setting('senior_discount', '20')) ?>%)</option>
        <option value="pwd">PWD (VAT-exempt + <?= e(setting('senior_discount', '20')) ?>%)</option>
        <option value="percent">Bulk / Promo Discount (%)</option>
        <option value="amount">Fixed Amount Discount (₱)</option>
      </select></div>
    <div class="form-row" id="dValRow"><label>Value</label><input type="number" id="dVal" step="0.01" min="0"></div>
    <div class="form-grid" id="dIdRow">
      <div><label>Name (SC/PWD)</label><input type="text" id="dName"></div>
      <div><label>ID Number</label><input type="text" id="dId"></div>
    </div>
  </div>
  <div class="modal-foot"><button class="btn btn-light" data-close>Cancel</button><button class="btn" id="dApply">Apply</button></div>
</div></div>

<!-- Payment -->
<div class="modal" id="payModal" data-static="1"><div class="modal-box">
  <div class="modal-head"><h3>💳 Payment</h3><button class="x" data-close>×</button></div>
  <div class="modal-body">
    <div class="due-box"><div>AMOUNT DUE</div><div class="v" id="pDue">₱0.00</div><small id="pCreditNote" style="color:#93c5fd"></small></div>
    <div class="pm-grid" id="pmGrid"></div>
    <div id="pCash">
      <label>Cash Tendered (₱)</label><input type="number" id="pTender" step="0.01" min="0" style="font-size:22px;padding:10px">
      <div class="quick-cash" id="quickCash"></div>
      <div class="change-box">Sukli: <span id="pChange">₱0.00</span></div>
    </div>
    <div id="pRef" class="form-row" style="display:none"><label>Reference / Approval No.</label><input type="text" id="pRefNo" placeholder="GCash/Maya ref no., bank ref, card approval code"></div>
    <div id="pCharge" class="alert alert-info" style="display:none"></div>
    <details class="mt"><summary class="muted" style="cursor:pointer">Exchange credit / Notes</summary>
      <div class="form-grid mt">
        <div><label>Exchange Return No.</label><div style="display:flex;gap:6px"><input type="text" id="pXno" placeholder="RT-000001"><button class="btn btn-light btn-sm" id="pXcheck">Apply</button></div></div>
        <div><label>Notes</label><input type="text" id="pNotes" placeholder="optional"></div>
      </div>
    </details>
  </div>
  <div class="modal-foot"><button class="btn btn-light" data-close>Cancel</button><button class="btn btn-success btn-lg" id="pConfirm">✔ Complete Sale</button></div>
</div></div>

<!-- Success -->
<div class="modal" id="doneModal" data-static="1"><div class="modal-box">
  <div class="modal-body center">
    <div style="font-size:48px">✅</div>
    <h2>Sale Completed!</h2>
    <p>Receipt No: <b id="dRcpt"></b></p>
    <div class="due-box"><div>SUKLI / CHANGE</div><div class="v" id="dChange">₱0.00</div></div>
    <div class="actions" style="justify-content:center">
      <button class="btn btn-light" id="pr58">🖨 Receipt 58mm</button>
      <button class="btn btn-light" id="pr80">🖨 Receipt 80mm</button>
      <button class="btn btn-light" id="prInv">📄 Sales Invoice</button>
    </div>
    <button class="btn btn-lg btn-block mt" id="btnNew">➜ New Sale (Enter)</button>
  </div>
</div></div>
<?php include __DIR__ . '/inc/footer.php'; ?>
