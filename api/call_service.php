<?php
/**
 * POST /api/call_service.php
 * ភ្ញៀវចុចហៅបុគ្គលិក / សុំគិតលុយ / សុំទឹក
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/telegram.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

verifyCsrf(true);
$input = getJsonInput();
if (!is_string($input['table_code'] ?? '') || !is_string($input['alert_type'] ?? '') || !is_string($input['message'] ?? '')) {
    jsonResponse(['success'=>false,'message'=>'Invalid alert data'], 400);
}
$tableCode = trim($input['table_code'] ?? '');
$alertType = strtoupper(trim($input['alert_type'] ?? 'CALL_STAFF'));
$message = trim($input['message'] ?? '');

$allowedTypes = ['CALL_STAFF', 'REQUEST_BILL', 'WATER', 'OTHER'];
if (!in_array($alertType, $allowedTypes, true)) {
    $alertType = 'CALL_STAFF';
}

if ($tableCode === '') {
    jsonResponse(['success' => false, 'message' => 'មិនមានលេខតុ (Table Code)'], 400);
}

$pdo = getDB();
$pdo->beginTransaction();
$table = authorizedCustomerTable($pdo, $tableCode, true);
if (!$table) { $pdo->rollBack(); denyCustomerTable(); }
$tableCode = $table['table_code'];
markTableOccupied($pdo, $tableCode);

// ការពារកុំឱ្យចុចផ្ទួនៗក្នុងរយៈពេល 20 វិនាទី
$recentStmt = $pdo->prepare(
    'SELECT id FROM service_alerts
     WHERE table_code = ? AND alert_type = ? AND status = "OPEN"
       AND created_at >= (NOW() - INTERVAL 20 SECOND)
     LIMIT 1'
);
$recentStmt->execute([$tableCode, $alertType]);
if ($recentStmt->fetch()) {
    $pdo->commit();
    jsonResponse([
        'success' => true,
        'message' => 'សំណើរបស់អ្នកត្រូវបានផ្ញើរួចហើយ បុគ្គលិកកំពុងមកជួយឆាប់ៗនេះ!',
    ]);
}

$defaultMessages = [
    'CALL_STAFF'   => 'ភ្ញៀវត្រូវការជំនួយពីបុគ្គលិក',
    'REQUEST_BILL' => 'ភ្ញៀវសុំគិតលុយ (Request Bill)',
    'WATER'        => 'ភ្ញៀវសុំទឹកផឹកបន្ថែម',
    'OTHER'        => 'សំណើផ្សេងៗពីភ្ញៀវ',
];

$finalMessage = $message !== '' ? mb_substr($message, 0, 250) : $defaultMessages[$alertType];

$stmt = $pdo->prepare(
    'INSERT INTO service_alerts (table_code, alert_type, message, status) VALUES (?, ?, ?, "OPEN")'
);
$stmt->execute([mb_substr($tableCode, 0, 30), $alertType, $finalMessage]);

$alertId = (int)$pdo->lastInsertId();
$pdo->commit();
telegramNotifyAlert($pdo, $tableCode, $alertType, $finalMessage);
jsonResponse([
    'success'  => true,
    'alert_id' => $alertId,
    'message'  => 'បានជូនដំណឹងទៅបុគ្គលិករួចរាល់! សូមរង់ចាំបន្តិច។',
], 201);
