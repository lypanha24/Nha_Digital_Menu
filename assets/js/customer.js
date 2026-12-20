(() => {
  const cfg = window.SAUBER_CONFIG;
  const ui = window.CustomerUI;
  const $ = id => document.getElementById(id);
  const t = ui.t;
  const storageKey = 'sauber_cart_' + cfg.tableCode;
  const requestKey = storageKey + '_request';
  const noteKey = storageKey + '_note';
  const sheets = [$('productModal'), $('cartModal'), $('serviceModal')];
  let categories = [], items = [];
  let ready = false, submitting = false, sendingAlert = false;
  let category = 'ALL', search = '';
  let cart = {};
  let product = null;
  let lastCartCount = null;
  const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

  function newKey() {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), value => value.toString(16).padStart(2, '0')).join('');
  }

  function itemById(id) { return items.find(item => String(item.id) === String(id)); }
  function cents(amount) { return Math.round(Number(amount) * 100); }
  function priceText(amount) { return ui.money(amount / 100); }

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

  function closeSheet(sheet) {
    if (sheet.open) sheet.close();
  }
  function showSheet(sheet) {
    sheets.forEach(other => { if (other !== sheet) closeSheet(other); });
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
    sheet.addEventListener('close', () => {
      sheet.classList.remove('open');
      if (!sheets.some(other => other.open)) document.body.classList.remove('customer-sheet-open');
    });
  });
  document.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => closeSheet($(button.dataset.close))));

  function renderCategories() {
    const wrapper = $('categoryStrip');
    const choices = [{id:'ALL',name_km:t('all'),name_en:t('all'),icon_name:'grid-2x2'}, ...categories];
    wrapper.replaceChildren();
    choices.forEach(choice => {
      const button = ui.text('button', 'customer-category' + (String(choice.id) === String(category) ? ' selected' : ''));
      button.type = 'button';
      button.dataset.category = choice.id;
      button.setAttribute('aria-pressed', String(String(choice.id) === String(category)));
      const icon = ui.text('span','category-icon'); icon.setAttribute('aria-hidden','true');
      if (choice.id === 'ALL') icon.dataset.uiIcon='grid-2x2';
      else icon.append(ui.categoryIcon(choice.icon_name));
      button.append(icon, ui.text('span','',ui.label(choice)));
      wrapper.appendChild(button);
    });
  }

  function renderFeatured() {
    const featured = $('featured');
    const item = items.find(item => Number(item.is_available) === 1 && Number(item.is_popular) === 1);
    featured.hidden = !item || category !== 'ALL' || Boolean(search);
    if (featured.hidden) return;
    const body = ui.text('div','featured-content');
    const popular=ui.text('span','featured-label',t('popular')); popular.dataset.uiIcon='star';
    body.append(popular,
      ui.text('h2','',ui.label(item)),ui.text('p','featured-price',ui.money(item.price)));
    const button = ui.text('button','featured-action',t('view_item'));
    button.type = 'button'; button.dataset.uiIcon='arrow-right';
    button.addEventListener('click', () => openProduct(item));
    body.appendChild(button);
    featured.replaceChildren(body,ui.picture(item.image_url,'featured-image',ui.label(item)));
  }

  function renderMenu(animate = false) {
    if (!ready) return;
    const query = search.trim().toLowerCase();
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
    if (!filtered.length) { grid.appendChild(ui.text('p','customer-empty',t('empty_menu'))); return; }
    filtered.forEach((item, index) => {
      const available = Number(item.is_available) === 1;
      const card = ui.text('article','customer-product-card' + (available ? '' : ' unavailable'));
      if (animate && index < 12) {
        card.classList.add('customer-card-enter');
        card.style.setProperty('--card-delay', Math.min(index * 45, 220) + 'ms');
      }
      const imageButton = ui.text('button','customer-product-image');
      imageButton.type = 'button';
      imageButton.setAttribute('aria-label',ui.label(item));
      imageButton.appendChild(ui.picture(item.image_url,'',ui.label(item),true));
      const viewIcon=ui.text('span','customer-product-view');viewIcon.dataset.uiIcon='eye';viewIcon.setAttribute('aria-hidden','true');imageButton.append(viewIcon);
      imageButton.addEventListener('click', () => openProduct(item));
      if (Number(item.is_popular) === 1) { const popular=ui.text('span','product-popular',t('popular')); popular.dataset.uiIcon='star'; imageButton.append(popular); }
      if (!available) imageButton.append(ui.text('span','product-unavailable',t('unavailable')));
      const body = ui.text('div','customer-product-body');
      const title = ui.text('button','customer-product-name',ui.label(item));
      title.type = 'button'; title.dataset.uiIcon='chevron-right';
      title.addEventListener('click', () => openProduct(item));
      body.append(title,ui.text('p','customer-product-desc',ui.label(item,'description') || ' '));
      const bottom = ui.text('div','customer-product-bottom');
      const price = ui.text('strong','',ui.money(item.price));
      const add = ui.text('button','btn-add customer-add'); add.dataset.uiIcon=available?'plus':'ban';
      add.type = 'button';
      add.setAttribute('aria-label',t('add') + ' ' + ui.label(item));
      add.disabled = !available;
      add.addEventListener('click', () => {
        if ((item.options || []).length) openProduct(item);
        else addLine(item,{},1,'');
      });
      bottom.append(price,add);
      body.appendChild(bottom);
      card.append(imageButton,body);
      card.addEventListener('click', event => { if (!event.target.closest('button')) openProduct(item); });
      grid.appendChild(card);
    });
  }

  function renderCartBar() {
    const totals = cartTotals();
    $('cartCount').textContent = totals.count;
    $('navCartCount').textContent = totals.count;
    $('navCartCount').hidden = totals.count === 0;
    $('cartTotal').textContent = priceText(totals.cents);
    $('cartModalTotal').textContent = priceText(totals.cents);
    $('cartBar').hidden = totals.count === 0 || !ready;
    if (lastCartCount !== null && totals.count > lastCartCount && !reducedMotion.matches) {
      const badge = $('navCartCount');
      badge.animate([{transform:'scale(.85)'},{transform:'scale(1.24)'},{transform:'scale(1)'}], {duration:280,easing:'ease-out'});
      $('cartCount').animate([{transform:'scale(.86)'},{transform:'scale(1.15)'},{transform:'scale(1)'}], {duration:280,easing:'ease-out'});
    }
    lastCartCount = totals.count;
    $('navCart').disabled = !ready;
    $('submitOrderBtn').disabled = !totals.count || submitting;
    document.body.classList.toggle('has-cart', totals.count > 0 && ready);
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
    ui.notify(t(editingKey ? 'update_cart' : 'added'));
    return true;
  }

  function updateProductTotal() {
    if (!product) return;
    $('productQuantity').textContent = product.qty;
    $('productMinus').disabled = product.qty <= 1;
    $('productPlus').disabled = product.qty >= 99;
    $('productTotal').textContent = priceText(unitCents(product.item,product.selection) * product.qty);
    $('productAddBtn').disabled = Number(product.item.is_available) !== 1 || submitting;
  }

  function renderProduct() {
    if (!product) return;
    const {item,selection} = product;
    const holder = $('productContent');
    holder.replaceChildren();
    holder.appendChild(ui.picture(item.image_url,'customer-detail-image',ui.label(item)));
    const title = ui.text('div','product-detail-heading');
    title.append(ui.text('h3','',ui.label(item)),ui.text('strong','',ui.money(item.price)));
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
    const noteLabel = ui.text('label','customer-field',t('item_note'));
    const note = document.createElement('textarea');
    note.rows=2; note.maxLength=200; note.placeholder=t('optional_note'); note.value=product.note;
    note.addEventListener('input', () => { product.note = note.value; });
    noteLabel.appendChild(note);
    holder.appendChild(noteLabel);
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

  $('productMinus').addEventListener('click', () => { if (product && product.qty>1) { product.qty--; updateProductTotal(); } });
  $('productPlus').addEventListener('click', () => { if (product && product.qty<99) { product.qty++; updateProductTotal(); } });
  $('productAddBtn').addEventListener('click', () => {
    if (!product) return;
    const {item,selection,qty,note,editingKey} = product;
    if (addLine(item,selection,qty,note.trim(),editingKey)) {
      closeSheet($('productModal'));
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
    renderCart();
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
      const edit=ui.text('button','customer-text-action',t('edit')); edit.dataset.uiIcon='pencil';
      edit.type='button';
      edit.addEventListener('click',() => openProduct(item,key));
      info.append(edit);
      const end=ui.text('div','cart-line-tail');
      end.appendChild(ui.text('strong','',priceText(unitCents(item,line.options)*line.qty)));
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
  function openCart() { if (ready) { renderCart(); showSheet($('cartModal')); } }

  async function submitOrder() {
    if (submitting || !ready || !cartEntries().length) return;
    submitting = true;
    $('submitOrderBtn').disabled = true;
    $('submitOrderBtn').textContent = t('sending');
    const payload = {
      table_code:cfg.tableCode,customer_note:$('orderNote').value.trim(),
      items:cartEntries().map(([,line]) => {
        const item=itemById(line.id);
        const value={id:line.id,qty:line.qty,price:unitCents(item,line.options)/100,note:line.note};
        // A default selection also supports carts created before Phase 3.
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
      cart={};saveCart();ui.storage.remove(requestKey);ui.storage.remove(noteKey);
      location.href='order?code='+encodeURIComponent(data.order_code)+'&table='+encodeURIComponent(cfg.tableCode);
    } catch(error) {
      ui.notify(error.message || t('error_order'),true);
      submitting=false;
      $('submitOrderBtn').textContent=t('confirm_order');
      renderCartBar();
    }
  }

  async function sendServiceAlert(type) {
    if (!ready || sendingAlert) return;
    sendingAlert=true;
    document.querySelectorAll('[data-alert]').forEach(button=>{button.disabled=true;});
    try {
      const response=await fetch('api/call_service.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':cfg.csrfToken},body:JSON.stringify({table_code:cfg.tableCode,alert_type:type,message:$('serviceCustomMsg').value.trim()})});
      const data=await response.json();
      if (!data.success) throw new Error(ui.message(data,'error_alert'));
      $('serviceCustomMsg').value='';
      closeSheet($('serviceModal'));
      ui.notify(t('alert_sent'));
    } catch(error) {
      ui.notify(error.message || t('error_alert'),true);
    } finally {
      sendingAlert=false;
      document.querySelectorAll('[data-alert]').forEach(button=>{button.disabled=false;});
    }
  }

  $('searchInput').addEventListener('input',event=>{search=event.target.value;renderMenu();});
  $('categoryStrip').addEventListener('click',event=>{
    const button=event.target.closest('[data-category]');
    if (!button) return;
    category=button.dataset.category;
    renderCategories();renderMenu(true);
  });
  $('navCart').addEventListener('click',openCart);
  $('cartBar').addEventListener('click',openCart);
  $('openServiceModal').addEventListener('click',()=>{if(ready)showSheet($('serviceModal'));});
  $('orderNote').value = (ui.storage.get(noteKey) || '').slice(0,500);
  $('orderNote').addEventListener('input', event => ui.storage.set(noteKey,event.target.value));
  $('submitOrderBtn').addEventListener('click',submitOrder);
  document.querySelectorAll('[data-alert]').forEach(button=>button.addEventListener('click',()=>sendServiceAlert(button.dataset.alert)));
  document.addEventListener('customer-language',()=>{
    if (ready) { renderCategories();renderMenu();renderCartBar(); }
    if ($('cartModal').open) renderCart();
    if ($('productModal').open) renderProduct();
    if (submitting) $('submitOrderBtn').textContent=t('sending');
  });

  async function initialize() {
    ready=false;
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
      const response=await fetch('api/get_menu.php?table='+encodeURIComponent(cfg.tableCode),{cache:'no-store'});
      const data=await response.json();
      if (!data.success) throw new Error(ui.message(data,'error_menu'));
      categories=data.categories||[];items=data.items||[];
      items.forEach(item=>{item.options=Array.isArray(item.options)?item.options:[];});
      ready=true;ui.setTable(data.table);restoreCart();
      $('openServiceModal').disabled=false;
      renderCategories();renderMenu(true);renderCartBar();
      document.body.classList.add("customer-menu-ready");
      grid.setAttribute("aria-busy","false");
      const params=new URLSearchParams(location.search);
      if (params.get('cart')==='1') openCart();
      if (params.get('service')==='1') showSheet($('serviceModal'));
    } catch(error) {
      const empty=ui.text('div','customer-empty',error.message || t('error_menu'));
      const retry=ui.text('button','customer-outline',t('retry'));retry.dataset.uiIcon='refresh-cw';retry.type='button';
      retry.addEventListener('click',initialize);empty.appendChild(retry);
      grid.replaceChildren(empty);grid.setAttribute('aria-busy','false');renderCartBar();
    }
  }
  initialize();
})();
