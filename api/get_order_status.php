<?php
/**
 * GET /api/get_order_status.php?code=SB-XXXXXX
 * ភ្ញៀវតាមដានស្ថានភាព Order របស់ខ្លួន Live
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/menu_options.php';

header('Cache-Control: no-store');
$code = is_string($_GET['code'] ?? null) ? trim($_GET['code']) : '';
if ($code === '') {
    jsonResponse(['success' => false, 'message' => 'សូមបញ្ចូលលេខកូដ Order'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT o.id,o.order_code,o.table_code,o.customer_note,o.total_amount,o.status,o.created_at,o.updated_at,o.paid_at,
            CASE WHEN o.status="PAID" THEN COALESCE(po.net_cents/100,o.total_amount) ELSE NULL END AS paid_amount,
            COALESCE(po.discount_cents/100,0) AS discount_amount,
            p.receipt_code,p.method AS payment_method,p.currency AS payment_currency
     FROM orders o LEFT JOIN payment_orders po ON po.order_id=o.id LEFT JOIN payments p ON p.id=po.payment_id
     WHERE o.order_code = ? LIMIT 1'
);
$stmt->execute([$code]);
$order = $stmt->fetch();

if (!$order) {
    jsonResponse(['success' => false, 'message' => 'រកមិនឃើញលេខកូដ Order នេះទេ'], 404);
}

$itemsStmt = $pdo->prepare(
    'SELECT menu_item_id, item_name_km, item_name_en, unit_price, quantity, item_note, options_json, subtotal
     FROM order_items WHERE order_id = ? ORDER BY id ASC'
);
$itemsStmt->execute([$order['id']]);
$order['items'] = $itemsStmt->fetchAll();
foreach ($order['items'] as &$item) {
    $item['options'] = orderOptionSnapshot($item['options_json']);
    unset($item['options_json']);
}
unset($item);

jsonResponse([
    'success'       => true,
    'exchange_rate' => shopExchangeRate($pdo),
    'order'         => $order,
]);
