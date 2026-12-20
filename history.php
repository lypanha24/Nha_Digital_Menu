<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/customer_view.php';
$tableCode = customerPageTable();
customerRef();
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order History — <?= e(shopName()) ?></title>
  <?php customerAssets(); ?>
</head>
<body class="customer-app customer-orders-page">
<?php customerHeader($tableCode); ?>
<main class="customer-main order-main">
  <div class="customer-heading no-print"><h1 data-i18n="history_title">ប្រវត្តិកម្ម៉ង់</h1><button type="button" data-ui-icon="printer" id="printReceipt" class="customer-outline" disabled data-i18n="print_bill">Print Bill</button></div>
  <p class="customer-history-hint no-print" data-i18n="history_hint">ប្រវត្តិ Order របស់អ្នកនៅតុនេះ ក្នុងរយៈពេល 30 ថ្ងៃចុងក្រោយ។</p>
  <section id="historyTotals" class="customer-summary"><p class="customer-empty" data-i18n="loading">កំពុងទាញទិន្នន័យ...</p></section>
  <section id="currentBill" class="customer-record" hidden></section>
  <section class="customer-history-list no-print">
    <h2 data-i18n="history_title">ប្រវត្តិកម្ម៉ង់</h2>
    <div id="historyList"></div>
  </section>
</main>
<div class="customer-toast" id="toast" role="status" hidden></div>
<?php customerNav($tableCode, 'history'); customerScripts($tableCode, 'history'); ?>
</body>
</html>
