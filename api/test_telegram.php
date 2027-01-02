<?php
/**
 * POST /api/test_telegram.php
 * Sends a test notification via Telegram Bot API from Admin Settings.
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

$input = getJsonInput();
$pdo = getDB();
$saved = telegramSettings($pdo);

$token = is_string($input['bot_token'] ?? null) ? trim($input['bot_token']) : '';
$chatId = is_string($input['chat_id'] ?? null) ? trim($input['chat_id']) : '';

if ($token === '') $token = $saved['bot_token'];
if ($chatId === '') $chatId = $saved['chat_id'];

if ($token === '' || $chatId === '') {
    jsonResponse(['success' => false, 'message' => staffT('សូមបញ្ចូល Telegram Bot Token និង Chat ID ជាមុនសិន។')], 400);
}

$msg = implode("\n", [
    '✅ <b>Telegram Bot ភ្ជាប់ជោគជ័យ!</b>',
    '🏪 <b>' . tgEsc(shopName()) . '</b>',
    'ប្រព័ន្ធនឹងផ្ញើដំណឹងស្វ័យប្រវត្តិមកទីនេះពេលមាន Order ថ្មី, សំណើភ្ញៀវ ឬការទូទាត់។',
    '🕒 ' . date('Y-m-d H:i:s'),
]);

$res = telegramSendMessage($msg, $token, $chatId, $pdo);
if (!$res['ok']) {
    jsonResponse([
        'success' => false,
        'message' => staffT('ផ្ញើសារ Telegram មិនជោគជ័យ៖ ') . $res['error'],
    ], 400);
}

jsonResponse([
    'success' => true,
    'message' => staffT('បានផ្ញើសារសាកល្បងទៅ Telegram ជោគជ័យ! សូមពិនិត្យក្នុង Telegram របស់អ្នក។'),
]);
