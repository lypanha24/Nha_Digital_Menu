<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.php';

function telegramEventCatalog(): array
{
    return [
        'new_order'      => ['icon' => '🛎', 'label' => 'កម្ម៉ង់ថ្មី (New Order)'],
        'call_staff'     => ['icon' => '🙋', 'label' => 'ហៅបុគ្គលិក / សុំទឹក'],
        'request_bill'   => ['icon' => '🧾', 'label' => 'ភ្ញៀវសុំគិតលុយ'],
        'cancel_void'    => ['icon' => '🚫', 'label' => 'លុប / បោះបង់ / កែ Order'],
        'move_table'     => ['icon' => '⇄', 'label' => 'ប្ដូរតុ / បូកតុ (Move Table)'],
        'payment'        => ['icon' => '💵', 'label' => 'ការទូទាត់ Cashier'],
        'sales_report'   => ['icon' => '📊', 'label' => 'របាយការណ៍លក់ (Report)'],
        'security_login' => ['icon' => '🔐', 'label' => 'ចូលប្រព័ន្ធ / វាយ Password ខុស (Security)'],
    ];
}

function telegramSanitizeEvents($events): array
{
    $allowed = array_keys(telegramEventCatalog());
    if (!is_array($events)) return [];
    $out = [];
    foreach ($events as $ev) {
        if (is_string($ev) && in_array($ev, $allowed, true) && !in_array($ev, $out, true)) {
            $out[] = $ev;
        }
    }
    return $out;
}

function ensureTelegramSettingsTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS telegram_settings (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            bot_token VARCHAR(200) NOT NULL DEFAULT "",
            chat_id VARCHAR(100) NOT NULL DEFAULT "",
            report_chat_id VARCHAR(100) NOT NULL DEFAULT "",
            notify_orders TINYINT(1) NOT NULL DEFAULT 1,
            notify_alerts TINYINT(1) NOT NULL DEFAULT 1,
            notify_payments TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $hasReportCol = (bool)$pdo->query("SHOW COLUMNS FROM telegram_settings LIKE 'report_chat_id'")->fetchColumn();
    if (!$hasReportCol) {
        $pdo->exec('ALTER TABLE telegram_settings ADD COLUMN report_chat_id VARCHAR(100) NOT NULL DEFAULT "" AFTER chat_id');
    }
    $hasOrdersEn = (bool)$pdo->query("SHOW COLUMNS FROM telegram_settings LIKE 'orders_enabled'")->fetchColumn();
    if (!$hasOrdersEn) {
        $pdo->exec('ALTER TABLE telegram_settings ADD COLUMN orders_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER enabled');
        $pdo->exec('UPDATE telegram_settings SET orders_enabled = enabled');
    }
    $hasReportEn = (bool)$pdo->query("SHOW COLUMNS FROM telegram_settings LIKE 'report_enabled'")->fetchColumn();
    if (!$hasReportEn) {
        $pdo->exec('ALTER TABLE telegram_settings ADD COLUMN report_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER orders_enabled');
        $pdo->exec('UPDATE telegram_settings SET report_enabled = enabled');
    }
    $hasOrdersEv = (bool)$pdo->query("SHOW COLUMNS FROM telegram_settings LIKE 'orders_events'")->fetchColumn();
    if (!$hasOrdersEv) {
        $pdo->exec('ALTER TABLE telegram_settings ADD COLUMN orders_events TEXT NULL AFTER report_chat_id');
    }
    $hasReportEv = (bool)$pdo->query("SHOW COLUMNS FROM telegram_settings LIKE 'report_events'")->fetchColumn();
    if (!$hasReportEv) {
        $pdo->exec('ALTER TABLE telegram_settings ADD COLUMN report_events TEXT NULL AFTER orders_events');
    }
    $hasAutoTime = (bool)$pdo->query("SHOW COLUMNS FROM telegram_settings LIKE 'auto_report_time'")->fetchColumn();
    if (!$hasAutoTime) {
        $pdo->exec('ALTER TABLE telegram_settings ADD COLUMN auto_report_time VARCHAR(5) NOT NULL DEFAULT "" AFTER report_events');
    }
    $hasLastAuto = (bool)$pdo->query("SHOW COLUMNS FROM telegram_settings LIKE 'last_auto_report_date'")->fetchColumn();
    if (!$hasLastAuto) {
        $pdo->exec('ALTER TABLE telegram_settings ADD COLUMN last_auto_report_date DATE NULL DEFAULT NULL AFTER auto_report_time');
    }
    $pdo->exec('INSERT IGNORE INTO telegram_settings (id) VALUES (1)');
}

