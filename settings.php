<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('settings');

$fields = ['store_name', 'store_address', 'store_tin', 'store_phone', 'store_email', 'vat_rate', 'senior_discount',
           'receipt_prefix', 'receipt_footer', 'slow_moving_days'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $k) {
        q("INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [$k, post($k)]);
    }
    foreach (['vat_registered', 'allow_negative_stock'] as $ck) {
        q("INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [$ck, !empty($_POST[$ck]) ? '1' : '0']);
    }
    log_activity('settings_edit', 'Updated store settings');
    flash('success', 'Settings saved.');
    redirect('settings.php');
}

$pageTitle = 'Store Settings';
include __DIR__ . '/inc/header.php';
?>
<div class="card">
  <h3>⚙️ Store & POS Settings</h3>
  <form method="post"><?= csrf_field() ?>
    <div class="form-grid">
      <div class="span2"><label>Store / Business Name</label><input type="text" name="store_name" value="<?= e(setting('store_name', '3RG')) ?>" required></div>
      <div class="span2"><label>Business Address (sa resibo at invoice)</label><input type="text" name="store_address" value="<?= e(setting('store_address')) ?>"></div>
      <div><label>TIN</label><input type="text" name="store_tin" value="<?= e(setting('store_tin')) ?>"></div>
      <div><label>Phone / Mobile</label><input type="text" name="store_phone" value="<?= e(setting('store_phone')) ?>"></div>
      <div><label>Email</label><input type="email" name="store_email" value="<?= e(setting('store_email')) ?>"></div>
      <div><label>Receipt Prefix</label><input type="text" name="receipt_prefix" value="<?= e(setting('receipt_prefix', 'OR-')) ?>"></div>
      <div><label>VAT Rate (%)</label><input type="number" name="vat_rate" step="0.01" value="<?= e(setting('vat_rate', '12')) ?>"></div>
      <div><label>Senior / PWD Discount (%)</label><input type="number" name="senior_discount" step="0.01" value="<?= e(setting('senior_discount', '20')) ?>"></div>
      <div><label>Slow-Moving Threshold (Days)</label><input type="number" name="slow_moving_days" value="<?= e(setting('slow_moving_days', '30')) ?>"></div>
      <div class="span2"><label>Receipt Footer Message</label><textarea name="receipt_footer" rows="2"><?= e(setting('receipt_footer')) ?></textarea></div>
    </div>
    <div class="actions mt">
      <label class="check"><input type="checkbox" name="vat_registered" value="1" <?= setting('vat_registered', '1') === '1' ? 'checked' : '' ?>> VAT Registered Business</label>
      <label class="check"><input type="checkbox" name="allow_negative_stock" value="1" <?= setting('allow_negative_stock', '0') === '1' ? 'checked' : '' ?>> Allow Selling Even If Out of Stock</label>
    </div>
    <button class="btn btn-success btn-lg mt">💾 Save Settings</button>
  </form>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
