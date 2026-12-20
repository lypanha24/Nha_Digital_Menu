<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';
require_once __DIR__ . '/../config/payment.php';
requireAdminAuth();

$pdo = getDB();
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);

$todayOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE() AND status != 'CANCELLED'")->fetchColumn();
$today = $pdo->query("SELECT CURDATE()")->fetchColumn();
$todayEnd = (new DateTimeImmutable($today))->modify("+1 day")->format("Y-m-d");
$todayRevenue = salesSummary($pdo,$today,$todayEnd)["net"];
$activeOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('PENDING','PREPARING','READY')")->fetchColumn();
$totalItems = (int)$pdo->query("SELECT COUNT(*) FROM menu_items")->fetchColumn();

$recentOrders = $pdo->query(
    "SELECT o.id, o.order_code, o.table_code, o.total_amount, o.status, o.created_at, o.updated_at, o.paid_at, o.customer_note,
            po.discount_cents,po.net_cents,p.receipt_code
     FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id LEFT JOIN payments p ON p.id=po.payment_id
     ORDER BY o.created_at DESC,o.id DESC LIMIT 15"
)->fetchAll();

$itemsByOrder = [];
if ($recentOrders) {
    $ids = array_column($recentOrders, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemStatement = $pdo->prepare(
        "SELECT order_id, item_name_km, item_name_en, unit_price, quantity, item_note, options_json, subtotal
         FROM order_items WHERE order_id IN ($placeholders) ORDER BY id"
    );
    $itemStatement->execute($ids);
    foreach ($itemStatement->fetchAll() as $item) {
        $itemsByOrder[$item['order_id']][] = [
            'name' => staffName($item['item_name_km'], $item['item_name_en']),
            'subtitle' => staffLanguage() === 'en' ? '' : $item['item_name_en'],
            'quantity' => (int)$item['quantity'],
            'unit' => formatPrice($item['unit_price']),
            'subtotal' => formatPrice($item['subtotal']),
            'note' => $item['item_note'],
            'options' => orderOptionSnapshot($item['options_json']),
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard — <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
</head>
<body class="admin-app">
  <?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">

      <h1 style="font-size:22px; font-weight:800; margin-bottom:18px;" data-ui-icon="layout-dashboard"><?= e(staffT("ផ្ទាំងសង្ខេបប្រចាំថ្ងៃ")) ?></h1>

      <?php if ($notice !== ''): ?>
        <p class="alert alert-success" data-admin-notice="success" role="status"><?= e($notice) ?></p>
      <?php endif; ?>
      <div class="stat-grid">
        <div class="stat-card">
          <div class="stat-label"><?= e(staffT("Order ថ្ងៃនេះ")) ?></div>
          <div class="stat-value"><?= $todayOrders ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label"><?= e(staffT("ចំណូលថ្ងៃនេះ")) ?></div>
          <div class="stat-value" style="color:var(--success);"><?= usdCents($todayRevenue) ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label"><?= e(staffT("Order កំពុងរៀបចំ")) ?></div>
          <div class="stat-value" style="color:var(--warning);"><?= $activeOrders ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label"><?= e(staffT("មុខទំនិញសរុប")) ?></div>
          <div class="stat-value"><?= $totalItems ?></div>
        </div>
      </div>

      <div class="panel-card detail-list-panel">
        <h3 style="font-size:16px; font-weight:700; margin-bottom:12px;"><?= e(staffT("ប្រវត្តិ Order ថ្មីៗ")) ?></h3>
        <div style="overflow-x:auto;">
          <table class="table align-middle data-table detail-table order-detail-table">
            <thead>
              <tr>
                <th><?= e(staffT("លេខកូដ")) ?></th>
                <th><?= e(staffT("តុ")) ?></th>
                <th><?= e(staffT("តម្លៃសរុប")) ?></th>
                <th><?= e(staffT("ស្ថានភាព")) ?></th>
                <th><?= e(staffT("ម៉ោង")) ?></th>
                <th class="row-chevron" aria-label="<?= e(staffT("ព័ត៌មានលម្អិត")) ?>"></th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($recentOrders) === 0): ?>
                <tr><td colspan="6" style="color:var(--muted); text-align:center;"><?= e(staffT("មិនទាន់មាន Order នៅឡើយទេ")) ?></td></tr>
              <?php else: ?>
                <?php foreach ($recentOrders as $ord):
                    $detail = [
                        'heading' => staffT('ព័ត៌មាន Order'),
                        'title' => $ord['order_code'],
                        'subtitle' => staffT('តុ ') . $ord['table_code'],
                        'badge' => $ord['status'],
                        'tone' => match ($ord['status']) {
                            'PAID', 'SERVED' => 'success',
                            'CANCELLED' => 'danger',
                            'PREPARING' => 'warning',
                            'READY' => 'info',
                            default => 'neutral',
                        },
                        'fields' => [
                            [staffT('លេខកូដតុ'), $ord['table_code']],
                            [staffT('តម្លៃសរុប'), formatPrice($ord['total_amount'])],
                            [staffT('ពេលកម្ម៉ង់'), $ord['created_at']],
                            [staffT('ពេលទូទាត់'), $ord['paid_at'] ?: '—'],
                            ['Discount', $ord['discount_cents'] !== null ? usdCents((int)$ord['discount_cents']) : '—'],
                            [staffT('ចំនួនទូទាត់'), $ord['net_cents'] !== null ? usdCents((int)$ord['net_cents']) : ($ord['status']==='PAID'?formatPrice($ord['total_amount']):'—')],
                            [staffT('លេខវិក្កយបត្រ'), $ord['receipt_code'] ?: '—'],
                            [staffT('កែប្រែចុងក្រោយ'), $ord['updated_at']],
                        ],
                        'items' => $itemsByOrder[$ord['id']] ?? [],
                        'notes' => [[staffT('កំណត់ចំណាំអតិថិជន'), $ord['customer_note']]],
                    ];
                ?>
                  <tr class="detail-row" data-row-detail="<?= e(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
                    <td class="row-primary"><strong><?= e($ord['order_code']) ?></strong></td>
                    <td class="row-secondary"><?= e($ord['table_code']) ?></td>
                    <td class="row-price" style="font-weight:700;"><?= formatPrice($ord['total_amount']) ?></td>
                    <td class="row-state"><span class="status-badge badge-<?= e($ord['status']) ?>"><?= e($ord['status']) ?></span></td>
                    <td class="row-meta" style="color:var(--muted); font-size:13px;"><?= e($ord['created_at']) ?></td>
                    <td class="row-chevron"><button type="button" class="detail-trigger" data-row-open aria-label="<?= e(staffT("មើលព័ត៌មានលម្អិត")) ?>" data-ui-icon="chevron-right"></button></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>
</body>
</html>
