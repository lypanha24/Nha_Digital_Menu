<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/customer_view.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$orderCode = is_string($_GET['code'] ?? null) ? trim($_GET['code']) : '';
$tableCode = is_string($_GET['table'] ?? null) ? trim($_GET['table']) : '';
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order — <?= e(shopName()) ?></title>
  <?php customerAssets(); ?>
</head>
<body class="customer-app customer-orders-page">
<?php customerHeader($tableCode); ?>
<main class="customer-main order-main">
  <div class="customer-heading no-print"><h1 data-i18n="order_status">ស្ថានភាព Order</h1><button type="button" data-ui-icon="printer" id="printReceipt" class="customer-outline" disabled data-i18n="print_bill">Print Bill</button></div>
  <section id="statusContainer" class="customer-record"><p class="customer-empty" data-i18n="loading">កំពុងទាញទិន្នន័យ...</p></section>
  <a data-ui-icon="plus" class="customer-primary customer-return no-print" href="menu?table=<?= urlencode($tableCode) ?>" data-i18n="order_more">កម្ម៉ង់បន្ថែម</a>
</main>
<div class="customer-toast" id="toast" role="status" hidden></div>
<?php customerNav($tableCode, 'status'); customerScripts($tableCode, 'status', $orderCode); ?>
</body>
</html>
