<?php
/**
 * GET /api/get_live_orders.php
 * ខាង Service ហៅរាល់ 3 វិនាទី ដើម្បីទាញ Order ថ្មី និង Service Alerts
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$pdo = getDB();

// ទាញ Order ដែលកំពុងសកម្ម + Order ដែលទើប Serve ថ្ងៃនេះ
$ordersStmt = $pdo->query(
    "SELECT id, order_code, table_code, customer_note, total_amount, status, created_at, updated_at
     FROM orders
     WHERE status IN ('PENDING', 'PREPARING', 'READY')
        OR (status = 'SERVED' AND DATE(created_at) = CURDATE())
     ORDER BY FIELD(status, 'PENDING', 'PREPARING', 'READY', 'SERVED'), created_at DESC
     LIMIT 60"
);
$orders = $ordersStmt->fetchAll();

// ទាញ Items របស់ Order ទាំងអស់ក្នុង 1 query
if (count($orders) > 0) {
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsStmt = $pdo->prepare(
        "SELECT order_id, item_name_km, item_name_en, unit_price, quantity, item_note, subtotal
         FROM order_items
         WHERE order_id IN ($placeholders)
         ORDER BY id ASC"
    );
    $itemsStmt->execute($orderIds);
    $allItems = $itemsStmt->fetchAll();

    $itemsByOrder = [];
    foreach ($allItems as $row) {
        $itemsByOrder[$row['order_id']][] = $row;
    }

    foreach ($orders as &$order) {
        $order['items'] = $itemsByOrder[$order['id']] ?? [];
    }
    unset($order);
}

// ទាញ Service Alerts ដែលកំពុងបើក (OPEN)
$alerts = $pdo->query(
    "SELECT id, table_code, alert_type, message, status, created_at
     FROM service_alerts
     WHERE status = 'OPEN'
     ORDER BY created_at DESC"
)->fetchAll();

// រក ID ចុងក្រោយបង្អស់សម្រាប់ឱ្យ Frontend ដឹងថាមាន Order/Alert ថ្មីមែនឬទេ
$latestPendingOrderId = (int)$pdo->query(
    "SELECT COALESCE(MAX(id), 0) FROM orders WHERE status = 'PENDING'"
)->fetchColumn();

$latestOpenAlertId = (int)$pdo->query(
    "SELECT COALESCE(MAX(id), 0) FROM service_alerts WHERE status = 'OPEN'"
)->fetchColumn();

jsonResponse([
    'success'                 => true,
    'server_time'             => date('H:i:s'),
    'latest_pending_order_id' => $latestPendingOrderId,
    'latest_open_alert_id'    => $latestOpenAlertId,
    'orders'                  => $orders,
    'alerts'                  => $alerts,
]);
