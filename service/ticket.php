<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';
requireServiceAuth();
header('Cache-Control: no-store');
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$id) { http_response_code(400); exit('Invalid order ID'); }
$pdo = getDB();
$stmt = $pdo->prepare('SELECT order_code, table_code, status, created_at, customer_note FROM orders WHERE id=?');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) { http_response_code(404); exit('Order not found'); }
$stmt = $pdo->prepare('SELECT item_name_km, item_name_en, quantity, item_note, options_json FROM order_items WHERE order_id=? ORDER BY id');
$stmt->execute([$id]);
$items = $stmt->fetchAll();
$statuses = ['PENDING'=>staffT('កម្ម៉ង់ថ្មី'),'PREPARING'=>staffT('កំពុងរៀបចំ'),'READY'=>staffT('រួចរាល់'),'SERVED'=>staffT('បានបម្រើ'),'PAID'=>staffT('បានទូទាត់'),'CANCELLED'=>staffT('បានបោះបង់')];
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Kitchen Ticket — <?= e($order['order_code']) ?></title>
  <link rel="icon" href="<?= e(brandIconUrl('../')) ?>">
  <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/style.css') ?>">
  <link rel="stylesheet" href="../assets/css/service-dashboard.css?v=<?= filemtime(dirname(__DIR__) . '/assets/css/service-dashboard.css') ?>">
  <?php require_once __DIR__ . '/../config/staff_alerts_view.php'; staffAlertAssets(); ?>
  <?php shopThemeAssets('../'); ?>
</head>
<body class="kitchen-print">
  <main class="print-preview">
    <div class="print-actions"><button type="button" data-staff-lang-toggle data-ui-icon="languages"><span data-lang-label>English</span></button><button type="button" onclick="window.print()" data-ui-icon="printer"><?= e(staffT("បោះពុម្ព Kitchen Ticket")) ?></button><a href="dashboard"><?= e(staffL("ផ្ទាំងសេវាកម្ម", "Service Dashboard")) ?></a></div>
    <article class="print-paper">
      <header><img src="<?= e(brandIconUrl('../')) ?>" alt="" width="36" height="36"><strong><?= e(shopName()) ?></strong><h1>Kitchen Ticket</h1><h2><?= e(staffT("តុ")) ?> <?= e($order['table_code']) ?></h2><p><?= e($order['order_code']) ?></p><p><?= e($order['created_at']) ?></p><p><?= e($statuses[$order['status']] ?? $order['status']) ?></p></header>
      <?php foreach ($items as $item): ?>
      <section class="paper-item">
        <h3><b><?= (int)$item['quantity'] ?>×</b> <?= e(staffName($item['item_name_km'], $item['item_name_en'])) ?></h3>
        <?php if (staffLanguage() === 'km' && $item['item_name_en'] && $item['item_name_en'] !== $item['item_name_km']): ?><p><?= e($item['item_name_en']) ?></p><?php endif; ?>
        <?php foreach (orderOptionSnapshot($item['options_json']) as $option): ?><p><?= e(staffName($option['group_km'] ?? '', $option['group_en'] ?? '')) ?>: <?= e(staffName($option['name_km'] ?? '', $option['name_en'] ?? '')) ?></p><?php endforeach; ?>
        <?php if ($item['item_note']): ?><p class="paper-note"><?= e(staffT("កំណត់ចំណាំ:")) ?> <?= e($item['item_note']) ?></p><?php endif; ?>
      </section>
      <?php endforeach; ?>
      <?php if ($order['customer_note']): ?><p class="paper-note paper-order-note"><?= e(staffT("កំណត់ចំណាំកម្ម៉ង់:")) ?> <?= e($order['customer_note']) ?></p><?php endif; ?>
      <footer><?= e(staffT("សរុប")) ?> <?= array_sum(array_column($items, 'quantity')) ?> <?= e(staffT("មុខ")) ?></footer>
    </article>
  </main>
</body>
</html>
