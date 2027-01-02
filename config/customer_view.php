<?php
declare(strict_types=1);

function customerPageTable(bool $acceptQr = false): string
{
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    $requested = $_GET['table'] ?? ($_SESSION['customer_table_access']['code'] ?? '');
    $code = is_string($requested) ? trim($requested) : '';
    $pdo = getDB();
    if ($acceptQr && array_key_exists('key', $_GET)) {
        if (!grantCustomerTable($pdo, $code, $_GET['key'])) customerAccessRequired();
        $_SESSION['customer_scan_welcome'] = $code;
        // Keep the QR credential out of subsequent navigation and asset requests.
        header('Location: menu?table=' . rawurlencode($code), true, 303);
        exit;
    }
    if (!authorizedCustomerTable($pdo, $code)) customerAccessRequired();
    return $code;
}

function customerAccessRequired(): void
{
    http_response_code(403);
    ?>
    <!doctype html>
    <html lang="km">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>សូម Scan QR — <?= e(shopName()) ?></title>
      <?php customerAssets(); ?>
    </head>
    <body class="customer-app customer-access-page">
      <main class="customer-access-card">
        <img src="<?= e(brandIconUrl()) ?>" alt="" width="64" height="64">
        <div class="customer-access-symbol" aria-hidden="true" data-ui-icon="scan-line"></div>
        <h1>សូម Scan QR Code លើតុ</h1>
        <p>ដើម្បីកម្ម៉ង់ សូម Scan QR Code នៅលើតុរបស់អ្នក ឬស្នើឱ្យបុគ្គលិកជួយ។</p>
        <p lang="en">Please scan the QR code at your table or ask a staff member for help.</p>
      </main>
    </body>
    </html>
    <?php
    exit;
}

function customerAssets(): void
{
    $assets = dirname(__DIR__) . '/assets/';
    ?>
    <style>:root{--shop-logo:url("<?= e(brandIconUrl()) ?>")}</style>
    <link rel="icon" href="<?= e(brandIconUrl()) ?>">
    <link rel="apple-touch-icon" href="<?= e(brandIconUrl()) ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime($assets . 'css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/customer-app.css?v=<?= filemtime($assets . 'css/customer-app.css') ?>">
    <?php shopThemeAssets('', true); ?>
    <?php
}

function customerHeader(string $tableCode): void
{
    ?>
    <header class="customer-header">
      <div class="customer-header-inner">
        <div class="customer-brand">
          <img src="<?= e(brandIconUrl()) ?>" alt="" class="brand-logo" width="46" height="46">
          <div>
            <div class="customer-brand-title"><?= e(shopName()) ?></div>
            <span class="customer-table" id="tableBadge"><?= e($tableCode) ?></span>
          </div>
        </div>
        <div class="customer-header-actions">
          <button type="button" class="customer-lang customer-mode-toggle" data-ui-icon="moon" id="customerModeToggle" aria-label="Toggle dark mode" aria-pressed="false"></button>
          <button type="button" class="customer-lang" data-ui-icon="languages" id="langToggle" aria-label="Change language">EN</button>
        </div>
      </div>
    </header>
    <?php
}

function customerNav(string $tableCode, string $page): void
{
    $menu = 'menu?table=' . urlencode($tableCode);
    ?>
    <nav class="customer-nav" aria-label="Customer navigation">
      <a href="<?= e($menu) ?>" <?= $page === 'menu' ? 'aria-current="page"' : '' ?>>
        <span class="nav-symbol" aria-hidden="true" data-ui-icon="layout-dashboard"></span><span data-i18n="nav_menu">ម៉ឺនុយ</span>
      </a>
      <?php if ($page === 'menu'): ?>
        <button id="navCart" type="button" disabled><span class="nav-symbol" aria-hidden="true" data-ui-icon="shopping-cart"></span><span data-i18n="nav_cart">កន្ត្រក</span><span class="nav-count" id="navCartCount" hidden>0</span></button>
      <?php else: ?>
        <a href="<?= e($menu . '&cart=1') ?>"><span class="nav-symbol" aria-hidden="true" data-ui-icon="shopping-cart"></span><span data-i18n="nav_cart">កន្ត្រក</span></a>
      <?php endif; ?>
      <a href="history?table=<?= urlencode($tableCode) ?>" <?= $page === 'history' || $page === 'status' ? 'aria-current="page"' : '' ?>>
        <span class="nav-symbol" aria-hidden="true" data-ui-icon="history"></span><span data-i18n="nav_orders">Order</span><span class="nav-count nav-order-dot" id="navOrdersCount" hidden>0</span>
      </a>
      <?php if ($page === 'menu'): ?>
        <button id="openServiceModal" type="button" disabled><span class="nav-symbol" aria-hidden="true" data-ui-icon="concierge-bell"></span><span data-i18n="nav_service">សេវា</span></button>
      <?php else: ?>
        <a href="<?= e($menu . '&service=1') ?>"><span class="nav-symbol" aria-hidden="true" data-ui-icon="concierge-bell"></span><span data-i18n="nav_service">សេវា</span></a>
      <?php endif; ?>
    </nav>
    <?php
}

function customerScripts(string $tableCode, string $page, string $orderCode = ''): void
{
    $config = ['tableCode'=>$tableCode, 'page'=>$page, 'orderCode'=>$orderCode, 'currency'=>APP_CURRENCY,
        'exchangeRate'=>shopExchangeRate(), 'csrfToken'=>csrfToken(), 'logo'=>brandIconUrl(), 'khqrUrl'=>shopKhqrUrl()];
    $file = $page === 'menu' ? 'customer.js' : 'customer-orders.js';
    $assets = dirname(__DIR__) . '/assets/js/';
    ?>
    <script>window.SAUBER_CONFIG = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <script src="assets/js/customer-ui.js?v=<?= filemtime($assets . 'customer-ui.js') ?>"></script>
    <script src="assets/js/<?= e($file) ?>?v=<?= filemtime($assets . $file) ?>"></script>
    <?php
}