function telegramDecodeEvents(?string $json, array $fallback): array
{
    if ($json === null || trim($json) === '') return $fallback;
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) return $fallback;
    return telegramSanitizeEvents($decoded);
}

function telegramSettings(?PDO $pdo = null): array
{
    $defaultOrdersEvents = ['new_order', 'call_staff', 'request_bill', 'cancel_void', 'move_table'];
    $defaultReportEvents = ['payment', 'cancel_void', 'move_table', 'sales_report', 'security_login'];
    $defaults = [
        'enabled'         => 0,
        'orders_enabled'  => 0,
        'report_enabled'  => 0,
        'bot_token'       => '',
        'chat_id'         => '',
        'report_chat_id'  => '',
        'orders_events'         => $defaultOrdersEvents,
        'report_events'         => $defaultReportEvents,
        'auto_report_time'      => '',
        'last_auto_report_date' => null,
        'notify_orders'         => 1,
        'notify_alerts'         => 1,
        'notify_payments'       => 1,
    ];
    try {
        $db = $pdo ?? getDB();
        ensureTelegramSettingsTable($db);
        $row = $db->query(
            'SELECT enabled, orders_enabled, report_enabled, bot_token, chat_id, report_chat_id,
                    orders_events, report_events, auto_report_time, last_auto_report_date,
                    notify_orders, notify_alerts, notify_payments
             FROM telegram_settings WHERE id = 1'
        )->fetch();
        if (is_array($row)) {
            $ordersEn = (int)($row['orders_enabled'] ?? $row['enabled'] ?? 0);
            $reportEn = (int)($row['report_enabled'] ?? $row['enabled'] ?? 0);
            $legacyOrders = [];
            if ((int)$row['notify_orders']) $legacyOrders[] = 'new_order';
            if ((int)$row['notify_alerts']) {
                $legacyOrders[] = 'call_staff';
                $legacyOrders[] = 'request_bill';
            }
            $legacyOrders[] = 'cancel_void';
            $legacyOrders[] = 'move_table';
            $legacyReport = [];
            if ((int)$row['notify_payments']) $legacyReport[] = 'payment';
            $legacyReport[] = 'cancel_void';
            $legacyReport[] = 'move_table';
            $legacyReport[] = 'sales_report';
            $legacyReport[] = 'security_login';

            return [
                'enabled'               => ($ordersEn || $reportEn) ? 1 : 0,
                'orders_enabled'        => $ordersEn,
                'report_enabled'        => $reportEn,
                'bot_token'             => (string)$row['bot_token'],
                'chat_id'               => (string)$row['chat_id'],
                'report_chat_id'        => (string)($row['report_chat_id'] ?? ''),
                'orders_events'         => telegramDecodeEvents($row['orders_events'] ?? null, $legacyOrders),
                'report_events'         => telegramDecodeEvents($row['report_events'] ?? null, $legacyReport),
                'auto_report_time'      => (string)($row['auto_report_time'] ?? ''),
                'last_auto_report_date' => $row['last_auto_report_date'] ?? null,
                'notify_orders'         => (int)$row['notify_orders'],
                'notify_alerts'         => (int)$row['notify_alerts'],
                'notify_payments'       => (int)$row['notify_payments'],
            ];
        }
    } catch (Throwable $e) {
        error_log('Telegram settings read failed: ' . $e->getMessage());
    }
    return $defaults;
}

