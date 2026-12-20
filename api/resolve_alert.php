<?php
/**
 * POST /api/resolve_alert.php
 * បុគ្គលិកបិទ Alert ពេលទៅជួយភ្ញៀវរួចរាល់
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
requireServiceAuth(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

verifyCsrf(true);
$input = getJsonInput();
$alertId = filter_var($input['alert_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);

if ($alertId <= 0) {
    jsonResponse(['success' => false, 'message' => staffT('Alert ID មិនត្រឹមត្រូវ')], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare('UPDATE service_alerts SET status = "RESOLVED", resolved_at = NOW() WHERE id = ? AND status = "OPEN"');
$stmt->execute([$alertId]);
if ($stmt->rowCount() === 0) {
    $check = $pdo->prepare('SELECT id FROM service_alerts WHERE id = ?');
    $check->execute([$alertId]);
    if (!$check->fetchColumn()) jsonResponse(['success' => false, 'message' => 'Alert not found'], 404);
}

jsonResponse([
    'success' => true,
    'message' => staffT('បានដោះស្រាយ Alert រួចរាល់'),
]);
