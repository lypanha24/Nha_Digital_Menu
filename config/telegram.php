<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.php';

function ensureTelegramSettingsTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS telegram_settings (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            bot_token VARCHAR(200) NOT NULL DEFAULT "",
            chat_id VARCHAR(100) NOT NULL DEFAULT "",
            notify_orders TINYINT(1) NOT NULL DEFAULT 1,
            notify_alerts TINYINT(1) NOT NULL DEFAULT 1,
            notify_payments TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec('INSERT IGNORE INTO telegram_settings (id) VALUES (1)');
}

function telegramSettings(?PDO $pdo = null): array
{
    $defaults = [
        'enabled'         => 0,
        'bot_token'       => '',
        'chat_id'         => '',
        'notify_orders'   => 1,
        'notify_alerts'   => 1,
        'notify_payments' => 1,
    ];
    try {
        $db = $pdo ?? getDB();
        ensureTelegramSettingsTable($db);
        $row = $db->query('SELECT enabled, bot_token, chat_id, notify_orders, notify_alerts, notify_payments FROM telegram_settings WHERE id = 1')->fetch();
        if (is_array($row)) {
            return [
                'enabled'         => (int)$row['enabled'],
                'bot_token'       => (string)$row['bot_token'],
                'chat_id'         => (string)$row['chat_id'],
                'notify_orders'   => (int)$row['notify_orders'],
                'notify_alerts'   => (int)$row['notify_alerts'],
                'notify_payments' => (int)$row['notify_payments'],
            ];
        }
    } catch (Throwable $e) {
        error_log('Telegram settings read failed: ' . $e->getMessage());
    }
    return $defaults;
}

