<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../config/security.php';
requireAdminAuth();
header('Cache-Control: no-store');

$allowedTabs = ['shop', 'branding', 'telegram'];
$activeTab = is_string($_GET['tab'] ?? null) && in_array($_GET['tab'], $allowedTabs, true) ? $_GET['tab'] : 'shop';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $section = is_string($_POST['settings_section'] ?? null) ? $_POST['settings_section'] : 'shop';
    if (in_array($section, $allowedTabs, true)) $activeTab = $section;

    try {
        if ($section === 'telegram') {
            $pdo = getDB();
            ensureTelegramSettingsTable($pdo);
            $currentTg = telegramSettings($pdo);
            $ordersEnabled = isset($_POST['telegram_orders_enabled']) ? 1 : 0;
            $reportEnabled = isset($_POST['telegram_report_enabled']) ? 1 : 0;
            $enabled = ($ordersEnabled || $reportEnabled) ? 1 : 0;
            $clearToken = isset($_POST['telegram_clear_token']);
            $rawToken = is_string($_POST['telegram_bot_token'] ?? null) ? trim($_POST['telegram_bot_token']) : '';
            $chatId = is_string($_POST['telegram_chat_id'] ?? null) ? trim($_POST['telegram_chat_id']) : '';
            $reportChatId = is_string($_POST['telegram_report_chat_id'] ?? null) ? trim($_POST['telegram_report_chat_id']) : '';
            $finalToken = $clearToken ? '' : ($rawToken !== '' ? $rawToken : $currentTg['bot_token']);

            if ($finalToken !== '' && !preg_match('/^[0-9]{5,20}:[A-Za-z0-9_-]{20,120}$/', $finalToken)) {
                throw new DomainException(staffT('ទម្រង់ Telegram Bot Token មិនត្រឹមត្រូវទេ។'));
            }
            if ($chatId !== '' && !preg_match('/^-?[0-9]{4,30}$/', $chatId)) {
                throw new DomainException(staffT('ទម្រង់ Telegram Chat ID មិនត្រឹមត្រូវទេ (ឧ. -1001234567890)។'));
            }
            if ($reportChatId !== '' && !preg_match('/^-?[0-9]{4,30}$/', $reportChatId)) {
                throw new DomainException(staffT('ទម្រង់ Telegram Chat ID មិនត្រឹមត្រូវទេ (ឧ. -1001234567890)។'));
            }
            if ($ordersEnabled === 1 && ($finalToken === '' || $chatId === '')) {
                throw new DomainException(staffT('សូមបញ្ចូល Bot Token និង Orders & Alerts Chat ID ដើម្បីបើក Group បុគ្គលិក។'));
            }
            if ($reportEnabled === 1 && ($finalToken === '' || ($reportChatId === '' && $chatId === ''))) {
                throw new DomainException(staffT('សូមបញ្ចូល Bot Token និង Owner Report Chat ID ដើម្បីបើក Group ថៅកែ។'));
            }

            $ordersEvents = telegramSanitizeEvents($_POST['telegram_orders_events'] ?? []);
            $reportEvents = telegramSanitizeEvents($_POST['telegram_report_events'] ?? []);
            $autoReportTime = is_string($_POST['telegram_auto_report_time'] ?? null) ? trim($_POST['telegram_auto_report_time']) : '';
            if ($autoReportTime !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $autoReportTime)) {
                throw new DomainException(staffT('ទម្រង់ម៉ោងផ្ញើរបាយការណ៍ស្វ័យប្រវត្តិមិនត្រឹមត្រូវទេ។'));
            }
            $notifyOrders = in_array('new_order', $ordersEvents, true) ? 1 : 0;
            $notifyAlerts = (in_array('call_staff', $ordersEvents, true) || in_array('request_bill', $ordersEvents, true)) ? 1 : 0;
            $notifyPayments = in_array('payment', $reportEvents, true) ? 1 : 0;

            $stmt = $pdo->prepare(
                'UPDATE telegram_settings
                 SET enabled = ?, orders_enabled = ?, report_enabled = ?, bot_token = ?, chat_id = ?, report_chat_id = ?,
                     orders_events = ?, report_events = ?, auto_report_time = ?, notify_orders = ?, notify_alerts = ?, notify_payments = ?
                 WHERE id = 1'
            );
            $stmt->execute([
                $enabled, $ordersEnabled, $reportEnabled, $finalToken, $chatId, $reportChatId,
                json_encode($ordersEvents, JSON_UNESCAPED_UNICODE),
                json_encode($reportEvents, JSON_UNESCAPED_UNICODE),
                $autoReportTime,
                $notifyOrders, $notifyAlerts, $notifyPayments
            ]);
            auditLog($pdo, 'SETTINGS', 'Telegram', 'Updated Telegram settings (Group1=' . $ordersEnabled . ', Group2=' . $reportEnabled . ', AutoReport=' . ($autoReportTime ?: 'OFF') . ')');
            $_SESSION['notice'] = staffT('បានរក្សាទុកការកំណត់ Telegram Bot រួចរាល់។');
            header('Location: settings?tab=telegram', true, 303);
            exit;
        }

        if ($section === 'branding') {
            $theme = $_POST['theme_color'] ?? '';
            if (!is_string($theme) || !preg_match('/^#[0-9a-fA-F]{6}$/D', $theme)) {
                throw new DomainException(staffT('សូមជ្រើសពណ៌ត្រឹមត្រូវ។'));
            }
            $theme = isset($_POST['reset_theme']) ? null : strtolower($theme);
            $mode = $_POST['display_mode'] ?? '';
            if (!in_array($mode, ['default', 'light', 'dark'], true)) {
                throw new DomainException(staffT('សូមជ្រើស Light ឬ Dark Mode ត្រឹមត្រូវ។'));
            }
            $file = $_FILES['shop_logo'] ?? null;
            $logo = null;
            $mime = null;
            if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
                $info = $file['error'] === UPLOAD_ERR_OK && $file['size'] <= 5242880 ? @getimagesize($file['tmp_name']) : false;
                if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp'], true) || $info[0] > 4096 || $info[1] > 4096 || $info[0] * $info[1] > 12000000) {
                    throw new DomainException(staffT('សូមប្រើ PNG, JPG ឬ WebP ទំហំមិនលើស 5 MB និង 4096 px។'));
                }
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if ($mime !== $info['mime']) throw new DomainException(staffT('ប្រភេទរូបភាពមិនត្រឹមត្រូវ។'));
                $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
                $logo = 'uploads/brand_' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                if (!move_uploaded_file($file['tmp_name'], dirname(__DIR__) . '/' . $logo)) {
                    throw new DomainException(staffT('មិនអាចរក្សាទុក Logo បាន។'));
                }
            }
            $curSettings = systemSettings();
            $oldLogo = (string)($curSettings['logo_path'] ?? '');
            $resetLogo = (int)isset($_POST['reset_logo']);
            $db = getDB();
            $stmt = $db->prepare(
                'UPDATE system_settings
                 SET theme_color=?, display_mode=?,
                     logo_path=CASE WHEN ? IS NOT NULL THEN ? WHEN ?=1 THEN NULL ELSE logo_path END,
                     logo_mime=CASE WHEN ? IS NOT NULL THEN ? WHEN ?=1 THEN NULL ELSE logo_mime END
                 WHERE id=1'
            );
            $stmt->execute([$theme, $mode, $logo, $logo, $resetLogo, $mime, $mime, $resetLogo]);
            if (($logo !== null || $resetLogo === 1) && $oldLogo !== '' && $oldLogo !== $logo
                && preg_match('~^uploads/brand_[a-f0-9]{32}\.(png|jpg|webp)$~D', $oldLogo)
                && is_file(dirname(__DIR__) . '/' . $oldLogo)) {
                @unlink(dirname(__DIR__) . '/' . $oldLogo);
            }
            auditLog($db, 'SETTINGS', 'Branding', 'Updated branding (mode=' . $mode . ', theme=' . ($theme ?? 'default') . ')');
            $_SESSION['notice'] = staffT('បានរក្សាទុក Logo និងរូបរាងរួចរាល់។');
            header('Location: settings?tab=branding', true, 303);
            exit;
        }

        // Section: shop (Shop Info, Billing & KHQR)
        $values = [];
        foreach (['shop_name' => 120, 'phone' => 80, 'address' => 255, 'receipt_footer' => 200, 'public_base_url' => 500] as $key => $max) {
            $value = $_POST[$key] ?? '';
            if (!is_string($value) || mb_strlen(trim($value)) > $max) throw new DomainException(staffT('ព័ត៌មានមិនត្រឹមត្រូវ។'));
            $values[$key] = trim($value);
        }
        if (!$values['shop_name']) throw new DomainException(staffT('សូមបញ្ចូលឈ្មោះហាង។'));
        $url = $values['public_base_url'];
        if ($url !== '') {
            $parts = parse_url($url);
            if (!filter_var($url, FILTER_VALIDATE_URL) || !$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                throw new DomainException(staffT('សូមបញ្ចូល URL HTTP/HTTPS ត្រឹមត្រូវ។'));
            }
        }
        $raw = $_POST['exchange_rate'] ?? '';
        $rate = $raw === '' ? null : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($rate === false) throw new DomainException(staffT('អត្រាប្តូរប្រាក់មិនត្រឹមត្រូវ។'));

        $khqrFile = $_FILES['shop_khqr'] ?? null;
        $khqr = null;
        $khqrMime = null;
        if ($khqrFile && $khqrFile['error'] !== UPLOAD_ERR_NO_FILE) {
            $kInfo = $khqrFile['error'] === UPLOAD_ERR_OK && $khqrFile['size'] <= 5242880 ? @getimagesize($khqrFile['tmp_name']) : false;
            if (!$kInfo || !in_array($kInfo['mime'], ['image/png', 'image/jpeg', 'image/webp'], true) || $kInfo[0] > 4096 || $kInfo[1] > 4096 || $kInfo[0] * $kInfo[1] > 12000000) {
                throw new DomainException(staffT('សូមប្រើ PNG, JPG ឬ WebP ទំហំមិនលើស 5 MB និង 4096 px។'));
            }
            $khqrMime = (new finfo(FILEINFO_MIME_TYPE))->file($khqrFile['tmp_name']);
            if ($khqrMime !== $kInfo['mime']) throw new DomainException(staffT('ប្រភេទរូបភាពមិនត្រឹមត្រូវ។'));
            $kExts = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            $khqr = 'uploads/khqr_' . bin2hex(random_bytes(16)) . '.' . $kExts[$khqrMime];
            if (!move_uploaded_file($khqrFile['tmp_name'], dirname(__DIR__) . '/' . $khqr)) {
                throw new DomainException(staffT('មិនអាចរក្សាទុករូប KHQR បានទេ។'));
            }
        }

        $curSettings = systemSettings();
        $oldKhqr = (string)($curSettings['khqr_path'] ?? '');
        $resetKhqr = (int)isset($_POST['reset_khqr']);
        $hideUnavail = isset($_POST['hide_unavailable']) ? 1 : 0;
        $db = getDB();
        ensureShopKhqrColumns($db);
        $stmt = $db->prepare(
            'UPDATE system_settings
             SET shop_name=?, phone=?, address=?, receipt_footer=?, public_base_url=?, exchange_rate=?, hide_unavailable=?,
                 khqr_path=CASE WHEN ? IS NOT NULL THEN ? WHEN ?=1 THEN NULL ELSE khqr_path END,
                 khqr_mime=CASE WHEN ? IS NOT NULL THEN ? WHEN ?=1 THEN NULL ELSE khqr_mime END
             WHERE id=1'
        );
        $stmt->execute([...array_values($values), $rate, $hideUnavail, $khqr, $khqr, $resetKhqr, $khqrMime, $khqrMime, $resetKhqr]);
        if (($khqr !== null || $resetKhqr === 1) && $oldKhqr !== '' && $oldKhqr !== $khqr
            && preg_match('~^uploads/khqr_[a-f0-9]{32}\.(png|jpg|webp)$~D', $oldKhqr)
            && is_file(dirname(__DIR__) . '/' . $oldKhqr)) {
            @unlink(dirname(__DIR__) . '/' . $oldKhqr);
        }
        auditLog($db, 'SETTINGS', 'Shop', 'Updated shop & billing settings (' . $values['shop_name'] . ')');
        $_SESSION['notice'] = staffT('បានរក្សាទុកការកំណត់។');
        header('Location: settings?tab=shop', true, 303);
        exit;
    } catch (DomainException $ex) {
        $error = $ex->getMessage();
    }
}

