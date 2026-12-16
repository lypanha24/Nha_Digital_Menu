<?php
/**
 * Sauber Digital Menu — Service / Kitchen Live Alert Dashboard
 * បើកលើ Tablet ឬ PC នៅតុ Service ដើម្បីទទួល Order និងសំឡេង Alert ភ្លាមៗ
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Service Live Alert — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="service-mode">

  <header class="service-header">
    <div style="display:flex; align-items:center; gap:12px;">
      <div class="brand-logo">S</div>
      <div>
        <div style="font-size:18px; font-weight:800;">Service Live Dashboard</div>
        <div style="font-size:12px; color:#94A3B8;">
          <span style="color:#22C55E;">● LIVE</span> • ឆែកទិន្នន័យរាល់ 3 វិនាទី • <span id="serverClock">--:--:--</span>
        </div>
      </div>
    </div>

    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
      <button id="soundToggleBtn" type="button" class="btn-action btn-accept" style="flex:0 0 auto; padding:9px 14px;">
        🔇 ចុចដើម្បីបើកសំឡេង Alert
      </button>
      <button id="testSoundBtn" type="button" class="btn-action btn-cancel" style="padding:9px 14px; color:#E2E8F0;">
        🔔 សាកសំឡេង
      </button>
      <a href="../admin/index.php" class="btn-action btn-cancel" style="text-decoration:none; color:#E2E8F0; padding:9px 14px;">
        ⚙️ Admin
      </a>
    </div>
  </header>

  <main class="service-main">
    <!-- Urgent Service Call Alerts -->
    <section id="alertsSection" style="display:none;">
      <h2 style="font-size:15px; font-weight:700; color:#FCA5A5; margin-bottom:10px;">
        🚨 ការហៅបុគ្គលិកពីតុភ្ញៀវ (Urgent Service Calls)
      </h2>
      <div class="alert-banner-list" id="alertsList"></div>
    </section>

    <!-- Status Filter Bar -->
    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; margin-bottom:16px;">
      <div style="display:flex; flex-wrap:wrap; gap:8px;" id="filterTabs">
        <button class="cat-pill active" data-filter="ALL">ទាំងអស់ (<span id="countAll">0</span>)</button>
        <button class="cat-pill" data-filter="PENDING">🔔 Order ថ្មី (<span id="countPending">0</span>)</button>
        <button class="cat-pill" data-filter="PREPARING">👨‍🍳 កំពុងរៀបចំ (<span id="countPreparing">0</span>)</button>
        <button class="cat-pill" data-filter="READY">✅ រួចរាល់ (<span id="countReady">0</span>)</button>
        <button class="cat-pill" data-filter="SERVED">🍽️ បានបម្រើ (<span id="countServed">0</span>)</button>
      </div>
    </div>

    <!-- Live Orders Board -->
    <section class="orders-board" id="ordersBoard">
      <p style="color:#94A3B8;">កំពុងភ្ជាប់ទៅប្រព័ន្ធ...</p>
    </section>
  </main>

  <div class="toast" id="toast"></div>

  <script>
    window.SERVICE_CONFIG = {
      currency: <?= json_encode(APP_CURRENCY) ?>
    };
  </script>
  <script src="../assets/js/service.js"></script>
</body>
</html>
