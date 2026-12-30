<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/customer_view.php';
$tableCode = customerPageTable(true);
customerRef();
$showScanWelcome = ($_SESSION['customer_scan_welcome'] ?? null) === $tableCode;
unset($_SESSION['customer_scan_welcome']);
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(shopName()) ?> — Digital Menu</title>
  <?php customerAssets(); ?>
</head>
<body class="customer-app customer-menu-page">
<?php if ($showScanWelcome): ?>
  <div class="customer-scan-intro" aria-hidden="true">
    <div class="scan-intro-brand">
      <div class="scan-intro-orbit"><img src="<?= e(brandIconUrl()) ?>" alt="" width="88" height="88"></div>
      <strong><?= e(shopName()) ?></strong>
    </div>
  </div>
<?php endif; ?>
<?php customerHeader($tableCode); ?>
<main class="customer-main">
  <a class="customer-live-order" id="activeOrderBanner" href="history?table=<?= urlencode($tableCode) ?>" hidden></a>
  <div class="customer-heading">
    <h1 data-i18n="menu_title">ម៉ឺនុយ</h1>
    <span class="menu-context" id="menuContext" data-i18n="loading">កំពុងទាញទិន្នន័យ...</span>
  </div>
  <section class="featured-carousel-wrap" id="featured" hidden aria-label="Popular menu items"></section>
  <div class="customer-controls" id="customerControls">
    <div class="customer-search">
      <span aria-hidden="true" class="customer-search-icon" data-ui-icon="search"></span>
      <input type="search" id="searchInput" data-i18n-placeholder="search_placeholder" placeholder="ស្វែងរក..." aria-label="Search menu" autocomplete="off">
      <button type="button" class="customer-search-clear" id="searchClear" data-ui-icon="x" hidden aria-label="Clear search"></button>
    </div>
    <div class="customer-categories" id="categoryStrip" aria-label="Categories"></div>
  </div>
  <div class="customer-section-title">
    <h2 id="categoryTitle" data-i18n="all">ទាំងអស់</h2><span id="itemCount"></span>
  </div>
  <section class="customer-menu-grid" id="menuGrid" aria-live="polite">
    <p class="customer-empty" data-i18n="loading">កំពុងទាញទិន្នន័យ...</p>
  </section>
</main>

<button class="customer-cart-bar" data-ui-icon="shopping-cart" id="cartBar" hidden type="button">
  <span><span class="cart-count-badge" id="cartCount">0</span> <span data-i18n="view_cart">មើលកន្ត្រក</span></span>
  <span class="cart-bar-totals"><strong id="cartTotal">$0.00</strong><small id="cartTotalKhr">0 ៛</small></span>
</button>

<dialog class="customer-sheet" id="productModal" aria-labelledby="productTitle">
  <div class="customer-sheet-header">
    <h2 id="productTitle" data-i18n="item_details">ព័ត៌មានមុខទំនិញ</h2>
    <button data-ui-icon="x" class="customer-close" type="button" data-close="productModal" aria-label="Close"></button>
  </div>
  <div class="customer-sheet-body" id="productContent"></div>
  <div class="customer-sheet-footer product-footer">
    <div class="customer-stepper">
      <button type="button" data-ui-icon="minus" id="productMinus" aria-label="Decrease quantity"></button><strong id="productQuantity">1</strong><button type="button" data-ui-icon="plus" id="productPlus" aria-label="Increase quantity"></button>
    </div>
    <button class="customer-primary" data-ui-icon="shopping-cart" id="productAddBtn" type="button"><span data-i18n="add_cart">បន្ថែមក្នុងកន្ត្រក</span><strong id="productTotal">$0.00</strong></button>
  </div>
</dialog>

