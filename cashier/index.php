<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';
require_once __DIR__ . '/../config/payment.php';
requireServiceAuth(false,false,'cashier');
header('Cache-Control: no-store');
$pdo = getDB();
$requested = is_string($_GET['table'] ?? null) ? trim($_GET['table']) : '';
$pdo->beginTransaction();
$tables = $pdo->query("SELECT o.table_code,COALESCE(t.table_name,o.table_code) AS table_name,
    COUNT(*) AS order_count,SUM(o.status<>'SERVED') AS not_served,SUM(o.total_amount) AS total_amount,
    EXISTS(SELECT 1 FROM service_alerts a WHERE a.table_code=o.table_code AND a.alert_type='REQUEST_BILL' AND a.status='OPEN') AS wants_bill
    FROM orders o LEFT JOIN dining_tables t ON t.table_code=o.table_code
    WHERE o.status IN ('PENDING','PREPARING','READY','SERVED')
    GROUP BY o.table_code,t.table_name ORDER BY wants_bill DESC,not_served ASC,MIN(o.created_at),o.table_code")->fetchAll();
$selected = $requested;
if (!$selected && $tables) $selected=$tables[0]['table_code'];
$selectedTable = null;
foreach ($tables as $table) if ($table['table_code']===$selected) $selectedTable=$table;
$orders = $selectedTable ? unpaidOrders($pdo,$selected) : [];
$gross = paymentGross($orders);
$ready = $orders && (int)$selectedTable['not_served'] === 0;
$itemsByOrder = [];
if ($orders) {
    $ids = array_column($orders,'id');
    $ph = implode(',',array_fill(0,count($ids),'?'));
    $stmt=$pdo->prepare("SELECT order_id,item_name_km,item_name_en,quantity,unit_price,subtotal,item_note,options_json FROM order_items WHERE order_id IN ($ph) ORDER BY id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $item) $itemsByOrder[$item['order_id']][]=$item;
}
$recent=$pdo->query('SELECT receipt_code,table_code,method,currency,net_cents,paid_at FROM payments ORDER BY id DESC LIMIT 15')->fetchAll();
$rate=shopExchangeRate($pdo);
$pdo->commit();
$statuses=['PENDING'=>staffT('រង់ចាំ'),'PREPARING'=>staffT('កំពុងរៀបចំ'),'READY'=>staffT('រួចរាល់'),'SERVED'=>staffT('បានបម្រើ')];
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Cashier — <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_header.php'; ?>
</head>
<body class="cashier-app">
<?php include __DIR__ . '/_nav.php'; ?>
<main class="cashier-main">
  <div class="cashier-heading"><div><h1><?= e(staffL("គិតលុយ", "Cashier")) ?></h1><p><?= e(staffT("គិតលុយតាមតុ និងបោះពុម្ពវិក្កយបត្រ")) ?></p></div>
    <a class="cashier-secondary" href="<?= e('dashboard'.($selected?'?table='.rawurlencode($selected):'')) ?>" data-ui-icon="refresh-cw"><?= e(staffL("ធ្វើបច្ចុប្បន្នភាព", "Refresh")) ?></a></div>
  <div class="cashier-layout <?= !$orders ? 'cashier-layout-empty' : '' ?>">
    <aside class="cashier-panel cashier-tables">
      <div class="cashier-section-title"><h2><?= e(staffT("តុមិនទាន់ទូទាត់")) ?></h2><span class="cashier-count"><?= count($tables) ?></span></div>
      <div class="cashier-table-list">
        <?php foreach ($tables as $table): ?>
        <a class="cashier-table-card <?= $table['table_code']===$selected?'active':'' ?>" href="?table=<?= rawurlencode($table['table_code']) ?>" data-table-code="<?= e($table['table_code']) ?>">
          <div class="cashier-table-top"><strong><?= e($table['table_code']) ?></strong><b><?= formatPrice($table['total_amount']) ?></b></div>
          <span><?= e($table['table_name']) ?></span>
          <div class="cashier-table-bottom"><span><?= (int)$table['order_count'] ?> <?= e(staffL("កម្ម៉ង់", "Order")) ?></span><span class="cashier-badge <?= (int)$table['not_served']===0?'ready':'waiting' ?>"><?= (int)$table['not_served']===0?staffT('អាចទូទាត់'):staffT('មិនទាន់បម្រើ') ?></span></div>
          <?php if ($table['wants_bill']): ?><span class="bill-request"><?= e(staffT("ស្នើសុំគិតលុយ")) ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
        <?php if (!$tables): ?><p class="cashier-empty"><?= e(staffT("មិនមានតុដែលមិនទាន់ទូទាត់ទេ។")) ?></p><?php endif; ?>
      </div>
    </aside>
    <section class="cashier-panel cashier-order-panel">
      <div class="cashier-section-title"><div><h2><?= $selectedTable ? staffT('តុ ').e($selected) : staffT('វិក្កយបត្រ') ?></h2><?php if ($selectedTable): ?><p><?= e($selectedTable['table_name']) ?></p><?php endif; ?></div><?php if ($selectedTable): ?><span class="cashier-badge <?= $ready?'ready':'waiting' ?>"><?= $ready?staffT('រួចរាល់សម្រាប់ទូទាត់'):staffT('រង់ចាំការបម្រើ') ?></span><?php endif; ?></div>
      <?php if (!$orders): ?><div class="cashier-empty"><?= e(staffT("សូមជ្រើសតុដែលមាន Order មិនទាន់ទូទាត់។")) ?></div><?php endif; ?>
      <?php foreach ($orders as $order): ?>
      <article class="cashier-order" data-order-id="<?= (int)$order['id'] ?>">
        <div class="cashier-order-heading"><div><strong><?= e($order['order_code']) ?></strong><small><?= e($order['created_at']) ?></small></div><span class="cashier-badge <?= $order['status']==='SERVED'?'ready':'waiting' ?>"><?= e($statuses[$order['status']]) ?></span></div>
        <?php foreach ($itemsByOrder[$order['id']] ?? [] as $item): ?>
        <div class="cashier-item">
          <span class="cashier-qty"><?= (int)$item['quantity'] ?>×</span>
          <div><strong><?= e(staffName($item['item_name_km'], $item['item_name_en'])) ?></strong><?php if (staffLanguage() === 'km' && $item['item_name_en']): ?><small><?= e($item['item_name_en']) ?></small><?php endif; ?>
            <?php foreach (orderOptionSnapshot($item['options_json']) as $option): ?><span class="cashier-option"><?= e(staffName($option['group_km'] ?? '', $option['group_en'] ?? '')) ?>: <?= e(staffName($option['name_km'] ?? '', $option['name_en'] ?? '')) ?></span><?php endforeach; ?>
            <?php if ($item['item_note']): ?><small><?= e($item['item_note']) ?></small><?php endif; ?>
            <span class="cashier-unit"><?= formatPrice($item['unit_price']) ?> × <?= (int)$item['quantity'] ?></span>
          </div>
          <b><?= formatPrice($item['subtotal']) ?></b>
        </div>
        <?php endforeach; ?>
        <?php if ($order['customer_note']): ?><p class="cashier-order-note"><?= e($order['customer_note']) ?></p><?php endif; ?>
        <div class="cashier-order-total"><span><?= e(staffT("សរុប Order")) ?></span><strong><?= formatPrice($order['total_amount']) ?></strong></div>
      </article>
      <?php endforeach; ?>
      <?php if ($orders): ?><div class="cashier-bill-total"><span><?= e(staffT("សរុប")) ?> <?= count($orders) ?> <?= e(staffL("កម្ម៉ង់", "Order")) ?></span><div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap"><a class="cashier-secondary" href="invoice?table=<?= rawurlencode($selected) ?>" target="_blank" rel="noopener" data-ui-icon="printer"><?= e(staffT("បោះពុម្ព Invoice")) ?></a><strong><?= usdCents($gross) ?></strong></div></div><?php endif; ?>
    </section>
    <?php if ($orders): ?>
    <section class="cashier-panel cashier-payment-panel">
      <div class="cashier-section-title"><h2><?= e(staffT("ការទូទាត់")) ?></h2></div>
      <?php if (!$ready): ?><div class="cashier-warning" role="status"><?= e(staffT("សូមបម្រើ Order ទាំងអស់ជាមុនសិន រួច Refresh ទំព័រ។")) ?></div><?php endif; ?>
      <form id="checkoutForm">
        <div class="checkout-summary">
          <div><span><?= e(staffT("សរុបដើម")) ?></span><b id="grossTotal"><?= usdCents($gross) ?></b></div>
          <div><span><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></span><b id="discountTotal">−$0.00</b></div>
          <div class="checkout-payable"><span><?= e(staffT("ត្រូវទូទាត់")) ?></span><strong id="netTotal"><?= usdCents($gross) ?></strong></div>
          <div class="checkout-riel"><span><?= e(staffT("តម្លៃជា KHR")) ?></span><b id="rielTotal"><?= tenderAmount(rielFromCents($gross,$rate),'KHR') ?></b></div>
          <div class="checkout-split-box" id="splitBillBox">
            <div class="split-box-head">
              <span>✂️ <?= e(staffT("ចែកគ្នាគិតលុយ (Split Bill)")) ?></span>
              <div class="split-pills" id="splitBillPills">
                <button type="button" class="active" data-split="1">1×</button>
                <button type="button" data-split="2">÷2</button>
                <button type="button" data-split="3">÷3</button>
                <button type="button" data-split="4">÷4</button>
                <button type="button" data-split="5">÷5</button>
                <button type="button" data-split="6">÷6</button>
                <input type="number" id="splitCustom" min="1" max="30" value="1" aria-label="<?= e(staffT("ចំនួននាក់")) ?>" title="<?= e(staffT("ចំនួននាក់")) ?>">
              </div>
            </div>
            <div class="split-box-result" id="splitBillResult" hidden>
              <span id="splitPerLabel"></span>
              <strong id="splitPerAmount"></strong>
            </div>
          </div>
        </div>
        <fieldset <?= !$ready?'disabled':'' ?>>
          <div class="checkout-field"><label for="discountType"><?= e(staffL("បញ្ចុះតម្លៃ", "Discount")) ?></label><div class="checkout-split"><select id="discountType"><option value="NONE"><?= e(staffT("គ្មាន")) ?></option><option value="PERCENT"><?= e(staffT("ភាគរយ (%)")) ?></option><option value="FIXED"><?= e(staffT("ជាទឹកប្រាក់ USD")) ?></option></select><input id="discountValue" type="text" inputmode="decimal" value="0" aria-label="Discount amount" disabled></div></div>
          <label class="checkout-field"><?= e(staffT("អត្រាប្ដូរប្រាក់ (1 USD = KHR)")) ?><input id="exchangeRate" type="number" min="1" max="100000" step="1" value="<?= $rate ?>" required></label>
          <fieldset class="checkout-choice"><legend><?= e(staffT("របៀបទូទាត់")) ?></legend><div class="checkout-options"><label><input name="method" type="radio" value="CASH" checked><span><?= e(staffL("សាច់ប្រាក់", "Cash")) ?></span></label><label><input name="method" type="radio" value="KHQR"><span>KHQR</span></label></div></fieldset>
          <fieldset class="checkout-choice"><legend><?= e(staffT("រូបិយប័ណ្ណ")) ?></legend><div class="checkout-options"><label><input name="currency" type="radio" value="USD" checked><span>USD ($)</span></label><label><input name="currency" type="radio" value="KHR"><span>KHR (៛)</span></label></div></fieldset>
          <label class="checkout-field"><?= e(staffT("ចំនួនប្រាក់ទទួល")) ?><div class="checkout-split"><input id="received" type="text" inputmode="decimal" placeholder="0.00" required><button type="button" id="exactAmount" class="cashier-secondary" data-ui-icon="wallet"><?= e(staffT("គ្រប់ចំនួន")) ?></button></div></label>
          <div id="khqrFields" hidden>
            <?php $khqrImg = shopKhqrUrl('../'); if ($khqrImg !== ''): ?>
            <div class="cashier-khqr-card">
              <img src="<?= e($khqrImg) ?>" alt="Shop KHQR" loading="lazy">
              <small><?= e(staffT("បង្ហាញ QR នេះឱ្យភ្ញៀវស្កេនបង់លុយ")) ?></small>
            </div>
            <?php endif; ?>
            <p class="cashier-warning"><?= e(staffT("ត្រូវផ្ទៀងផ្ទាត់ប្រាក់ចូលក្នុង Banking App ដោយផ្ទាល់ មុនបញ្ជាក់។")) ?></p>
            <label class="checkout-field"><?= e(staffT("លេខយោងការផ្ទេរ (Transaction ref)")) ?><input id="transferRef" type="text" maxlength="100" autocomplete="off"></label>
            <label class="checkout-confirm"><input type="checkbox" id="transferConfirmed"> <?= e(staffT("ខ្ញុំបានផ្ទៀងផ្ទាត់ថាប្រាក់បានចូលគណនី។")) ?></label>
          </div>
          <div class="checkout-change"><span><?= e(staffT("ប្រាក់អាប់")) ?></span><strong id="changeAmount">$0.00</strong></div>
          <p id="checkoutError" class="checkout-error" role="alert" hidden></p>
          <button class="cashier-primary" id="checkoutBtn" type="submit" <?= !$ready?'disabled':'' ?> data-ui-icon="check"><?= e(staffT("បញ្ជាក់ការទូទាត់")) ?></button>
        </fieldset>
      </form>
    </section>
    <?php endif; ?>
  </div>

  <section class="cashier-panel cashier-receipts">
    <div class="cashier-section-title"><h2><?= e(staffT("វិក្កយបត្រទូទាត់ថ្មីៗ")) ?></h2></div>
    <div class="cashier-scroll"><table class="cashier-table"><thead><tr><th><?= e(staffT("លេខវិក្កយបត្រ")) ?></th><th><?= e(staffT("តុ")) ?></th><th><?= e(staffT("វិធី")) ?></th><th><?= e(staffT("រូបិយប័ណ្ណ")) ?></th><th><?= e(staffT("ទឹកប្រាក់")) ?></th><th><?= e(staffT("ពេលវេលា")) ?></th><th></th></tr></thead><tbody>
    <?php foreach ($recent as $payment): ?><tr><td><?= e($payment['receipt_code']) ?></td><td><?= e($payment['table_code']) ?></td><td><?= e($payment['method']) ?></td><td><?= e($payment['currency']) ?></td><td><?= usdCents((int)$payment['net_cents']) ?></td><td><?= e($payment['paid_at']) ?></td><td><a class="cashier-receipt-link" href="receipt?code=<?= rawurlencode($payment['receipt_code']) ?>" data-ui-icon="receipt-text"><?= e(staffT("មើល / Print")) ?></a></td></tr><?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="7" class="cashier-empty"><?= e(staffT("មិនទាន់មានការទូទាត់ទេ")) ?></td></tr><?php endif; ?>
    </tbody></table></div>
  </section>
</main>
<?php if ($orders): ?>
<script>window.CASHIER_CONFIG = <?= json_encode(['table'=>$selected, 'orderIds'=>array_map('intval',array_column($orders,'id')), 'gross'=>$gross, 'ready'=>(bool)$ready,'csrfToken'=>csrfToken()], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script src="../assets/js/cashier.js?v=<?= filemtime($assetRoot . 'js/cashier.js') ?>" defer></script>
<?php endif; ?>
</body>
</html>
