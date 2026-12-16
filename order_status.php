<?php
/**
 * Sauber Digital Menu — Live Customer Order Status Page
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helpers.php';

$orderCode = trim((string)($_GET['code'] ?? ''));
$tableCode = trim((string)($_GET['table'] ?? 'T01'));
?>
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ស្ថានភាព Order — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand-wrap">
        <div class="brand-logo">S</div>
        <div>
          <div class="brand-title"><?= e(APP_NAME) ?></div>
          <div class="table-pill">📍 តុ <?= e($tableCode) ?></div>
        </div>
      </div>
      <a href="index.php?table=<?= urlencode($tableCode) ?>" class="btn-icon" style="text-decoration:none;">
        ← កុម្ម៉ង់បន្ថែម
      </a>
    </div>
  </header>

  <main class="app-container">
    <div class="status-card" id="statusContainer">
      <p style="color:var(--muted);">កំពុងពិនិត្យស្ថានភាព Order...</p>
    </div>
  </main>

  <script>
    const ORDER_CODE = <?= json_encode($orderCode, JSON_UNESCAPED_UNICODE) ?>;
    const CURRENCY = <?= json_encode(APP_CURRENCY) ?>;
    const STATUS_ORDER = ['PENDING', 'PREPARING', 'READY', 'SERVED'];
    const STATUS_LABELS = {
      PENDING: { km: 'បានផ្ញើ Order', desc: 'កំពុងរង់ចាំបុគ្គលិកទទួល Order របស់អ្នក...' },
      PREPARING: { km: 'កំពុងរៀបចំ', desc: 'ផ្ទះបាយ/បារីស្តា កំពុងរៀបចំជូនអ្នកហើយ!' },
      READY: { km: 'រួចរាល់', desc: 'ម្ហូប/ភេសជ្ជៈរួចរាល់ហើយ បុគ្គលិកកំពុងលើកមកជូន!' },
      SERVED: { km: 'បានបម្រើរួច', desc: 'សូមពិសាដោយរីករាយ! អរគុណសម្រាប់ការគាំទ្រ។' },
      PAID: { km: 'បានទូទាត់រួច', desc: 'អរគុណច្រើន! សង្ឃឹមថានឹងជួបអ្នកម្តងទៀត។' },
      CANCELLED: { km: 'បានបោះបង់', desc: 'Order នេះត្រូវបានបោះបង់។' }
    };

    async function fetchStatus() {
      if (!ORDER_CODE) {
        document.getElementById('statusContainer').innerHTML = '<p>មិនមានលេខកូដ Order ទេ។</p>';
        return;
      }
      try {
        const res = await fetch(`api/get_order_status.php?code=${encodeURIComponent(ORDER_CODE)}`);
        const data = await res.json();
        if (!data.success) throw new Error(data.message);
        renderOrder(data.order);
      } catch (err) {
        document.getElementById('statusContainer').innerHTML = `<p style="color:var(--danger);">❌ ${err.message}</p>`;
      }
    }

    function renderOrder(order) {
      const idx = STATUS_ORDER.indexOf(order.status === 'PAID' ? 'SERVED' : order.status);
      const meta = STATUS_LABELS[order.status] || { km: order.status, desc: '' };

      const stepsHtml = STATUS_ORDER.map((st, i) => {
        const cls = i < idx ? 'done' : (i === idx ? 'active' : '');
        const icons = ['📩', '👨‍🍳', '🔔', '✅'];
        return `
          <div class="step-item ${cls}">
            <div class="step-dot">${icons[i]}</div>
            <div>${STATUS_LABELS[st].km}</div>
          </div>
        `;
      }).join('');

      const itemsHtml = (order.items || []).map((it) => `
        <div style="display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px dashed var(--border); font-size:14px;">
          <div>
            <strong>${it.quantity}×</strong> ${it.item_name_km}
            ${it.item_note ? `<div style="font-size:12px; color:var(--muted);">📝 ${it.item_note}</div>` : ''}
          </div>
          <div style="font-weight:700;">${CURRENCY}${Number(it.subtotal).toFixed(2)}</div>
        </div>
      `).join('');

      document.getElementById('statusContainer').innerHTML = `
        <div style="text-align:center;">
          <div style="font-size:13px; color:var(--muted);">លេខកូដ Order</div>
          <h2 style="font-size:24px; font-weight:800; color:var(--accent-dark);">${order.order_code}</h2>
          <p style="margin-top:6px; font-weight:600;">${meta.desc}</p>
        </div>

        <div class="stepper">${stepsHtml}</div>

        <div style="margin-top:16px;">
          <h4 style="margin-bottom:8px; font-size:14px; color:var(--muted);">បញ្ជីមុខទំនិញ</h4>
          ${itemsHtml}
          <div style="display:flex; justify-content:space-between; padding-top:12px; font-size:17px; font-weight:800;">
            <span>សរុប</span>
            <span style="color:var(--accent-dark);">${CURRENCY}${Number(order.total_amount).toFixed(2)}</span>
          </div>
        </div>
      `;
    }

    fetchStatus();
    setInterval(fetchStatus, 4000);
  </script>
</body>
</html>
