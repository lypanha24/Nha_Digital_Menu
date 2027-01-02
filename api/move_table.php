<?php
/**
 * POST /api/move_table.php
 * Move (or merge) all active orders, open alerts, and occupancy from one table to another.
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
$fromCode = is_string($input['from_table'] ?? null) ? trim($input['from_table']) : '';
$toCode = is_string($input['to_table'] ?? null) ? trim($input['to_table']) : '';

if ($fromCode === '' || $toCode === '' || $fromCode === $toCode) {
    jsonResponse(['success' => false, 'message' => staffT('សូមជ្រើសតុគោលដៅឱ្យត្រឹមត្រូវ')], 400);
}

$pdo = getDB();
try {
    $pdo->beginTransaction();

    // Lock both tables in deterministic ID order to avoid deadlocks.
    $stmt = $pdo->prepare('SELECT id, table_code, is_active, occupied_since FROM dining_tables WHERE table_code IN (?, ?) ORDER BY id ASC FOR UPDATE');
    $stmt->execute([$fromCode, $toCode]);
    $rows = $stmt->fetchAll();

    $byCode = [];
    foreach ($rows as $row) $byCode[$row['table_code']] = $row;

    $from = $byCode[$fromCode] ?? null;
    $to = $byCode[$toCode] ?? null;
    if (!$from || !$to) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => staffT('រកមិនឃើញតុ')], 404);
    }
    if ((int)$to['is_active'] !== 1) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => staffT('តុគោលដៅត្រូវបានបិទ')], 409);
    }

    $toWasBusy = !empty($to['occupied_since']);
    $listStmt = $pdo->prepare(
        "SELECT order_code, total_amount FROM orders WHERE table_code = ? AND status IN ('PENDING', 'PREPARING', 'READY', 'SERVED') ORDER BY id ASC"
    );
    $listStmt->execute([$fromCode]);
    $movingRows = $listStmt->fetchAll();
    $orderCodes = array_map(static fn($r) => (string)$r['order_code'], $movingRows);
    $movedTotal = 0.0;
    foreach ($movingRows as $r) $movedTotal += (float)$r['total_amount'];

    $updOrders = $pdo->prepare(
        "UPDATE orders SET table_code = ? WHERE table_code = ? AND status IN ('PENDING', 'PREPARING', 'READY', 'SERVED')"
    );
    $updOrders->execute([$toCode, $fromCode]);
    $movedOrders = $updOrders->rowCount();

    $updAlerts = $pdo->prepare(
        "UPDATE service_alerts SET table_code = ? WHERE table_code = ? AND status = 'OPEN'"
    );
    $updAlerts->execute([$toCode, $fromCode]);
    $movedAlerts = $updAlerts->rowCount();

    if ($movedOrders === 0 && $movedAlerts === 0 && empty($from['occupied_since'])) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => staffT('តុដើមមិនមានភ្ញៀវ ឬ Order ទេ')], 409);
    }

    $occSince = $from['occupied_since'] ?: date('Y-m-d H:i:s');
    $pdo->prepare('UPDATE dining_tables SET occupied_since = COALESCE(occupied_since, ?) WHERE id = ?')
        ->execute([$occSince, (int)$to['id']]);

    $pdo->prepare('UPDATE dining_tables SET qr_session_version = qr_session_version + 1, occupied_since = NULL WHERE id = ?')
        ->execute([(int)$from['id']]);

    $pdo->commit();
    $codesTag = $orderCodes ? (' [' . implode(', ', array_slice($orderCodes, 0, 5)) . (count($orderCodes) > 5 ? (' +' . (count($orderCodes) - 5)) : '') . ']') : '';
    $modeTag = $toWasBusy ? ' [Merged]' : '';
    $summary = sprintf(
        'Moved %d order(s)%s ($%.2f), %d alert(s)%s',
        $movedOrders,
        $codesTag,
        $movedTotal,
        $movedAlerts,
        $modeTag
    );
    auditLog($pdo, 'MOVE_TABLE', $fromCode . ' -> ' . $toCode, $summary);
    telegramNotifyMoveTable(
        $pdo,
        $fromCode,
        $toCode,
        $orderCodes,
        $movedTotal,
        $movedAlerts,
        (string)($_SESSION['admin_name'] ?? 'Staff'),
        $toWasBusy
    );
    jsonResponse([
        'success'      => true,
        'from_table'   => $fromCode,
        'to_table'     => $toCode,
        'moved_orders' => $movedOrders,
        'moved_alerts' => $movedAlerts,
        'message'      => staffT('បានប្ដូរតុ ') . $fromCode . ' → ' . $toCode,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    jsonResponse(['success' => false, 'message' => staffT('មិនអាចប្ដូរតុបានទេ')], 500);
}
