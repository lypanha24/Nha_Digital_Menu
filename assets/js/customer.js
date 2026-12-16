/**
 * Sauber Digital Menu — Customer Mobile App Logic
 */
(() => {
  const cfg = window.SAUBER_CONFIG || { tableCode: 'T01', currency: '$' };
  const STORAGE_KEY = `sauber_cart_${cfg.tableCode}`;

  const i18n = {
    km: {
      call_staff_short: 'ហៅបុគ្គលិក',
      your_order: 'ការកុម្ម៉ង់របស់អ្នក',
      view_cart: 'មើលកន្ត្រក',
      cart_title: '🛒 កន្ត្រកទំនិញរបស់អ្នក',
      order_note_label: 'កំណត់ចំណាំបន្ថែម (ឧ. ស្ករតិច, ទឹកកកតិច)',
      total: 'សរុប',
      confirm_order: 'បញ្ជាក់ការកុម្ម៉ង់ (Send Order)',
      service_modal_title: '🔔 ជូនដំណឹងទៅបុគ្គលិក (Service)',
      opt_call_staff: 'ហៅបុគ្គលិក',
      opt_request_bill: 'សុំគិតលុយ',
      opt_water: 'សុំទឹកផឹកបន្ថែម',
      opt_other: 'សំណើផ្សេងៗ',
      all: 'ទាំងអស់',
      add: '+ បន្ថែម',
      sold_out: 'អស់ស្តុក',
      popular: '⭐ ពេញនិយម',
      search_placeholder: 'ស្វែងរកមុខម្ហូប ឬភេសជ្ជៈ...',
      empty_menu: 'រកមិនឃើញមុខទំនិញទេ',
      sending: 'កំពុងផ្ញើការកុម្ម៉ង់...',
    },
    en: {
      call_staff_short: 'Call Staff',
      your_order: 'Your Order',
      view_cart: 'View Cart',
      cart_title: '🛒 Your Cart',
      order_note_label: 'Order Note (e.g. less sugar, less ice)',
      total: 'Total',
      confirm_order: 'Confirm & Send Order',
      service_modal_title: '🔔 Alert Service Staff',
      opt_call_staff: 'Call Waiter',
      opt_request_bill: 'Request Bill',
      opt_water: 'Need Water',
      opt_other: 'Other Request',
      all: 'All',
      add: '+ Add',
      sold_out: 'Sold Out',
      popular: '⭐ Popular',
      search_placeholder: 'Search coffee, food, drinks...',
      empty_menu: 'No menu items found',
      sending: 'Sending order...',
    },
  };

  let lang = localStorage.getItem('sauber_lang') || 'km';
  let categories = [];
  let items = [];
  let activeCategory = 'ALL';
  let searchTerm = '';
  let cart = loadCart();

  const els = {
    tableBadge: document.getElementById('tableBadge'),
    langToggle: document.getElementById('langToggle'),
    searchInput: document.getElementById('searchInput'),
    categoryStrip: document.getElementById('categoryStrip'),
    menuGrid: document.getElementById('menuGrid'),
    cartBar: document.getElementById('cartBar'),
    cartCount: document.getElementById('cartCount'),
    cartTotal: document.getElementById('cartTotal'),
    cartModal: document.getElementById('cartModal'),
    cartItemsList: document.getElementById('cartItemsList'),
    cartModalTotal: document.getElementById('cartModalTotal'),
    orderNote: document.getElementById('orderNote'),
    submitOrderBtn: document.getElementById('submitOrderBtn'),
    serviceModal: document.getElementById('serviceModal'),
    openServiceModal: document.getElementById('openServiceModal'),
    serviceCustomMsg: document.getElementById('serviceCustomMsg'),
    toast: document.getElementById('toast'),
  };

  function t(key) {
    return (i18n[lang] && i18n[lang][key]) || key;
  }

  function formatMoney(v) {
    return `${cfg.currency}${Number(v).toFixed(2)}`;
  }

  function loadCart() {
    try {
      return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
    } catch {
      return {};
    }
  }

  function saveCart() {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
  }

  function showToast(msg) {
    els.toast.textContent = msg;
    els.toast.classList.add('show');
    clearTimeout(showToast._timer);
    showToast._timer = setTimeout(() => els.toast.classList.remove('show'), 2800);
  }

  function applyLanguage() {
    document.querySelectorAll('[data-i18n]').forEach((el) => {
      el.textContent = t(el.dataset.i18n);
    });
    els.searchInput.placeholder = t('search_placeholder');
    els.langToggle.textContent = lang === 'km' ? 'EN' : 'ខ្មែរ';
    renderCategories();
    renderMenu();
    renderCartBar();
  }

  function renderCategories() {
    const pills = [
      `<button class="cat-pill ${activeCategory === 'ALL' ? 'active' : ''}" data-cat="ALL">✨ ${t('all')}</button>`,
      ...categories.map((c) => {
        const name = lang === 'km' ? c.name_km : c.name_en;
        return `<button class="cat-pill ${String(activeCategory) === String(c.id) ? 'active' : ''}" data-cat="${c.id}">${c.icon || '🍽️'} ${escapeHtml(name)}</button>`;
      }),
    ];
    els.categoryStrip.innerHTML = pills.join('');
  }

  function renderMenu() {
    const q = searchTerm.trim().toLowerCase();
    const filtered = items.filter((item) => {
      const catMatch = activeCategory === 'ALL' || String(item.category_id) === String(activeCategory);
      const textMatch =
        !q ||
        (item.name_km || '').toLowerCase().includes(q) ||
        (item.name_en || '').toLowerCase().includes(q);
      return catMatch && textMatch;
    });

    if (!filtered.length) {
      els.menuGrid.innerHTML = `<p style="padding:24px; color:var(--muted); grid-column:1/-1; text-align:center;">${t('empty_menu')}</p>`;
      return;
    }

    els.menuGrid.innerHTML = filtered
      .map((item) => {
        const name = lang === 'km' ? item.name_km : item.name_en;
        const desc = lang === 'km' ? item.description_km : item.description_en;
        const avail = Number(item.is_available) === 1;
        const inCart = cart[item.id];
        const fallbackImg = 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?auto=format&fit=crop&w=600&q=80';

        const actionHtml = !avail
          ? `<button class="btn-add" disabled>${t('sold_out')}</button>`
          : inCart
          ? `<div class="qty-control">
               <button class="qty-btn" data-dec="${item.id}">−</button>
               <span class="qty-val">${inCart.qty}</span>
               <button class="qty-btn" data-inc="${item.id}">+</button>
             </div>`
          : `<button class="btn-add" data-inc="${item.id}">${t('add')}</button>`;

        return `
          <article class="menu-card ${avail ? '' : 'sold-out'}">
            <div class="menu-img-wrap">
              <img src="${escapeHtml(item.image_url || fallbackImg)}" alt="${escapeHtml(name)}" loading="lazy">
              ${Number(item.is_popular) === 1 ? `<span class="badge-popular">${t('popular')}</span>` : ''}
              ${!avail ? `<div class="badge-soldout">${t('sold_out')}</div>` : ''}
            </div>
            <div class="menu-body">
              <h3 class="menu-title">${escapeHtml(name)}</h3>
              <p class="menu-desc">${escapeHtml(desc || '')}</p>
              <div class="menu-footer">
                <span class="menu-price">${formatMoney(item.price)}</span>
                ${actionHtml}
              </div>
            </div>
          </article>
        `;
      })
      .join('');
  }

  function renderCartBar() {
    const entries = Object.values(cart);
    const totalQty = entries.reduce((sum, x) => sum + x.qty, 0);
    const totalPrice = entries.reduce((sum, x) => sum + x.qty * Number(x.price), 0);

    els.cartCount.textContent = totalQty;
    els.cartTotal.textContent = formatMoney(totalPrice);
    els.cartModalTotal.textContent = formatMoney(totalPrice);

    if (totalQty > 0) {
      els.cartBar.classList.remove('hidden');
    } else {
      els.cartBar.classList.add('hidden');
    }
  }

  function renderCartDrawer() {
    const entries = Object.values(cart);
    if (!entries.length) {
      els.cartModal.classList.remove('open');
      return;
    }

    els.cartItemsList.innerHTML = entries
      .map((entry) => {
        const name = lang === 'km' ? entry.name_km : entry.name_en;
        return `
          <div class="cart-item-row">
            <div style="flex:1;">
              <div style="font-weight:700; font-size:14.5px;">${escapeHtml(name)}</div>
              <div style="font-size:13px; color:var(--accent-dark); font-weight:600;">
                ${formatMoney(entry.price)} × ${entry.qty} = ${formatMoney(entry.price * entry.qty)}
              </div>
              <input
                type="text"
                class="note-input"
                style="padding:6px 10px; font-size:12px;"
                placeholder="${lang === 'km' ? 'បញ្ជាក់បន្ថែម (ឧ. ផ្អែម 50%)' : 'Item note (e.g. 50% sugar)'}"
                value="${escapeHtml(entry.note || '')}"
                data-item-note="${entry.id}"
              >
            </div>
            <div class="qty-control">
              <button class="qty-btn" data-dec="${entry.id}">−</button>
              <span class="qty-val">${entry.qty}</span>
              <button class="qty-btn" data-inc="${entry.id}">+</button>
            </div>
          </div>
        `;
      })
      .join('');
  }

  function updateQty(itemId, delta) {
    const id = String(itemId);
    const found = items.find((i) => String(i.id) === id);
    if (!found) return;

    if (!cart[id]) {
      cart[id] = {
        id: found.id,
        name_km: found.name_km,
        name_en: found.name_en,
        price: Number(found.price),
        qty: 0,
        note: '',
      };
    }

    cart[id].qty += delta;
    if (cart[id].qty <= 0) {
      delete cart[id];
    }

    saveCart();
    renderMenu();
    renderCartBar();
    if (els.cartModal.classList.contains('open')) {
      renderCartDrawer();
    }
  }

  async function submitOrder() {
    const entries = Object.values(cart);
    if (!entries.length) return;

    els.submitOrderBtn.disabled = true;
    els.submitOrderBtn.textContent = t('sending');

    try {
      const res = await fetch('api/place_order.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          table_code: cfg.tableCode,
          customer_note: els.orderNote.value.trim(),
          items: entries.map((e) => ({ id: e.id, qty: e.qty, note: e.note || '' })),
        }),
      });
      const data = await res.json();
      if (!data.success) {
        throw new Error(data.message || 'Order failed');
      }

      cart = {};
      saveCart();
      els.cartModal.classList.remove('open');
      window.location.href = `order_status.php?code=${encodeURIComponent(data.order_code)}&table=${encodeURIComponent(cfg.tableCode)}`;
    } catch (err) {
      showToast('❌ ' + err.message);
      els.submitOrderBtn.disabled = false;
      els.submitOrderBtn.textContent = t('confirm_order');
    }
  }

  async function sendServiceAlert(alertType) {
    try {
      const res = await fetch('api/call_service.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          table_code: cfg.tableCode,
          alert_type: alertType,
          message: els.serviceCustomMsg.value.trim(),
        }),
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.message);
      els.serviceCustomMsg.value = '';
      els.serviceModal.classList.remove('open');
      showToast('🔔 ' + data.message);
    } catch (err) {
      showToast('❌ ' + err.message);
    }
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  // Event Listeners
  els.langToggle.addEventListener('click', () => {
    lang = lang === 'km' ? 'en' : 'km';
    localStorage.setItem('sauber_lang', lang);
    applyLanguage();
  });

  els.searchInput.addEventListener('input', (e) => {
    searchTerm = e.target.value;
    renderMenu();
  });

  els.categoryStrip.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-cat]');
    if (!btn) return;
    activeCategory = btn.dataset.cat;
    renderCategories();
    renderMenu();
  });

  document.addEventListener('click', (e) => {
    const inc = e.target.closest('[data-inc]');
    if (inc) {
      updateQty(inc.dataset.inc, 1);
      return;
    }
    const dec = e.target.closest('[data-dec]');
    if (dec) {
      updateQty(dec.dataset.dec, -1);
      return;
    }
    const closeBtn = e.target.closest('[data-close]');
    if (closeBtn) {
      document.getElementById(closeBtn.dataset.close)?.classList.remove('open');
      return;
    }
    const alertBtn = e.target.closest('[data-alert]');
    if (alertBtn) {
      sendServiceAlert(alertBtn.dataset.alert);
    }
  });

  els.cartItemsList.addEventListener('input', (e) => {
    const noteId = e.target.dataset.itemNote;
    if (noteId && cart[noteId]) {
      cart[noteId].note = e.target.value;
      saveCart();
    }
  });

  els.cartBar.addEventListener('click', () => {
    renderCartDrawer();
    els.cartModal.classList.add('open');
  });

  els.openServiceModal.addEventListener('click', () => {
    els.serviceModal.classList.add('open');
  });

  els.submitOrderBtn.addEventListener('click', submitOrder);

  // Close modal when clicking backdrop
  [els.cartModal, els.serviceModal].forEach((modal) => {
    modal.addEventListener('click', (e) => {
      if (e.target === modal) modal.classList.remove('open');
    });
  });

  // Initial Load
  async function init() {
    try {
      const res = await fetch(`api/get_menu.php?table=${encodeURIComponent(cfg.tableCode)}`);
      const data = await res.json();
      if (!data.success) throw new Error(data.message || 'Cannot load menu');

      categories = data.categories || [];
      items = data.items || [];
      if (data.table && data.table.table_name) {
        els.tableBadge.textContent = `📍 ${data.table.table_name}`;
      }
      applyLanguage();
    } catch (err) {
      els.menuGrid.innerHTML = `<p style="padding:24px; color:var(--danger); grid-column:1/-1;">❌ ${escapeHtml(err.message)}</p>`;
    }
  }

  init();
})();