<dialog class="customer-sheet" id="cartModal" aria-labelledby="cartTitle">
  <div class="customer-sheet-header">
    <h2 id="cartTitle" data-i18n="cart_title">កន្ត្រកទំនិញ</h2>
    <div class="cart-header-actions">
      <button type="button" class="customer-clear-cart" id="clearCartBtn" data-ui-icon="trash-2" hidden data-i18n="clear_cart">សម្អាតទាំងអស់</button>
      <button data-ui-icon="x" class="customer-close" type="button" data-close="cartModal" aria-label="Close"></button>
    </div>
  </div>
  <div class="customer-sheet-body">
    <div id="cartItemsList"></div>
    <div class="order-type-switch" id="orderTypeSwitch" role="radiogroup" aria-label="Order type">
      <button type="button" class="order-type-btn selected" data-order-type="DINE_IN" aria-pressed="true" data-ui-icon="utensils"><span data-i18n="dine_in">ញ៉ាំនៅហាង</span></button>
      <button type="button" class="order-type-btn" data-order-type="TAKEAWAY" aria-pressed="false" data-ui-icon="shopping-cart"><span data-i18n="takeaway">ខ្ចប់ទៅផ្ទះ</span></button>
    </div>
    <div class="quick-note-chips" id="orderQuickNotes" aria-label="Quick order notes"></div>
    <label class="customer-field" for="orderNote"><span data-i18n="order_note_label">កំណត់ចំណាំ Order</span>
      <textarea id="orderNote" rows="2" maxlength="500" data-i18n-placeholder="order_note_placeholder" placeholder="កំណត់ចំណាំបន្ថែម..."></textarea>
    </label>
  </div>
  <div class="customer-sheet-footer cart-footer">
    <div class="customer-total-line">
      <span data-i18n="total">សរុប</span>
      <div class="customer-total-stack"><strong id="cartModalTotal">$0.00</strong><small id="cartModalTotalKhr">0 ៛</small></div>
    </div>
    <button class="customer-primary" data-ui-icon="check" id="submitOrderBtn" type="button" data-i18n="confirm_order">បញ្ជាក់ការកម្ម៉ង់</button>
  </div>
</dialog>

<dialog class="customer-sheet" id="serviceModal" aria-labelledby="serviceTitle">
  <div class="customer-sheet-header"><h2 id="serviceTitle" data-i18n="service_title">ហៅសេវាកម្ម</h2><button data-ui-icon="x" class="customer-close" data-close="serviceModal" type="button" aria-label="Close"></button></div>
  <div class="customer-sheet-body">
    <p class="service-sheet-hint" data-i18n="service_choose_hint">សូមជ្រើសរើសប្រភេទសេវាកម្មដែលអ្នកត្រូវការ</p>
    <div class="customer-service-grid" role="radiogroup" aria-labelledby="serviceTitle">
      <button type="button" class="selected" aria-pressed="true" data-alert="CALL_STAFF"><span aria-hidden="true" data-ui-icon="concierge-bell"></span><strong data-i18n="opt_call_staff">ហៅបុគ្គលិក</strong></button>
      <button type="button" aria-pressed="false" data-alert="REQUEST_BILL"><span aria-hidden="true" data-ui-icon="receipt-text"></span><strong data-i18n="opt_request_bill">សុំគិតលុយ</strong></button>
      <button type="button" aria-pressed="false" data-alert="WATER"><span aria-hidden="true" data-ui-icon="droplet"></span><strong data-i18n="opt_water">សុំទឹក</strong></button>
      <button type="button" aria-pressed="false" data-alert="OTHER"><span aria-hidden="true" data-ui-icon="message-circle"></span><strong data-i18n="opt_other">សំណើផ្សេងៗ</strong></button>
    </div>
    <label class="customer-field" for="serviceCustomMsg"><span data-i18n="service_note">សារបន្ថែម</span>
      <input type="text" id="serviceCustomMsg" maxlength="250" data-i18n-placeholder="optional_note" placeholder="ស្រេចចិត្ត...">
    </label>
  </div>
  <div class="customer-sheet-footer">
    <button class="customer-primary" style="width:100%" data-ui-icon="concierge-bell" id="sendServiceBtn" type="button" data-i18n="send_service">ផ្ញើសំណើទៅបុគ្គលិក</button>
  </div>
</dialog>
<div class="customer-toast" id="toast" role="status" hidden></div>
<?php customerNav($tableCode, 'menu'); customerScripts($tableCode, 'menu'); ?>
</body>
</html>
