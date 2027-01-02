<?php
/**
 * POST /api/send_telegram_report.php
 * Sends Daily, Monthly, or Custom Range Sales Report to the Owner/Report Telegram Group.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/telegram.php';

requireAdminAuth(true);
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}
verifyCsrf(true);

function isValidIsoDate(string $d): bool
{
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $d)) return false;
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

$input = getJsonInput();
$period = is_string($input['period'] ?? null) ? $input['period'] : 'day';
$pdo = getDB();
$today = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();

if ($period === 'month') {
    $month = is_string($input['month'] ?? null) ? trim($input['month']) : substr($today, 0, 7);
    if (!preg_match('/^[0-9]{4}-[0-9]{2}$/D', $month) || !isValidIsoDate($month . '-01')) {
        jsonResponse(['success' => false, 'message' => staffT('ទម្រង់ខែមិនត្រឹមត្រូវទេ។')], 400);
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
    $fromDate = $dt->format('Y-m-d');
    $endExclusive = $dt->modify('+1 month')->format('Y-m-d');
    $res = telegramSendSalesReport($pdo, $month, $fromDate, $endExclusive, true);
} elseif ($period === 'range') {
    $from = is_string($input['from'] ?? null) ? trim($input['from']) : $today;
    $to = is_string($input['to'] ?? null) ? trim($input['to']) : $today;
    if (!isValidIsoDate($from) || !isValidIsoDate($to) || $from > $to) {
        jsonResponse(['success' => false, 'message' => staffT('ទម្រង់ថ្ងៃខែមិនត្រឹមត្រូវទេ។')], 400);
    }
    $endExclusive = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
    $label = $from === $to ? $from : ($from . ' → ' . $to);
    $res = telegramSendSalesReport($pdo, $label, $from, $endExclusive, $from !== $to);
} else {
    $date = is_string($input['date'] ?? null) ? trim($input['date']) : $today;
    if (!isValidIsoDate($date)) {
        jsonResponse(['success' => false, 'message' => staffT('ទម្រង់ថ្ងៃខែមិនត្រឹមត្រូវទេ។')], 400);
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $fromDate = $dt->format('Y-m-d');
    $endExclusive = $dt->modify('+1 day')->format('Y-m-d');
    $res = telegramSendSalesReport($pdo, $date, $fromDate, $endExclusive, false);
}

if (!$res['ok']) {
    jsonResponse([
        'success' => false,
        'message' => staffT('ផ្ញើសារ Telegram មិនជោគជ័យ៖ ') . $res['error'],
    ], 400);
}

jsonResponse([
    'success' => true,
    'message' => staffT('បានផ្ញើរបាយការណ៍លក់ទៅ Group Telegram ថៅកែរួចរាល់!'),
]);
