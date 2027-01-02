<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';

header('Cache-Control: no-store');
$pdo = getDB();
$tableCode = is_string($_GET['table'] ?? null) ? trim($_GET['table']) : '';
$table = authorizedCustomerTable($pdo, $tableCode);
if (!$table) denyCustomerTable();
$ref = customerRef();
$filter = [$ref, $table['table_code']];

$pdo->beginTransaction();
$history = $pdo->prepare(
    "SELECT o.id,o.order_code,o.status,o.total_amount,o.created_at,o.paid_at,
            CASE WHEN o.status='PAID' THEN COALESCE(po.net_cents/100,o.total_amount) ELSE NULL END AS paid_amount
     FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id
     WHERE o.customer_ref=? AND o.table_code=? AND
       (o.created_at >= NOW() - INTERVAL 30 DAY OR o.paid_at >= NOW() - INTERVAL 30 DAY OR o.status IN ('PENDING','PREPARING','READY','SERVED'))
     ORDER BY o.created_at DESC, o.id DESC LIMIT 100"
);
$history->execute($filter);
$orders = $history->fetchAll();

if ($orders) {
    $orderIds = array_column($orders, 'id');
    $ph = implode(',', array_fill(0, count($orderIds), '?'));
    $orderItemsStmt = $pdo->prepare(
        "SELECT order_id, menu_item_id, item_name_km, item_name_en, quantity, item_note, options_json
         FROM order_items WHERE order_id IN ($ph) ORDER BY id ASC"
    );
    $orderItemsStmt->execute($orderIds);
    $byOrder = [];
    foreach ($orderItemsStmt->fetchAll() as $row) {
        $row['options'] = orderOptionSnapshot($row['options_json']);
        unset($row['options_json']);
        $byOrder[$row['order_id']][] = $row;
    }
    foreach ($orders as &$ord) {
        $ord['items'] = $byOrder[$ord['id']] ?? [];
        unset($ord['id']);
    }
    unset($ord);
}

$bill = $pdo->prepare(
    "SELECT o.order_code, i.item_name_km, i.item_name_en, i.quantity, i.unit_price,
            i.subtotal, i.item_note, i.options_json
     FROM orders o JOIN order_items i ON i.order_id=o.id
     WHERE o.customer_ref=? AND o.table_code=? AND o.status IN ('PENDING','PREPARING','READY','SERVED')
     ORDER BY o.id, i.id"
);
$bill->execute($filter);
$items = $bill->fetchAll();
foreach ($items as &$item) {
    $item['options'] = orderOptionSnapshot($item['options_json']);
    unset($item['options_json']);
}
unset($item);
$amounts = $pdo->prepare(
    "SELECT COALESCE(SUM(CASE WHEN o.status IN ('PENDING','PREPARING','READY','SERVED') THEN o.total_amount ELSE 0 END),0) AS unpaid,
            COALESCE(SUM(CASE WHEN o.status='PAID' AND o.paid_at >= NOW()-INTERVAL 30 DAY THEN COALESCE(po.net_cents/100,o.total_amount) ELSE 0 END),0) AS paid
     FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id WHERE o.customer_ref=? AND o.table_code=?"
);
$amounts->execute($filter);

$tableBillStmt = $pdo->prepare(
    "SELECT o.order_code, o.customer_ref, i.item_name_km, i.item_name_en, i.quantity, i.unit_price,
            i.subtotal, i.item_note, i.options_json
     FROM orders o JOIN order_items i ON i.order_id = o.id
     WHERE o.table_code = ? AND o.status IN ('PENDING','PREPARING','READY','SERVED')
     ORDER BY o.id, i.id"
);
$tableBillStmt->execute([$table['table_code']]);
$tableBillItems = [];
foreach ($tableBillStmt->fetchAll() as $row) {
    $row['options'] = orderOptionSnapshot($row['options_json']);
    $row['is_mine'] = hash_equals($ref, (string)($row['customer_ref'] ?? ''));
    unset($row['options_json'], $row['customer_ref']);
    $tableBillItems[] = $row;
}

$tableAggStmt = $pdo->prepare(
    "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS unpaid
     FROM orders WHERE table_code = ? AND status IN ('PENDING','PREPARING','READY','SERVED')"
);
$tableAggStmt->execute([$table['table_code']]);
$tableAgg = $tableAggStmt->fetch();

$totals = $amounts->fetch();
$pdo->commit();

jsonResponse([
    'success'           => true,
    'table'             => $table,
    'exchange_rate'     => shopExchangeRate($pdo),
    'orders'            => $orders,
    'bill_items'        => $items,
    'table_bill_items'  => $tableBillItems,
    'table_unpaid'      => round((float)($tableAgg['unpaid'] ?? 0), 2),
    'table_order_count' => (int)($tableAgg['cnt'] ?? 0),
    'totals'            => $totals,
]);