function telegramTargetChats(array $cfg, string $eventKey): array
{
    if (($cfg['bot_token'] ?? '') === '') return [];
    $targets = [];
    if (!empty($cfg['orders_enabled']) && ($cfg['chat_id'] ?? '') !== '' && in_array($eventKey, $cfg['orders_events'] ?? [], true)) {
        $targets[] = $cfg['chat_id'];
    }
    $reportChat = ($cfg['report_chat_id'] ?? '') !== '' ? $cfg['report_chat_id'] : ($cfg['chat_id'] ?? '');
    if (!empty($cfg['report_enabled']) && $reportChat !== '' && in_array($eventKey, $cfg['report_events'] ?? [], true)) {
        $targets[] = $reportChat;
    }
    return array_values(array_unique($targets));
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
        $targets = telegramTargetChats($cfg, 'new_order');
        if (!$targets) return;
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

        $text = implode("\n", $lines);
        foreach ($targets as $chatId) {
            $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
            if (!$res['ok']) error_log('Telegram order notify failed: ' . $res['error']);
        }
    } catch (Throwable $e) {
        error_log('Telegram order notify exception: ' . $e->getMessage());
    }
}

function telegramNotifyAlert(PDO $pdo, string $tableCode, string $alertType, string $message): void
{
    try {
        $cfg = telegramSettings($pdo);
        $eventKey = $alertType === 'REQUEST_BILL' ? 'request_bill' : 'call_staff';
        $targets = telegramTargetChats($cfg, $eventKey);
        if (!$targets) return;
        $typeMap = [
            'CALL_STAFF'   => '🙋 ហៅបុគ្គលិក (Call Staff)',
            'REQUEST_BILL' => '🧾 សុំគិតលុយ (Request Bill)',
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
        foreach ($targets as $chatId) {
            $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
            if (!$res['ok']) error_log('Telegram alert notify failed: ' . $res['error']);
        }
    } catch (Throwable $e) {
        error_log('Telegram alert notify exception: ' . $e->getMessage());
    }
}

function telegramNotifyCancelOrVoid(
    PDO $pdo,
    string $tableCode,
    string $orderCode,
    string $actionLabel,
    string $detailLine,
    float $newTotal,
    string $staffName
): void {
    try {
        $cfg = telegramSettings($pdo);
        $targets = telegramTargetChats($cfg, 'cancel_void');
        if (!$targets) return;
        $rate = shopExchangeRate($pdo);
        $lines = [
            '🚫 <b>' . tgEsc($actionLabel) . '</b>',
            '🏪 <b>' . tgEsc(shopName()) . '</b>',
            '🪑 តុ: <b>' . tgEsc($tableCode) . '</b>  |  🧾 <code>' . tgEsc($orderCode) . '</code>',
            '📌 ' . tgEsc($detailLine),
            '👤 ដោយបុគ្គលិក: <b>' . tgEsc($staffName) . '</b>',
            '💰 ទឹកប្រាក់ថ្មី: <b>$' . number_format($newTotal, 2) . '</b> (' . tgFormatKhr($newTotal, $rate) . ')',
            '🕒 ' . date('H:i:s'),
        ];
        $text = implode("\n", $lines);
        foreach ($targets as $chatId) {
            $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
            if (!$res['ok']) error_log('Telegram cancel/void notify failed: ' . $res['error']);
        }
    } catch (Throwable $e) {
        error_log('Telegram cancel/void notify exception: ' . $e->getMessage());
    }
}

function telegramNotifyMoveTable(
    PDO $pdo,
    string $fromCode,
    string $toCode,
    array $orderCodes,
    float $movedTotal,
    int $movedAlerts,
    string $staffName,
    bool $merged = false
): void {
    try {
        $cfg = telegramSettings($pdo);
        $targets = telegramTargetChats($cfg, 'move_table');
        if (!$targets) return;
        $rate = shopExchangeRate($pdo);
        $title = $merged
            ? '⇄ <b>បូកតុចូលគ្នា · TABLE MERGED</b>'
            : '⇄ <b>ផ្លាស់ប្ដូរតុ · TABLE MOVED</b>';
        $lines = [
            $title,
            '🏪 <b>' . tgEsc(shopName()) . '</b>',
            '🪑 តុ: <b>' . tgEsc($fromCode) . ' → ' . tgEsc($toCode) . '</b>',
            '👤 ដោយបុគ្គលិក: <b>' . tgEsc($staffName) . '</b>',
        ];
        if ($orderCodes) {
            $shown = array_slice($orderCodes, 0, 5);
            $extra = count($orderCodes) > 5 ? (' +' . (count($orderCodes) - 5)) : '';
            $lines[] = '🧾 Order (' . count($orderCodes) . '): <code>' . tgEsc(implode(', ', $shown) . $extra) . '</code>';
            $lines[] = '💰 ទឹកប្រាក់រំកិល: <b>$' . number_format($movedTotal, 2) . '</b> (' . tgFormatKhr($movedTotal, $rate) . ')';
        } else {
            $lines[] = '🧾 Order: 0 (រំកិលតែស្ថានភាពតុ)';
        }
        if ($movedAlerts > 0) {
            $lines[] = '🔔 សំណើភ្ញៀវរំកិល: ' . $movedAlerts;
        }
        $lines[] = '🕒 ' . date('H:i:s');

        $text = implode("\n", $lines);
        foreach ($targets as $chatId) {
            $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
            if (!$res['ok']) error_log('Telegram move table notify failed: ' . $res['error']);
        }
    } catch (Throwable $e) {
        error_log('Telegram move table notify exception: ' . $e->getMessage());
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
        $targets = telegramTargetChats($cfg, 'payment');
        if (!$targets) return;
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

        $text = implode("\n", $lines);
        foreach ($targets as $chatId) {
            $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
            if (!$res['ok']) error_log('Telegram payment notify failed: ' . $res['error']);
        }
    } catch (Throwable $e) {
        error_log('Telegram payment notify exception: ' . $e->getMessage());
    }
}

function telegramSendSalesReport(
    PDO $pdo,
    string $periodLabel,
    string $fromDate,
    string $endExclusive,
    bool $isMonthly = false
): array {
    require_once __DIR__ . '/payment.php';
    $cfg = telegramSettings($pdo);
    $targets = telegramTargetChats($cfg, 'sales_report');
    if (!$targets && $cfg['bot_token'] !== '') {
        $fallback = $cfg['report_chat_id'] !== '' ? $cfg['report_chat_id'] : $cfg['chat_id'];
        if ($fallback !== '') $targets = [$fallback];
    }
    if ($cfg['bot_token'] === '' || !$targets) {
        return ['ok' => false, 'error' => 'Missing Bot Token or Report Chat ID'];
    }

    $summary = salesSummary($pdo, $fromDate, $endExclusive);
    $rate = shopExchangeRate($pdo);

    $topStmt = $pdo->prepare(
        "SELECT i.item_name_km, i.item_name_en, SUM(i.quantity) AS qty, SUM(i.subtotal) AS gross
         FROM order_items i
         JOIN orders o ON o.id = i.order_id
         WHERE o.status = 'PAID' AND o.paid_at >= ? AND o.paid_at < ?
         GROUP BY i.item_name_km, i.item_name_en
         ORDER BY qty DESC, gross DESC
         LIMIT 5"
    );
    $topStmt->execute([$fromDate, $endExclusive]);
    $topItems = $topStmt->fetchAll();

    $netUsd = $summary['net'] / 100;
    $grossUsd = $summary['gross'] / 100;
    $discUsd = $summary['discount'] / 100;
    $cashUsd = $summary['cash'] / 100;
    $khqrUsd = $summary['khqr'] / 100;
    $usdRec = $summary['usd'] / 100;
    $khrRec = (int)$summary['khr'];

    $title = $isMonthly
        ? '📅 <b>របាយការណ៍លក់ប្រចាំខែ · MONTHLY REPORT</b>'
        : '📊 <b>របាយការណ៍លក់ប្រចាំថ្ងៃ · DAILY REPORT</b>';

    $lines = [
        $title,
        '🏪 <b>' . tgEsc(shopName()) . '</b>',
        '🗓 រយៈពេល: <b>' . tgEsc($periodLabel) . '</b>',
        '───────────────',
        '💰 ចំណូលសុទ្ធ: <b>$' . number_format($netUsd, 2) . '</b> (' . tgFormatKhr($netUsd, $rate) . ')',
        '🧾 លក់សរុបដើម: $' . number_format($grossUsd, 2) . '  |  🏷 បញ្ចុះតម្លៃ: -$' . number_format($discUsd, 2),
        '📄 វិក្កយបត្រ Cashier: <b>' . (int)$summary['receipts'] . '</b>'
            . ((int)$summary['legacy_orders'] > 0 ? (' (+' . (int)$summary['legacy_orders'] . ' ចាស់)') : ''),
        '───────────────',
        '💵 សាច់ប្រាក់ (Cash): <b>$' . number_format($cashUsd, 2) . '</b>',
        '📲 KHQR: <b>$' . number_format($khqrUsd, 2) . '</b>',
        '💱 ទទួលផ្ទាល់: $' . number_format($usdRec, 2) . '  |  ' . number_format($khrRec) . ' ៛',
    ];

    if ($topItems) {
        $lines[] = '───────────────';
        $lines[] = '🏆 <b>មុខទំនិញលក់ដាច់ Top ' . count($topItems) . ':</b>';
        foreach ($topItems as $idx => $it) {
            $name = trim((string)($it['item_name_km'] ?: $it['item_name_en'] ?: 'Item'));
            $lines[] = ($idx + 1) . '. ' . tgEsc($name) . ' — <b>' . (int)$it['qty'] . '×</b> ($' . number_format((float)$it['gross'], 2) . ')';
        }
    }

    $lines[] = '───────────────';
    $lines[] = '🕒 ផ្ញើនៅម៉ោង ' . date('Y-m-d H:i:s');

    $text = implode("\n", $lines);
    $lastErr = '';
    $anyOk = false;
    foreach ($targets as $chatId) {
        $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
        if ($res['ok']) $anyOk = true;
        else $lastErr = $res['error'];
    }
    return $anyOk ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => $lastErr ?: 'Telegram send failed'];
}

