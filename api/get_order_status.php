<?php
/**
 * GET /api/get_order_status.php?code=SB-XXXXXX
 * ភ្ញៀវតាមដានស្ថានភាព Order របស់ខ្លួន Live
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$code = trim((string)($_GET['code'] ?? ''));
if ($code === '') {
    jsonResponse(['success' => false, 'message' => 'សូមបញ្ចូលលេខកូដ Order'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT id, order_code, table_code, customer_note, total_amount, status, created_at, updated_at
     FROM orders WHERE order_code = ? LIMIT 1'
);
$stmt->execute([$code]);
$order = $stmt->fetch();

if (!$order) {
    jsonResponse(['success' => false, 'message' => 'រកមិនឃើញលេខកូដ Order នេះទេ'], 404);
}

$itemsStmt = $pdo->prepare(
    'SELECT item_name_km, item_name_en, unit_price, quantity, item_note, subtotal
     FROM order_items WHERE order_id = ? ORDER BY id ASC'
);
$itemsStmt->execute([$order['id']]);
$order['items'] = $itemsStmt->fetchAll();

jsonResponse([
    'success' => true,
    'order'   => $order,
]);
