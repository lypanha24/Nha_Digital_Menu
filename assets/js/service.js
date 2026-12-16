/**
 * Sauber Digital Menu — Service Dashboard Live Polling & Web Audio Alert
 */
(() => {
  const CURRENCY = (window.SERVICE_CONFIG && window.SERVICE_CONFIG.currency) || '$';

  let soundEnabled = false;
  let audioCtx = null;
  let lastOrderId = null;
  let lastAlertId = null;
  let activeFilter = 'ALL';
  let currentOrders = [];

  const els = {
    serverClock: document.getElementById('serverClock'),
    soundToggleBtn: document.getElementById('soundToggleBtn'),
    testSoundBtn: document.getElementById('testSoundBtn'),
    alertsSection: document.getElementById('alertsSection'),
    alertsList: document.getElementById('alertsList'),
    ordersBoard: document.getElementById('ordersBoard'),
    filterTabs: document.getElementById('filterTabs'),
    toast: document.getElementById('toast'),
    countAll: document.getElementById('countAll'),
    countPending: document.getElementById('countPending'),
    countPreparing: document.getElementById('countPreparing'),
    countReady: document.getElementById('countReady'),
    countServed: document.getElementById('countServed'),
  };

  function showToast(msg) {
    els.toast.textContent = msg;
    els.toast.classList.add('show');
    clearTimeout(showToast._t);
    showToast._t = setTimeout(() => els.toast.classList.remove('show'), 3200);
  }

  function ensureAudioContext() {
    if (!audioCtx) {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (Ctx) audioCtx = new Ctx();
    }
    if (audioCtx && audioCtx.state === 'suspended') {
      audioCtx.resume();
    }
  }

  /**
   * បង្កើតសំឡេងរោទិ៍ច្បាស់ៗតាម Web Audio API (មិនបាច់ពឹង MP3 ក៏ឮដែរ)
   * type: 'order' (សំឡេង Ding-Dong 2 តុង) | 'alert' (សំឡេងរោទិ៍ 3 ដងលឿន)
   */
  function playAlertSound(type = 'order') {
    if (!soundEnabled) return;
    ensureAudioContext();
    if (!audioCtx) return;

    const now = audioCtx.currentTime;
    const notes = type === 'alert' ? [880, 1100, 880, 1100] : [660, 880, 1046];
    const step = type === 'alert' ? 0.16 : 0.18;

    notes.forEach((freq, idx) => {
      const osc = audioCtx.createOscillator();
      const gain = audioCtx.createGain();
      osc.type = type === 'alert' ? 'triangle' : 'sine';
      osc.frequency.setValueAtTime(freq, now + idx * step);

      gain.gain.setValueAtTime(0.001, now + idx * step);
      gain.gain.exponentialRampToValueAtTime(0.35, now + idx * step + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.001, now + idx * step + step + 0.12);

      osc.connect(gain);
      gain.connect(audioCtx.destination);
      osc.start(now + idx * step);
      osc.stop(now + idx * step + step + 0.14);
    });
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function alertTypeLabel(type) {
    const map = {
      CALL_STAFF: '🙋‍♂️ ហៅបុគ្គលិក',
      REQUEST_BILL: '🧾 សុំគិតលុយ',
      WATER: '🥤 សុំទឹកផឹក',
      OTHER: '💬 សំណើផ្សេងៗ',
    };
    return map[type] || type;
  }

  function statusLabel(status) {
    const map = {
      PENDING: 'Order ថ្មី',
      PREPARING: 'កំពុងរៀបចំ',
      READY: 'រួចរាល់',
      SERVED: 'បានបម្រើ',
    };
    return map[status] || status;
  }

  function renderAlerts(alerts) {
    if (!alerts || !alerts.length) {
      els.alertsSection.style.display = 'none';
      els.alertsList.innerHTML = '';
      return;
    }

    els.alertsSection.style.display = 'block';
    els.alertsList.innerHTML = alerts
      .map(
        (a) => `
        <div class="alert-card">
          <div>
            <div style="font-size:20px; font-weight:800;">តុ ${escapeHtml(a.table_code)}</div>
            <div style="font-weight:700; font-size:14px; margin-top:2px;">${alertTypeLabel(a.alert_type)}</div>
            <div style="font-size:13px; opacity:0.9;">${escapeHtml(a.message)}</div>
          </div>
          <button class="btn-action" style="flex:0 0 auto; background:#fff; color:#991B1B; padding:10px 14px;" data-resolve-alert="${a.id}">
            ✓ ដោះស្រាយរួច
          </button>
        </div>
      `
      )
      .join('');
  }

  function renderOrders() {
    const counts = { ALL: currentOrders.length, PENDING: 0, PREPARING: 0, READY: 0, SERVED: 0 };
    currentOrders.forEach((o) => {
      if (counts[o.status] !== undefined) counts[o.status]++;
    });

    els.countAll.textContent = counts.ALL;
    els.countPending.textContent = counts.PENDING;
    els.countPreparing.textContent = counts.PREPARING;
    els.countReady.textContent = counts.READY;
    els.countServed.textContent = counts.SERVED;

    const list =
      activeFilter === 'ALL'
        ? currentOrders
        : currentOrders.filter((o) => o.status === activeFilter);

    if (!list.length) {
      els.ordersBoard.innerHTML = `
        <div style="grid-column:1/-1; text-align:center; padding:48px 16px; color:#94A3B8; background:#1E293B; border-radius:18px;">
          ☕ មិនទាន់មាន Order ក្នុងផ្នែកនេះទេ
        </div>
      `;
      return;
    }

    els.ordersBoard.innerHTML = list
      .map((order) => {
        const itemsHtml = (order.items || [])
          .map(
            (it) => `
            <li>
              <span>
                <strong style="color:#FDE68A;">${it.quantity}×</strong> ${escapeHtml(it.item_name_km)}
                ${it.item_note ? `<div style="font-size:12px; color:#94A3B8;">📝 ${escapeHtml(it.item_note)}</div>` : ''}
              </span>
              <span style="font-weight:600;">${CURRENCY}${Number(it.subtotal).toFixed(2)}</span>
            </li>
          `
          )
          .join('');

        let actionBtns = '';
        if (order.status === 'PENDING') {
          actionBtns = `
            <button class="btn-action btn-accept" data-order-id="${order.id}" data-next="PREPARING">👨‍🍳 ទទួល Order</button>
            <button class="btn-action btn-cancel" data-order-id="${order.id}" data-next="CANCELLED">✕</button>
          `;
        } else if (order.status === 'PREPARING') {
          actionBtns = `
            <button class="btn-action btn-ready" data-order-id="${order.id}" data-next="READY">🔔 រួចរាល់ (Ready)</button>
          `;
        } else if (order.status === 'READY') {
          actionBtns = `
            <button class="btn-action btn-served" data-order-id="${order.id}" data-next="SERVED">🍽️ បានបម្រើ (Served)</button>
          `;
        } else if (order.status === 'SERVED') {
          actionBtns = `
            <button class="btn-action btn-paid" data-order-id="${order.id}" data-next="PAID">💵 ទូទាត់រួច (Paid)</button>
          `;
        }

        return `
          <article class="order-ticket status-${order.status}">
            <div class="ticket-head">
              <div>
                <div class="ticket-table">តុ ${escapeHtml(order.table_code)}</div>
                <div style="font-size:12px; color:#94A3B8;">${escapeHtml(order.order_code)} • ${escapeHtml(order.created_at)}</div>
              </div>
              <span class="status-badge badge-${order.status}">${statusLabel(order.status)}</span>
            </div>

            <ul class="ticket-items">${itemsHtml}</ul>

            ${order.customer_note ? `<div class="ticket-note">📝 ${escapeHtml(order.customer_note)}</div>` : ''}

            <div style="display:flex; justify-content:space-between; align-items:center; padding-top:6px; border-top:1px solid #334155; font-weight:800;">
              <span style="color:#94A3B8; font-size:13px;">សរុប</span>
              <span style="font-size:18px; color:#38BDF8;">${CURRENCY}${Number(order.total_amount).toFixed(2)}</span>
            </div>

            <div class="ticket-actions">${actionBtns}</div>
          </article>
        `;
      })
      .join('');
  }

  async function pollLive() {
    try {
      const res = await fetch('../api/get_live_orders.php', { cache: 'no-store' });
      const data = await res.json();
      if (!data.success) return;

      els.serverClock.textContent = data.server_time || '';

      // ត្រួតពិនិត្យថាមាន Order ថ្មី ឬ Alert ថ្មី ដើម្បីបន្លឺសំឡេង Alert
      if (lastOrderId !== null && data.latest_pending_order_id > lastOrderId) {
        playAlertSound('order');
        showToast('🔔 មាន Order ថ្មីទើបចូល!');
      }
      if (lastAlertId !== null && data.latest_open_alert_id > lastAlertId) {
        playAlertSound('alert');
        showToast('🚨 មានភ្ញៀវចុចហៅបុគ្គលិក!');
      }

      lastOrderId = data.latest_pending_order_id;
      lastAlertId = data.latest_open_alert_id;

      currentOrders = data.orders || [];
      renderAlerts(data.alerts || []);
      renderOrders();
    } catch (err) {
      console.error('Polling error:', err);
    }
  }

  async function updateOrderStatus(orderId, nextStatus) {
    if (nextStatus === 'CANCELLED' && !confirm('តើអ្នកពិតជាចង់បោះបង់ Order នេះមែនទេ?')) {
      return;
    }
    try {
      const res = await fetch('../api/update_order_status.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: Number(orderId), status: nextStatus }),
      });
      const data = await res.json();
      if (data.success) {
        showToast('✅ ' + data.message);
        pollLive();
      }
    } catch (err) {
      showToast('❌ មានបញ្ហាក្នុងការប្តូរស្ថានភាព');
    }
  }

  async function resolveAlert(alertId) {
    try {
      const res = await fetch('../api/resolve_alert.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ alert_id: Number(alertId) }),
      });
      const data = await res.json();
      if (data.success) {
        showToast('✅ បានដោះស្រាយ Alert រួចរាល់');
        pollLive();
      }
    } catch (err) {
      showToast('❌ មិនអាចដោះស្រាយ Alert បានទេ');
    }
  }

  // Events
  els.soundToggleBtn.addEventListener('click', () => {
    soundEnabled = !soundEnabled;
    if (soundEnabled) {
      ensureAudioContext();
      playAlertSound('order');
      els.soundToggleBtn.textContent = '🔊 សំឡេង Alert: បានបើក';
      els.soundToggleBtn.classList.remove('btn-accept');
      els.soundToggleBtn.classList.add('btn-served');
    } else {
      els.soundToggleBtn.textContent = '🔇 ចុចដើម្បីបើកសំឡេង Alert';
      els.soundToggleBtn.classList.remove('btn-served');
      els.soundToggleBtn.classList.add('btn-accept');
    }
  });

  els.testSoundBtn.addEventListener('click', () => {
    const prev = soundEnabled;
    soundEnabled = true;
    ensureAudioContext();
    playAlertSound('alert');
    soundEnabled = prev;
  });

  els.filterTabs.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-filter]');
    if (!btn) return;
    activeFilter = btn.dataset.filter;
    els.filterTabs.querySelectorAll('.cat-pill').forEach((p) => p.classList.remove('active'));
    btn.classList.add('active');
    renderOrders();
  });

  document.addEventListener('click', (e) => {
    const orderBtn = e.target.closest('[data-order-id]');
    if (orderBtn) {
      updateOrderStatus(orderBtn.dataset.orderId, orderBtn.dataset.next);
      return;
    }
    const resolveBtn = e.target.closest('[data-resolve-alert]');
    if (resolveBtn) {
      resolveAlert(resolveBtn.dataset.resolveAlert);
    }
  });

  // Start Polling every 3 seconds
  pollLive();
  setInterval(pollLive, 3000);
})();
