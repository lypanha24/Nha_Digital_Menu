<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../config/menu_options.php';
requireServiceAuth(false, false, 'cashier');
header('Cache-Control: no-store');

$tableCode = is_string($_GET['table'] ?? null) ? trim($_GET['table']) : '';
if ($tableCode === '') { http_response_code(400); exit('Table required'); }

$pdo = getDB();
$orders = unpaidOrders($pdo, $tableCode);
if (!$orders) { http_response_code(404); exit('No unpaid orders for this table'); }

$gross = paymentGross($orders);
$rate = shopExchangeRate($pdo);
$ids = array_column($orders, 'id');
$ph = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($ph) ORDER BY order_id, id");
$stmt->execute($ids);
$items = [];
foreach ($stmt->fetchAll() as $item) $items[$item['order_id']][] = $item;
$khqrUrl = shopKhqrUrl('../');
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Invoice — <?= e($tableCode) ?></title>
  <?php include __DIR__ . '/_header.php'; ?>
</head>
<body class="cashier-app receipt-page">
<main class="receipt-preview">
  <div class="receipt-actions">
    <a class="cashier-secondary" href="dashboard?table=<?= rawurlencode($tableCode) ?>" data-ui-icon="arrow-left"><?= e(staffL("គិតលុយ", "Cashier")) ?></a>
    <div class="receipt-action-buttons">
      <button type="button" class="cashier-secondary" data-staff-lang-toggle data-ui-icon="languages"><span data-lang-label>English</span></button>
      <button type="button" class="cashier-secondary" id="saveReceipt" data-ui-icon="download"><?= e(staffL("រក្សាទុក PNG", "Save PNG")) ?></button>
      <button type="button" class="cashier-primary" onclick="window.print()" data-ui-icon="printer"><?= e(staffT("បោះពុម្ព Invoice")) ?></button>
    </div>
  </div>
  <p id="receiptSaveStatus" class="receipt-save-status" role="status" hidden></p>
  <article class="receipt-paper" id="receiptPaper" data-receipt-code="INV-<?= e($tableCode) ?>">
    <header class="receipt-brand">
      <img src="<?= e(brandIconUrl('../')) ?>" alt="" width="50" height="50">
      <h1><?= e(shopName()) ?></h1>
      <?php if (systemSettings()['phone']): ?><p><?= e(systemSettings()['phone']) ?></p><?php endif; ?>
      <?php if (systemSettings()['address']): ?><p><?= e(systemSettings()['address']) ?></p><?php endif; ?>
      <h2><?= e(staffT("វិក្កយបត្របណ្ដោះអាសន្ន / INVOICE")) ?></h2>
    </header>
    <div class="receipt-details">
      <div><span><?= e(staffT("តុ")) ?></span><b><?= e($tableCode) ?></b></div>
      <div><span><?= e(staffT("កាលបរិច្ឆេទ")) ?></span><b><?= e(date('Y-m-d H:i:s')) ?></b></div>
      <div><span><?= e(staffL("គិតលុយ", "Cashier")) ?></span><b><?= e((string)($_SESSION['admin_name'] ?? '')) ?></b></div>
    </div>
    <?php foreach ($orders as $order): ?>
    <section class="receipt-order">
      <h3><?= e($order['order_code']) ?></h3>
      <?php foreach ($items[$order['id']] ?? [] as $item): ?>
        <div class="receipt-item"><div>
          <strong><?= (int)$item['quantity'] ?>× <?= e(staffName($item['item_name_km'], $item['item_name_en'])) ?></strong>
          <?php if (staffLanguage() === 'km' && $item['item_name_en'] && $item['item_name_en'] !== $item['item_name_km']): ?><small><?= e($item['item_name_en']) ?></small><?php endif; ?>
          <?php foreach (orderOptionSnapshot($item['options_json']) as $option): ?><small><?= e(staffName($option['group_km'] ?? '', $option['group_en'] ?? '')) ?>: <?= e(staffName($option['name_km'] ?? '', $option['name_en'] ?? '')) ?></small><?php endforeach; ?>
          <?php if ($item['item_note']): ?><small><?= e($item['item_note']) ?></small><?php endif; ?>
          <small><?= formatPrice($item['unit_price']) ?> × <?= (int)$item['quantity'] ?></small>
        </div><b><?= formatPrice($item['subtotal']) ?></b></div>
      <?php endforeach; ?>
      <div class="receipt-row"><span><?= e(staffT("សរុប Order")) ?></span><b><?= formatPrice($order['total_amount']) ?></b></div>
    </section>
    <?php endforeach; ?>
    <div class="receipt-totals">
      <div class="receipt-row total"><span><?= e(staffT("សរុប / Total")) ?></span><b><?= usdCents($gross) ?></b></div>
      <div class="receipt-row"><span>Total KHR</span><b><?= tenderAmount(rielFromCents($gross, $rate), 'KHR') ?></b></div>
      <div class="receipt-row"><span><?= e(staffT("អត្រាប្ដូរប្រាក់")) ?></span><b>1 USD = <?= number_format($rate) ?> ៛</b></div>
    </div>
    <?php if ($khqrUrl !== ''): ?>
    <div class="receipt-khqr">
      <p><?= e(staffT("ស្កេន KHQR ដើម្បីទូទាត់")) ?></p>
      <img src="<?= e($khqrUrl) ?>" alt="Shop KHQR">
    </div>
    <?php endif; ?>
    <footer class="receipt-footer"><strong><?= e(staffT("មិនទាន់ទូទាត់ / UNPAID")) ?></strong><p><?= e(systemSettings()['receipt_footer']) ?></p></footer>
  </article>
</main>
<script src="../assets/js/receipt-save.js?v=<?= filemtime($assetRoot . 'js/receipt-save.js') ?>" defer></script>
</body>
</html>