$s = systemSettings(true);
$tg = telegramSettings();
$khqrPreview = shopKhqrUrl('../');
$tgEventsCatalog = telegramEventCatalog();
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);

$themePresets = [
    '#482116' => 'Coffee',
    '#0f766e' => 'Emerald',
    '#2563eb' => 'Royal Blue',
    '#7c3aed' => 'Violet',
    '#be123c' => 'Berry',
    '#1e293b' => 'Midnight',
];
?>
<!doctype html>
<html lang="km">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e(staffL("ការកំណត់ប្រព័ន្ធ", "System Settings")) ?> — <?= e(shopName()) ?></title>
  <?php include __DIR__ . '/_styles.php'; ?>
  <style>
    .settings-shell { max-width: 980px; }
    .settings-tabs {
      display: flex; flex-wrap: wrap; gap: 8px;
      padding: 6px; margin-bottom: 18px;
      border-radius: 14px; border: 1px solid var(--admin-border, #e2e8f0);
      background: var(--admin-surface, #f8fafc);
    }
    .settings-tab-btn {
      flex: 1 1 180px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
      padding: 11px 16px; border: 1px solid transparent; border-radius: 10px;
      background: transparent; color: var(--admin-muted, #64748b);
      font-weight: 700; font-size: 13.5px; cursor: pointer;
      transition: background .16s ease, color .16s ease, border-color .16s ease, box-shadow .16s ease;
    }
    .settings-tab-btn:hover { color: var(--admin-text, #172033); }
    .settings-tab-btn.active {
      background: var(--admin-primary, #2563eb); color: #fff;
      box-shadow: 0 6px 16px rgba(37, 99, 235, .24);
    }
    .settings-tab-dot {
      width: 8px; height: 8px; border-radius: 50%;
      background: #94a3b8; display: inline-block;
    }
    .settings-tab-dot.is-on { background: #22c55e; box-shadow: 0 0 0 3px rgba(34, 197, 94, .25); }
    .settings-tab-btn.active .settings-tab-dot.is-on { background: #86efac; }
    .settings-panel { animation: settingsFade .18s ease; }
    @keyframes settingsFade { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }
    .settings-grid-2 {
      display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 18px;
    }
    .settings-span-2 { grid-column: 1 / -1; }
    .settings-media-card {
      display: flex; gap: 16px; align-items: center; flex-wrap: wrap;
      padding: 16px; border-radius: 14px;
      border: 1px solid var(--admin-border, #e2e8f0);
      background: var(--admin-surface, #f8fafc);
    }
    .settings-media-thumb {
      width: 108px; height: 108px; object-fit: contain;
      background: #fff; border-radius: 12px; padding: 8px;
      border: 1px solid var(--admin-border, #e2e8f0);
    }
    .settings-mode-grid {
      display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px;
    }
    .settings-mode-card {
      position: relative; display: flex; flex-direction: column; align-items: center; gap: 6px;
      padding: 14px 10px; border-radius: 12px; cursor: pointer; text-align: center;
      border: 1.5px solid var(--admin-border, #e2e8f0);
      background: var(--admin-surface, #f8fafc);
      transition: border-color .15s ease, transform .15s ease;
    }
    .settings-mode-card:hover { transform: translateY(-1px); }
    .settings-mode-card input { position: absolute; opacity: 0; pointer-events: none; }
    .settings-mode-card.active {
      border-color: var(--admin-primary, #2563eb);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, .16);
    }
    .settings-swatches { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
    .settings-swatch {
      width: 30px; height: 30px; border-radius: 999px; border: 2px solid #fff;
      box-shadow: 0 0 0 1.5px var(--admin-border, #cbd5e1); cursor: pointer;
      transition: transform .14s ease;
    }
    .settings-swatch:hover { transform: scale(1.12); }
    .time-chip-row { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .time-chip {
      padding: 6px 11px; border-radius: 999px; font-size: 12px; font-weight: 750;
      border: 1px solid var(--admin-border, #cbd5e1); background: transparent;
      color: var(--admin-text, #172033); cursor: pointer; transition: all .14s;
    }
    .time-chip:hover { border-color: var(--admin-primary, #2563eb); color: var(--admin-primary, #2563eb); }
    .time-chip.active { background: var(--admin-primary, #2563eb); border-color: var(--admin-primary, #2563eb); color: #fff; }
    html[data-shop-mode="dark"] input[type="time"] { color-scheme: dark; }
    .settings-card-foot {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
      gap: 12px; padding-top: 14px; margin-top: 6px;
      border-top: 1px solid var(--admin-border, #e2e8f0);
    }
    @media (max-width: 720px) {
      .settings-grid-2, .settings-mode-grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body class="admin-app">
<?php include __DIR__ . '/_toolbar.php'; ?>
<div class="admin-layout">
<?php include __DIR__ . '/_sidebar.php'; ?>
<main class="admin-content">
  <div class="settings-shell">
    <header class="admin-page-head no-print">
      <div class="admin-page-head-left">
        <div class="admin-page-title-row">
          <h1><?= e(staffL("ការកំណត់ប្រព័ន្ធ", "System Settings")) ?></h1>
        </div>
        <p class="admin-page-sub"><?= e(staffL("កំណត់ព័ត៌មានហាង រូប KHQR រូបរាង Light/Dark Mode និងការជូនដំណឹង Telegram Bot", "Configure store profile, KHQR payment, branding theme, and Telegram alerts")) ?></p>
      </div>
    </header>

    <?php if ($notice): ?><p class="alert alert-success" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= e($error) ?></p><?php endif; ?>

    <nav class="settings-tabs" role="tablist" aria-label="<?= e(staffT("ផ្នែកការកំណត់")) ?>">
      <button type="button" role="tab" class="settings-tab-btn<?= $activeTab === 'shop' ? ' active' : '' ?>" data-settings-tab="shop" aria-selected="<?= $activeTab === 'shop' ? 'true' : 'false' ?>">
        <span>🏪</span>
        <span><?= e(staffT("ព័ត៌មានហាង & KHQR")) ?></span>
      </button>
      <button type="button" role="tab" class="settings-tab-btn<?= $activeTab === 'branding' ? ' active' : '' ?>" data-settings-tab="branding" aria-selected="<?= $activeTab === 'branding' ? 'true' : 'false' ?>">
        <span>🎨</span>
        <span><?= e(staffT("Logo & រូបរាង")) ?></span>
      </button>
      <button type="button" role="tab" class="settings-tab-btn<?= $activeTab === 'telegram' ? ' active' : '' ?>" data-settings-tab="telegram" aria-selected="<?= $activeTab === 'telegram' ? 'true' : 'false' ?>">
        <span>🤖</span>
        <span><?= e(staffT("Telegram & របាយការណ៍")) ?></span>
        <i class="settings-tab-dot<?= $tg['enabled'] ? ' is-on' : '' ?>" title="<?= $tg['enabled'] ? e(staffT('កំពុងបើក')) : e(staffT('បានបិទ')) ?>"></i>
      </button>
    </nav>

    <!-- TAB 1: Shop Info, Billing & KHQR -->
    <section class="panel-card settings-panel" data-settings-panel="shop" <?= $activeTab !== 'shop' ? 'hidden' : '' ?>>
      <div style="margin-bottom:14px">
        <h2 style="font-size:17px;font-weight:800;margin:0 0 4px">🏪 <?= e(staffT("ព័ត៌មានហាង និងវិក្កយបត្រ")) ?></h2>
        <p class="modal-hint" style="margin:0"><?= e(staffT("ព័ត៌មានទាំងនេះនឹងបង្ហាញលើ Menu ភ្ញៀវ, QR Code និងវិក្កយបត្រ Cashier។")) ?></p>
      </div>
      <form method="post" enctype="multipart/form-data" class="admin-modal-form" style="display:grid;grid-template-columns:1fr;gap:16px">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="settings_section" value="shop">

        <div class="settings-grid-2">
          <label style="margin:0">
            <?= e(staffT("ឈ្មោះហាង")) ?> *
            <input class="form-control" name="shop_name" value="<?= e($s['shop_name']) ?>" required>
          </label>
          <label style="margin:0">
            <?= e(staffT("លេខទូរសព្ទ")) ?>
            <input class="form-control" name="phone" value="<?= e($s['phone']) ?>" placeholder="012 345 678">
          </label>
          <label style="margin:0">
            <?= e(staffT("អាសយដ្ឋាន")) ?>
            <input class="form-control" name="address" value="<?= e($s['address']) ?>">
          </label>
          <label style="margin:0">
            <?= e(staffT("អត្រា KHR / USD លំនាំដើម")) ?>
            <input class="form-control" type="number" name="exchange_rate" min="1" max="100000" value="<?= e((string)$s['exchange_rate']) ?>" placeholder="<?= e(staffT("ប្រើអត្រាវិក្កយបត្រចុងក្រោយ")) ?>">
          </label>
          <label style="margin:0" class="settings-span-2">
            <?= e(staffT("សារខាងក្រោមវិក្កយបត្រ")) ?>
            <input class="form-control" name="receipt_footer" value="<?= e($s['receipt_footer']) ?>">
          </label>
          <label style="margin:0" class="settings-span-2">
            <?= e(staffT("URL សម្រាប់ QR Code")) ?>
            <input class="form-control" name="public_base_url" value="<?= e($s['public_base_url']) ?>" placeholder="http://192.168.1.10/Degital%20Menu">
            <small class="modal-hint" style="display:block;margin:6px 0 0"><?= e(staffT("URL ទទេប្រើការកំណត់ XAMPP ចាស់។ បើ URL ផ្លាស់ប្ដូរ សូមបោះពុម្ព QR ថ្មី។")) ?></small>
          </label>
          <label class="settings-span-2" style="display:flex;align-items:flex-start;gap:10px;margin:2px 0 0;padding:11px 14px;border-radius:10px;border:1px solid var(--admin-border,#e2e8f0);cursor:pointer">
            <input type="checkbox" name="hide_unavailable" value="1" <?= (int)($s['hide_unavailable'] ?? 1) === 1 ? 'checked' : '' ?> style="margin-top:3px">
            <span>
              <strong style="display:block;font-size:13.5px"><?= e(staffL("លាក់មុខទំនិញដែលអស់ពីទំព័រកម្ម៉ង់ (Order Menu)", "Hide out-of-stock items from Order menu")) ?></strong>
              <small class="modal-hint" style="display:block;margin-top:2px"><?= e(staffL("ពេលបុគ្គលិកបិទមុខទំនិញ (អស់) ភ្ញៀវនឹងមិនឃើញមុខទំនិញនោះលើទំព័រ Order ទេ — អាចបើកវិញបានគ្រប់ពេលក្នុង Menu ឬ ផ្ទាំងសេវាកម្ម។", "Unavailable items stay hidden from customers & staff ordering until re-enabled in Menu or Service.")) ?></small>
            </span>
          </label>
        </div>

        <div class="settings-media-card">
          <img id="shopKhqrPreview" class="settings-media-thumb" src="<?= e($khqrPreview) ?>" alt="KHQR" style="<?= $khqrPreview === '' ? 'display:none' : '' ?>">
          <div style="flex:1;min-width:210px;display:grid;gap:6px">
            <label for="shopKhqr" style="margin:0;font-weight:700">📲 <?= e(staffT("រូប KHQR ធនាគារហាង (ABA / ACLEDA / Bakong)")) ?></label>
            <input id="shopKhqr" class="form-control" type="file" name="shop_khqr" accept="image/png,image/jpeg,image/webp" style="margin:0">
            <small class="modal-hint" style="margin:0"><?= e(staffT("បង្ហាញលើ Cashier និងទូរស័ព្ទភ្ញៀវពេលស្កេនបង់លុយ · PNG / JPG / WebP")) ?></small>
            <?php if ($khqrPreview !== ''): ?>
            <label style="display:inline-flex;align-items:center;gap:6px;margin:2px 0 0;cursor:pointer">
              <input type="checkbox" name="reset_khqr" value="1"> <?= e(staffT("លុបរូប KHQR ចេញ")) ?>
            </label>
            <?php endif; ?>
          </div>
        </div>

        <div class="settings-card-foot">
          <span class="modal-hint" style="margin:0"></span>
          <button class="btn btn-primary" type="submit" data-ui-icon="save" style="min-width:190px"><?= e(staffT("រក្សាទុក")) ?></button>
        </div>
      </form>
    </section>

    <!-- TAB 2: Logo, Display Mode & Theme Color -->
    <section class="panel-card settings-panel" data-settings-panel="branding" <?= $activeTab !== 'branding' ? 'hidden' : '' ?>>
      <div style="margin-bottom:14px">
        <h2 style="font-size:17px;font-weight:800;margin:0 0 4px">🎨 <?= e(staffT("Logo & រូបរាង")) ?></h2>
        <p class="modal-hint" style="margin:0"><?= e(staffT("កំណត់ Logo ហាង ពណ៌ Theme និងរបៀបបង្ហាញ Light / Dark Mode។")) ?></p>
      </div>
      <form method="post" enctype="multipart/form-data" class="admin-modal-form" style="display:grid;grid-template-columns:1fr;gap:18px">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="settings_section" value="branding">

        <div class="settings-media-card">
          <img id="shopLogoPreview" class="settings-media-thumb" src="<?= e(brandIconUrl('../')) ?>" alt="Logo">
          <div style="flex:1;min-width:210px;display:grid;gap:6px">
            <label for="shopLogo" style="margin:0;font-weight:700"><?= e(staffT("Logo ហាង")) ?></label>
            <input id="shopLogo" class="form-control" type="file" name="shop_logo" accept="image/png,image/jpeg,image/webp" style="margin:0">
            <small class="modal-hint" style="margin:0">PNG / JPG / WebP · 5 MB</small>
            <label style="display:inline-flex;align-items:center;gap:6px;margin:2px 0 0;cursor:pointer">
              <input type="checkbox" name="reset_logo" value="1"> <?= e(staffT("ប្រើ Logo ដើមវិញ")) ?>
            </label>
          </div>
        </div>

        <div>
          <strong style="display:block;font-size:13.5px;margin-bottom:8px"><?= e(staffT("របៀបបង្ហាញ / Display Mode")) ?></strong>
          <div class="settings-mode-grid" id="displayModeCards">
            <?php foreach ([
                'default' => ['🌗', staffT('Default (ពណ៌ផ្ទៃដើម)')],
                'light'   => ['☀️', 'Light Mode'],
                'dark'    => ['🌙', 'Dark Mode'],
            ] as $modeKey => [$mIcon, $mLabel]): ?>
            <label class="settings-mode-card<?= $s['display_mode'] === $modeKey ? ' active' : '' ?>">
              <input type="radio" name="display_mode" value="<?= e($modeKey) ?>" <?= $s['display_mode'] === $modeKey ? 'checked' : '' ?>>
              <span style="font-size:22px"><?= $mIcon ?></span>
              <span style="font-size:13px;font-weight:700"><?= e($mLabel) ?></span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="settings-media-card" style="justify-content:space-between">
          <div style="display:flex;align-items:center;gap:14px;flex:1;min-width:240px">
            <input type="color" id="themeColor" name="theme_color" value="<?= e($s['theme_color'] ?? '#482116') ?>" style="width:68px;height:68px;border:1px solid var(--admin-border,#ddd);border-radius:12px;padding:4px;cursor:pointer;flex:0 0 auto">
            <div>
              <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <strong style="font-size:14px"><?= e(staffT("ពណ៌ Theme ហាង")) ?></strong>
                <code id="themeHex" style="font-size:12.5px"><?= e(strtoupper($s['theme_color'] ?? '#482116')) ?></code>
              </div>
              <p class="modal-hint" style="font-size:12px;margin:4px 0 6px"><?= e(staffT("ពណ៌នេះប្រើលើ Menu, Admin, Service, Kitchen, Cashier និង Receipt។")) ?></p>
              <div class="settings-swatches">
                <?php foreach ($themePresets as $hex => $presetName): ?>
                <button type="button" class="settings-swatch" data-preset-color="<?= e($hex) ?>" title="<?= e($presetName) ?>" style="background:<?= e($hex) ?>"></button>
                <?php endforeach; ?>
              </div>
              <label style="display:inline-flex;align-items:center;gap:6px;margin:8px 0 0;cursor:pointer;font-size:12.5px">
                <input type="checkbox" name="reset_theme" value="1" <?= !$s['theme_color'] ? 'checked' : '' ?>> <?= e(staffT("ប្រើពណ៌ដើមវិញ")) ?>
              </label>
            </div>
          </div>
          <div id="themePreview" style="border-radius:12px;padding:14px 26px;background:<?= e($s['theme_color'] ?? '#482116') ?>;color:white;font-weight:800;font-size:14px">Preview</div>
        </div>

        <div class="settings-card-foot">
          <span class="modal-hint" style="margin:0"></span>
          <button class="btn btn-primary" type="submit" data-ui-icon="save" style="min-width:190px"><?= e(staffT("រក្សាទុក")) ?></button>
        </div>
      </form>
    </section>

    <!-- TAB 3: Telegram Bot & Auto Closing Report -->
    <section class="panel-card settings-panel" data-settings-panel="telegram" id="telegramSettingsCard" <?= $activeTab !== 'telegram' ? 'hidden' : '' ?>>
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:10px">
        <div>
          <h2 style="font-size:17px;font-weight:800;margin:0 0 4px">🤖 <?= e(staffT("ការជូនដំណឹងតាម Telegram Bot")) ?></h2>
          <p class="modal-hint" style="margin:0"><?= e(staffT("ផ្ញើដំណឹងស្វ័យប្រវត្តិទៅ Group ឬ Chat Telegram ពេលមាន Order ថ្មី សំណើភ្ញៀវ ឬការទូទាត់។")) ?></p>
        </div>
        <span class="badge <?= $tg['enabled'] ? 'bg-success' : 'bg-secondary' ?>"><?= $tg['enabled'] ? staffT('កំពុងបើក') : staffT('បានបិទ') ?></span>
      </div>

      <form method="post" class="admin-modal-form" id="telegramForm" style="display:grid;grid-template-columns:1fr;gap:16px">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="settings_section" value="telegram">

        <div style="display:grid;gap:6px">
          <label style="margin:0">
            <?= e(staffT("Telegram Bot Token")) ?>
            <input class="form-control" id="tgBotToken" type="password" name="telegram_bot_token" autocomplete="off"
                   placeholder="<?= $tg['bot_token'] !== '' ? e(staffT('•••••••• (បានរក្សាទុក — ទុកទទេបើមិនប្ដូរ)')) : '123456789:ABCdefGHIjklMNOpqrsTUVwxyz' ?>">
          </label>
          <?php if ($tg['bot_token'] !== ''): ?>
          <label style="display:inline-flex;align-items:center;gap:8px;font-size:12.5px;margin:2px 0 0;cursor:pointer">
            <input type="checkbox" name="telegram_clear_token" value="1">
            <span><?= e(staffT("លុប Bot Token ដែលបានរក្សាទុក")) ?></span>
          </label>
          <?php endif; ?>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;align-items:stretch">
          <div style="display:flex;flex-direction:column;gap:12px;padding:16px;border:1px solid var(--admin-border,#e2e8f0);border-radius:14px;background:var(--admin-surface,#f8fafc)">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
              <strong style="font-size:14px">🛎 <?= e(staffT("Group ១ · បុគ្គលិក")) ?></strong>
              <label style="display:inline-flex;align-items:center;gap:6px;margin:0;font-weight:700;font-size:12.5px;cursor:pointer">
                <input type="checkbox" name="telegram_orders_enabled" value="1" <?= $tg['orders_enabled'] ? 'checked' : '' ?>>
                <span><?= e(staffT("បើក Group បុគ្គលិក")) ?></span>
              </label>
            </div>
            <label style="margin:0">
              <?= e(staffT("Orders & Alerts Chat ID")) ?>
              <input class="form-control" id="tgChatId" type="text" name="telegram_chat_id" value="<?= e($tg['chat_id']) ?>" placeholder="-1001234567890">
            </label>
            <div style="display:grid;gap:7px">
              <span style="font-size:12px;font-weight:700;color:var(--admin-muted,#64748b)"><?= e(staffT("គ្រីសប្រភេទ Alert ដែលចង់ទទួល៖")) ?></span>
              <?php foreach ($tgEventsCatalog as $evKey => $evMeta): ?>
              <label style="display:flex;align-items:center;gap:8px;margin:0;font-size:13px;cursor:pointer">
                <input type="checkbox" name="telegram_orders_events[]" value="<?= e($evKey) ?>" <?= in_array($evKey, $tg['orders_events'], true) ? 'checked' : '' ?>>
                <span><?= $evMeta['icon'] ?> <?= e(staffT($evMeta['label'])) ?></span>
              </label>
              <?php endforeach; ?>
            </div>
            <div style="margin-top:auto;padding-top:8px">
              <button class="btn btn-outline-primary" type="button" id="tgTestOrdersBtn" style="width:100%">📨 <?= e(staffT("សាកផ្ញើ Group បុគ្គលិក")) ?></button>
            </div>
          </div>

          <div style="display:flex;flex-direction:column;gap:12px;padding:16px;border:1px solid var(--admin-border,#e2e8f0);border-radius:14px;background:var(--admin-surface,#f8fafc)">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
              <strong style="font-size:14px">📊 <?= e(staffT("Group ២ · ថៅកែ")) ?></strong>
              <label style="display:inline-flex;align-items:center;gap:6px;margin:0;font-weight:700;font-size:12.5px;cursor:pointer">
                <input type="checkbox" name="telegram_report_enabled" value="1" <?= $tg['report_enabled'] ? 'checked' : '' ?>>
                <span><?= e(staffT("បើក Group ថៅកែ")) ?></span>
              </label>
            </div>
            <label style="margin:0">
              <?= e(staffT("Owner Report Chat ID (ទុកទទេបើប្រើ Group ១ ដដែល)")) ?>
              <input class="form-control" id="tgReportChatId" type="text" name="telegram_report_chat_id" value="<?= e($tg['report_chat_id']) ?>" placeholder="-1009876543210">
            </label>
            <div style="display:grid;gap:7px">
              <span style="font-size:12px;font-weight:700;color:var(--admin-muted,#64748b)"><?= e(staffT("គ្រីសប្រភេទ Alert ដែលចង់ទទួល៖")) ?></span>
              <?php foreach ($tgEventsCatalog as $evKey => $evMeta): ?>
              <label style="display:flex;align-items:center;gap:8px;margin:0;font-size:13px;cursor:pointer">
                <input type="checkbox" name="telegram_report_events[]" value="<?= e($evKey) ?>" <?= in_array($evKey, $tg['report_events'], true) ? 'checked' : '' ?>>
                <span><?= $evMeta['icon'] ?> <?= e(staffT($evMeta['label'])) ?></span>
              </label>
              <?php endforeach; ?>
            </div>
            <div style="margin-top:auto;padding-top:8px">
              <button class="btn btn-outline-primary" type="button" id="tgTestReportBtn" style="width:100%">📊 <?= e(staffT("សាកផ្ញើ Group ថៅកែ")) ?></button>
            </div>
          </div>
        </div>

        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border:1px solid var(--admin-border,#e2e8f0);border-radius:14px;background:var(--admin-surface,#f8fafc)">
          <div style="flex:1;min-width:220px">
            <strong style="font-size:13.5px;display:block">⏰ <?= e(staffT("ផ្ញើរបាយការណ៍ប្រចាំថ្ងៃស្វ័យប្រវត្តិ (Auto Closing Report)")) ?></strong>
            <small class="modal-hint" style="margin:2px 0 0;display:block"><?= e(staffT("កំណត់ម៉ោងបិទហាង ដើម្បីផ្ញើ Daily Report ចូល Group ដែលបានគ្រីស Sales Report ស្វ័យប្រវត្តិ (ទុកទទេបើមិនប្រើ)។")) ?><?php if (!empty($tg['last_auto_report_date'])): ?> (<?= e(staffT("ផ្ញើចុងក្រោយ៖ ")) . e((string)$tg['last_auto_report_date']) ?>)<?php endif; ?></small>
          </div>
          <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
            <div class="time-chip-row" id="autoTimeChips">
              <?php foreach (['21:00', '22:00', '23:00', '23:30', ''] as $tm): ?>
              <button type="button" class="time-chip<?= $tg['auto_report_time'] === $tm ? ' active' : '' ?>" data-auto-time="<?= e($tm) ?>"><?= $tm !== '' ? e($tm) : e(staffT("បិទ")) ?></button>
              <?php endforeach; ?>
            </div>
            <input class="form-control" id="autoReportTimeInput" type="time" name="telegram_auto_report_time" value="<?= e($tg['auto_report_time']) ?>" style="width:132px;min-height:36px;padding:5px 10px;margin:0">
          </div>
        </div>

        <p class="modal-hint" style="margin:0;line-height:1.6">
          💡 <?= e(staffT("របៀបយក៖ បង្កើត Bot ជាមួយ @BotFather ដើម្បីបាន Token រួចបញ្ចូល Bot ដដែលទៅ Group ទាំង ២ និងប្រើ @RawDataBot ឬ @userinfobot ដើម្បីមើល Chat ID។")) ?>
        </p>

        <div class="settings-card-foot">
          <p id="tgTestStatus" style="margin:0;font-size:13px;font-weight:700" hidden></p>
          <button class="btn btn-primary" type="submit" data-ui-icon="save" style="min-width:190px"><?= e(staffT("រក្សាទុក Telegram")) ?></button>
        </div>
      </form>
    </section>
  </div>
</main>
</div>
<script>
(() => {
  // Smooth 3-Tab switching (zero page reload + URL sync)
  const tabButtons = document.querySelectorAll('[data-settings-tab]');
  const tabPanels = document.querySelectorAll('[data-settings-panel]');
  function activateTab(key) {
    tabButtons.forEach(btn => {
      const on = btn.dataset.settingsTab === key;
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-selected', String(on));
    });
    tabPanels.forEach(panel => {
      panel.hidden = panel.dataset.settingsPanel !== key;
    });
    try {
      const url = new URL(location.href);
      url.searchParams.set('tab', key);
      history.replaceState(null, '', url.pathname + url.search);
    } catch {}
  }
  tabButtons.forEach(btn => btn.addEventListener('click', () => activateTab(btn.dataset.settingsTab)));

  // Logo & KHQR live previews
  document.getElementById('shopLogo')?.addEventListener('change', event => {
    const file = event.target.files[0];
    if (!file) return;
    const preview = document.getElementById('shopLogoPreview');
    if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);
    const url = URL.createObjectURL(file);
    preview.dataset.objectUrl = url;
    preview.src = url;
    const rst = document.querySelector('[name=reset_logo]');
    if (rst) rst.checked = false;
  });
  document.getElementById('shopKhqr')?.addEventListener('change', event => {
    const file = event.target.files[0];
    if (!file) return;
    const preview = document.getElementById('shopKhqrPreview');
    if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);
    const url = URL.createObjectURL(file);
    preview.dataset.objectUrl = url;
    preview.src = url;
    preview.style.display = '';
    const rst = document.querySelector('[name=reset_khqr]');
    if (rst) rst.checked = false;
  });

  // Display mode radio cards active state
  document.querySelectorAll('#displayModeCards input[type=radio]').forEach(radio => {
    radio.addEventListener('change', () => {
      document.querySelectorAll('#displayModeCards .settings-mode-card').forEach(card => {
        card.classList.toggle('active', card.contains(radio));
      });
    });
  });

  // Theme color picker + presets + contrast preview
  const colorInput = document.getElementById('themeColor');
  const hexEl = document.getElementById('themeHex');
  const previewEl = document.getElementById('themePreview');
  const resetTheme = document.querySelector('[name=reset_theme]');
  function syncThemeColor(markCustom = false) {
    if (!colorInput || !previewEl) return;
    const color = colorInput.value;
    if (hexEl) hexEl.textContent = color.toUpperCase();
    previewEl.style.background = color;
    const rgb = color.slice(1).match(/../g).map(v => parseInt(v, 16) / 255)
      .map(v => v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
    previewEl.style.color = (0.2126 * rgb[0] + 0.7152 * rgb[1] + 0.0722 * rgb[2] > 0.179) ? '#111' : '#fff';
    if (markCustom && resetTheme) resetTheme.checked = false;
  }
  colorInput?.addEventListener('input', () => syncThemeColor(true));
  document.querySelectorAll('[data-preset-color]').forEach(swatch => {
    swatch.addEventListener('click', () => {
      if (!colorInput) return;
      colorInput.value = swatch.dataset.presetColor;
      syncThemeColor(true);
    });
  });
  syncThemeColor(false);

  // Telegram Test buttons
  async function sendTelegramTest(target, btn) {
    const status = document.getElementById('tgTestStatus');
    btn.disabled = true;
    status.hidden = false;
    status.style.color = '';
    status.textContent = <?= json_encode(staffT('កំពុងផ្ញើសារសាកល្បងទៅ Telegram...'), JSON_UNESCAPED_UNICODE) ?>;
    try {
      const chatInput = target === 'report' ? document.getElementById('tgReportChatId') : document.getElementById('tgChatId');
      const res = await fetch('../api/test_telegram.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': <?= json_encode(csrfToken()) ?> },
        body: JSON.stringify({
          target,
          bot_token: document.getElementById('tgBotToken').value.trim(),
          chat_id: chatInput ? chatInput.value.trim() : ''
        })
      });
      const data = await res.json();
      status.style.color = data.success ? '#16a34a' : '#dc2626';
      status.textContent = data.message || (data.success ? 'OK' : 'Error');
    } catch (e) {
      status.style.color = '#dc2626';
      status.textContent = e.message;
    } finally {
      btn.disabled = false;
    }
  }
  document.getElementById('tgTestOrdersBtn')?.addEventListener('click', function () { sendTelegramTest('orders', this); });
  document.getElementById('tgTestReportBtn')?.addEventListener('click', function () { sendTelegramTest('report', this); });

  // Quick Auto Closing Report time chips
  const timeInput = document.getElementById('autoReportTimeInput');
  const timeChips = document.querySelectorAll('#autoTimeChips [data-auto-time]');
  function syncTimeChips() {
    if (!timeInput) return;
    timeChips.forEach(btn => btn.classList.toggle('active', btn.dataset.autoTime === timeInput.value));
  }
  timeChips.forEach(btn => btn.addEventListener('click', () => {
    if (!timeInput) return;
    timeInput.value = btn.dataset.autoTime;
    syncTimeChips();
  }));
  timeInput?.addEventListener('input', syncTimeChips);
})();
</script>
</body>
</html>