function tgClientInfo(): array
{
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1' || $ip === '127.0.0.1') {
        $ip = '127.0.0.1 (Local)';
    }
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $os = 'Unknown OS';
    if (stripos($ua, 'Windows') !== false) $os = 'Windows';
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iOS';
    elseif (stripos($ua, 'Android') !== false) $os = 'Android';
    elseif (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS') !== false) $os = 'macOS';
    elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

    $browser = 'Browser';
    if (stripos($ua, 'Edg/') !== false || stripos($ua, 'EdgA') !== false) $browser = 'Edge / Desktop App';
    elseif (stripos($ua, 'Chrome/') !== false) $browser = 'Chrome';
    elseif (stripos($ua, 'Firefox/') !== false) $browser = 'Firefox';
    elseif (stripos($ua, 'Safari/') !== false) $browser = 'Safari';
    elseif ($ua === '') $browser = 'CLI / Script';

    return ['ip' => $ip, 'device' => $os . ' · ' . $browser];
}

function telegramNotifyLogin(
    PDO $pdo,
    string $username,
    bool $success,
    string $fullName = '',
    string $role = '',
    int $failCount = 0
): void {
    try {
        $cfg = telegramSettings($pdo);
        $targets = telegramTargetChats($cfg, 'security_login');
        if (!$targets) return;
        $client = tgClientInfo();
        $safeUser = mb_substr($username !== '' ? $username : '(empty)', 0, 60);

        if ($success) {
            $roleTag = $role === 'owner' ? 'Owner / ម្ចាស់ហាង' : 'Staff / បុគ្គលិក';
            $lines = [
                '🔐 <b>ចូលប្រព័ន្ធជោគជ័យ · LOGIN SUCCESS</b>',
                '🏪 <b>' . tgEsc(shopName()) . '</b>',
                '👤 គណនី: <b>' . tgEsc($fullName !== '' ? ($fullName . ' (@' . $safeUser . ')') : $safeUser) . '</b>',
                '🛡 តួនាទី: <b>' . tgEsc($roleTag) . '</b>',
                '🌐 IP: <code>' . tgEsc($client['ip']) . '</code>  |  💻 ' . tgEsc($client['device']),
                '🕒 ' . date('Y-m-d H:i:s'),
            ];
        } else {
            $header = $failCount >= 3
                ? '🚨 <b>សង្ស័យព្យាយាម Hack! · MULTIPLE FAILED LOGINS (' . $failCount . '×)</b>'
                : '⚠️ <b>វាយពាក្យសម្ងាត់ខុស · FAILED LOGIN (' . max(1, $failCount) . '×)</b>';
            $lines = [
                $header,
                '🏪 <b>' . tgEsc(shopName()) . '</b>',
                '👤 ឈ្មោះគណនីដែលសាកល្បង: <code>' . tgEsc($safeUser) . '</code>',
                '🌐 IP: <code>' . tgEsc($client['ip']) . '</code>  |  💻 ' . tgEsc($client['device']),
                '🕒 ' . date('Y-m-d H:i:s'),
            ];
        }

        $text = implode("\n", $lines);
        foreach ($targets as $chatId) {
            $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
            if (!$res['ok']) error_log('Telegram login notify failed: ' . $res['error']);
        }
    } catch (Throwable $e) {
        error_log('Telegram login notify exception: ' . $e->getMessage());
    }
}

