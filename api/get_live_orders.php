<?php
/**
 * GET /api/get_live_orders.php
 * ខាង Service ហៅរាល់ 3 វិនាទី ដើម្បីទាញ Order ថ្មី និង Service Alerts
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';
require_once __DIR__ . '/../config/telegram.php';
requireServiceAuth(true);
header('Cache-Control: no-store');
session_write_close();

$pdo = getDB();
$pdo->beginTransaction();

// Include every active order, even if it was created on an earlier day.
$ordersStmt = $pdo->query(
    "SELECT id, order_code, table_code, customer_note, total_amount, status, created_at, updated_at,
            UNIX_TIMESTAMP(created_at) AS created_timestamp, UNIX_TIMESTAMP(updated_at) AS updated_timestamp
     FROM orders
     WHERE status IN ('PENDING', 'PREPARING', 'READY', 'SERVED')
     ORDER BY FIELD(status, 'PENDING', 'PREPARING', 'READY', 'SERVED'), created_at ASC, id ASC
"
);
$orders = $ordersStmt->fetchAll();

// ទាញ Items របស់ Order ទាំងអស់ក្នុង 1 query
if (count($orders) > 0) {
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsStmt = $pdo->prepare(
        "SELECT id, order_id, item_name_km, item_name_en, unit_price, quantity, item_note, options_json, subtotal
         FROM order_items
         WHERE order_id IN ($placeholders)
         ORDER BY id ASC"
    );
    $itemsStmt->execute($orderIds);
    $allItems = $itemsStmt->fetchAll();

    $itemsByOrder = [];
    foreach ($allItems as $row) {
        $row['options'] = orderOptionSnapshot($row['options_json']);
        unset($row['options_json']);
        $itemsByOrder[$row['order_id']][] = $row;
    }

    foreach ($orders as &$order) {
        $order['items'] = $itemsByOrder[$order['id']] ?? [];
    }
    unset($order);
}

// ទាញ Service Alerts ដែលកំពុងបើក (OPEN)
$alerts = $pdo->query(
    "SELECT id, table_code, alert_type, message, status, created_at, UNIX_TIMESTAMP(created_at) AS created_timestamp
     FROM service_alerts
     WHERE status = 'OPEN'
     ORDER BY created_at ASC, id ASC"
)->fetchAll();

// Keep these legacy response fields for previous dashboard clients.
$latestPendingOrderId = (int)$pdo->query(
    "SELECT COALESCE(MAX(id), 0) FROM orders"
)->fetchColumn();

$latestOpenAlertId = (int)$pdo->query(
    "SELECT COALESCE(MAX(id), 0) FROM service_alerts"
)->fetchColumn();

$tables = $pdo->query(
    'SELECT id, table_code, table_name, seats, is_active, occupied_since FROM dining_tables ORDER BY is_active DESC, table_code ASC'
)->fetchAll();
$clock = $pdo->query("SELECT DATE_FORMAT(NOW(), '%H:%i:%s') AS server_time, UNIX_TIMESTAMP() AS server_timestamp")->fetch();
$pdo->commit();
telegramMaybeSendAutoDailyReport($pdo);

jsonResponse([
    'tables'                  => $tables,
    'server_timestamp'        => (int)$clock['server_timestamp'],
    'success'                 => true,
    'server_time'             => $clock['server_time'],
    'latest_pending_order_id' => $latestPendingOrderId,
    'latest_open_alert_id'    => $latestOpenAlertId,
    'orders'                  => $orders,
    'alerts'                  => $alerts,
]);
