<?php
/**
 * GET /api/get_menu.php?table=T01
 * ទាញបញ្ជីប្រភេទ មុខទំនិញ និងព័ត៌មានតុ
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';

$pdo = getDB();
header('Cache-Control: no-store');
$requestedTable = $_GET['table'] ?? '';
$tableCode = is_string($requestedTable) ? trim($requestedTable) : '';

$table = authorizedCustomerTable($pdo, $tableCode);
if (!$table) denyCustomerTable();

$categories = $pdo->query(
    'SELECT id, name_km, name_en, icon, sort_order FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
)->fetchAll();

foreach ($categories as &$category) $category['icon_name'] = categoryIconName($category['icon']);
unset($category);

$items = $pdo->query(
    'SELECT m.id, m.category_id, m.name_km, m.name_en, m.description_km, m.description_en, m.price, m.image_url, m.is_available, m.is_popular, m.customization_json
     FROM menu_items m JOIN categories c ON c.id = m.category_id AND c.is_active = 1
     ORDER BY m.is_popular DESC, m.id ASC'
)->fetchAll();

foreach ($items as &$item) {
    $item['options'] = menuOptionGroups($item['customization_json']);
    unset($item['customization_json']);
}
unset($item);

$ref = customerRef();
$activeStmt = $pdo->prepare(
    "SELECT order_code, status, total_amount, created_at
     FROM orders
     WHERE customer_ref = ? AND table_code = ? AND status IN ('PENDING', 'PREPARING', 'READY', 'SERVED')
     ORDER BY FIELD(status, 'READY', 'PREPARING', 'PENDING', 'SERVED'), id DESC LIMIT 20"
);
$activeStmt->execute([$ref, $table['table_code']]);
$activeOrders = $activeStmt->fetchAll();

jsonResponse([
    'success'       => true,
    'table'         => $table,
    'exchange_rate' => shopExchangeRate($pdo),
    'active_orders' => $activeOrders,
    'categories'    => $categories,
    'items'         => $items,
]);
