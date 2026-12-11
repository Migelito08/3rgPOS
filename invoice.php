<?php
// Printable A4 / E-Receipt / Sales Invoice (para sa schools / companies liquidation)
require_once __DIR__ . '/inc/auth.php';
require_perm('sales');

$id = (int)get('id');
$sale = one("SELECT s.*, u.full_name cashier, c.name customer, c.tin, c.address cust_addr, c.contact_person, c.phone cust_phone
             FROM sales s JOIN users u ON u.id = s.user_id LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = ?", [$id]);
if (!$sale || (!can('all_sales') && (int)$sale['user_id'] !== uid())) exit('Invoice not found.');
$items = all("SELECT * FROM sale_items WHERE sale_id = ?", [$id]);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Sales Invoice <?= e($sale['receipt_no']) ?></title>
<style>
  body { font-family: "Segoe UI", Arial, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #f1f5f9; font-size: 13px; }
  .sheet { max-width: 780px; margin: 0 auto; background: #fff; padding: 36px; border: 1px solid #e2e8f0; border-radius: 8px; }
  .top { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 18px; }
  .top h1 { margin: 0; font-size: 22px; } .inv-title { text-align: right; } .inv-title h2 { margin: 0; color: #2563eb; font-size: 22px; }
  .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 20px; }
  .box { background: #f8fafc; padding: 12px; border-radius: 6px; border: 1px solid #e2e8f0; }
  .box h4 { margin: 0 0 6px; font-size: 11px; text-transform: uppercase; color: #64748b; }
  table { width: 100%; border-collapse: collapse; }
  th, td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
  th { background: #f8fafc; font-size: 11px; text-transform: uppercase; }
  .num { text-align: right; white-space: nowrap; }
  .sum { width: 320px; margin-left: auto; margin-top: 16px; }
  .sum td { border: 0; padding: 4px 8px; } .sum .grand td { font-size: 16px; font-weight: 700; border-top: 2px solid #0f172a; padding-top: 8px; }
  .sigs { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 48px; }
  .sigs div { border-top: 1px solid #94a3b8; padding-top: 6px; text-align: center; color: #475569; }
  .bar { max-width: 780px; margin: 0 auto 14px; display: flex; gap: 8px; }
  .bar button, .bar a { padding: 8px 14px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; text-decoration: none; color: #0f172a; font-size: 13px; }
  .bar .pri { background: #2563eb; color: #fff; border-color: #2563eb; }
  .void { background: #fee2e2; color: #991b1b; padding: 8px; text-align: center; font-weight: 700; margin-bottom: 14px; border-radius: 6px; }
  @media print { body { background: #fff; padding: 0; } .sheet { border: 0; padding: 10px; max-width: none; } .bar { display: none; } }
</style></head><body>
<div class="bar">
  <button class="pri" onclick="window.print()">🖨 Print / Save as PDF</button>
  <a href="receipt.php?id=<?= $id ?>&w=80">Thermal Receipt</a>
  <a href="sale_view.php?id=<?= $id ?>">← Back to Sale</a>
</div>
<div class="sheet">
  <?php if ($sale['status'] === 'voided'): ?><div class="void">VOIDED — <?= e($sale['void_reason']) ?></div><?php endif; ?>
  <div class="top">
    <div>
      <h1><?= e(setting('store_name', '3RG')) ?></h1>
      <div><?= e(setting('store_address')) ?></div>
      <div><?= setting('vat_registered', '1') === '1' ? 'VAT' : 'NON-VAT' ?> REG TIN: <?= e(setting('store_tin')) ?></div>
      <div><?= e(setting('store_phone')) ?> <?= setting('store_email') ? '· ' . e(setting('store_email')) : '' ?></div>
    </div>
    <div class="inv-title">
      <h2>SALES INVOICE</h2>
      <div><b>No: <?= e($sale['receipt_no']) ?></b></div>
      <div>Date: <?= e(date('F d, Y h:i A', strtotime($sale['created_at']))) ?></div>
      <div>Status: <b><?= e(strtoupper(str_replace('_', ' ', $sale['status']))) ?></b></div>
    </div>
  </div>

  <div class="meta">
    <div class="box">
      <h4>Sold To</h4>
      <div><b><?= e($sale['customer'] ?? 'Walk-in Customer') ?></b></div>
      <?php if ($sale['tin']): ?><div>TIN: <?= e($sale['tin']) ?></div><?php endif; ?>
      <?php if ($sale['cust_addr']): ?><div>Address: <?= e($sale['cust_addr']) ?></div><?php endif; ?>
      <?php if ($sale['contact_person'] || $sale['cust_phone']): ?><div>Contact: <?= e(trim($sale['contact_person'] . ' ' . $sale['cust_phone'])) ?></div><?php endif; ?>
    </div>
    <div class="box">
      <h4>Payment Details</h4>
      <div>Method: <b><?= e(pm_label($sale['payment_method'])) ?></b></div>
      <?php if ($sale['payment_ref']): ?><div>Reference #: <?= e($sale['payment_ref']) ?></div><?php endif; ?>
      <div>Cashier: <?= e($sale['cashier']) ?></div>
      <?php if ($sale['discount_id_no']): ?><div>SC/PWD: <?= e($sale['discount_name']) ?> (ID: <?= e($sale['discount_id_no']) ?>)</div><?php endif; ?>
    </div>
  </div>

  <table>
    <thead><tr><th>#</th><th>Item Description</th><th>Unit</th><th class="num">Qty</th><th class="num">Unit Price</th><th class="num">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($items as $i => $it): ?>
      <tr><td><?= $i + 1 ?></td><td><?= e($it['description']) ?></td><td><?= e($it['unit_name']) ?></td>
        <td class="num"><?= num($it['qty']) ?></td><td class="num"><?= money($it['unit_price']) ?></td><td class="num"><?= money($it['line_total']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <table class="sum">
    <tr><td>Subtotal</td><td class="num"><?= money($sale['subtotal']) ?></td></tr>
    <?php if ((float)$sale['discount_amount'] > 0): ?><tr><td>Less Discount</td><td class="num">-<?= money($sale['discount_amount']) ?></td></tr><?php endif; ?>
    <?php if (setting('vat_registered', '1') === '1'): ?>
      <tr><td>VATable Sales</td><td class="num"><?= money($sale['vatable_sales']) ?></td></tr>
      <tr><td>VAT-Exempt Sales</td><td class="num"><?= money($sale['vat_exempt_sales']) ?></td></tr>
      <tr><td>VAT (<?= e(setting('vat_rate', '12')) ?>%)</td><td class="num"><?= money($sale['vat_amount']) ?></td></tr>
    <?php endif; ?>
    <tr class="grand"><td>TOTAL AMOUNT</td><td class="num"><?= money($sale['total']) ?></td></tr>
    <?php if ((float)$sale['exchange_credit'] > 0): ?>
      <tr><td>Less Exchange Credit</td><td class="num">-<?= money($sale['exchange_credit']) ?></td></tr>
      <tr><td><b>Amount Paid / Charged</b></td><td class="num"><b><?= money($sale['amount_due']) ?></b></td></tr>
    <?php endif; ?>
  </table>

  <div class="sigs">
    <div>Prepared by: <?= e($sale['cashier']) ?></div>
    <div>Received the above goods in good order & condition<br><small>Customer Signature over Printed Name</small></div>
  </div>
  <p style="text-align:center;color:#64748b;margin-top:24px"><?= e(setting('receipt_footer')) ?></p>
</div></body></html>
