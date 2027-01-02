(() => {
  const cfg = window.SAUBER_CONFIG;
  const ui = window.CustomerUI;
  const $ = id => document.getElementById(id);
  const t = ui.t;
  const storageKey = 'sauber_cart_' + cfg.tableCode;
  const requestKey = storageKey + '_request';
  const noteKey = storageKey + '_note';
  const orderTypeKey = storageKey + '_type';
  const reorderKey = 'sauber_reorder_' + cfg.tableCode;
  const sheets = [$('productModal'), $('cartModal'), $('serviceModal')];
  let categories = [], items = [], activeOrders = [];
  let ready = false, submitting = false, sendingAlert = false, pollingOrders = false;
  let category = 'ALL', search = '', selectedAlertType = 'CALL_STAFF';
  let orderType = ui.storage.get(orderTypeKey) === 'TAKEAWAY' ? 'TAKEAWAY' : 'DINE_IN';
  const DRINK_CHIPS = [
    {km:'🧊 បំបែកទឹកកក', en:'🧊 Separate ice'},
    {km:'🍯 ផ្អែមតិច', en:'🍯 Less sweet'},
    {km:'☕ ក្ដៅ', en:'☕ Hot'},
    {km:'🥡 ខ្ចប់ទៅផ្ទះ', en:'🥡 Takeaway'}
  ];
  const FOOD_CHIPS = [
    {km:'🌶 អត់ហឹរ', en:'🌶 No spicy'},
    {km:'🥬 អត់បន្លែ', en:'🥬 No veggies'},
    {km:'🧂 អត់ប៊ីចេង', en:'🧂 No MSG'},
    {km:'🧄 អត់ខ្ទឹម', en:'🧄 No garlic'},
    {km:'🥡 ខ្ចប់ទៅផ្ទះ', en:'🥡 Takeaway'}
  ];
  const ORDER_CHIPS = [
    {km:'⚡ ប្រញាប់បន្តិច', en:'⚡ Urgent'},
    {km:'🥢 សុំស្លាបព្រា-ចង្កឹះ', en:'🥢 Cutlery'},
    {km:'🥣 សុំទឹកជ្រលក់ថែម', en:'🥣 Extra sauce'},
    {km:'🌶 អត់ហឹរ', en:'🌶 No spicy'},
    {km:'🧂 អត់ប៊ីចេង', en:'🧂 No MSG'}
  ];
  const ITEM_BADGES = {
    best:  {km:'🔥 លក់ដាច់', en:'🔥 Best Seller', cls:'badge-best'},
    new:   {km:'✨ ថ្មី', en:'✨ New', cls:'badge-new'},
    promo: {km:'⚡ ប្រូម៉ូសិន', en:'⚡ Promo', cls:'badge-promo'},
    rec:   {km:'⭐ ណែនាំ', en:'⭐ Recommended', cls:'badge-rec'}
  };
  let cart = {};
  let product = null;
  let lastCartCount = null;
  let carouselTimer = null;
  let clearCartConfirmTimer = null;
  let orbInFlight = false;
  const closingSheets = new WeakSet();
  const prevItemQtys = new Map();
  const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

  function newKey() {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), value => value.toString(16).padStart(2, '0')).join('');
  }

  function triggerPop(node) {
    if (!node || reducedMotion.matches || typeof node.animate !== 'function') return;
    node.getAnimations().forEach(anim => anim.cancel());
    node.animate(
      [{transform: 'scale(1)'}, {transform: 'scale(1.26)'}, {transform: 'scale(1)'}],
      {duration: 220, easing: 'cubic-bezier(0.34, 1.56, 0.64, 1)'}
    );
  }

  function captureOriginRect(sourceEl) {
    if (!sourceEl || reducedMotion.matches) return null;
    const rect = sourceEl.getBoundingClientRect();
    return (rect.width || rect.height) ? rect : null;
  }

  function flyToCart(originRect, deltaQty = 1) {
    if (!originRect || reducedMotion.matches || typeof document.body.animate !== 'function') return;
    const cartBar = $('cartBar');
    const useBar = cartBar && !cartBar.hidden;
    const destEl = (useBar ? $('cartCount') || cartBar : $('navCart')) || cartBar;
    if (!destEl) return;
    const destRect = destEl.getBoundingClientRect();
    if (!destRect.width && !destRect.height) return;

    const startX = originRect.left + originRect.width / 2;
    const startY = originRect.top + originRect.height / 2;
    const endX = destRect.left + destRect.width / 2;
    const endY = destRect.top + destRect.height / 2;
    const dx = endX - startX;
    const dy = endY - startY;
    const distance = Math.hypot(dx, dy);
    const duration = Math.round(Math.min(460, Math.max(330, 260 + distance * 0.3)));

    const flyX = document.createElement('div');
    flyX.className = 'customer-fly-x';
    flyX.setAttribute('aria-hidden', 'true');
    if (typeof flyX.showPopover === 'function') flyX.setAttribute('popover', 'manual');

    const flyY = document.createElement('div');
    flyY.className = 'customer-fly-y';

    const pill = document.createElement('span');
    pill.className = 'customer-fly-orb';
    pill.textContent = '+' + Math.max(1, Number(deltaQty) || 1);

    flyY.appendChild(pill);
    flyX.appendChild(flyY);
    document.body.appendChild(flyX);
    if (typeof flyX.showPopover === 'function') {
      try { flyX.showPopover(); } catch {}
    }

    const hop = dy > 20 ? Math.min(0.28, Math.max(0.12, 24 / dy)).toFixed(3) : '0';
    const yEasing = dy > 20 ? `cubic-bezier(0.36, -${hop}, 0.72, 1)` : 'cubic-bezier(0.25, 0.9, 0.38, 1)';

    flyX.animate(
      [
        {transform: `translate3d(${startX.toFixed(1)}px, 0, 0)`},
        {transform: `translate3d(${endX.toFixed(1)}px, 0, 0)`}
      ],
      {duration, easing: 'cubic-bezier(0.18, 0.86, 0.34, 1)', fill: 'forwards'}
    );

    flyY.animate(
      [
        {transform: `translate3d(0, ${startY.toFixed(1)}px, 0)`},
        {transform: `translate3d(0, ${endY.toFixed(1)}px, 0)`}
      ],
      {duration, easing: yEasing, fill: 'forwards'}
    );

    const scaleAnim = pill.animate(
      [
        {transform: 'scale(0.95)', opacity: 1},
        {transform: 'scale(0.88)', opacity: 1, offset: 0.78},
        {transform: 'scale(0.42)', opacity: 0}
      ],
      {duration, easing: 'cubic-bezier(0.25, 0.1, 0.4, 1)', fill: 'forwards'}
    );

    const cleanup = () => {
      if (flyX.isConnected) flyX.remove();
    };
    scaleAnim.onfinish = () => {
      cleanup();
      const countEl = $('cartCount');
      if (countEl) {
        const roll = document.createElement('span');
        roll.className = 'customer-digit-roll';
        roll.textContent = countEl.textContent;
        countEl.replaceChildren(roll);
        triggerPop(countEl);
      }
      triggerPop($('navCartCount'));
    };
    scaleAnim.oncancel = cleanup;
  }

  function itemById(id) { return items.find(item => String(item.id) === String(id)); }
  function cents(amount) { return Math.round(Number(amount) * 100); }
  function priceText(amount) { return ui.money(amount / 100); }
  function khrFromCents(amountCents) { return ui.khr(amountCents / 100); }

  function normalizedSelection(item, old = {}) {
    if (!old || typeof old !== 'object' || Array.isArray(old)) return null;
    const groups = item.options || [];
    if (Object.keys(old).some(key => !groups.some(group => group.id === key))) return null;
    const selection = {};
    for (const group of groups) {
      const value = old[group.id] ?? group.default;
      const choices = group.choices.map(choice => choice.id);
      if (group.multiple) {
        if (!Array.isArray(value) || value.some(choice => !choices.includes(choice))) return null;
        selection[group.id] = choices.filter(choice => value.includes(choice));
      } else {
        if (!choices.includes(value)) return null;
        selection[group.id] = value;
      }
    }
    return selection;
  }

  function selectedChoices(item, selection) {
    const results = [];
    for (const group of item.options || []) {
      const values = group.multiple ? selection[group.id] : [selection[group.id]];
      for (const choice of group.choices) {
        if (values.includes(choice.id)) results.push({ group, choice });
      }
    }
    return results;
  }

  function unitCents(item, selection) {
    return cents(item.price) + selectedChoices(item, selection)
      .reduce((total, value) => total + Number(value.choice.price_delta_cents), 0);
  }
  function selectedText(item, selection) {
    return selectedChoices(item, selection).map(({group, choice}) => ui.label(group) + ': ' + ui.label(choice)).join(' · ');
  }

  function saveCart() { ui.storage.set(storageKey, JSON.stringify(cart)); }
  function cartEntries() { return Object.entries(cart); }
  function linesForItem(itemId) {
    return cartEntries().filter(([, line]) => String(line.id) === String(itemId));
  }
  function cartTotals() {
    return cartEntries().reduce((sum, [, line]) => {
      const item = itemById(line.id);
      if (!item) return sum;
      sum.count += line.qty;
      sum.cents += unitCents(item, line.options) * line.qty;
      return sum;
    }, {count:0, cents:0});
  }

  function restoreCart() {
    let saved = {};
    try { saved = JSON.parse(ui.storage.get(storageKey) || '{}') || {}; } catch {}
    let changed = false;
    cart = {};
    for (const [key, line] of Object.entries(saved)) {
      const item = line && itemById(line.id);
      const qty = Number(line?.qty);
      const selection = item && normalizedSelection(item, line.options || {});
      if (!item || Number(item.is_available) !== 1 || !selection || !Number.isInteger(qty) || qty < 1 ||
          Object.keys(cart).length >= 100) {
        changed = true;
        continue;
      }
      const price = unitCents(item, selection) / 100;
      if (line.price != null && cents(line.price) !== cents(price)) changed = true;
      cart[key] = {id:item.id, options:selection, qty:Math.min(qty,99), note:String(line.note || '').slice(0,200), price};
    }
    saveCart();
    if (changed) ui.notify(t('cart_changed'), true);
  }

  function closeSheet(sheet, immediate = false) {
    if (!sheet || !sheet.open) return;
    if (immediate || reducedMotion.matches) {
      closingSheets.delete(sheet);
      sheet.classList.remove('is-closing', 'is-dragging', 'is-snapping');
      sheet.style.removeProperty('--sheet-drag-y');
      sheet.style.transform = '';
      sheet.close();
      return;
    }
    if (closingSheets.has(sheet)) return;
    closingSheets.add(sheet);
    const toast = $('toast');
    if (toast && sheet.contains(toast)) document.body.appendChild(toast);
    sheet.classList.remove('is-dragging', 'is-snapping');
    sheet.classList.add('is-closing');
    let done = false;
    const finalize = () => {
      if (done) return;
      done = true;
      closingSheets.delete(sheet);
      sheet.classList.remove('is-closing');
      sheet.style.removeProperty('--sheet-drag-y');
      sheet.style.transform = '';
      if (sheet.open) sheet.close();
    };
    sheet.addEventListener('animationend', event => {
      if (event.target === sheet) finalize();
    }, {once: true});
    setTimeout(finalize, 280);
  }

  function showSheet(sheet) {
    sheets.forEach(other => { if (other !== sheet) closeSheet(other, true); });
    closingSheets.delete(sheet);
    sheet.classList.remove('is-closing', 'is-dragging', 'is-snapping');
    sheet.style.removeProperty('--sheet-drag-y');
    sheet.style.transform = '';
    if (!sheet.open) {
      sheet.showModal();
      sheet.classList.add('open');
      sheet.querySelector('.customer-sheet-body')?.scrollTo(0, 0);
    }
    document.body.classList.add('customer-sheet-open');
  }

  sheets.forEach(sheet => {
    let backdropPressed = false;
    function outside(event) {
      const rect = sheet.getBoundingClientRect();
      return event.target === sheet && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom);
    }
    sheet.addEventListener('pointerdown', event => { backdropPressed = outside(event); });
    sheet.addEventListener('pointercancel', () => { backdropPressed = false; });
    sheet.addEventListener('click', event => {
      if (backdropPressed && outside(event)) closeSheet(sheet);
      backdropPressed = false;
    });
    sheet.addEventListener('cancel', event => {
      event.preventDefault();
      closeSheet(sheet);
    });
    sheet.addEventListener('close', () => {
      sheet.classList.remove('open', 'is-closing', 'is-dragging', 'is-snapping');
      sheet.style.transform = '';
      if (!sheets.some(other => other.open)) document.body.classList.remove('customer-sheet-open');
    });

    // Touch / pointer drag-to-dismiss on the sheet header grabber
    const header = sheet.querySelector('.customer-sheet-header');
    if (header) {
      let dragId = null, startY = 0, lastY = 0, lastTime = 0, velocity = 0;
      header.addEventListener('pointerdown', event => {
        if (reducedMotion.matches || event.button > 0 || event.target.closest('button')) return;
        dragId = event.pointerId;
        startY = lastY = event.clientY;
        lastTime = performance.now();
        velocity = 0;
        header.setPointerCapture?.(dragId);
      });
      header.addEventListener('pointermove', event => {
        if (event.pointerId !== dragId) return;
        const now = performance.now();
        const dy = Math.max(0, event.clientY - startY);
        const dt = Math.max(1, now - lastTime);
        velocity = (event.clientY - lastY) / dt;
        lastY = event.clientY;
        lastTime = now;
        if (dy > 4) {
          sheet.classList.add('is-dragging');
          sheet.classList.remove('is-snapping');
          sheet.style.transform = `translateY(${dy.toFixed(1)}px)`;
        }
      });
      function finishDrag(event) {
        if (event.pointerId !== dragId) return;
        const dy = Math.max(0, event.clientY - startY);
        header.releasePointerCapture?.(dragId);
        dragId = null;
        if (!sheet.classList.contains('is-dragging')) return;
        sheet.classList.remove('is-dragging');
        if (event.type !== 'pointercancel' && (dy > 78 || (dy > 26 && velocity > 0.55))) {
          sheet.style.setProperty('--sheet-drag-y', `${dy.toFixed(1)}px`);
          sheet.style.transform = '';
          closeSheet(sheet);
        } else {
          sheet.classList.add('is-snapping');
          sheet.style.transform = '';
          setTimeout(() => sheet.classList.remove('is-snapping'), 270);
        }
      }
      header.addEventListener('pointerup', finishDrag);
      header.addEventListener('pointercancel', finishDrag);
    }
  });
  document.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => closeSheet($(button.dataset.close))));

  // Sticky search & category bar floating elevation on scroll
  const controlsEl = $('customerControls');
  if (controlsEl) {
    let scrollTick = false;
    window.addEventListener('scroll', () => {
      if (scrollTick) return;
      scrollTick = true;
      requestAnimationFrame(() => {
        scrollTick = false;
        controlsEl.classList.toggle('is-stuck', controlsEl.getBoundingClientRect().top <= 76 && window.scrollY > 40);
      });
    }, {passive: true});
  }

  function renderActiveOrders() {
    const banner = $('activeOrderBanner');
    const navBadge = $('navOrdersCount');
    if (navBadge) {
      const prev = navBadge.textContent;
      navBadge.textContent = String(activeOrders.length);
      navBadge.hidden = activeOrders.length === 0;
      if (activeOrders.length > 0 && prev !== String(activeOrders.length)) triggerPop(navBadge);
    }
    if (!banner) return;
    if (!activeOrders.length) {
      banner.hidden = true;
      banner.replaceChildren();
      return;
    }
    const rank = {READY: 0, PREPARING: 1, PENDING: 2, SERVED: 3};
    const sorted = [...activeOrders].sort((a, b) => (rank[a.status] ?? 9) - (rank[b.status] ?? 9));
    const top = sorted[0];
    const tone = top.status === 'READY' ? 'ready' : top.status === 'PREPARING' ? 'preparing' : top.status === 'SERVED' ? 'served' : 'pending';
    banner.className = 'customer-live-order tone-' + tone;
    banner.href = activeOrders.length === 1
      ? 'order?code=' + encodeURIComponent(top.order_code) + '&table=' + encodeURIComponent(cfg.tableCode)
      : 'history?table=' + encodeURIComponent(cfg.tableCode);

    const pulse = ui.text('span', 'live-order-dot');
    pulse.setAttribute('aria-hidden', 'true');
    const body = ui.text('div', 'live-order-body');
    const titleText = activeOrders.length === 1
      ? top.order_code + ' · ' + ui.statusLabel(top.status)
      : activeOrders.length + ' ' + t('active_orders_count') + ' · ' + ui.statusLabel(top.status);
    body.append(
      ui.text('strong', 'live-order-title', titleText),
      ui.text('span', 'live-order-desc', ui.statusDescription(top.status))
    );
    const cta = ui.text('span', 'live-order-cta', t('track_order'));
    cta.dataset.uiIcon = 'chevron-right';
    banner.replaceChildren(pulse, body, cta);
    banner.hidden = false;
  }

  async function pollActiveOrders() {
    if (!ready || pollingOrders || document.hidden || !activeOrders.length) return;
    pollingOrders = true;
    try {
      const response = await fetch('api/get_order_history.php?table=' + encodeURIComponent(cfg.tableCode), {cache: 'no-store'});
      const data = await response.json();
      if (data.success && Array.isArray(data.orders)) {
        if (data.exchange_rate) ui.setExchangeRate(data.exchange_rate);
        activeOrders = data.orders.filter(order => ['PENDING', 'PREPARING', 'READY', 'SERVED'].includes(order.status));
        renderActiveOrders();
      }
    } catch {}
    finally { pollingOrders = false; }
  }

  function renderCategories() {
    const wrapper = $('categoryStrip');
    const choices = [{id:'ALL',name_km:t('all'),name_en:t('all'),icon_name:'grid-2x2'}, ...categories];
    wrapper.replaceChildren();
    choices.forEach(choice => {
      const selected = String(choice.id) === String(category);
      const button = ui.text('button', 'customer-category' + (selected ? ' selected' : ''));
      button.type = 'button';
      button.dataset.category = choice.id;
      button.setAttribute('aria-pressed', String(selected));
      const icon = ui.text('span','category-icon'); icon.setAttribute('aria-hidden','true');
      if (choice.id === 'ALL') icon.dataset.uiIcon='grid-2x2';
      else icon.append(ui.categoryIcon(choice.icon_name));
      button.append(icon, ui.text('span','',ui.label(choice)));
      wrapper.appendChild(button);
      if (selected) {
        requestAnimationFrame(() => button.scrollIntoView({inline:'center', block:'nearest', behavior: reducedMotion.matches ? 'auto' : 'smooth'}));
      }
    });
  }

  function stopCarousel() {
    if (carouselTimer) {
      clearInterval(carouselTimer);
      carouselTimer = null;
    }
  }

  function renderFeatured() {
    stopCarousel();
    const featured = $('featured');
    const popularItems = items.filter(item => Number(item.is_available) === 1 && Number(item.is_popular) === 1);
    featured.hidden = !popularItems.length || category !== 'ALL' || Boolean(search.trim());
    if (featured.hidden) {
      featured.replaceChildren();
      return;
    }
    const track = ui.text('div', 'featured-track' + (popularItems.length > 1 ? ' is-carousel' : ''));
    const dotsWrap = popularItems.length > 1 ? ui.text('div', 'featured-dots') : null;
    const slides = [];
    const dotButtons = [];
    let activeIndex = 0;
    let paused = false;

    function syncDots(playing) {
      dotButtons.forEach((dot, idx) => {
        const isActive = idx === activeIndex;
        dot.classList.toggle('active', isActive);
        dot.classList.remove('is-playing');
        if (isActive && playing && !reducedMotion.matches) {
          void dot.offsetWidth;
          dot.classList.add('is-playing');
        }
      });
    }

    popularItems.forEach((item, index) => {
      const slide = ui.text('article', 'featured-item');
      const body = ui.text('div', 'featured-content');
      const topRow = ui.text('div', 'featured-top-row');
      const popular = ui.text('span', 'featured-label', t('popular'));
      popular.dataset.uiIcon = 'star';
      topRow.appendChild(popular);
      if (popularItems.length > 1) {
        topRow.appendChild(ui.text('span', 'featured-counter', (index + 1) + ' / ' + popularItems.length));
      }
      const priceWrap = ui.text('p', 'featured-price');
      priceWrap.append(ui.text('strong', '', ui.money(item.price)), ui.text('span', 'featured-khr', ui.khr(item.price)));
      const button = ui.text('button', 'featured-action', t('continue_order'));
      button.type = 'button';
      button.dataset.uiIcon = 'arrow-right';
      button.addEventListener('click', event => {
        event.stopPropagation();
        openProduct(item);
      });
      body.append(topRow, ui.text('h2', '', ui.label(item)), priceWrap, button);
      slide.append(body, ui.picture(item.image_url, 'featured-image', ui.label(item)));
      slide.addEventListener('click', () => openProduct(item));
      slides.push(slide);
      track.appendChild(slide);

      if (dotsWrap) {
        const dot = ui.text('button', 'featured-dot' + (index === 0 ? ' active' : ''));
        dot.type = 'button';
        dot.setAttribute('aria-label', ui.label(item));
        dot.addEventListener('click', () => {
          activeIndex = index;
          track.scrollTo({left: slide.offsetLeft, behavior: reducedMotion.matches ? 'auto' : 'smooth'});
          restartAutoplay();
        });
        dotButtons.push(dot);
        dotsWrap.appendChild(dot);
      }
    });

    function restartAutoplay() {
      stopCarousel();
      if (popularItems.length <= 1 || reducedMotion.matches) {
        syncDots(false);
        return;
      }
      syncDots(!paused);
      carouselTimer = setInterval(() => {
        if (paused || document.hidden || featured.hidden || sheets.some(s => s.open)) return;
        activeIndex = (activeIndex + 1) % slides.length;
        const nextSlide = slides[activeIndex];
        if (nextSlide) track.scrollTo({left: nextSlide.offsetLeft, behavior: 'smooth'});
        syncDots(true);
      }, 4500);
    }

    if (dotsWrap) {
      let raf = 0;
      track.addEventListener('scroll', () => {
        if (raf) return;
        raf = requestAnimationFrame(() => {
          raf = 0;
          const width = track.clientWidth || 1;
          const nextIdx = Math.min(dotButtons.length - 1, Math.max(0, Math.round(track.scrollLeft / width)));
          if (nextIdx !== activeIndex) {
            activeIndex = nextIdx;
            syncDots(!paused);
          }
        });
      }, {passive: true});
      ['pointerdown', 'mouseenter', 'touchstart'].forEach(ev => {
        featured.addEventListener(ev, () => { paused = true; syncDots(false); }, {passive: true});
      });
      ['pointerup', 'mouseleave', 'touchend', 'touchcancel'].forEach(ev => {
        featured.addEventListener(ev, () => { paused = false; restartAutoplay(); }, {passive: true});
      });
      featured.replaceChildren(track, dotsWrap);
      restartAutoplay();
    } else {
      featured.replaceChildren(track);
    }
  }

  function buildCardActionControl(item, popQty = false) {
    const available = Number(item.is_available) === 1;
    const hasOptions = (item.options || []).length > 0;
    const lines = linesForItem(item.id);
    const totalQty = lines.reduce((sum, [, line]) => sum + line.qty, 0);

    if (!available || totalQty === 0) {
      const add = ui.text('button', 'btn-add customer-add');
      add.dataset.uiIcon = available ? 'plus' : 'ban';
      add.type = 'button';
      add.setAttribute('aria-label', t('add') + ' ' + ui.label(item));
      add.disabled = !available;
      add.addEventListener('click', event => {
        event.stopPropagation();
        if (hasOptions) openProduct(item);
        else {
          const origin = captureOriginRect(add);
          orbInFlight = Boolean(origin);
          const ok = addLine(item, {}, 1, '');
          orbInFlight = false;
          if (ok && origin) flyToCart(origin, 1);
        }
      });
      return add;
    }

    const stepper = ui.text('div', 'card-inline-stepper');
    const minus = ui.text('button', 'card-step-btn');
    minus.type = 'button';
    minus.dataset.uiIcon = 'minus';
    minus.setAttribute('aria-label', t('remove') + ' ' + ui.label(item));
    minus.addEventListener('click', event => {
      event.stopPropagation();
      if (lines.length === 1) changeQty(lines[0][0], -1);
      else openCart();
    });
    const qtyLabel = ui.text('strong', 'card-step-qty', totalQty);
    if (popQty) triggerPop(qtyLabel);
    const plus = ui.text('button', 'card-step-btn plus');
    plus.type = 'button';
    plus.dataset.uiIcon = 'plus';
    plus.disabled = totalQty >= 99 && !hasOptions;
    plus.setAttribute('aria-label', t('add') + ' ' + ui.label(item));
    plus.addEventListener('click', event => {
      event.stopPropagation();
      if (hasOptions) openProduct(item);
      else {
        const origin = captureOriginRect(plus);
        orbInFlight = Boolean(origin);
        let ok = false;
        if (lines.length === 1 && !lines[0][1].note) {
          changeQty(lines[0][0], 1);
          ok = true;
        } else {
          ok = addLine(item, {}, 1, '');
        }
        orbInFlight = false;
        if (ok && origin) flyToCart(origin, 1);
      }
    });
    stepper.append(minus, qtyLabel, plus);
    return stepper;
  }

  function syncMenuCardControls() {
    document.querySelectorAll('.customer-product-card[data-item-id]').forEach(card => {
      const item = itemById(card.dataset.itemId);
      if (!item) return;
      const key = String(item.id);
      const prevQty = prevItemQtys.get(key) ?? 0;
      const totalQty = linesForItem(item.id).reduce((sum, [, line]) => sum + line.qty, 0);
      prevItemQtys.set(key, totalQty);
      const increased = totalQty > prevQty;

      card.classList.toggle('in-cart', totalQty > 0);
      const badge = card.querySelector('.product-cart-badge');
      if (badge) {
        badge.textContent = String(totalQty);
        badge.hidden = totalQty === 0;
        if (increased) triggerPop(badge);
      }
      const actionWrap = card.querySelector('.customer-card-actions');
      if (actionWrap) actionWrap.replaceChildren(buildCardActionControl(item, increased && prevQty > 0));
    });
  }

  function renderMenu(animate = false) {
    if (!ready) return;
    const query = search.trim().toLowerCase();
    const clearBtn = $('searchClear');
    if (clearBtn) {
      clearBtn.hidden = search.length === 0;
      clearBtn.setAttribute('aria-label', t('clear_search'));
    }
    const filtered = items.filter(item =>
      (category === 'ALL' || String(item.category_id) === String(category)) &&
      (!query || [item.name_km,item.name_en,item.description_km,item.description_en].some(value => String(value || '').toLowerCase().includes(query))));
    const selected = categories.find(item => String(item.id) === String(category));
    $('categoryTitle').textContent = selected ? ui.label(selected) : t('all');
    $('itemCount').textContent = filtered.length + ' ' + t('items');
    $('menuContext').textContent = items.length + ' ' + t('items');
    renderFeatured();
    const grid = $('menuGrid');
    grid.replaceChildren();
    if (!filtered.length) { grid.appendChild(ui.text('p','customer-empty customer-card-enter',t('empty_menu'))); return; }
    filtered.forEach((item, index) => {
      const available = Number(item.is_available) === 1;
      const totalQty = linesForItem(item.id).reduce((sum, [, line]) => sum + line.qty, 0);
      prevItemQtys.set(String(item.id), totalQty);
      const card = ui.text('article','customer-product-card' + (available ? '' : ' unavailable') + (totalQty > 0 ? ' in-cart' : ''));
      card.dataset.itemId = String(item.id);
      if (animate && index < 14) {
        card.classList.add('customer-card-enter');
        card.style.setProperty('--card-delay', Math.min(index * 36, 180) + 'ms');
      }
      const imageButton = ui.text('button','customer-product-image');
      imageButton.type = 'button';
      imageButton.setAttribute('aria-label',ui.label(item));
      imageButton.appendChild(ui.picture(item.image_url,'',ui.label(item),true));
      const cartBadge = ui.text('span', 'product-cart-badge', totalQty);
      cartBadge.hidden = totalQty === 0;
      imageButton.appendChild(cartBadge);
      const viewIcon=ui.text('span','customer-product-view');viewIcon.dataset.uiIcon='eye';viewIcon.setAttribute('aria-hidden','true');imageButton.append(viewIcon);
      imageButton.addEventListener('click', () => openProduct(item));
      const hlBadge = item.badge_type && ITEM_BADGES[item.badge_type];
      if (hlBadge) {
        imageButton.append(ui.text('span', 'product-badge-tag ' + hlBadge.cls, ui.lang === 'en' ? hlBadge.en : hlBadge.km));
      } else if (Number(item.is_popular) === 1) {
        const popular=ui.text('span','product-popular',t('popular')); popular.dataset.uiIcon='star'; imageButton.append(popular);
      }
      if (!available) imageButton.append(ui.text('span','product-unavailable',t('unavailable')));
      const body = ui.text('div','customer-product-body');
      const title = ui.text('button','customer-product-name',ui.label(item));
      title.type = 'button';
      title.addEventListener('click', () => openProduct(item));
      const metaRow = ui.text('p','customer-product-desc',ui.label(item,'description') || ' ');
      body.append(title, metaRow);
      if ((item.options || []).length && available) {
        const customTag = ui.text('span', 'product-custom-tag', t('customize'));
        body.appendChild(customTag);
      }
      const bottom = ui.text('div','customer-product-bottom');
      const priceStack = ui.text('div', 'customer-price-stack');
      priceStack.append(ui.text('strong','',ui.money(item.price)), ui.text('small','',ui.khr(item.price)));
      const actionWrap = ui.text('div', 'customer-card-actions');
      actionWrap.appendChild(buildCardActionControl(item));
      bottom.append(priceStack, actionWrap);
      body.appendChild(bottom);
      card.append(imageButton,body);
      card.addEventListener('click', event => { if (!event.target.closest('button, .card-inline-stepper')) openProduct(item); });
      grid.appendChild(card);
    });
  }

  function renderCartBar() {
    const totals = cartTotals();
    const cartBar = $('cartBar');
    const wasHidden = cartBar.hidden;
    const shouldShow = totals.count > 0 && ready;
    $('cartCount').textContent = totals.count;
    $('navCartCount').textContent = totals.count;
    $('navCartCount').hidden = totals.count === 0;
    $('cartTotal').textContent = priceText(totals.cents);
    if ($('cartTotalKhr')) $('cartTotalKhr').textContent = khrFromCents(totals.cents);
    $('cartModalTotal').textContent = priceText(totals.cents);
    if ($('cartModalTotalKhr')) $('cartModalTotalKhr').textContent = khrFromCents(totals.cents);
    cartBar.hidden = !shouldShow;
    if (wasHidden && shouldShow && !reducedMotion.matches && typeof cartBar.animate === 'function') {
      queueMicrotask(() => {
        if (!cartBar.hidden) {
          cartBar.animate(
            [{opacity: 0, transform: 'translate(-50%, 16px)'}, {opacity: 1, transform: 'translate(-50%, 0)'}],
            {duration: 240, easing: 'cubic-bezier(0.22, 1, 0.36, 1)'}
          );
        }
      });
    }
    if (lastCartCount !== null && totals.count > lastCartCount && !reducedMotion.matches && !orbInFlight) {
      triggerPop($('navCartCount'));
      triggerPop($('cartCount'));
    }
    lastCartCount = totals.count;
    $('navCart').disabled = !ready;
    $('submitOrderBtn').disabled = !totals.count || submitting;
    const clearCartBtn = $('clearCartBtn');
    if (clearCartBtn) {
      clearCartBtn.hidden = totals.count === 0;
      clearCartBtn.disabled = submitting;
      if (totals.count === 0) resetClearCartConfirm();
    }
    document.body.classList.toggle('has-cart', shouldShow);
    syncMenuCardControls();
  }

  function resetClearCartConfirm() {
    clearTimeout(clearCartConfirmTimer);
    clearCartConfirmTimer = null;
    const btn = $('clearCartBtn');
    if (!btn) return;
    btn.classList.remove('is-confirming');
    btn.textContent = t('clear_cart');
  }

  function splitNoteParts(text) {
    return String(text || '').split(/\s*[·,]\s*/).map(s => s.trim()).filter(Boolean);
  }
  function chipText(chip) { return ui.lang === 'en' ? chip.en : chip.km; }
  function renderQuickChips(container, chips, getValue, setValue) {
    if (!container) return;
    container.replaceChildren();
    const parts = splitNoteParts(getValue());
    chips.forEach(chip => {
      const label = chipText(chip);
      const active = parts.includes(chip.km) || parts.includes(chip.en);
      const btn = ui.text('button', 'quick-note-chip' + (active ? ' active' : ''), label);
      btn.type = 'button';
      btn.setAttribute('aria-pressed', String(active));
      btn.addEventListener('click', () => {
        const current = splitNoteParts(getValue());
        const exists = current.includes(chip.km) || current.includes(chip.en);
        const next = exists
          ? current.filter(part => part !== chip.km && part !== chip.en)
          : [...current, label];
        setValue(next.join(' · ').slice(0, 200));
        renderQuickChips(container, chips, getValue, setValue);
      });
      container.appendChild(btn);
    });
  }
  function syncOrderTypeUI() {
    document.querySelectorAll('[data-order-type]').forEach(btn => {
      const active = btn.dataset.orderType === orderType;
      btn.classList.toggle('selected', active);
      btn.setAttribute('aria-pressed', String(active));
    });
  }
  function renderOrderQuickNotes() {
    renderQuickChips($('orderQuickNotes'), ORDER_CHIPS, () => $('orderNote').value, value => {
      $('orderNote').value = value;
      ui.storage.set(noteKey, value);
    });
  }
  function applyPendingReorder() {
    const raw = ui.storage.get(reorderKey);
    if (!raw) return false;
    ui.storage.remove(reorderKey);
    let saved;
    try { saved = JSON.parse(raw); } catch { return false; }
    if (!Array.isArray(saved) || !saved.length) return false;
    let added = 0, skipped = 0;
    saved.forEach(row => {
      const item = itemById(row.id);
      const qty = Math.min(99, Math.max(1, Number(row.qty) || 1));
      if (!item || Number(item.is_available) !== 1) { skipped++; return; }
      const sel = {};
      (item.options || []).forEach(group => {
        const matches = (row.options || []).filter(opt =>
          opt.group_en === group.name_en || opt.group_km === group.name_km
        );
        if (group.multiple) {
          sel[group.id] = group.choices
            .filter(c => matches.some(m => m.name_en === c.name_en || m.name_km === c.name_km))
            .map(c => c.id);
        } else {
          const found = group.choices.find(c => matches.some(m => m.name_en === c.name_en || m.name_km === c.name_km));
          sel[group.id] = found ? found.id : group.default;
        }
      });
      if (addLine(item, sel, qty, String(row.note || '').slice(0, 200))) added++;
      else skipped++;
    });
    if (added > 0 && skipped > 0) ui.notify(t('reorder_partial'));
    else if (added > 0) ui.notify(t('reorder_added'));
    else ui.notify(t('reorder_unavailable'), true);
    return added > 0;
  }

  function clearEntireCart() {
    if (submitting || !cartEntries().length) return;
    const btn = $('clearCartBtn');
    if (btn && !btn.classList.contains('is-confirming')) {
      btn.classList.add('is-confirming');
      btn.textContent = t('confirm_clear_cart');
      clearTimeout(clearCartConfirmTimer);
      clearCartConfirmTimer = setTimeout(resetClearCartConfirm, 3500);
      return;
    }
    resetClearCartConfirm();
    cart = {};
    orderType = 'DINE_IN';
    saveCart();
    ui.storage.remove(requestKey);
    ui.storage.remove(noteKey);
    ui.storage.remove(orderTypeKey);
    if ($('orderNote')) $('orderNote').value = '';
    syncOrderTypeUI();
    renderOrderQuickNotes();
    renderCartBar();
    renderCart();
    ui.notify(t('cart_cleared'));
  }

  function removeCartLine(key) {
    if (submitting || !cart[key]) return;
    delete cart[key];
    saveCart();
    renderCartBar();
    if ($('cartModal').open) renderCart();
  }

  function sameSelection(a,b) { return JSON.stringify(a) === JSON.stringify(b); }
  function addLine(item, selection, qty, note, editingKey = null) {
    if (submitting || Number(item.is_available) !== 1) return false;
    selection = normalizedSelection(item,selection);
    if (!selection) { ui.notify(t('cart_changed'),true); return false; }
    const same = cartEntries().find(([key,line]) => key !== editingKey &&
      String(line.id) === String(item.id) && sameSelection(line.options,selection) && line.note === note);
    const totalQty = qty + (same ? same[1].qty : 0);
    if (totalQty > 99) { ui.notify(t('max_qty'),true); return false; }
    if (!same && !editingKey && cartEntries().length >= 100) { ui.notify(t('max_cart'),true); return false; }
    if (editingKey) delete cart[editingKey];
    const key = same ? same[0] : (editingKey || newKey());
    cart[key] = {id:item.id,options:selection,qty:totalQty,note,price:unitCents(item,selection)/100};
    saveCart();
    renderCartBar();
    if ($('cartModal').open) renderCart();
    if (editingKey || !orbInFlight) ui.notify(t(editingKey ? 'update_cart' : 'added'));
    return true;
  }

  function updateProductTotal(pop = false) {
    if (!product) return;
    const totalCents = unitCents(product.item, product.selection) * product.qty;
    $('productQuantity').textContent = product.qty;
    if (pop) triggerPop($('productQuantity'));
    $('productMinus').disabled = product.qty <= 1;
    $('productPlus').disabled = product.qty >= 99;
    $('productTotal').textContent = priceText(totalCents) + ' · ' + khrFromCents(totalCents);
    $('productAddBtn').disabled = Number(product.item.is_available) !== 1 || submitting;
  }

  function renderProduct() {
    if (!product) return;
    const {item,selection} = product;
    const holder = $('productContent');
    holder.replaceChildren();
    holder.appendChild(ui.picture(item.image_url,'customer-detail-image',ui.label(item)));
    const title = ui.text('div','product-detail-heading');
    const priceBox = ui.text('div', 'product-detail-price');
    priceBox.append(ui.text('strong','',ui.money(item.price)), ui.text('small','',ui.khr(item.price)));
    title.append(ui.text('h3','',ui.label(item)), priceBox);
    holder.append(title,ui.text('p','product-detail-desc',ui.label(item,'description')));
    if ((item.options || []).length) holder.appendChild(ui.text('p','product-custom-hint',t('custom_hint')));
    item.options.forEach(group => {
      const fieldset = ui.text('fieldset','customer-option-group');
      fieldset.appendChild(ui.text('legend','',ui.label(group) + (group.multiple ? ' · ' + t('optional') : '')));
      const choices = ui.text('div','customer-option-choices');
      group.choices.forEach(choice => {
        const label = ui.text('label','customer-option');
        const input = document.createElement('input');
        input.type = group.multiple ? 'checkbox' : 'radio';
        input.name = 'option-' + group.id;
        input.value = choice.id;
        input.checked = group.multiple ? selection[group.id].includes(choice.id) : selection[group.id] === choice.id;
        const choiceText = ui.text('span','',ui.label(choice));
        const extra = Number(choice.price_delta_cents);
        if (extra !== 0) choiceText.appendChild(ui.text('small','choice-extra',(extra > 0 ? '+' : '−') + priceText(Math.abs(extra))));
        label.append(input,choiceText);
        input.addEventListener('change', () => {
          if (group.multiple) {
            product.selection[group.id] = group.choices.filter(option => {
              const el = [...choices.querySelectorAll('input')].find(input => input.value === option.id);
              return el?.checked;
            }).map(option => option.id);
          } else if (input.checked) {
            product.selection[group.id] = choice.id;
          }
          updateProductTotal();
        });
        choices.appendChild(label);
      });
      fieldset.appendChild(choices);
      holder.appendChild(fieldset);
    });
    const noteChipsWrap = ui.text('div', 'quick-note-chips');
    const noteLabel = ui.text('label','customer-field',t('item_note'));
    const note = document.createElement('textarea');
    note.rows=2; note.maxLength=200; note.placeholder=t('optional_note'); note.value=product.note;
    const chipsList = (item.options || []).length ? DRINK_CHIPS : FOOD_CHIPS;
    const syncNoteChips = () => renderQuickChips(noteChipsWrap, chipsList, () => product.note, val => {
      product.note = val;
      note.value = val;
    });
    note.addEventListener('input', () => { product.note = note.value; syncNoteChips(); });
    syncNoteChips();
    noteLabel.appendChild(note);
    holder.append(noteChipsWrap, noteLabel);
    $('productAddBtn').querySelector('span').textContent = t(product.editingKey ? 'update_cart' : 'add_cart');
    updateProductTotal();
  }

  function openProduct(item, editingKey = null) {
    const line = editingKey ? cart[editingKey] : null;
    const selection = normalizedSelection(item,line?.options || {});
    if (!selection) { ui.notify(t('cart_changed'),true); return; }
    product = {item, selection, qty:line?.qty || 1, note:line?.note || '', editingKey};
    renderProduct();
    showSheet($('productModal'));
  }

  $('productMinus').addEventListener('click', () => { if (product && product.qty>1) { product.qty--; updateProductTotal(true); } });
  $('productPlus').addEventListener('click', () => { if (product && product.qty<99) { product.qty++; updateProductTotal(true); } });
  $('productAddBtn').addEventListener('click', () => {
    if (!product) return;
    const {item,selection,qty,note,editingKey} = product;
    const origin = !editingKey ? captureOriginRect($('productAddBtn')) : null;
    closeSheet($('productModal'));
    orbInFlight = Boolean(origin);
    const ok = addLine(item,selection,qty,note.trim(),editingKey);
    orbInFlight = false;
    if (ok) {
      if (origin) flyToCart(origin, qty);
      if (editingKey) openCart();
    }
  });

  function changeQty(key,delta) {
    const line = cart[key];
    if (!line || submitting) return;
    line.qty = Math.min(99,line.qty+delta);
    if (line.qty<=0) delete cart[key];
    saveCart();
    renderCartBar();
    if ($('cartModal').open) renderCart();
  }

  function renderCart() {
    const holder = $('cartItemsList');
    holder.replaceChildren();
    if (!cartEntries().length) holder.appendChild(ui.text('p','customer-empty',t('cart_empty')));
    cartEntries().forEach(([key,line]) => {
      const item=itemById(line.id);
      if (!item) return;
      const row=ui.text('article','customer-cart-row');
      row.appendChild(ui.picture(item.image_url,'cart-thumb',ui.label(item),true));
      const info=ui.text('div','cart-line-content');
      info.append(ui.text('h3','',ui.label(item)));
      const options=selectedText(item,line.options);
      if (options) info.appendChild(ui.text('p','cart-line-options',options));
      if (line.note) info.appendChild(ui.text('p','cart-line-options',line.note));
      const actions = ui.text('div', 'cart-line-actions');
      const edit=ui.text('button','customer-text-action',t('edit')); edit.dataset.uiIcon='pencil';
      edit.type='button';
      edit.addEventListener('click',() => openProduct(item,key));
      const remove=ui.text('button','customer-text-action is-danger',t('remove')); remove.dataset.uiIcon='trash-2';
      remove.type='button';
      remove.addEventListener('click',() => removeCartLine(key));
      actions.append(edit, remove);
      info.append(actions);
      const lineCents = unitCents(item,line.options)*line.qty;
      const end=ui.text('div','cart-line-tail');
      const priceStack=ui.text('div','cart-line-price');
      priceStack.append(ui.text('strong','',priceText(lineCents)), ui.text('small','',khrFromCents(lineCents)));
      end.appendChild(priceStack);
      const step=ui.text('div','customer-stepper');
      const minus=ui.text('button');minus.dataset.uiIcon='minus';minus.type='button';minus.setAttribute('aria-label',t('remove'));
      minus.addEventListener('click',() => changeQty(key,-1));
      const plus=ui.text('button');plus.dataset.uiIcon='plus';plus.setAttribute('aria-label',t('add'));plus.type='button';plus.disabled=line.qty>=99;
      plus.addEventListener('click',() => changeQty(key,1));
      step.append(minus,ui.text('strong','',line.qty),plus);
      end.appendChild(step);
      row.append(info,end);
      holder.appendChild(row);
    });
    renderCartBar();
  }
  function openCart() {
    if (ready) {
      syncOrderTypeUI();
      renderOrderQuickNotes();
      renderCart();
      showSheet($('cartModal'));
    }
  }

  async function submitOrder() {
    if (submitting || !ready || !cartEntries().length) return;
    submitting = true;
    $('submitOrderBtn').disabled = true;
    $('submitOrderBtn').textContent = t('sending');
    const rawNote = $('orderNote').value.trim();
    const finalNote = orderType === 'TAKEAWAY'
      ? (rawNote.startsWith('[TAKEAWAY]') ? rawNote : ('[TAKEAWAY] ' + rawNote).trim())
      : rawNote;
    const payload = {
      table_code:cfg.tableCode,customer_note:finalNote,
      items:cartEntries().map(([,line]) => {
        const item=itemById(line.id);
        const value={id:line.id,qty:line.qty,price:unitCents(item,line.options)/100,note:line.note};
        if (!sameSelection(line.options,normalizedSelection(item))) value.options=line.options;
        return value;
      })
    };
    const signature=JSON.stringify(payload);
    let pending;
    try { pending=JSON.parse(ui.storage.get(requestKey)); } catch {}
    if (!pending || pending.signature!==signature || !pending.key) {
      pending={signature,key:newKey()};
      ui.storage.set(requestKey,JSON.stringify(pending));
    }
    try {
      const response=await fetch('api/place_order.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':cfg.csrfToken},body:JSON.stringify({...payload,request_key:pending.key})});
      const data=await response.json();
      if (!data.success) throw new Error(ui.message(data,'error_order'));
      cart={};orderType='DINE_IN';saveCart();ui.storage.remove(requestKey);ui.storage.remove(noteKey);ui.storage.remove(orderTypeKey);
      location.href='order?code='+encodeURIComponent(data.order_code)+'&table='+encodeURIComponent(cfg.tableCode);
    } catch(error) {
      ui.notify(error.message || t('error_order'),true);
      submitting=false;
      $('submitOrderBtn').textContent=t('confirm_order');
      renderCartBar();
    }
  }

  function selectAlertType(type) {
    selectedAlertType = type;
    document.querySelectorAll('[data-alert]').forEach(button => {
      const active = button.dataset.alert === type;
      button.classList.toggle('selected', active);
      button.setAttribute('aria-pressed', String(active));
    });
  }

  async function sendServiceAlert() {
    if (!ready || sendingAlert) return;
    sendingAlert = true;
    const sendBtn = $('sendServiceBtn');
    if (sendBtn) {
      sendBtn.disabled = true;
      sendBtn.textContent = t('sending_service');
    }
    document.querySelectorAll('[data-alert]').forEach(button => { button.disabled = true; });
    try {
      const response = await fetch('api/call_service.php', {
        method:'POST',
        headers:{'Content-Type':'application/json','X-CSRF-Token':cfg.csrfToken},
        body:JSON.stringify({table_code:cfg.tableCode, alert_type:selectedAlertType, message:$('serviceCustomMsg').value.trim()})
      });
      const data = await response.json();
      if (!data.success) throw new Error(ui.message(data,'error_alert'));
      $('serviceCustomMsg').value = '';
      closeSheet($('serviceModal'));
      ui.notify(t('alert_sent'));
    } catch(error) {
      ui.notify(error.message || t('error_alert'), true);
    } finally {
      sendingAlert = false;
      if (sendBtn) {
        sendBtn.disabled = false;
        sendBtn.textContent = t('send_service');
      }
      document.querySelectorAll('[data-alert]').forEach(button => { button.disabled = false; });
    }
  }

  let searchAnimTimer = null;
  $('searchInput').addEventListener('input', event => {
    search = event.target.value;
    clearTimeout(searchAnimTimer);
    searchAnimTimer = setTimeout(() => renderMenu(true), 70);
  });
  $('searchClear')?.addEventListener('click', () => {
    $('searchInput').value = '';
    search = '';
    renderMenu(true);
    $('searchInput').focus();
  });
  $('categoryStrip').addEventListener('click', event => {
    const button = event.target.closest('[data-category]');
    if (!button) return;
    category = button.dataset.category;
    renderCategories();
    renderMenu(true);
  });
  $('navCart').addEventListener('click', openCart);
  $('cartBar').addEventListener('click', openCart);
  $('openServiceModal').addEventListener('click', () => { if (ready) showSheet($('serviceModal')); });
  $('orderNote').value = (ui.storage.get(noteKey) || '').slice(0,500);
  $('orderNote').addEventListener('input', event => { ui.storage.set(noteKey, event.target.value); renderOrderQuickNotes(); });
  document.querySelectorAll('[data-order-type]').forEach(btn => btn.addEventListener('click', () => {
    orderType = btn.dataset.orderType === 'TAKEAWAY' ? 'TAKEAWAY' : 'DINE_IN';
    ui.storage.set(orderTypeKey, orderType);
    syncOrderTypeUI();
  }));
  syncOrderTypeUI();
  renderOrderQuickNotes();
  $('submitOrderBtn').addEventListener('click', submitOrder);
  $('clearCartBtn')?.addEventListener('click', clearEntireCart);
  $('cartModal').addEventListener('close', resetClearCartConfirm);
  document.querySelectorAll('[data-alert]').forEach(button => button.addEventListener('click', () => selectAlertType(button.dataset.alert)));
  $('sendServiceBtn')?.addEventListener('click', sendServiceAlert);
  document.addEventListener('customer-language', () => {
    resetClearCartConfirm();
    renderOrderQuickNotes();
    if (ready) { renderActiveOrders(); renderCategories(); renderMenu(); renderCartBar(); }
    if ($('cartModal').open) renderCart();
    if ($('productModal').open) renderProduct();
    if (submitting) $('submitOrderBtn').textContent = t('sending');
    if (sendingAlert && $('sendServiceBtn')) $('sendServiceBtn').textContent = t('sending_service');
  });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) pollActiveOrders();
  });

  async function initialize() {
    ready = false;
    const grid = $('menuGrid');
    const loading = ui.text('p','customer-empty customer-loading-label',t('loading'));
    loading.setAttribute('role','status');
    const placeholders = Array.from({length:4}, () => {
      const card = ui.text('div','customer-skeleton-card');
      card.setAttribute('aria-hidden','true');
      card.append(ui.text('div','customer-skeleton-image'),ui.text('div','customer-skeleton-line'),ui.text('div','customer-skeleton-line short'));
      return card;
    });
    grid.replaceChildren(loading,...placeholders);
    grid.setAttribute('aria-busy','true');
    try {
      const response = await fetch('api/get_menu.php?table=' + encodeURIComponent(cfg.tableCode), {cache:'no-store'});
      const data = await response.json();
      if (!data.success) throw new Error(ui.message(data,'error_menu'));
      if (data.exchange_rate) ui.setExchangeRate(data.exchange_rate);
      categories = data.categories || [];
      items = data.items || [];
      activeOrders = Array.isArray(data.active_orders) ? data.active_orders : [];
      items.forEach(item => { item.options = Array.isArray(item.options) ? item.options : []; });
      ready = true;
      ui.setTable(data.table);
      restoreCart();
      $('openServiceModal').disabled = false;
      renderActiveOrders();
      renderCategories();
      renderMenu(true);
      renderCartBar();
      document.body.classList.add("customer-menu-ready");
      grid.setAttribute("aria-busy","false");
      const params = new URLSearchParams(location.search);
      if (params.get('reorder') === '1') {
        const reordered = applyPendingReorder();
        params.delete('reorder');
        const nextUrl = location.pathname + (params.toString() ? '?' + params.toString() : '');
        history.replaceState(null, '', nextUrl);
        if (reordered) openCart();
      } else {
        if (params.get('cart') === '1') openCart();
        if (params.get('service') === '1') showSheet($('serviceModal'));
      }
    } catch(error) {
      const empty = ui.text('div','customer-empty',error.message || t('error_menu'));
      const retry = ui.text('button','customer-outline',t('retry'));
      retry.dataset.uiIcon = 'refresh-cw';
      retry.type = 'button';
      retry.addEventListener('click', initialize);
      empty.appendChild(retry);
      grid.replaceChildren(empty);
      grid.setAttribute('aria-busy','false');
      renderCartBar();
    }
  }
  initialize();
  setInterval(pollActiveOrders, 10000);
})();
