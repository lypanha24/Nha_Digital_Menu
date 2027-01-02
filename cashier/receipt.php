<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../config/menu_options.php';
requireServiceAuth(false,false,'cashier');
header('Cache-Control: no-store');
$code = is_string($_GET['code'] ?? null) ? trim($_GET['code']) : '';
$pdo=getDB();
$stmt=$pdo->prepare('SELECT * FROM payments WHERE receipt_code=?');
$stmt->execute([$code]);
$payment=$stmt->fetch();
if (!$payment) { http_response_code(404); exit('Receipt not found'); }
$stmt=$pdo->prepare('SELECT o.order_code, o.customer_note, po.order_id,po.gross_cents,po.discount_cents,po.net_cents
    FROM payment_orders po JOIN orders o ON o.id=po.order_id WHERE po.payment_id=? ORDER BY po.order_id');
$stmt->execute([$payment['id']]);
$orders=$stmt->fetchAll();
$stmt=$pdo->prepare('SELECT i.* FROM order_items i JOIN payment_orders po ON po.order_id=i.order_id WHERE po.payment_id=? ORDER BY i.order_id,i.id');
$stmt->execute([$payment['id']]);
$items=[];
foreach ($stmt->fetchAll() as $item) $items[$item['order_id']][]=$item;
$currency=$payment['currency'];
$net=(int)$payment['net_cents'];
$rate=(int)$payment['exchange_rate'];
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Receipt — <?= e($payment['receipt_code']) ?></title>
  <?php include __DIR__ . '/_header.php'; ?>
</head>
<body class="cashier-app receipt-page">
<main class="receipt-preview">
  <div class="receipt-actions"><a class="cashier-secondary" href="dashboard" data-ui-icon="arrow-left"><?= e(staffL("គិតលុយ", "Cashier")) ?></a><div class="receipt-action-buttons"><button type="button" class="cashier-secondary" data-staff-lang-toggle data-ui-icon="languages"><span data-lang-label>English</span></button><button type="button" class="cashier-secondary" id="saveReceipt" data-ui-icon="download"><?= e(staffL("រក្សាទុក PNG", "Save PNG")) ?></button><button type="button" class="cashier-primary" onclick="window.print()" data-ui-icon="printer"><?= e(staffT("បោះពុម្ពវិក្កយបត្រ")) ?></button></div></div>
  <p id="receiptSaveStatus" class="receipt-save-status" role="status" hidden></p>
  <article class="receipt-paper" id="receiptPaper" data-receipt-code="<?= e($payment['receipt_code']) ?>">
    <header class="receipt-brand">
      <img src="<?= e(brandIconUrl('../')) ?>" alt="" width="50" height="50">
      <h1><?= e(shopName()) ?></h1>
      <?php if(systemSettings()['phone']): ?><p><?= e(systemSettings()['phone']) ?></p><?php endif; ?>
      <?php if(systemSettings()['address']): ?><p><?= e(systemSettings()['address']) ?></p><?php endif; ?>
      <h2><?= e(staffT("វិក្កយបត្រ / RECEIPT")) ?></h2>
    </header>
    <div class="receipt-details">
      <div class="receipt-number"><span><?= e(staffT("លេខវិក្កយបត្រ")) ?></span><b><?= e($payment['receipt_code']) ?></b></div>
      <div><span><?= e(staffT("តុ")) ?></span><b><?= e($payment['table_code']) ?></b></div>
      <div><span><?= e(staffT("កាលបរិច្ឆេទ")) ?></span><b><?= e($payment['paid_at']) ?></b></div>
      <div><span><?= e(staffL("គិតលុយ", "Cashier")) ?></span><b><?= e($payment['cashier_name']) ?></b></div>
    </div>
    <?php foreach ($orders as $order): ?>
    <section class="receipt-order">
      <h3><?= e($order['order_code']) ?></h3>
      <?php foreach ($items[$order['order_id']] ?? [] as $item): ?>
        <div class="receipt-item"><div>
          <strong><?= (int)$item['quantity'] ?>× <?= e(staffName($item['item_name_km'], $item['item_name_en'])) ?></strong>
          <?php if (staffLanguage() === 'km' && $item['item_name_en'] && $item['item_name_en']!==$item['item_name_km']): ?><small><?= e($item['item_name_en']) ?></small><?php endif; ?>
          <?php foreach (orderOptionSnapshot($item['options_json']) as $option): ?><small><?= e(staffName($option['group_km'] ?? '', $option['group_en'] ?? '')) ?>: <?= e(staffName($option['name_km'] ?? '', $option['name_en'] ?? '')) ?></small><?php endforeach; ?>
          <?php if ($item['item_note']): ?><small><?= e($item['item_note']) ?></small><?php endif; ?>
          <small><?= formatPrice($item['unit_price']) ?> × <?= (int)$item['quantity'] ?></small>
        </div><b><?= formatPrice($item['subtotal']) ?></b></div>
      <?php endforeach; ?>
      <div class="receipt-row"><span><?= e(staffT("សរុប Order")) ?></span><b><?= usdCents((int)$order['gross_cents']) ?></b></div>
    </section>
    <?php endforeach; ?>
    <div class="receipt-totals">
      <div class="receipt-row"><span><?= e(staffT("សរុបដើម / Subtotal")) ?></span><b><?= usdCents((int)$payment['gross_cents']) ?></b></div>
      <div class="receipt-row"><span><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></span><b>−<?= usdCents((int)$payment['discount_cents']) ?></b></div>
      <div class="receipt-row total"><span><?= e(staffT("សរុប / Total")) ?></span><b><?= usdCents($net) ?></b></div>
      <div class="receipt-row"><span>Total KHR</span><b><?= tenderAmount(rielFromCents($net,$rate),'KHR') ?></b></div>
      <div class="receipt-row"><span><?= e(staffT("អត្រាប្ដូរប្រាក់")) ?></span><b>1 USD = <?= number_format($rate) ?> ៛</b></div>
    </div>
    <div class="receipt-payment">
      <div class="receipt-row"><span><?= e(staffT("វិធីទូទាត់")) ?></span><b><?= e($payment['method']) ?> / <?= e($currency) ?></b></div>
      <div class="receipt-row"><span><?= e(staffT("ប្រាក់ត្រូវបង់")) ?></span><b><?= tenderAmount((int)$payment['due_minor'],$currency) ?></b></div>
      <div class="receipt-row"><span><?= e(staffT("ប្រាក់ទទួល")) ?></span><b><?= tenderAmount((int)$payment['received_minor'],$currency) ?></b></div>
      <div class="receipt-row"><span><?= e(staffT("ប្រាក់អាប់")) ?></span><b><?= tenderAmount((int)$payment['change_minor'],$currency) ?></b></div>
      <?php if ($payment['transfer_ref']): ?><div class="receipt-row"><span>KHQR Ref</span><b><?= e($payment['transfer_ref']) ?></b></div><?php endif; ?>
    </div>
    <?php $receiptKhqr = shopKhqrUrl('../'); if ($receiptKhqr !== ''): ?>
    <div class="receipt-khqr">
      <p><?= e(staffT("ស្កេន KHQR ដើម្បីទូទាត់")) ?></p>
      <img src="<?= e($receiptKhqr) ?>" alt="Shop KHQR">
    </div>
    <?php endif; ?>
    <footer class="receipt-footer"><strong><?= e(staffT("បានទូទាត់ / PAID")) ?></strong><p><?= e(systemSettings()['receipt_footer']) ?></p></footer>
  </article>
</main>
<script src="../assets/js/receipt-save.js?v=<?= filemtime($assetRoot . 'js/receipt-save.js') ?>" defer></script>
</body>
</html>
