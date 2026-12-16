<?php
/**
 * POST /api/update_order_status.php
 * បុគ្គលិក Service ប្តូរស្ថានភាព Order
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$input = getJsonInput();
$orderId = (int)($input['order_id'] ?? 0);
$newStatus = strtoupper(trim((string)($input['status'] ?? '')));

$allowedStatuses = ['PENDING', 'PREPARING', 'READY', 'SERVED', 'PAID', 'CANCELLED'];
if ($orderId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
    jsonResponse(['success' => false, 'message' => 'ទិន្នន័យមិនត្រឹមត្រូវ'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
$stmt->execute([$newStatus, $orderId]);

jsonResponse([
    'success' => true,
    'message' => 'បានប្តូរស្ថានភាព Order ទៅជា ' . $newStatus,
]);
