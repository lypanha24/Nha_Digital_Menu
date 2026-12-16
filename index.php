<?php
/**
 * Sauber Digital Menu — Customer Mobile Menu Page
 * URL ពេលភ្ញៀវ Scan QR: index.php?table=T01
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';

$tableCode = trim((string)($_GET['table'] ?? 'T01'));
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title><?= e(APP_NAME) ?> — Digital Menu</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

  <!-- Top Bar -->
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand-wrap">
        <div class="brand-logo">S</div>
        <div>
          <div class="brand-title"><?= e(APP_NAME) ?></div>
          <div class="table-pill" id="tableBadge">📍 តុ <?= e($tableCode) ?></div>
        </div>
      </div>

      <div class="topbar-actions">
        <button class="btn-icon" id="langToggle" type="button">EN</button>
        <button class="btn-icon btn-bell" id="openServiceModal" type="button">
          🔔 <span data-i18n="call_staff_short">ហៅបុគ្គលិក</span>
        </button>
      </div>
    </div>
  </header>

  <main class="app-container">
    <!-- Search & Categories -->
    <section class="controls-section">
      <div class="search-box">
        <span class="search-icon">🔍</span>
        <input type="text" id="searchInput" placeholder="ស្វែងរកមុខម្ហូប ឬភេសជ្ជៈ...">
      </div>
      <div class="category-strip" id="categoryStrip">
        <!-- Categories injected by JS -->
      </div>
    </section>

    <!-- Menu Grid -->
    <section class="menu-grid" id="menuGrid">
      <p style="padding: 20px; color: var(--muted);">កំពុងទាញទិន្នន័យ Menu...</p>
    </section>
  </main>

  <!-- Floating Bottom Cart Bar -->
  <div class="cart-bar hidden" id="cartBar">
    <div class="cart-bar-left">
      <div class="cart-count-badge" id="cartCount">0</div>
      <div>
        <div style="font-size:12px; opacity:0.8;" data-i18n="your_order">ការកុម្ម៉ង់របស់អ្នក</div>
        <div style="font-size:16px; font-weight:800;" id="cartTotal">$0.00</div>
      </div>
    </div>
    <div class="cart-bar-cta">
      <span data-i18n="view_cart">មើលកន្ត្រក</span> →
    </div>
  </div>

  <!-- Cart Drawer Modal -->
  <div class="modal-backdrop" id="cartModal">
    <div class="modal-sheet">
      <div class="sheet-header">
        <h3 class="sheet-title" data-i18n="cart_title">🛒 កន្ត្រកទំនិញរបស់អ្នក</h3>
        <button class="btn-close" data-close="cartModal" type="button">✕</button>
      </div>

      <div id="cartItemsList"></div>

      <div style="margin-top: 14px;">
        <label style="font-size: 13px; font-weight: 600; color: var(--ink-soft);" data-i18n="order_note_label">
          កំណត់ចំណាំបន្ថែម (ឧ. ស្ករតិច, ទឹកកកតិច, មិនដាក់ម្ទេស)
        </label>
        <textarea id="orderNote" class="note-input" rows="2" placeholder="សរសេរការបញ្ជាក់បន្ថែមនៅទីនេះ..."></textarea>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; margin: 18px 0 14px; font-size:18px; font-weight:800;">
        <span data-i18n="total">សរុប</span>
        <span id="cartModalTotal" style="color: var(--accent-dark);">$0.00</span>
      </div>

      <button class="btn-primary" id="submitOrderBtn" type="button" data-i18n="confirm_order">
        បញ្ជាក់ការកុម្ម៉ង់ (Send Order)
      </button>
    </div>
  </div>

  <!-- Call Service Modal -->
  <div class="modal-backdrop" id="serviceModal">
    <div class="modal-sheet">
      <div class="sheet-header">
        <h3 class="sheet-title" data-i18n="service_modal_title">🔔 ជូនដំណឹងទៅបុគ្គលិក (Service)</h3>
        <button class="btn-close" data-close="serviceModal" type="button">✕</button>
      </div>

      <div class="service-quick-grid">
        <button class="service-option-btn" data-alert="CALL_STAFF" type="button">
          <span class="emoji">🙋‍♂️</span>
          <span data-i18n="opt_call_staff">ហៅបុគ្គលិក</span>
        </button>
        <button class="service-option-btn" data-alert="REQUEST_BILL" type="button">
          <span class="emoji">🧾</span>
          <span data-i18n="opt_request_bill">សុំគិតលុយ</span>
        </button>
        <button class="service-option-btn" data-alert="WATER" type="button">
          <span class="emoji">🥤</span>
          <span data-i18n="opt_water">សុំទឹកផឹកបន្ថែម</span>
        </button>
        <button class="service-option-btn" data-alert="OTHER" type="button">
          <span class="emoji">💬</span>
          <span data-i18n="opt_other">សំណើផ្សេងៗ</span>
        </button>
      </div>

      <input type="text" id="serviceCustomMsg" class="note-input" placeholder="សារបន្ថែម (ស្រេចចិត្ត)...">
    </div>
  </div>

  <div class="toast" id="toast"></div>

  <script>
    window.SAUBER_CONFIG = {
      tableCode: <?= json_encode($tableCode, JSON_UNESCAPED_UNICODE) ?>,
      currency: <?= json_encode(APP_CURRENCY) ?>
    };
  </script>
  <script src="assets/js/customer.js"></script>
</body>
</html>
