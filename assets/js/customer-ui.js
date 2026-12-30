(() => {
  const cfg = window.SAUBER_CONFIG;
  const dictionary = {
    km: {
      menu_title:'ម៉ឺនុយ', loading:'កំពុងទាញទិន្នន័យ...', nav_menu:'ម៉ឺនុយ', nav_cart:'កន្ត្រក', nav_orders:'កម្ម៉ង់', nav_service:'សេវា',
      search_placeholder:'ស្វែងរកម្ហូប ឬភេសជ្ជៈ...', all:'ទាំងអស់', popular:'ពេញនិយម', view_item:'មើលមុខទំនិញ', items:'មុខ',
      empty_menu:'រកមិនឃើញមុខទំនិញទេ', unavailable:'អស់ស្តុក', item_details:'ព័ត៌មានមុខទំនិញ', add_cart:'បន្ថែមក្នុងកន្ត្រក',
      add:'បន្ថែម', added:'បានបន្ថែមក្នុងកន្ត្រក', update_cart:'កែប្រែកន្ត្រក', cart_title:'កន្ត្រកទំនិញ',
      view_cart:'មើលកន្ត្រក', cart_empty:'កន្ត្រករបស់អ្នកទទេ', edit:'កែប្រែ', remove:'ដកចេញ', close:'បិទ', quantity:'ចំនួន',
      order_note_label:'កំណត់ចំណាំ Order', order_note_placeholder:'កំណត់ចំណាំសម្រាប់ហាង (ស្រេចចិត្ត)', item_note:'កំណត់ចំណាំមុខទំនិញ',
      optional_note:'ស្រេចចិត្ត...', total:'សរុប', confirm_order:'បញ្ជាក់ការកម្ម៉ង់', sending:'កំពុងផ្ញើការកម្ម៉ង់...',
      service_title:'ហៅសេវាកម្ម', service_choose_hint:'សូមជ្រើសរើសប្រភេទសេវាកម្មដែលអ្នកត្រូវការ', send_service:'ផ្ញើសំណើទៅបុគ្គលិក', sending_service:'កំពុងផ្ញើសំណើ...',
      service_note:'សារបន្ថែម (ស្រេចចិត្ត)', opt_call_staff:'ហៅបុគ្គលិក', opt_request_bill:'សុំគិតលុយ',
      opt_water:'សុំទឹក', opt_other:'សំណើផ្សេងៗ', alert_sent:'បានផ្ញើសំណើទៅបុគ្គលិក', error_alert:'មិនអាចផ្ញើសំណើបាន សូមសាកម្ដងទៀត',
      scan_required:'សូម Scan QR Code នៅលើតុរបស់អ្នកម្ដងទៀត។',
      error_menu:'មិនអាចទាញ Menu បាន សូមសាកម្ដងទៀត', error_order:'កម្ម៉ង់មិនបាន សូមសាកម្ដងទៀត ឬ Refresh Menu',
      retry:'សាកម្ដងទៀត', cart_changed:'Menu បានផ្លាស់ប្ដូរ។ សូមពិនិត្យកន្ត្រកម្ដងទៀត។',
      subtotal:'សរុបដើម', discount:'បញ្ចុះតម្លៃ', paid_amount:'ចំនួនបានទូទាត់', receipt_code:'លេខវិក្កយបត្រ', payment_method:'វិធីទូទាត់',
      order_status:'ស្ថានភាព Order', order_more:'កម្ម៉ង់បន្ថែម', order_code:'លេខកូដ Order', table:'តុ', created:'ថ្ងៃ/ម៉ោង',
      paid_at:'ពេលទូទាត់', receipt:'វិក្កយបត្រ Order', print_bill:'បោះពុម្ពវិក្កយបត្រ', item_list:'បញ្ជីទំនិញ',
      history_title:'ប្រវត្តិកម្ម៉ង់', history_hint:'ប្រវត្តិ Order របស់អ្នកលើឧបករណ៍នេះ និងតុនេះ (30 ថ្ងៃចុងក្រោយ)។',
      unpaid:'មិនទាន់ទូទាត់', paid_total:'បានទូទាត់ (30 ថ្ងៃ)', current_bill:'វិក្កយបត្រកំពុងបើក',
      no_history:'មិនទាន់មាន Order នៅតុនេះទេ', no_bill:'មិនមានវិក្កយបត្រមិនទាន់ទូទាត់', view_order:'មើល Order',
      error_history:'មិនអាចទាញប្រវត្តិ Order បាន', error_status:'មិនអាចទាញស្ថានភាព Order បាន',
      pending:'បានផ្ញើ Order', preparing:'កំពុងរៀបចំ', ready:'រួចរាល់', served:'បានបម្រើ', paid:'បានទូទាត់', cancelled:'បានបោះបង់',
      pending_desc:'កំពុងរង់ចាំបុគ្គលិកទទួល Order របស់អ្នក។', preparing_desc:'ម្ហូប ឬភេសជ្ជៈកំពុងរៀបចំ។',
      ready_desc:'Order របស់អ្នករួចរាល់ហើយ។', served_desc:'បានបម្រើជូនហើយ សូមពិសាដោយរីករាយ!', paid_desc:'សូមអរគុណសម្រាប់ការទូទាត់។',
      cancelled_desc:'Order នេះត្រូវបានបោះបង់។', custom_hint:'ជ្រើសទំហំ និងរសជាតិដែលអ្នកចូលចិត្ត', optional:'ស្រេចចិត្ត',
      max_qty:'ចំនួនអតិបរមា 99 ក្នុងមួយជម្រើស។', max_cart:'អាចដាក់បានរហូតដល់ 100 ប្រភេទជម្រើសក្នុងមួយ Order។', item_unavailable:'មុខទំនិញនេះមិនអាចកម្ម៉ង់បានទេ។',
      invoice_note:'សរុប Order មិនទាន់ទូទាត់របស់អ្នកនៅតុនេះ។', bill_empty:'វិក្កយបត្រត្រូវបានទូទាត់ ឬមិនទាន់មាន Order។',
      history_limit:'បង្ហាញ Order ថ្មីៗរហូតដល់ 100។', more:'មើលបន្ថែម', continue_order:'កម្ម៉ង់ឥឡូវ',
      clear_search:'លុបការស្វែងរក', active_orders_count:'Order កំពុងដំណើរការ', track_order:'តាមដាន', customize:'ជ្រើសរើស', in_cart:'ក្នុងកន្ត្រក',
      clear_cart:'សម្អាតទាំងអស់', confirm_clear_cart:'បញ្ជាក់លុប?', cart_cleared:'បានសម្អាតកន្ត្រករួចរាល់',
      dine_in:'ញ៉ាំនៅហាង', takeaway:'ខ្ចប់ទៅផ្ទះ', order_again:'កម្ម៉ង់ម្ដងទៀត',
      reorder_added:'បានដាក់មុខទំនិញចូលកន្ត្រកវិញហើយ!', reorder_partial:'បានដាក់មុខទំនិញដែលមានលក់ចូលកន្ត្រក (ខ្លះអស់ស្តុក)',
      reorder_unavailable:'មុខទំនិញក្នុង Order នេះអស់ស្តុក ឬលែងមានលក់ហើយ',
    },
    en: {
      menu_title:'Menu', loading:'Loading...', nav_menu:'Menu', nav_cart:'Cart', nav_orders:'Orders', nav_service:'Service',
      search_placeholder:'Search food or drinks...', all:'All', popular:'Popular', view_item:'View item', items:'items',
      empty_menu:'No menu items found', unavailable:'Sold out', item_details:'Item details', add_cart:'Add to cart',
      add:'Add', added:'Added to your cart', update_cart:'Update cart', cart_title:'Your cart',
      view_cart:'View cart', cart_empty:'Your cart is empty', edit:'Edit', remove:'Remove', close:'Close', quantity:'Quantity',
      order_note_label:'Order note', order_note_placeholder:'Extra instructions (optional)', item_note:'Item note',
      optional_note:'Optional...', total:'Total', confirm_order:'Confirm order', sending:'Sending order...',
      service_title:'Request service', service_choose_hint:'Select the service you need below', send_service:'Send request to staff', sending_service:'Sending request...',
      service_note:'Extra message (optional)', opt_call_staff:'Call staff', opt_request_bill:'Request bill',
      opt_water:'Need water', opt_other:'Other request', alert_sent:'Request sent to staff', error_alert:'Could not send request. Try again.',
      scan_required:'Please scan the QR code at your table again.',
      error_menu:'Unable to load menu. Please try again.', error_order:'Unable to place order. Try again or refresh the menu.',
      retry:'Try again', cart_changed:'The menu has changed. Please review your cart.',
      subtotal:'Subtotal', discount:'Discount', paid_amount:'Amount paid', receipt_code:'Receipt number', payment_method:'Payment method',
      order_status:'Order status', order_more:'Order more', order_code:'Order code', table:'Table', created:'Ordered at',
      paid_at:'Paid at', receipt:'Order receipt', print_bill:'Print bill', item_list:'Order items',
      history_title:'Order history', history_hint:'Your orders on this device and table from the last 30 days.',
      unpaid:'Unpaid', paid_total:'Paid (30 days)', current_bill:'Current bill',
      no_history:'No orders at this table yet', no_bill:'No outstanding bill', view_order:'View order',
      error_history:'Unable to load order history', error_status:'Unable to load order status',
      pending:'Order sent', preparing:'Preparing', ready:'Ready', served:'Served', paid:'Paid', cancelled:'Cancelled',
      pending_desc:'Waiting for staff to accept your order.', preparing_desc:'Our team is preparing your food and drinks.',
      ready_desc:'Your order is ready.', served_desc:'Your order has been served. Enjoy!', paid_desc:'Thank you for your payment.',
      cancelled_desc:'This order was cancelled.', custom_hint:'Choose your preferred size and taste', optional:'Optional',
      max_qty:'Maximum 99 per selection.', max_cart:'You can add up to 100 distinct selections per order.', item_unavailable:'This item is no longer available.',
      invoice_note:'Your unpaid orders for this table.', bill_empty:'Your bill is paid or there are no orders yet.',
      history_limit:'Showing up to 100 recent orders.', more:'View more', continue_order:'Order now',
      clear_search:'Clear search', active_orders_count:'active orders', track_order:'Track', customize:'Customize', in_cart:'in cart',
      clear_cart:'Clear all', confirm_clear_cart:'Confirm clear?', cart_cleared:'Cart cleared',
      dine_in:'Dine-in', takeaway:'Takeaway', order_again:'Order again',
      reorder_added:'Items added to your cart!', reorder_partial:'Available items added to cart (some sold out)',
      reorder_unavailable:'Items from this order are no longer available',
    }
  };
  const memory = {};
  const storage = {
    get(key) { try { return localStorage.getItem(key) ?? memory[key] ?? null; } catch { return memory[key] ?? null; } },
    set(key, value) { memory[key] = value; try { localStorage.setItem(key, value); } catch {} },
    remove(key) { delete memory[key]; try { localStorage.removeItem(key); } catch {} }
  };
  let lang = storage.get('sauber_lang') === 'en' ? 'en' : 'km';
  const t = key => dictionary[lang][key] || key;
  function label(item, field = 'name') { return item[field + '_' + lang] || item[field + '_' + (lang === 'km' ? 'en' : 'km')] || ''; }
  let exchangeRate = Number(cfg.exchangeRate) > 0 ? Number(cfg.exchangeRate) : 4000;
  function setExchangeRate(rate) {
    const num = Number(rate);
    if (Number.isFinite(num) && num > 0) exchangeRate = Math.round(num);
  }
  function money(amount) { return cfg.currency + Number(amount || 0).toFixed(2); }
  function khr(amount) {
    const cents = Math.round(Math.abs(Number(amount || 0)) * 100);
    const riel = Math.floor((cents * exchangeRate + 50) / 100);
    return (Number(amount || 0) < 0 ? '−' : '') + riel.toLocaleString('en-US') + ' ៛';
  }
  function text(tag, className, value) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (value != null) el.textContent = String(value);
    return el;
  }
  function categoryIcon(name) {
    const ns='http://www.w3.org/2000/svg';
    const svg=document.createElementNS(ns,'svg');
    svg.setAttribute('class','lucide-icon');
    svg.setAttribute('viewBox','0 0 24 24');
    svg.setAttribute('fill','none');
    svg.setAttribute('stroke','currentColor');
    svg.setAttribute('stroke-width','1.8');
    svg.setAttribute('stroke-linecap','round');
    svg.setAttribute('stroke-linejoin','round');
    svg.setAttribute('aria-hidden','true');
    const use=document.createElementNS(ns,'use');
    const safe=typeof name==='string'&&/^[a-z0-9-]+$/.test(name)?name:'folder-tree';
    use.setAttribute('href','assets/vendor/lucide/catalog.svg#'+safe);
    svg.append(use);
    return svg;
  }
  function picture(source, className, alt, lazy = false) {
    const el = document.createElement('img');
    if (className) el.className = className;
    el.alt = alt || '';
    if (lazy) el.loading = 'lazy';
    el.classList.add('customer-image-pending');
    el.addEventListener('load', () => el.classList.remove('customer-image-pending'));
    let url = cfg.logo;
    try {
      const resolved = new URL(source || cfg.logo, location.href);
      if (['http:', 'https:'].includes(resolved.protocol)) url = resolved.href;
    } catch {}
    el.addEventListener('error', () => { if (!el.dataset.fallback) { el.dataset.fallback = '1'; el.src = cfg.logo; } });
    el.src = url;
    if (url === new URL(cfg.logo, location.href).href) el.dataset.fallback = '1';
    return el;
  }
  function applyStatic(root = document) {
    document.documentElement.lang = lang;
    root.querySelectorAll('[data-i18n]').forEach(el => { el.textContent = t(el.dataset.i18n); });
    root.querySelectorAll('[data-i18n-placeholder]').forEach(el => { el.placeholder = t(el.dataset.i18nPlaceholder); });
    const toggle = document.getElementById('langToggle');
    if (toggle) toggle.textContent = lang === 'km' ? 'EN' : 'ខ្មែរ';
    root.querySelectorAll('[data-close]').forEach(el => { el.setAttribute('aria-label', t('close')); });
  }
  function notify(message, error = false) {
    const toast = document.getElementById('toast');
    if (!toast) return;
    const dialog = document.querySelector('.customer-sheet[open]:not(.is-closing)');
    (dialog || document.body).appendChild(toast);
    clearTimeout(notify.timer);
    clearTimeout(notify.hideTimer);
    toast.classList.remove('is-hiding');
    toast.textContent = message;
    toast.className = 'customer-toast' + (error ? ' error' : '');
    toast.hidden = false;
    notify.timer = setTimeout(() => {
      toast.classList.add('is-hiding');
      notify.hideTimer = setTimeout(() => {
        toast.hidden = true;
        toast.classList.remove('is-hiding');
      }, 210);
    }, 3300);
  }
  function message(data, fallback) { return data?.code === 'TABLE_ACCESS_REQUIRED' ? t('scan_required') : lang === 'km' && data?.message ? data.message : t(fallback); }
  const statusKey = status => ({PENDING:'pending', PREPARING:'preparing', READY:'ready', SERVED:'served', PAID:'paid', CANCELLED:'cancelled'})[status] || '';
  const statusLabel = status => statusKey(status) ? t(statusKey(status)) : String(status || '');
  const statusDescription = status => statusKey(status) ? t(statusKey(status) + '_desc') : '';
  function statusBadge(status) {
    const color = status === 'PAID' || status === 'SERVED' ? 'success' : status === 'CANCELLED' ? 'danger' : status === 'READY' ? 'info' : 'warning';
    return text('span','customer-status '+color,statusLabel(status));
  }
  function optionText(options) {
    if (!Array.isArray(options)) return '';
    return options.map(option => label(option, 'group') + ': ' + label(option)).join(' · ');
  }
  function setTable(table) {
    if (!table) return;
    const badge = document.getElementById('tableBadge');
    badge.textContent = label(table, 'table_name') || table.table_name || table.table_code;
  }
  const modeToggle = document.getElementById('customerModeToggle');
  function syncModeToggle() {
    if (!modeToggle) return;
    const dark=document.documentElement.dataset.shopMode==='dark';
    modeToggle.dataset.uiIcon=dark?'sun':'moon';
    const label=lang==='km'?(dark?'ប្ដូរទៅ Light Mode':'ប្ដូរទៅ Dark Mode'):(dark?'Switch to Light Mode':'Switch to Dark Mode');
    modeToggle.setAttribute('aria-label',label);
    modeToggle.title=label;
    modeToggle.setAttribute('aria-pressed',String(dark));
  }
  modeToggle?.addEventListener('click',()=>{
    const mode=document.documentElement.dataset.shopMode==='dark'?'light':'dark';
    document.documentElement.dataset.shopMode=mode;
    storage.set('sauber_customer_mode',mode);
    syncModeToggle();
    modeToggle.classList.remove('is-spinning');
    void modeToggle.offsetWidth;
    modeToggle.classList.add('is-spinning');
  });
  syncModeToggle();
  const toggle = document.getElementById('langToggle');
  toggle?.addEventListener('click', () => {
    lang = lang === 'km' ? 'en' : 'km';
    storage.set('sauber_lang', lang);
    applyStatic();
    syncModeToggle();
    document.dispatchEvent(new Event('customer-language'));
  });
  document.addEventListener('close', event => {
    const toast = document.getElementById('toast');
    if (toast && event.target instanceof HTMLDialogElement && event.target.contains(toast)) document.body.appendChild(toast);
  }, true);
  applyStatic();
  window.CustomerUI = { t, label, money, khr, setExchangeRate, text, picture, categoryIcon, storage, applyStatic, notify, message, statusLabel, statusDescription, statusBadge,
    optionText, setTable, get lang() { return lang; }, get exchangeRate() { return exchangeRate; } };
})();
