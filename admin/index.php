<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireAdminAuth();

$pdo = getDB();

$todayOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE() AND status != 'CANCELLED'")->fetchColumn();
$todayRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) = CURDATE() AND status != 'CANCELLED'")->fetchColumn();
$activeOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('PENDING','PREPARING','READY')")->fetchColumn();
$totalItems = (int)$pdo->query("SELECT COUNT(*) FROM menu_items")->fetchColumn();

$recentOrders = $pdo->query(
    "SELECT id, order_code, table_code, total_amount, status, created_at
     FROM orders ORDER BY created_at DESC LIMIT 15"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
  <div class="admin-layout">
    <?php include __DIR__ . '/_sidebar.php'; ?>

    <main class="admin-content">
      <h1 style="font-size:22px; font-weight:800; margin-bottom:18px;">📊 ផ្ទាំងសង្ខេបប្រចាំថ្ងៃ</h1>

      <div class="stat-grid">
        <div class="stat-card">
          <div class="stat-label">Order ថ្ងៃនេះ</div>
          <div class="stat-value"><?= $todayOrders ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">ចំណូលថ្ងៃនេះ</div>
          <div class="stat-value" style="color:var(--success);"><?= formatPrice($todayRevenue) ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Order កំពុងរៀបចំ</div>
          <div class="stat-value" style="color:var(--warning);"><?= $activeOrders ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">មុខទំនិញសរុប</div>
          <div class="stat-value"><?= $totalItems ?></div>
        </div>
      </div>

      <div class="panel-card">
        <h3 style="font-size:16px; font-weight:700; margin-bottom:12px;">ប្រវត្តិ Order ថ្មីៗ</h3>
        <div style="overflow-x:auto;">
          <table class="data-table">
            <thead>
              <tr>
                <th>លេខកូដ</th>
                <th>តុ</th>
                <th>តម្លៃសរុប</th>
                <th>ស្ថានភាព</th>
                <th>ម៉ោង</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($recentOrders) === 0): ?>
                <tr><td colspan="5" style="color:var(--muted); text-align:center;">មិនទាន់មាន Order នៅឡើយទេ</td></tr>
              <?php else: ?>
                <?php foreach ($recentOrders as $ord): ?>
                  <tr>
                    <td><strong><?= e($ord['order_code']) ?></strong></td>
                    <td><?= e($ord['table_code']) ?></td>
                    <td style="font-weight:700;"><?= formatPrice($ord['total_amount']) ?></td>
                    <td><span class="status-badge badge-<?= e($ord['status']) ?>"><?= e($ord['status']) ?></span></td>
                    <td style="color:var(--muted); font-size:13px;"><?= e($ord['created_at']) ?></td>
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
