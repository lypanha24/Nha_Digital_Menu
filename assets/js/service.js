(() => {
  const cfg = window.SERVICE_CONFIG;
  const kitchen = cfg.mode === 'kitchen';
  const $ = id => document.getElementById(id);
  const STATUS = ['PENDING', 'PREPARING', 'READY', 'SERVED'];
  const labels = {
    PENDING: window.staffT('កម្ម៉ង់ថ្មី'), PREPARING: window.staffT('កំពុងរៀបចំ'), READY: window.staffT('រួចរាល់'), SERVED: window.staffT('បានបម្រើ')
  };
  const alertLabels = {CALL_STAFF:window.staffT('ហៅបុគ្គលិក'), REQUEST_BILL:window.staffT('សុំគិតលុយ'), WATER:window.staffT('សុំទឹកផឹក'), OTHER:window.staffT('សំណើផ្សេងៗ')};
  const mutationsInProgress = new Set();
  let orders = [], alerts = [], tables = [];
  let selectedTable = '', filter = 'ALL';
  let connected = false, initialized = false, polling = false, refreshRequested = false;
  let pollTimer, snapshotSignature = '', clockOffset = 0;

  function el(tag, cls, value) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (value != null) node.textContent = String(value);
    return node;
  }
  function button(cls, text, attributes = {}) {
    const node = el('button', cls, text);
    node.type = 'button';
    Object.assign(node.dataset, attributes);
    const icon = {'resolve-action':'check','table-action':'power','action-accept':'check','action-ready':'circle-check','action-served':'check','action-cancel':'x'};
    const actionClass=Object.keys(icon).find(key=>node.classList.contains(key));
    if(actionClass)node.dataset.uiIcon=icon[actionClass];
    return node;
  }
  function amount(value) { return cfg.currency + Number(value || 0).toFixed(2); }
  function empty(message) { return el('p', 'service-empty', message); }
  function toast(message, error = false) {
    const node = $('toast');
    node.textContent = message;
    node.classList.toggle('error', error);
    node.hidden = false;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => { node.hidden = true; }, 3600);
  }
  function setConnection(state) {
    connected = state === 'live';
    $('connectionStatus').dataset.state = state;
    $('connectionLabel').textContent = connected ? 'LIVE' : state === 'offline' ? 'OFFLINE' : window.staffT('កំពុងភ្ជាប់...');
    $('offlineBanner').hidden = state !== 'offline';
    if (state === 'offline') window.StaffAlerts?.offline();
    syncActionAvailability();
  }
  function syncActionAvailability() {
    document.querySelectorAll('[data-mutation]').forEach(node => {
      const pending = mutationsInProgress.has(node.dataset.mutation);
      node.disabled = !connected || pending || node.dataset.blocked === '1';
      node.classList.toggle('staff-action-pending',pending);
      if (pending) node.setAttribute('aria-busy','true');
      else node.removeAttribute('aria-busy');
    });
  }

  function elapsed(timestamp) {
    const node = el('span', 'ticket-age');
    node.dataset.elapsed = String(timestamp || 0);
    updateElapsed(node);
    return node;
  }
  function updateElapsed(node) {
    const seconds = Math.max(0, Math.floor(Date.now()/1000 + clockOffset - Number(node.dataset.elapsed)));
    const minutes = Math.floor(seconds / 60);
    const hourUnit = window.staffLanguage === 'en' ? ' hr ' : ' ម៉ោង ';
    node.textContent = seconds < 60 ? window.staffT('ក្រោម 1 នាទី') : minutes < 60 ? minutes + window.staffT(' នាទី') : Math.floor(minutes/60) + hourUnit + minutes%60 + window.staffT(' នាទី');
    node.classList.toggle('long-wait', minutes >= 15);
  }
  function updateAllElapsed() { document.querySelectorAll('[data-elapsed]').forEach(updateElapsed); }

  function tableGroups() {
    const groups = new Map(tables.map(table => [table.table_code, {table, orders:[], alerts:[]}]));
    function group(code) {
      if (!groups.has(code)) groups.set(code,{table:{table_code:code,table_name:code,is_active:0},orders:[],alerts:[]});
      return groups.get(code);
    }
    orders.forEach(order => group(order.table_code).orders.push(order));
    alerts.forEach(alert => group(alert.table_code).alerts.push(alert));
    return Array.from(groups.values());
  }
  function tableOccupied(group) {
    return Boolean(group.table.occupied_since || group.orders.length || group.alerts.length);
  }

  function markEntry(node, animate, index = 0) {
    if (!animate) return;
    node.classList.add("staff-live-enter");
    node.style.setProperty("--staff-live-delay",Math.min(index * 35, 140)+"ms");
  }

  function renderAlerts(animated = new Set()) {
    $('alertsSection').hidden = alerts.length === 0;
    $('alertCount').textContent = alerts.length;
    const holder = $('alertsList');
    holder.replaceChildren();
    alerts.forEach((alert, index) => {
      const card = el('article','alert-card');
      markEntry(card,animated.has(alert.id),index);
      const info = el('div','alert-info');
      const heading = el('div','alert-heading');
      heading.append(el('strong','', window.staffT('តុ ') + alert.table_code), elapsed(alert.created_timestamp));
      info.append(heading,el('h3','',alertLabels[alert.alert_type] || alert.alert_type),el('p','',alert.message));
      card.append(info,button('service-action resolve-action',window.staffT('ដោះស្រាយរួច'),{resolveAlert:alert.id,mutation:'alert-'+alert.id}));
      holder.append(card);
    });
  }
  function renderTables(animated = new Set()) {
    const groups = tableGroups();
    const holder = $('tableBoard');
    holder.replaceChildren();
    if (selectedTable && !groups.some(group => group.table.table_code === selectedTable)) selectedTable = '';
    if (!groups.length) holder.append(empty(window.staffT('មិនទាន់មានតុទេ')));
    $('showAllTables').setAttribute('aria-pressed',String(!selectedTable));
    let free = 0, occupied = 0;
    groups.forEach((group, index) => {
      const {table} = group;
      const active = Number(table.is_active) === 1;
      const busy = tableOccupied(group);
      if (active) busy ? occupied++ : free++;
      const state = active ? busy ? 'occupied' : 'free' : 'disabled';
      const card = el('article','table-card '+state+(selectedTable === table.table_code ? ' selected' : ''));
      markEntry(card,animated.has(table.table_code),index);
      const choose = button('table-select','',{tableSelect:table.table_code});
      choose.setAttribute('aria-pressed',String(selectedTable === table.table_code));
      const top = el('div','table-card-head');
      const badge = el('span','table-state',state === 'occupied' ? window.staffT('កំពុងប្រើ') : state === 'free' ? window.staffT('ទំនេរ') : window.staffT('បានបិទ'));
      const code=el('strong','table-code',table.table_code);code.dataset.uiIcon='layout-dashboard';top.append(code,badge);
      const details = el('span','table-card-details',table.table_name || table.table_code);
      const counts = el('div','table-card-counts');
      if (table.seats) counts.append(el('span','',table.seats+window.staffT(' កៅអី')));
      counts.append(el('span','',group.orders.length+' Order'),el('span','',group.alerts.length+window.staffT(' សំណើ')));
      choose.append(top,details,counts);
      card.append(choose);
      if (table.id && (active || busy)) {
        const releaseBlocked = busy && (group.orders.length > 0 || group.alerts.length > 0);
        const action = button('table-action',busy ? window.staffT('សម្គាល់ទំនេរ') : window.staffT('សម្គាល់មានភ្ញៀវ'),{
          tableId:table.id, occupied:String(!busy), mutation:'table-'+table.id
        });
        action.setAttribute('aria-label',action.textContent+' '+table.table_code);
        if (releaseBlocked) {
          action.dataset.blocked = '1';
          action.title = window.staffT('សូមបញ្ចប់ Order និងសំណើមុនសម្គាល់ទំនេរ');
        }
        card.append(action);
      }
      holder.append(card);
    });
    $('countFreeTables').textContent = free;
    $('countOccupiedTables').textContent = occupied;
    $('metricPending').textContent = orders.filter(order => order.status === 'PENDING').length;
    $('metricAlerts').textContent = alerts.length;
  }

  function ticket(order, animate = false, index = 0) {
    const card = el('article','order-ticket status-'+order.status);
    card.dataset.orderCode = order.order_code;
    markEntry(card,animate,index);
    const head = el('div','ticket-head');
    const identity = el('div','ticket-identity');
    identity.append(el('h3','ticket-table',window.staffT('តុ ')+order.table_code),el('span','ticket-code',order.order_code),
      el('time','ticket-time',order.created_at));
    const badge = el('span','status-badge badge-'+order.status,labels[order.status]);
    head.append(identity,badge);
    const age = el('div','ticket-duration');
    age.append(el('span','',window.staffT('រយៈពេលកម្ម៉ង់')),elapsed(order.created_timestamp));
    const list = el('ul','ticket-items');
    (order.items || []).forEach(item => {
      const line = el('li','ticket-line');
      const qty = el('strong','ticket-quantity',item.quantity+'×');
      const description = el('div','ticket-item-info');
      description.append(el('strong','ticket-item-name',(window.staffLanguage === "en" ? item.item_name_en || item.item_name_km : item.item_name_km || item.item_name_en)));
      if (window.staffLanguage !== "en" && item.item_name_en && item.item_name_en !== item.item_name_km) description.append(el('span','ticket-item-en',item.item_name_en));
      (item.options || []).forEach(option => {
        description.append(el('div','ticket-option',(window.staffLanguage === "en" ? option.group_en || option.group_km : option.group_km || option.group_en)+': '+(window.staffLanguage === "en" ? option.name_en || option.name_km : option.name_km || option.name_en)));
      });
      if (item.item_note) description.append(el('p','ticket-item-note',window.staffT('កំណត់ចំណាំ: ')+item.item_note));
      line.append(qty,description);
      if (!kitchen) line.append(el('span','ticket-item-price',amount(item.subtotal)));
      list.append(line);
    });
    card.append(head,age,list);
    if (order.customer_note) card.append(el('p','ticket-note',window.staffT('កំណត់ចំណាំ: ')+order.customer_note));
    if (!kitchen) {
      const total = el('div','ticket-total');
      total.append(el('span','',window.staffT('សរុប')),el('strong','',amount(order.total_amount)));
      card.append(total);
    }
    const actions = el('div','ticket-actions');
    const print = el('a','ticket-print','Print');
    print.dataset.uiIcon='printer'; print.href = 'ticket?id='+encodeURIComponent(order.id);
    print.target = '_blank';
    print.rel = 'noopener';
    print.setAttribute('aria-label','Print Kitchen Ticket '+order.order_code);
    actions.append(print);
    const action = {
      PENDING:['PREPARING',window.staffT('ទទួល Order'),'accept'],
      PREPARING:['READY',window.staffT('រួចរាល់'),'ready'],
      READY:['SERVED',window.staffT('បានបម្រើ'),'served'],
      SERVED:null
    }[order.status];
    if (action && (!kitchen || order.status === 'PENDING' || order.status === 'PREPARING')) {
      actions.append(button('service-action action-'+action[2],action[1],{orderId:order.id,next:action[0],mutation:'order-'+order.id}));
    }
    if (!kitchen && order.status === 'SERVED') {
      const cashier = el('a','service-action action-paid',window.staffT('គិតលុយ (Cashier)'));
      cashier.dataset.uiIcon='wallet'; cashier.href = '../cashier/dashboard?table='+encodeURIComponent(order.table_code);
      actions.append(cashier);
    }
    if (!kitchen && order.status === 'PENDING') actions.append(button('service-action action-cancel',window.staffT('បោះបង់'),{orderId:order.id,next:'CANCELLED',mutation:'order-'+order.id}));
    if (kitchen && order.status === 'READY') actions.append(el('span','ready-label',window.staffT('រង់ចាំបុគ្គលិកបម្រើ')));
    card.append(actions);
    return card;
  }
  function renderOrders(animated = new Set()) {
    const groups = tableGroups();
    const scoped = selectedTable ? orders.filter(order => order.table_code === selectedTable) : orders;
    $('countAll').textContent = scoped.length;
    STATUS.forEach(status => {
      const id = 'count'+status[0]+status.slice(1).toLowerCase();
      $(id).textContent = scoped.filter(order => order.status === status).length;
    });
    $('ordersHeading').textContent = selectedTable ? window.staffT('កម្ម៉ង់តុ ')+selectedTable : window.staffT('កម្ម៉ង់តាមតុ');
    $('clearTableFilter').hidden = !selectedTable;
    const holder = $('ordersBoard');
    holder.dataset.tableFiltered = String(Boolean(selectedTable));
    holder.replaceChildren();
    groups.forEach(group => {
      if (selectedTable && group.table.table_code !== selectedTable) return;
      const matching = group.orders.filter(order => filter === 'ALL' || order.status === filter);
      if (!matching.length) return;
      const section = el('section','order-group');
      section.dataset.tableGroup = group.table.table_code;
      const heading = el('div','order-group-heading');
      heading.append(el('h3','',window.staffT('តុ ')+group.table.table_code),el('span','',matching.length+' Order'));
      const board = el('div','orders-board');
      matching.forEach((order,index) => board.append(ticket(order,animated.has(order.id),index)));
      section.append(heading,board);
      holder.append(section);
    });
    if (!holder.childElementCount) holder.append(empty(window.staffT('មិនមានកម្ម៉ង់ក្នុងផ្នែកនេះទេ')));
  }
  function renderKitchen(animated = new Set()) {
    document.querySelectorAll('[data-kitchen-column]').forEach(column => {
      const status = column.dataset.kitchenColumn;
      const list = orders.filter(order => order.status === status);
      document.querySelector('[data-kitchen-count="'+status+'"]').textContent = list.length;
      column.replaceChildren();
      list.forEach((order,index) => column.append(ticket(order,animated.has(order.id),index)));
      if (!list.length) column.append(empty(window.staffT('មិនមានកម្ម៉ង់')));
    });
  }
  function renderAll(motion) {
    if (kitchen) renderKitchen(motion.orders);
    else { renderAlerts(motion.alerts); renderTables(motion.tables); renderOrders(motion.orders); }
    syncActionAvailability();
  }

  function redirectLogin(status) {
    location.href = status === 403 ? '../admin/password' : '../admin/login?next='+cfg.mode;
  }
  function updateSnapshot(data) {
    const previousOrders = new Map(orders.map(order=>[order.id,order.status]));
    const previousAlerts = new Set(alerts.map(alert=>alert.id));
    const previousTables = new Map(tableGroups().map(group=>[group.table.table_code,tableOccupied(group)]));
    orders = data.orders || [];
    alerts = data.alerts || [];
    tables = data.tables || [];
    clockOffset = Number(data.server_timestamp || Date.now()/1000)-Date.now()/1000;
    $('serverClock').textContent = data.server_time || '';
    const signature = JSON.stringify([orders,alerts,tables]);
    if (!initialized || signature !== snapshotSignature) {
      snapshotSignature = signature;
      const motion = {
        orders:new Set(orders.filter(order=>previousOrders.get(order.id)!==order.status).map(order=>order.id)),
        alerts:new Set(alerts.filter(alert=>!previousAlerts.has(alert.id)).map(alert=>alert.id)),
        tables:new Set(tableGroups().filter(group=>previousTables.get(group.table.table_code)!==tableOccupied(group)).map(group=>group.table.table_code))
      };
      renderAll(motion);
    }
    initialized = true;
    setConnection('live');
    updateAllElapsed();
    window.StaffAlerts?.update(orders,alerts);
  }

  async function pollLive() {
    clearTimeout(pollTimer);
    if (polling) { refreshRequested = true; return; }
    polling = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 5000);
    try {
      const response = await fetch('../api/get_live_orders.php',{cache:'no-store',signal:controller.signal});
      if (response.status === 401 || response.status === 403) { redirectLogin(response.status); return; }
      if (!response.ok) throw new Error('Connection failed');
      const data = await response.json();
      if (!data.success) throw new Error('Invalid response');
      updateSnapshot(data);
    } catch {
      setConnection('offline');
    } finally {
      clearTimeout(timeout);
      polling = false;
      const delay = refreshRequested ? 0 : 3000;
      refreshRequested = false;
      pollTimer = setTimeout(pollLive, delay);
    }
  }
  async function mutate(key, endpoint, payload) {
    if (!connected || mutationsInProgress.has(key)) return;
    mutationsInProgress.add(key);
    syncActionAvailability();
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    try {
      const response = await fetch('../api/'+endpoint,{
        method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':cfg.csrfToken},
        body:JSON.stringify(payload),signal:controller.signal
      });
      if (response.status === 401) { redirectLogin(401); return; }
      const data = await response.json();
      if (!response.ok || !data.success) throw new Error(data.message || window.staffT('មិនអាចរក្សាទុកបាន'));
      toast(data.message || window.staffT('រក្សាទុកដោយជោគជ័យ'));
    } catch (error) {
      toast(error.name === 'AbortError' ? window.staffT('សំណើចំណាយពេលយូរ សូមពិនិត្យស្ថានភាពម្ដងទៀត') : error.message, true);
    } finally {
      clearTimeout(timeout);
      mutationsInProgress.delete(key);
      syncActionAvailability();
      pollLive();
    }
  }
  async function confirmCancellation() {
    if (!window.Swal) return window.confirm(window.staffT('តើអ្នកចង់បោះបង់កម្ម៉ង់នេះមែនទេ?'));
    const dark = document.documentElement.dataset.shopMode === 'dark';
    const result = await Swal.fire({
      title:window.staffT('បោះបង់កម្ម៉ង់?'),text:window.staffT('តើអ្នកចង់បោះបង់កម្ម៉ង់នេះមែនទេ?'),icon:'warning',
      showCancelButton:true,confirmButtonText:window.staffT('បោះបង់កម្ម៉ង់'),cancelButtonText:window.staffT('ត្រឡប់ក្រោយ'),
      confirmButtonColor:'#b91c1c',...(dark ? {background:'#182437',color:'#f8fafc'} : {})
    });
    return result.isConfirmed;
  }

  $('refreshBtn').addEventListener('click',pollLive);
  if (!kitchen) {
    $('filterTabs').addEventListener('click',event => {
      const target = event.target.closest('[data-filter]');
      if (!target) return;
      filter = target.dataset.filter;
      $('filterTabs').querySelectorAll('[data-filter]').forEach(tab => {
        tab.classList.toggle('active',tab === target);
        tab.setAttribute('aria-pressed',String(tab === target));
      });
      renderOrders();
      syncActionAvailability();
    });
    function clearTableFilter() { selectedTable=''; renderTables(); renderOrders(); syncActionAvailability(); }
    $('showAllTables').addEventListener('click',clearTableFilter);
    $('clearTableFilter').addEventListener('click',clearTableFilter);
  }
  document.addEventListener('click', async event => {
    const select = event.target.closest('[data-table-select]');
    if (select) {
      selectedTable = selectedTable === select.dataset.tableSelect ? '' : select.dataset.tableSelect;
      renderTables(); renderOrders(); syncActionAvailability();
      if (selectedTable && matchMedia('(max-width:740px)').matches) $('ordersHeading').scrollIntoView({block:'start',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
      return;
    }
    const action = event.target.closest('[data-mutation]');
    if (!action || action.disabled) return;
    const data = action.dataset;
    if (data.orderId) {
      if (data.next === 'CANCELLED' && !await confirmCancellation()) return;
      mutate(data.mutation,'update_order_status.php',{order_id:Number(data.orderId),status:data.next});
    } else if (data.resolveAlert) {
      mutate(data.mutation,'resolve_alert.php',{alert_id:Number(data.resolveAlert)});
    } else if (data.tableId) {
      mutate(data.mutation,'set_table_occupancy.php',{table_id:Number(data.tableId),occupied:data.occupied === 'true'});
    }
  });
  window.addEventListener('online',pollLive);
  window.addEventListener('offline',() => setConnection('offline'));
  setInterval(updateAllElapsed,1000);
  pollLive();
})();