function telegramNotifyPasswordChanged(PDO $pdo, string $fullName, string $role): void
{
    try {
        $cfg = telegramSettings($pdo);
        $targets = telegramTargetChats($cfg, 'security_login');
        if (!$targets) return;
        $client = tgClientInfo();
        $lines = [
            '🔑 <b>មានការប្ដូរពាក្យសម្ងាត់ · PASSWORD CHANGED</b>',
            '🏪 <b>' . tgEsc(shopName()) . '</b>',
            '👤 គណនី: <b>' . tgEsc($fullName) . '</b> (' . tgEsc($role) . ')',
            '🌐 IP: <code>' . tgEsc($client['ip']) . '</code>  |  💻 ' . tgEsc($client['device']),
            '🕒 ' . date('Y-m-d H:i:s'),
        ];
        $text = implode("\n", $lines);
        foreach ($targets as $chatId) {
            $res = telegramSendMessage($text, $cfg['bot_token'], $chatId, $pdo);
            if (!$res['ok']) error_log('Telegram password notify failed: ' . $res['error']);
        }
    } catch (Throwable $e) {
        error_log('Telegram password notify exception: ' . $e->getMessage());
    }
}

function telegramMaybeSendAutoDailyReport(PDO $pdo): void
{
    try {
        $cfg = telegramSettings($pdo);
        $autoTime = trim((string)($cfg['auto_report_time'] ?? ''));
        if ($autoTime === '' || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $autoTime)) return;
        if (!telegramTargetChats($cfg, 'sales_report')) return;

        $today = date('Y-m-d');
        $nowHm = date('H:i');
        if ($nowHm < $autoTime) return;
        if (($cfg['last_auto_report_date'] ?? '') === $today) return;

        // Atomic claim so concurrent live polls never send duplicate reports!
        $claim = $pdo->prepare(
            'UPDATE telegram_settings
             SET last_auto_report_date = ?
             WHERE id = 1 AND (last_auto_report_date IS NULL OR last_auto_report_date < ?)'
        );
        $claim->execute([$today, $today]);
        if ($claim->rowCount() !== 1) return;

        $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
        $res = telegramSendSalesReport($pdo, $today . ' (Auto ' . $autoTime . ')', $today, $tomorrow, false);
        if (!$res['ok']) error_log('Auto daily Telegram report failed: ' . $res['error']);
    } catch (Throwable $e) {
        error_log('Auto daily Telegram report exception: ' . $e->getMessage());
    }
}
