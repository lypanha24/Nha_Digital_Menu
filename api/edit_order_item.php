<?php
/**
 * POST /api/edit_order_item.php
 * Adjust quantity or void (quantity = 0) a single item inside an active unpaid order.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../config/security.php';
requireServiceAuth(true);
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}
verifyCsrf(true);

$input = getJsonInput();
$itemId = filter_var($input['order_item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 99]]);

if (!$itemId || $quantity === false || $quantity === null) {
    jsonResponse(['success' => false, 'message' => staffT('ទិន្នន័យមិនត្រឹមត្រូវ')], 400);
}

$pdo = getDB();
try {
    $pdo->beginTransaction();

    $itemStmt = $pdo->prepare(
        'SELECT i.id, i.order_id, i.item_name_km, i.item_name_en, i.unit_price, i.quantity, o.status, o.order_code, o.table_code
         FROM order_items i
         JOIN orders o ON o.id = i.order_id
         WHERE i.id = ? FOR UPDATE'
    );
    $itemStmt->execute([$itemId]);
    $item = $itemStmt->fetch();

    if (!$item) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => staffT('រកមិនឃើញមុខទំនិញក្នុង Order ទេ')], 404);
    }

    if (!in_array($item['status'], ['PENDING', 'PREPARING', 'READY', 'SERVED'], true)) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => staffT('មិនអាចកែ Order ដែលបានទូទាត់ ឬបោះបង់រួចទេ')], 409);
    }

    $orderId = (int)$item['order_id'];
    if ($quantity === 0) {
        $pdo->prepare('DELETE FROM order_items WHERE id = ?')->execute([$itemId]);
    } else {
        $unitPrice = (float)$item['unit_price'];
        $subtotal = round($unitPrice * $quantity, 2);
        $pdo->prepare('UPDATE order_items SET quantity = ?, subtotal = ? WHERE id = ?')
            ->execute([$quantity, $subtotal, $itemId]);
    }

    $remainStmt = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(subtotal), 0) AS total FROM order_items WHERE order_id = ?');
    $remainStmt->execute([$orderId]);
    $agg = $remainStmt->fetch();
    $remaining = (int)$agg['cnt'];
    $newTotal = round((float)$agg['total'], 2);

    if ($remaining === 0) {
        $pdo->prepare("UPDATE orders SET total_amount = 0, status = 'CANCELLED' WHERE id = ?")->execute([$orderId]);
        $msg = staffT('បានលុបមុខទំនិញចុងក្រោយ និងបោះបង់ Order');
    } else {
        $pdo->prepare('UPDATE orders SET total_amount = ? WHERE id = ?')->execute([$newTotal, $orderId]);
        $msg = $quantity === 0 ? staffT('បានដកមុខទំនិញចេញពី Order') : staffT('បានកែចំនួនមុខទំនិញរួចរាល់');
    }

    $pdo->commit();
    $itemLabel = trim((string)($item['item_name_km'] ?: $item['item_name_en'] ?: 'Item'));
    $oldQty = (int)$item['quantity'];
    if ($remaining === 0) {
        $actionLabel = 'លុបមុខទំនិញចុងក្រោយ & បោះបង់ Order · VOIDED';
        $detailLine = 'ដក ' . $itemLabel . ' (' . $oldQty . '× → 0) · បោះបង់ Order ទាំងមូល';
    } elseif ($quantity === 0) {
        $actionLabel = 'ដកមុខទំនិញចេញពី Order · VOID ITEM';
        $detailLine = 'ដក ' . $itemLabel . ' (' . $oldQty . '× → 0)';
    } else {
        $actionLabel = 'កែចំនួនមុខទំនិញ · EDIT ITEM';
        $detailLine = $itemLabel . ' (' . $oldQty . '× → ' . $quantity . '×)';
    }
    auditLog($pdo, 'VOID_EDIT', (string)$item['order_code'], 'Table ' . $item['table_code'] . ': ' . $detailLine . ' (New total $' . number_format($newTotal, 2) . ')');
    telegramNotifyCancelOrVoid(
        $pdo,
        (string)$item['table_code'],
        (string)$item['order_code'],
        $actionLabel,
        $detailLine,
        $newTotal,
        (string)($_SESSION['admin_name'] ?? 'Staff')
    );
    jsonResponse([
        'success'   => true,
        'order_id'  => $orderId,
        'total'     => $newTotal,
        'cancelled' => $remaining === 0,
        'message'   => $msg,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    jsonResponse(['success' => false, 'message' => staffT('មិនអាចកែមុខទំនិញបានទេ')], 500);
}
