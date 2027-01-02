<?php
/**
 * POST /api/update_order_status.php
 * បុគ្គលិក Service ប្តូរស្ថានភាព Order
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../config/security.php';
requireServiceAuth(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

verifyCsrf(true);
$input = getJsonInput();
$orderId = filter_var($input['order_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$newStatus = is_string($input['status'] ?? null) ? strtoupper(trim($input['status'])) : '';

$allowedStatuses = ['PENDING', 'PREPARING', 'READY', 'SERVED', 'PAID', 'CANCELLED'];
if ($orderId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
    jsonResponse(['success' => false, 'message' => staffT('ទិន្នន័យមិនត្រឹមត្រូវ')], 400);
}

$pdo = getDB();
if ($newStatus === 'PAID') jsonResponse(['success'=>false,'message'=>staffT('សូមប្រើ Cashier ដើម្បីទូទាត់វិក្កយបត្រ។')],409);
$previous = ['PREPARING'=>'PENDING','READY'=>'PREPARING','SERVED'=>'READY','CANCELLED'=>'PENDING'];
if (!isset($previous[$newStatus])) jsonResponse(['success' => false, 'message' => 'Invalid status transition'], 409);
$orderMeta = null;
if ($newStatus === 'CANCELLED') {
    $mStmt = $pdo->prepare('SELECT order_code, table_code, total_amount FROM orders WHERE id = ?');
    $mStmt->execute([$orderId]);
    $orderMeta = $mStmt->fetch() ?: null;
}
$stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ? AND status = ?");
$stmt->execute([$newStatus, $orderId, $previous[$newStatus]]);
$updated = $stmt->rowCount() > 0;
if (!$updated) {
    $check = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
    $check->execute([$orderId]);
    $current = $check->fetchColumn();
    if (!$current) jsonResponse(['success' => false, 'message' => 'Order not found'], 404);
    if ($current !== $newStatus) jsonResponse(['success' => false, 'message' => 'Invalid status transition'], 409);
} elseif ($newStatus === 'CANCELLED' && $orderMeta) {
    auditLog($pdo, 'ORDER_CANCEL', (string)$orderMeta['order_code'], 'Table ' . $orderMeta['table_code'] . ' cancelled ($' . number_format((float)$orderMeta['total_amount'], 2) . ')');
    telegramNotifyCancelOrVoid(
        $pdo,
        (string)$orderMeta['table_code'],
        (string)$orderMeta['order_code'],
        'បោះបង់កម្ម៉ង់ · ORDER CANCELLED',
        'បានបោះបង់ Order ទាំងមូល (តម្លៃដើម $' . number_format((float)$orderMeta['total_amount'], 2) . ')',
        0.0,
        (string)($_SESSION['admin_name'] ?? 'Staff')
    );
}

jsonResponse([
    'success' => true,
    'message' => staffT('បានប្តូរស្ថានភាព Order ទៅជា ') . $newStatus,
]);
