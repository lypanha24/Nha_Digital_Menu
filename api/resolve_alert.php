<?php
/**
 * POST /api/resolve_alert.php
 * បុគ្គលិកបិទ Alert ពេលទៅជួយភ្ញៀវរួចរាល់
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$input = getJsonInput();
$alertId = (int)($input['alert_id'] ?? 0);

if ($alertId <= 0) {
    jsonResponse(['success' => false, 'message' => 'Alert ID មិនត្រឹមត្រូវ'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare('UPDATE service_alerts SET status = "RESOLVED", resolved_at = NOW() WHERE id = ?');
$stmt->execute([$alertId]);

jsonResponse([
    'success' => true,
    'message' => 'បានដោះស្រាយ Alert រួចរាល់',
]);
