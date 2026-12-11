<?php
// Printable Thermal Receipt (58mm / 80mm)
require_once __DIR__ . '/inc/auth.php';
require_perm('sales');

$id = (int)get('id');
$w = get('w') === '58' ? 58 : 80;
$sale = one("SELECT s.*, u.full_name cashier, c.name customer, c.tin, c.address cust_addr
             FROM sales s JOIN users u ON u.id = s.user_id LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = ?", [$id]);
if (!$sale || (!can('all_sales') && (int)$sale['user_id'] !== uid())) exit('Receipt not found.');
$items = all("SELECT * FROM sale_items WHERE sale_id = ?", [$id]);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Receipt <?= e($sale['receipt_no']) ?></title>
<style>
  @page { size: <?= $w ?>mm auto; margin: 2mm; }
  body { font-family: "Courier New", Consolas, monospace; font-size: <?= $w === 58 ? '11px' : '12px' ?>; width: <?= $w - 4 ?>mm; margin: 0 auto; padding: 6px; color: #000; }
  .c { text-align: center; } .r { text-align: right; } .b { font-weight: 700; }
  hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
  table { width: 100%; border-collapse: collapse; } td { padding: 1px 0; vertical-align: top; }
  .void { border: 2px solid #000; padding: 4px; text-align: center; font-weight: 700; margin: 6px 0; }
  .bar { text-align: center; margin-bottom: 10px; font-family: sans-serif; }
  .bar button, .bar a { padding: 6px 12px; font-size: 13px; margin: 2px; cursor: pointer; }
  @media print { .bar { display: none; } body { padding: 0; } }
</style></head><body>
<div class="bar">
  <button onclick="window.print()">🖨 Print (<?= $w ?>mm)</button>
  <a href="receipt.php?id=<?= $id ?>&w=<?= $w === 58 ? 80 : 58 ?>">Switch to <?= $w === 58 ? '80mm' : '58mm' ?></a>
  <a href="invoice.php?id=<?= $id ?>">Sales Invoice</a>
</div>

<div class="c">
  <div class="b" style="font-size:14px"><?= e(setting('store_name', '3RG')) ?></div>
  <?php if (setting('store_address')): ?><div><?= e(setting('store_address')) ?></div><?php endif; ?>
  <?php if (setting('store_tin')): ?><div><?= setting('vat_registered', '1') === '1' ? 'VAT' : 'NON-VAT' ?> REG TIN: <?= e(setting('store_tin')) ?></div><?php endif; ?>
  <?php if (setting('store_phone')): ?><div>Tel/CP: <?= e(setting('store_phone')) ?></div><?php endif; ?>
</div>
<hr>
<?php if ($sale['status'] === 'voided'): ?><div class="void">*** VOIDED TRANSACTION ***</div><?php endif; ?>
<table>
  <tr><td>Receipt #:</td><td class="r b"><?= e($sale['receipt_no']) ?></td></tr>
  <tr><td>Date:</td><td class="r"><?= e(date('m/d/Y h:i A', strtotime($sale['created_at']))) ?></td></tr>
  <tr><td>Cashier:</td><td class="r"><?= e($sale['cashier']) ?></td></tr>
  <?php if ($sale['customer']): ?><tr><td>Customer:</td><td class="r"><?= e($sale['customer']) ?></td></tr><?php endif; ?>
</table>
<hr>
<table>
<?php foreach ($items as $it): ?>
  <tr><td colspan="2"><?= e($it['description']) ?></td></tr>
  <tr><td style="padding-left:8px"><?= num($it['qty']) ?> <?= e($it['unit_name']) ?> × <?= number_format((float)$it['unit_price'], 2) ?></td>
      <td class="r"><?= number_format((float)$it['line_total'], 2) ?></td></tr>
<?php endforeach; ?>
</table>
<hr>
<table>
  <tr><td>Subtotal</td><td class="r"><?= number_format((float)$sale['subtotal'], 2) ?></td></tr>
  <?php if ((float)$sale['discount_amount'] > 0): ?>
    <tr><td>Discount (<?= e(strtoupper((string)$sale['discount_type'])) ?>)</td><td class="r">-<?= number_format((float)$sale['discount_amount'], 2) ?></td></tr>
  <?php endif; ?>
  <tr class="b" style="font-size:14px"><td>TOTAL</td><td class="r">₱<?= number_format((float)$sale['total'], 2) ?></td></tr>
  <?php if ((float)$sale['exchange_credit'] > 0): ?>
    <tr><td>Exchange Credit</td><td class="r">-<?= number_format((float)$sale['exchange_credit'], 2) ?></td></tr>
    <tr class="b"><td>AMOUNT DUE</td><td class="r">₱<?= number_format((float)$sale['amount_due'], 2) ?></td></tr>
  <?php endif; ?>
  <tr><td><?= e(pm_label($sale['payment_method'])) ?></td><td class="r"><?= number_format((float)$sale['tendered'], 2) ?></td></tr>
  <?php if ($sale['payment_method'] === 'cash'): ?><tr><td>Change / Sukli</td><td class="r"><?= number_format((float)$sale['change_amount'], 2) ?></td></tr><?php endif; ?>
  <?php if ($sale['payment_ref']): ?><tr><td>Ref #:</td><td class="r"><?= e($sale['payment_ref']) ?></td></tr><?php endif; ?>
</table>
<?php if (setting('vat_registered', '1') === '1'): ?>
<hr>
<table>
  <tr><td>VATable Sales</td><td class="r"><?= number_format((float)$sale['vatable_sales'], 2) ?></td></tr>
  <tr><td>VAT-Exempt Sales</td><td class="r"><?= number_format((float)$sale['vat_exempt_sales'], 2) ?></td></tr>
  <tr><td>VAT (<?= e(setting('vat_rate', '12')) ?>%)</td><td class="r"><?= number_format((float)$sale['vat_amount'], 2) ?></td></tr>
</table>
<?php endif; ?>
<?php if ($sale['discount_id_no']): ?>
<hr><div>SC/PWD Name: <?= e($sale['discount_name']) ?><br>ID No: <?= e($sale['discount_id_no']) ?><br>Signature: _______________</div>
<?php endif; ?>
<hr>
<div class="c"><?= nl2br(e(setting('receipt_footer', 'Salamat po sa pagbili!'))) ?><br><small>3RG POS</small></div>
<?php if (get('auto')): ?><script>window.onload = () => setTimeout(() => window.print(), 200);</script><?php endif; ?>
</body></html>