function tgEsc(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function tgFormatKhr(float $usd, int $rate): string
{
    $riel = (int)round($usd * max(1, $rate));
    return number_format($riel) . ' ៛';
}

function telegramSendMessage(string $htmlText, ?string $token = null, ?string $chatId = null, ?PDO $pdo = null): array
{
    if ($token === null || $chatId === null) {
        $cfg = telegramSettings($pdo);
        if ($token === null) $token = $cfg['bot_token'];
        if ($chatId === null) $chatId = $cfg['chat_id'];
    }
    $token = trim((string)$token);
    $chatId = trim((string)$chatId);

    if ($token === '' || $chatId === '') {
        return ['ok' => false, 'error' => 'Missing Bot Token or Chat ID'];
    }
    if (!preg_match('/^[0-9]{5,20}:[A-Za-z0-9_-]{20,120}$/', $token)) {
        return ['ok' => false, 'error' => 'Invalid Bot Token format'];
    }

    $url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/sendMessage';
    $payload = [
        'chat_id'                  => $chatId,
        'text'                     => $htmlText,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => true,
    ];

    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $curlOpts = [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT        => 4,
            ];
            $caInfo = (string)ini_get('curl.cainfo');
            if (defined('CURLSSLOPT_NATIVE_CA') && ($caInfo === '' || !is_file($caInfo))) {
                $curlOpts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
            }
            curl_setopt_array($ch, $curlOpts);
            $raw = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw === false) {
                return ['ok' => false, 'error' => $curlErr ?: 'cURL request failed'];
            }
            $data = json_decode($raw, true);
            if ($httpCode >= 200 && $httpCode < 300 && !empty($data['ok'])) {
                return ['ok' => true, 'error' => ''];
            }
            $desc = is_array($data) && !empty($data['description']) ? (string)$data['description'] : ('HTTP ' . $httpCode);
            return ['ok' => false, 'error' => $desc];
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\n",
                'content'       => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'timeout'       => 4,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return ['ok' => false, 'error' => 'Unable to reach api.telegram.org'];
        }
        $data = json_decode($raw, true);
        if (!empty($data['ok'])) {
            return ['ok' => true, 'error' => ''];
        }
        return ['ok' => false, 'error' => (string)($data['description'] ?? 'Telegram API error')];
    } catch (Throwable $e) {
        error_log('Telegram send error: ' . $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function telegramNotifyOrder(
    PDO $pdo,
    string $orderCode,
    string $tableCode,
    array $items,
    float $totalAmount,
    string $customerNote = '',
    bool $byStaff = false
): void {
    try {
        $cfg = telegramSettings($pdo);
        if (!$cfg['enabled'] || !$cfg['notify_orders'] || $cfg['bot_token'] === '' || $cfg['chat_id'] === '') {
            return;
        }
        $rate = shopExchangeRate($pdo);
        $source = $byStaff ? ' (Staff)' : ' (QR)';
        $lines = [
            '🛎 <b>កម្ម៉ង់ថ្មី · NEW ORDER' . $source . '</b>',
            '🏪 <b>' . tgEsc(shopName()) . '</b>',
            '🪑 តុ: <b>' . tgEsc($tableCode) . '</b>  |  🧾 <code>' . tgEsc($orderCode) . '</code>',
            '───────────────',
        ];
        foreach ($items as $it) {
            $name = trim((string)($it['item_name_km'] ?: $it['item_name_en'] ?: 'Item'));
            $qty = (int)($it['quantity'] ?? 1);
            $sub = number_format((float)($it['subtotal'] ?? 0), 2);
            $lines[] = '• <b>' . $qty . '×</b> ' . tgEsc($name) . ' — $' . $sub;
            $opts = [];
            if (!empty($it['options_json']) && is_string($it['options_json'])) {
                $decoded = json_decode($it['options_json'], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $o) {
                        $label = trim((string)($o['name_km'] ?? $o['name_en'] ?? ''));
                        if ($label !== '') $opts[] = $label;
                    }
                }
            }
            if ($opts) {
                $lines[] = '   └ <i>' . tgEsc(implode(' · ', $opts)) . '</i>';
            }
            if (!empty($it['item_note'])) {
                $lines[] = '   └ 📝 <i>' . tgEsc((string)$it['item_note']) . '</i>';
            }
        }
        if ($customerNote !== '') {
            $lines[] = '📝 កំណត់ចំណាំ: <i>' . tgEsc($customerNote) . '</i>';
        }
        $lines[] = '───────────────';
        $lines[] = '💰 សរុប: <b>$' . number_format($totalAmount, 2) . '</b> (' . tgFormatKhr($totalAmount, $rate) . ')';
        $lines[] = '🕒 ' . date('H:i:s');

        $res = telegramSendMessage(implode("\n", $lines), $cfg['bot_token'], $cfg['chat_id'], $pdo);
        if (!$res['ok']) error_log('Telegram order notify failed: ' . $res['error']);
    } catch (Throwable $e) {
        error_log('Telegram order notify exception: ' . $e->getMessage());
    }
}

function telegramNotifyAlert(PDO $pdo, string $tableCode, string $alertType, string $message): void
{
    try {
        $cfg = telegramSettings($pdo);
        if (!$cfg['enabled'] || !$cfg['notify_alerts'] || $cfg['bot_token'] === '' || $cfg['chat_id'] === '') {
            return;
        }
        $typeMap = [
            'CALL_STAFF'   => '🙋 ហៅបុគ្គលិក (Call Staff)',
            'REQUEST_BILL' => '💵 សុំគិតលុយ (Request Bill)',
            'WATER'        => '💧 សុំទឹកផឹក (Water)',
            'OTHER'        => '💬 សំណើផ្សេងៗ (Other)',
        ];
        $typeLabel = $typeMap[$alertType] ?? $alertType;
        $text = implode("\n", [
            '🔔 <b>សំណើពីភ្ញៀវ · GUEST ALERT</b>',
            '🏪 <b>' . tgEsc(shopName()) . '</b>',
            '🪑 តុ: <b>' . tgEsc($tableCode) . '</b>',
            '📌 ' . tgEsc($typeLabel),
            '💬 ' . tgEsc($message),
            '🕒 ' . date('H:i:s'),
        ]);
        $res = telegramSendMessage($text, $cfg['bot_token'], $cfg['chat_id'], $pdo);
        if (!$res['ok']) error_log('Telegram alert notify failed: ' . $res['error']);
    } catch (Throwable $e) {
        error_log('Telegram alert notify exception: ' . $e->getMessage());
    }
}

function telegramNotifyPayment(
    PDO $pdo,
    string $receiptCode,
    string $tableCode,
    int $netCents,
    int $discountCents,
    string $method,
    string $currency,
    int $rate,
    string $cashierName
): void {
    try {
        $cfg = telegramSettings($pdo);
        if (!$cfg['enabled'] || !$cfg['notify_payments'] || $cfg['bot_token'] === '' || $cfg['chat_id'] === '') {
            return;
        }
        $netUsd = $netCents / 100;
        $lines = [
            '💵 <b>ទូទាត់រួចរាល់ · PAYMENT RECEIVED</b>',
            '🏪 <b>' . tgEsc(shopName()) . '</b>',
            '🪑 តុ: <b>' . tgEsc($tableCode) . '</b>  |  🧾 <code>' . tgEsc($receiptCode) . '</code>',
            '💳 វិធី: <b>' . tgEsc($method . ' (' . $currency . ')') . '</b>  |  👤 ' . tgEsc($cashierName),
        ];
        if ($discountCents > 0) {
            $lines[] = '🏷 បញ្ចុះតម្លៃ: -$' . number_format($discountCents / 100, 2);
        }
        $lines[] = '💰 ទឹកប្រាក់សុទ្ធ: <b>$' . number_format($netUsd, 2) . '</b> (' . tgFormatKhr($netUsd, $rate) . ')';
        $lines[] = '🕒 ' . date('H:i:s');

        $res = telegramSendMessage(implode("\n", $lines), $cfg['bot_token'], $cfg['chat_id'], $pdo);
        if (!$res['ok']) error_log('Telegram payment notify failed: ' . $res['error']);
    } catch (Throwable $e) {
        error_log('Telegram payment notify exception: ' . $e->getMessage());
    }
}
