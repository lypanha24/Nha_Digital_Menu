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
  let tableViewMode = '3d';
  let floor3dFlat = false;
  let floorLayout = null, floorDraft = null, floorEditMode = false, floorPreEditFlat = false;
  let editSelected = null, floorSaving = false, dragMoved = false;
  try {
    const savedView = localStorage.getItem('sauber_table_view');
    if (savedView === 'grid' || savedView === '3d' || savedView === '3d-full') tableViewMode = savedView;
  } catch {}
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
        const actionRow = el('div', 'table-card-actions');
        if (active) {
          const orderBtn = button('table-order-btn', window.staffT('កម្ម៉ង់'), {staffOrderTable: table.table_code});
          orderBtn.dataset.uiIcon = 'plus';
          orderBtn.setAttribute('aria-label', window.staffT('កម្ម៉ង់ឱ្យតុ') + ' ' + table.table_code);
          actionRow.append(orderBtn);
        }
        const releaseBlocked = busy && (group.orders.length > 0 || group.alerts.length > 0);
        const action = button('table-action',busy ? window.staffT('សម្គាល់ទំនេរ') : window.staffT('សម្គាល់មានភ្ញៀវ'),{
          tableId:table.id, occupied:String(!busy), mutation:'table-'+table.id
        });
        action.setAttribute('aria-label',action.textContent+' '+table.table_code);
        if (releaseBlocked) {
          action.dataset.blocked = '1';
          action.title = window.staffT('សូមបញ្ចប់ Order និងសំណើមុនសម្គាល់ទំនេរ');
        }
        actionRow.append(action);
        card.append(actionRow);
      }
      holder.append(card);
    });
    $('countFreeTables').textContent = free;
    $('countOccupiedTables').textContent = occupied;
    $('metricPending').textContent = orders.filter(order => order.status === 'PENDING').length;
    $('metricAlerts').textContent = alerts.length;
    renderTables3D(groups, animated);
  }

  function chairPositions(seats) {
    const count = Math.max(2, Math.min(8, Number(seats) || 4));
    if (count <= 2) return ['left', 'right'];
    if (count <= 4) return ['top', 'bottom', 'left', 'right'];
    if (count <= 6) return ['top-1', 'top-2', 'bottom-1', 'bottom-2', 'left', 'right'];
    return ['top-1', 'top-2', 'top-3', 'bottom-1', 'bottom-2', 'bottom-3', 'left', 'right'];
  }

  function defaultShapeFor(table) {
    const seats = Number(table.seats) || 4;
    if (seats <= 2) return 'round';
    if (/vip/i.test(table.table_code) || seats >= 6) return 'wide';
    return 'square';
  }

  function buildDefaultLayout(groups) {
    const tblMap = {};
    const regulars = [];
    const wides = [];
    groups.forEach(g => {
      const sh = defaultShapeFor(g.table);
      if (sh === 'wide') wides.push(g.table);
      else regulars.push({ table: g.table, shape: sh });
    });
    const cols = regulars.length <= 2 ? 2 : regulars.length <= 4 ? 2 : 3;
    const rows = Math.max(1, Math.ceil(regulars.length / cols)) + (wides.length ? 1 : 0);
    const yStart = 28, yEnd = 78;
    const yStep = rows > 1 ? (yEnd - yStart) / (rows - 1) : 0;
    regulars.forEach((entry, idx) => {
      const r = Math.floor(idx / cols);
      const c = idx % cols;
      const inRow = Math.min(cols, regulars.length - r * cols);
      const x = Math.round(((c + 1) / (inRow + 1)) * 100);
      const y = Math.round(yStart + r * yStep);
      tblMap[entry.table.table_code] = { x, y, shape: entry.shape, rot: 0 };
    });
    wides.forEach((t, idx) => {
      const x = Math.round(((idx + 1) / (wides.length + 1)) * 100);
      const y = Math.round(rows > 1 ? yEnd : 54);
      tblMap[t.table_code] = { x, y, shape: 'wide', rot: 0 };
    });
    return {
      version: 1,
      theme: 'wood',
      tables: tblMap,
      fixtures: [
        { id: 'fx_bar', type: 'bar', label: 'BAR / COUNTER', x: 50, y: 10, rot: 0 },
        { id: 'fx_plant_l', type: 'plant', label: '', x: 10, y: 12, rot: 0 },
        { id: 'fx_plant_r', type: 'plant', label: '', x: 90, y: 12, rot: 0 },
        { id: 'fx_entrance', type: 'entrance', label: 'ENTRANCE', x: 50, y: 93, rot: 0 }
      ]
    };
  }

  function activeLayoutFor(groups) {
    const base = floorEditMode && floorDraft ? floorDraft : floorLayout;
    const defaults = buildDefaultLayout(groups);
    if (!base) return defaults;
    const mergedTables = {};
    groups.forEach(g => {
      const code = g.table.table_code;
      mergedTables[code] = base.tables && base.tables[code]
        ? { ...base.tables[code] }
        : (defaults.tables[code] || { x: 50, y: 50, shape: defaultShapeFor(g.table), rot: 0 });
    });
    return {
      version: 1,
      theme: base.theme || 'wood',
      tables: mergedTables,
      fixtures: Array.isArray(base.fixtures) ? base.fixtures : defaults.fixtures
    };
  }

  async function loadFloorLayout() {
    if (kitchen) return;
    try {
      const res = await fetch('../api/floor_layout.php', { cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (data.success && data.layout) {
        floorLayout = data.layout;
        if (!floorEditMode) renderTables3D(tableGroups());
      }
    } catch {}
  }

  function syncAngleUI() {
    $('floor3dViewport')?.classList.toggle('is-flat', floor3dFlat);
    const btn = $('floor3dAngleBtn');
    if (btn) {
      btn.textContent = floor3dFlat ? 'Top 2D' : '3D';
      btn.setAttribute('aria-pressed', String(!floor3dFlat));
    }
  }

  function enterFloorEdit() {
    const groups = tableGroups();
    floorDraft = JSON.parse(JSON.stringify(activeLayoutFor(groups)));
    floorEditMode = true;
    editSelected = null;
    floorPreEditFlat = floor3dFlat;
    floor3dFlat = true;
    syncAngleUI();
    renderTables3D(groups);
  }

  function exitFloorEdit(keepSaved = true) {
    floorEditMode = false;
    floorDraft = null;
    editSelected = null;
    floor3dFlat = floorPreEditFlat;
    syncAngleUI();
    if (keepSaved) renderTables3D(tableGroups());
    syncActionAvailability();
  }

  async function saveFloorLayout() {
    if (!floorDraft || floorSaving) return;
    floorSaving = true;
    const saveBtn = $('floor3dSaveBtn');
    if (saveBtn) saveBtn.disabled = true;
    try {
      const res = await fetch('../api/floor_layout.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrfToken },
        body: JSON.stringify({ layout: floorDraft })
      });
      if (res.status === 401) { redirectLogin(401); return; }
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.message || window.staffT('មិនអាចរក្សាទុកបាន'));
      floorLayout = data.layout;
      toast(data.message || window.staffT('បានរក្សាទុកប្លង់ហាង 3D រួចរាល់'));
      exitFloorEdit(true);
    } catch (err) {
      toast(err.message, true);
    } finally {
      floorSaving = false;
      if (saveBtn) saveBtn.disabled = false;
    }
  }

  function attachFloorDrag(node, itemRef, minCoord, maxCoord, onSelect) {
    node.addEventListener('pointerdown', e => {
      if (!floorEditMode || e.button !== 0) return;
      e.preventDefault();
      const canvas = $('floor3dCanvas');
      if (!canvas) return;
      const rect = canvas.getBoundingClientRect();
      if (!rect.width || !rect.height) return;
      const startClientX = e.clientX;
      const startClientY = e.clientY;
      const startX = Number(itemRef.x) || 50;
      const startY = Number(itemRef.y) || 50;
      let moved = false;
      dragMoved = false;
      node.setPointerCapture(e.pointerId);
      node.classList.add('is-dragging');

      const onMove = ev => {
        const dx = ev.clientX - startClientX;
        const dy = ev.clientY - startClientY;
        if (!moved && Math.hypot(dx, dy) > 4) { moved = true; dragMoved = true; }
        if (!moved) return;
        const step = ev.shiftKey ? 1 : 2;
        const rawX = startX + (dx / rect.width) * 100;
        const rawY = startY + (dy / rect.height) * 100;
        const snappedX = Math.max(minCoord, Math.min(maxCoord, Math.round(rawX / step) * step));
        const snappedY = Math.max(minCoord, Math.min(maxCoord, Math.round(rawY / step) * step));
        itemRef.x = snappedX;
        itemRef.y = snappedY;
        node.style.left = snappedX + '%';
        node.style.top = snappedY + '%';
      };

      const onUp = () => {
        node.classList.remove('is-dragging');
        node.removeEventListener('pointermove', onMove);
        node.removeEventListener('pointerup', onUp);
        node.removeEventListener('pointercancel', onUp);
        onSelect();
      };

      node.addEventListener('pointermove', onMove);
      node.addEventListener('pointerup', onUp);
      node.addEventListener('pointercancel', onUp);
    });
  }

  function renderFloorDock(groups, layout) {
    const dock = $('floor3dDock');
    if (!dock) return;
    dock.replaceChildren();

    if (floorEditMode && floorDraft) {
      if (!editSelected) {
        dock.append(el('p', 'floor3d-hint', window.staffT('អូសតុ ឬវត្ថុដើម្បីផ្លាស់ទី • ចុចលើវាដើម្បីប្ដូររូបរាង ឬបង្វិល')));
        return;
      }
      if (editSelected.kind === 'table') {
        const code = editSelected.id;
        const cfgTbl = floorDraft.tables[code];
        if (!cfgTbl) return;
        const info = el('div', 'floor3d-dock-info');
        info.append(
          el('strong', '', window.staffT('តុ ') + code),
          el('span', '', `X: ${Math.round(cfgTbl.x)}% · Y: ${Math.round(cfgTbl.y)}%`)
        );
        const tools = el('div', 'floor3d-edit-inspector');
        const shapes = [
          ['round', '● ' + window.staffT('មូល')],
          ['square', '■ ' + window.staffT('ជ្រុង')],
          ['wide', '▬ ' + window.staffT('វែង')]
        ];
        shapes.forEach(([sh, lbl]) => {
          const b = el('button', 'floor3d-insp-btn' + (cfgTbl.shape === sh ? ' active' : ''), lbl);
          b.type = 'button';
          b.addEventListener('click', () => {
            cfgTbl.shape = sh;
            renderTables3D(groups);
          });
          tools.append(b);
        });
        const rotBtn = el('button', 'floor3d-insp-btn', '↻ 90°');
        rotBtn.type = 'button';
        rotBtn.addEventListener('click', () => {
          cfgTbl.rot = cfgTbl.rot === 90 ? 0 : 90;
          renderTables3D(groups);
        });
        tools.append(rotBtn);
        dock.append(info, tools);
        return;
      }
      if (editSelected.kind === 'fixture') {
        const fx = (floorDraft.fixtures || []).find(f => f.id === editSelected.id);
        if (!fx) return;
        const info = el('div', 'floor3d-dock-info');
        info.append(
          el('strong', '', fx.label || fx.type.toUpperCase()),
          el('span', '', `X: ${Math.round(fx.x)}% · Y: ${Math.round(fx.y)}%`)
        );
        const tools = el('div', 'floor3d-edit-inspector');
        if (fx.type !== 'plant' && fx.type !== 'window') {
          const input = document.createElement('input');
          input.type = 'text';
          input.className = 'floor3d-insp-input';
          input.maxLength = 32;
          input.value = fx.label || '';
          input.placeholder = window.staffT('ឈ្មោះស្លាក...');
          input.addEventListener('input', () => {
            fx.label = input.value;
            const labelEl = $('floor3dCanvas')?.querySelector(`[data-fixture-id="${fx.id}"] .fx3d-label`);
            if (labelEl) labelEl.textContent = fx.label || fx.type.toUpperCase();
          });
          tools.append(input);
        }
        const rotBtn = el('button', 'floor3d-insp-btn', '↻ 90°');
        rotBtn.type = 'button';
        rotBtn.addEventListener('click', () => {
          fx.rot = fx.rot === 90 ? 0 : 90;
          renderTables3D(groups);
        });
        const delBtn = el('button', 'floor3d-insp-btn danger', '✕ ' + window.staffT('លុប'));
        delBtn.type = 'button';
        delBtn.addEventListener('click', () => {
          floorDraft.fixtures = floorDraft.fixtures.filter(f => f.id !== fx.id);
          editSelected = null;
          renderTables3D(groups);
        });
        tools.append(rotBtn, delBtn);
        dock.append(info, tools);
        return;
      }
      return;
    }

    const selectedGroup = groups.find(g => g.table.table_code === selectedTable) || null;
    if (!selectedGroup) {
      dock.append(el('p', 'floor3d-hint', window.staffT('ចុចលើតុ 3D ដើម្បីមើល Order ឬកម្ម៉ង់ជូនភ្ញៀវ')));
      return;
    }

    const {table} = selectedGroup;
    const active = Number(table.is_active) === 1;
    const busy = tableOccupied(selectedGroup);
    const info = el('div', 'floor3d-dock-info');
    const title = el('strong', '', `${table.table_code} · ${table.table_name || table.table_code}`);
    const sub = el('span', '', `${table.seats || 4} ${window.staffT('កៅអី')} · ${selectedGroup.orders.length} Order · ${selectedGroup.alerts.length} ${window.staffT('សំណើ')}`);
    info.append(title, sub);

    const actions = el('div', 'floor3d-dock-actions');
    if (active) {
      const orderBtn = button('table-order-btn', window.staffT('កម្ម៉ង់'), {staffOrderTable: table.table_code});
      orderBtn.dataset.uiIcon = 'plus';
      actions.append(orderBtn);
    }
    if (table.id && (active || busy)) {
      const releaseBlocked = busy && (selectedGroup.orders.length > 0 || selectedGroup.alerts.length > 0);
      const action = button('table-action', busy ? window.staffT('សម្គាល់ទំនេរ') : window.staffT('សម្គាល់មានភ្ញៀវ'), {
        tableId: table.id, occupied: String(!busy), mutation: 'table-' + table.id
      });
      if (releaseBlocked) {
        action.dataset.blocked = '1';
        action.title = window.staffT('សូមបញ្ចប់ Order និងសំណើមុនសម្គាល់ទំនេរ');
      }
      actions.append(action);
    }
    dock.append(info, actions);
  }

  function renderTables3D(groups, animated = new Set()) {
    const shell = $('tableFloor3D');
    const board = $('tableBoard');
    const room = $('floor3dRoom');
    const canvas = $('floor3dCanvas');
    const editor = $('floor3dEditor');
    const editBtn = $('floor3dEditBtn');
    if (!shell || !canvas || !room) return;
    if (canvas.querySelector('.is-dragging')) return;

    const is3D = tableViewMode === '3d' || tableViewMode === '3d-full';
    const isFull = tableViewMode === '3d-full';
    shell.hidden = !is3D;
    shell.classList.toggle('is-full', isFull);
    shell.classList.toggle('is-editing', floorEditMode);
    $('serviceWorkspace')?.classList.toggle('is-3d-full', isFull);
    board.hidden = is3D;
    if (editor) editor.hidden = !floorEditMode;
    if (editBtn) {
      editBtn.setAttribute('aria-pressed', String(floorEditMode));
      editBtn.classList.toggle('is-active', floorEditMode);
    }
    const expandBtn = $('floor3dExpandBtn');
    if (expandBtn) {
      expandBtn.textContent = isFull ? '↙ ' + window.staffT('បង្រួម') : '⛶ Full';
      expandBtn.setAttribute('aria-pressed', String(isFull));
      expandBtn.title = isFull ? window.staffT('បង្រួមវិញ') : window.staffT('ពង្រីកពេញអេក្រង់');
    }
    $('tableViewSwitch')?.querySelectorAll('[data-table-view]').forEach(btn => {
      const on = btn.dataset.tableView === tableViewMode;
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-pressed', String(on));
    });
    if (!is3D) return;

    const layout = activeLayoutFor(groups);
    room.className = `floor3d-room theme-${layout.theme || 'wood'}` + (floorEditMode ? ' is-editing' : '');
    $('floor3dThemePicks')?.querySelectorAll('[data-floor-theme]').forEach(b => {
      b.classList.toggle('active', b.dataset.floorTheme === (layout.theme || 'wood'));
    });

    canvas.replaceChildren();
    if (!groups.length && !(layout.fixtures || []).length) {
      canvas.append(empty(window.staffT('មិនទាន់មានតុទេ')));
      renderFloorDock(groups, layout);
      return;
    }

    // 1. Render 3D Shop Fixtures / Decor (Bar, Entrance, Plants, Windows, Cashier, Zones)
    (layout.fixtures || []).forEach(fx => {
      const isEditSel = floorEditMode && editSelected?.kind === 'fixture' && editSelected.id === fx.id;
      const node = el('div', `fx3d-item fx-${fx.type}` + (fx.rot === 90 ? ' is-rot90' : '') + (isEditSel ? ' is-edit-selected' : ''));
      node.dataset.fixtureId = fx.id;
      node.style.left = fx.x + '%';
      node.style.top = fx.y + '%';

      if (fx.type === 'plant') {
        const pot = el('span', 'fx3d-plant-pot');
        pot.append(el('span', 'fx3d-leaf l1'), el('span', 'fx3d-leaf l2'), el('span', 'fx3d-leaf l3'), el('span', 'fx3d-leaf l4'));
        node.append(pot);
      } else if (fx.type === 'window') {
        node.append(el('span', 'fx3d-window-glass'));
      } else if (fx.type === 'bar') {
        const top = el('span', 'fx3d-counter-top');
        top.append(el('span', 'fx3d-espresso'), el('span', 'fx3d-label', fx.label || 'BAR / COUNTER'));
        node.append(top);
      } else if (fx.type === 'cashier') {
        const top = el('span', 'fx3d-cashier-top');
        top.append(el('span', 'fx3d-label', '💳 ' + (fx.label || 'CASHIER')));
        node.append(top);
      } else if (fx.type === 'entrance') {
        node.append(el('span', 'fx3d-mat', fx.label || window.staffT('ច្រកចូល · ENTRANCE')));
      } else {
        node.append(el('span', 'fx3d-label', fx.label || 'VIP ZONE'));
      }

      if (floorEditMode) {
        attachFloorDrag(node, fx, 4, 96, () => {
          editSelected = { kind: 'fixture', id: fx.id };
          renderTables3D(groups);
        });
      }
      canvas.append(node);
    });

    // 2. Render 3D Dining Tables
    groups.forEach((group, index) => {
      const {table} = group;
      const active = Number(table.is_active) === 1;
      const busy = tableOccupied(group);
      const hasAlert = group.alerts.length > 0;
      const hasPending = group.orders.some(o => o.status === 'PENDING');
      const state = active ? (busy ? 'occupied' : 'free') : 'disabled';
      const isSelected = !floorEditMode && selectedTable === table.table_code;
      const isEditSel = floorEditMode && editSelected?.kind === 'table' && editSelected.id === table.table_code;

      const tblCfg = layout.tables[table.table_code] || { x: 50, y: 50, shape: defaultShapeFor(table), rot: 0 };
      const seats = Number(table.seats) || 4;
      const shape = tblCfg.shape || defaultShapeFor(table);

      const slot = document.createElement('button');
      slot.type = 'button';
      slot.className = `t3d-slot state-${state} shape-${shape}` +
        (tblCfg.rot === 90 ? ' is-rot90' : '') +
        (isSelected ? ' is-selected' : '') +
        (isEditSel ? ' is-edit-selected' : '') +
        (hasAlert ? ' has-alert' : hasPending ? ' has-pending' : '');
      slot.style.left = tblCfg.x + '%';
      slot.style.top = tblCfg.y + '%';
      if (!floorEditMode) slot.dataset.tableSelect = table.table_code;
      slot.setAttribute('aria-pressed', String(isSelected || isEditSel));
      slot.setAttribute('aria-label', `${table.table_code} ${table.table_name || ''} ${state}`);
      markEntry(slot, !floorEditMode && animated.has(table.table_code), index);

      const shadow = el('span', 't3d-shadow');
      const chairsWrap = el('span', 't3d-chairs');
      chairPositions(seats).forEach(pos => {
        chairsWrap.append(el('span', `t3d-chair pos-${pos}`));
      });

      const body = el('span', 't3d-body');
      const top = el('span', 't3d-top');
      top.append(
        el('strong', 't3d-code', table.table_code),
        el('small', 't3d-seats', seats + ' ' + window.staffT('កៅអី'))
      );
      body.append(top);
      if (busy && !floorEditMode) {
        const props = el('span', 't3d-props');
        props.append(el('i', 't3d-cup'), el('i', 't3d-plate'));
        body.append(props);
      }
      slot.append(shadow, chairsWrap, body);

      if (!floorEditMode && (hasAlert || group.orders.length > 0)) {
        const beacon = el('span', 't3d-beacon' + (hasAlert ? ' is-alert' : ''));
        beacon.textContent = hasAlert
          ? '🔔 ' + group.alerts.length
          : '🍽 ' + group.orders.length;
        slot.append(beacon);
      }

      if (floorEditMode && floorDraft && floorDraft.tables[table.table_code]) {
        attachFloorDrag(slot, floorDraft.tables[table.table_code], 6, 94, () => {
          editSelected = { kind: 'table', id: table.table_code };
          renderTables3D(groups);
        });
      }

      canvas.append(slot);
    });

    renderFloorDock(groups, layout);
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
    function setTableViewMode(nextMode) {
      tableViewMode = (nextMode === 'grid' || nextMode === '3d-full') ? nextMode : '3d';
      try { localStorage.setItem('sauber_table_view', tableViewMode); } catch {}
      renderTables();
      syncActionAvailability();
    }
    $('tableViewSwitch')?.addEventListener('click', event => {
      const btn = event.target.closest('[data-table-view]');
      if (!btn) return;
      setTableViewMode(btn.dataset.tableView);
    });
    $('floor3dExpandBtn')?.addEventListener('click', () => {
      setTableViewMode(tableViewMode === '3d-full' ? '3d' : '3d-full');
    });
    $('floor3dAngleBtn')?.addEventListener('click', () => {
      floor3dFlat = !floor3dFlat;
      syncAngleUI();
    });
    $('floor3dEditBtn')?.addEventListener('click', () => {
      if (floorEditMode) exitFloorEdit(true);
      else enterFloorEdit();
    });
    $('floor3dCancelBtn')?.addEventListener('click', () => exitFloorEdit(true));
    $('floor3dSaveBtn')?.addEventListener('click', saveFloorLayout);
    $('floor3dResetBtn')?.addEventListener('click', () => {
      if (!floorEditMode) return;
      floorDraft = buildDefaultLayout(tableGroups());
      editSelected = null;
      renderTables3D(tableGroups());
    });
    $('floor3dThemePicks')?.addEventListener('click', event => {
      const btn = event.target.closest('[data-floor-theme]');
      if (!btn || !floorDraft) return;
      floorDraft.theme = btn.dataset.floorTheme;
      renderTables3D(tableGroups());
    });
    $('floor3dAddPicks')?.addEventListener('click', event => {
      const btn = event.target.closest('[data-add-fixture]');
      if (!btn || !floorDraft) return;
      if ((floorDraft.fixtures || []).length >= 30) {
        toast(window.staffT('វត្ថុតុបតែងដល់កម្រិតអតិបរមាហើយ'), true);
        return;
      }
      const type = btn.dataset.addFixture;
      const defaultLabels = {
        bar: 'BAR / COUNTER',
        entrance: 'ENTRANCE',
        plant: '',
        window: '',
        cashier: 'CASHIER',
        zone: 'VIP ZONE'
      };
      const fx = {
        id: 'fx_' + Date.now().toString(36),
        type,
        label: defaultLabels[type] || '',
        x: 50,
        y: 50,
        rot: 0
      };
      floorDraft.fixtures = [...(floorDraft.fixtures || []), fx];
      editSelected = { kind: 'fixture', id: fx.id };
      renderTables3D(tableGroups());
    });
  }
  document.addEventListener('click', async event => {
    const orderForTable = event.target.closest('[data-staff-order-table]');
    if (orderForTable) {
      openStaffOrderModal(orderForTable.dataset.staffOrderTable);
      return;
    }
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
  // ---- Staff Quick Availability (Menu 86) & Staff Quick Order ----
  let staffMenuData = { categories: [], items: [] };
  let availFilter = 'ALL', staffOrderCategory = 'ALL', staffOrderSearch = '';
  let staffCart = [], staffOrderSubmitting = false, staffOrderRequestKey = '';

  function localizedName(item) {
    return window.staffLanguage === 'en' ? (item.name_en || item.name_km) : (item.name_km || item.name_en);
  }
  function newRequestKey() {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), v => v.toString(16).padStart(2, '0')).join('');
  }
  async function loadStaffMenu() {
    const response = await fetch('../api/staff_get_menu.php', {cache: 'no-store'});
    if (response.status === 401 || response.status === 403) { redirectLogin(response.status); return false; }
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || window.staffT('មិនអាចទាញ Menu បាន'));
    staffMenuData = { categories: data.categories || [], items: data.items || [] };
    return true;
  }

  function renderAvailList() {
    const holder = $('availList');
    if (!holder) return;
    const q = ($('availSearch')?.value || '').trim().toLowerCase();
    const list = staffMenuData.items.filter(item => {
      if (availFilter === 'OUT' && Number(item.is_available) === 1) return false;
      if (!q) return true;
      return [item.name_km, item.name_en, item.category_name_km, item.category_name_en].some(v => String(v || '').toLowerCase().includes(q));
    });
    holder.replaceChildren();
    if (!list.length) { holder.append(empty(window.staffT('មិនមានទិន្នន័យ'))); return; }
    list.forEach(item => {
      const available = Number(item.is_available) === 1;
      const row = el('div', 'avail-row' + (available ? '' : ' is-out'));
      const info = el('div', 'avail-info');
      info.append(
        el('strong', '', localizedName(item)),
        el('small', '', (window.staffLanguage === 'en' ? (item.category_name_en || item.category_name_km) : (item.category_name_km || item.category_name_en)) + ' · ' + amount(item.price))
      );
      const toggle = el('button', 'avail-toggle ' + (available ? 'on' : 'off'), available ? window.staffT('មានលក់') : window.staffT('អស់ស្តុក'));
      toggle.type = 'button';
      toggle.dataset.uiIcon = available ? 'check' : 'ban';
      toggle.addEventListener('click', async () => {
        toggle.disabled = true;
        try {
          const res = await fetch('../api/toggle_item_availability.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrfToken},
            body: JSON.stringify({item_id: Number(item.id), is_available: !available})
          });
          if (res.status === 401) { redirectLogin(401); return; }
          const result = await res.json();
          if (!res.ok || !result.success) throw new Error(result.message || window.staffT('មិនអាចរក្សាទុកបាន'));
          item.is_available = result.is_available;
          renderAvailList();
          toast(result.message);
        } catch (err) {
          toast(err.message, true);
          toggle.disabled = false;
        }
      });
      row.append(info, toggle);
      holder.append(row);
    });
  }

  async function openAvailModal() {
    const dialog = $('menuAvailModal');
    if (!dialog) return;
    $('availList').replaceChildren(empty(window.staffT('កំពុងទាញទិន្នន័យ...')));
    dialog.showModal();
    try {
      if (await loadStaffMenu()) renderAvailList();
    } catch (err) {
      $('availList').replaceChildren(empty(err.message));
    }
  }

  function defaultOptionSelection(item) {
    const sel = {};
    (item.options || []).forEach(g => { sel[g.id] = g.multiple ? [] : g.default; });
    return sel;
  }
  function staffUnitCents(item, sel) {
    let total = Math.round(Number(item.price) * 100);
    (item.options || []).forEach(g => {
      const vals = g.multiple ? (sel[g.id] || []) : [sel[g.id]];
      g.choices.forEach(c => { if (vals.includes(c.id)) total += Number(c.price_delta_cents || 0); });
    });
    return total;
  }
  function staffOptionSummary(item, sel) {
    const parts = [];
    (item.options || []).forEach(g => {
      const vals = g.multiple ? (sel[g.id] || []) : [sel[g.id]];
      g.choices.forEach(c => {
        if (vals.includes(c.id)) parts.push(localizedName(c));
      });
    });
    return parts.join(' · ');
  }
  function addStaffCartItem(item, sel, note = '') {
    const sig = JSON.stringify([item.id, sel, note]);
    const existing = staffCart.find(line => line.sig === sig);
    if (existing) {
      existing.qty = Math.min(99, existing.qty + 1);
    } else {
      staffCart.push({ sig, item, options: JSON.parse(JSON.stringify(sel)), note, qty: 1 });
    }
    staffOrderRequestKey = '';
    renderStaffCart();
  }
  function renderStaffCart() {
    const holder = $('staffCartItems');
    if (!holder) return;
    holder.replaceChildren();
    let totalCount = 0, totalCents = 0;
    staffCart.forEach((line, idx) => {
      const lineCents = staffUnitCents(line.item, line.options) * line.qty;
      totalCount += line.qty;
      totalCents += lineCents;
      const row = el('div', 'staff-cart-line');
      const info = el('div', 'staff-cart-info');
      info.append(el('strong', '', localizedName(line.item)));
      const optText = staffOptionSummary(line.item, line.options);
      if (optText) info.append(el('small', '', optText));
      if (line.note) info.append(el('small', '', line.note));
      const controls = el('div', 'staff-cart-controls');
      const minus = el('button', 'staff-qty-btn', '−'); minus.type = 'button';
      minus.addEventListener('click', () => {
        if (line.qty > 1) line.qty--; else staffCart.splice(idx, 1);
        staffOrderRequestKey = '';
        renderStaffCart();
      });
      const plus = el('button', 'staff-qty-btn', '+'); plus.type = 'button';
      plus.addEventListener('click', () => {
        line.qty = Math.min(99, line.qty + 1);
        staffOrderRequestKey = '';
        renderStaffCart();
      });
      controls.append(minus, el('span', '', line.qty), plus, el('b', '', amount(lineCents / 100)));
      row.append(info, controls);
      holder.append(row);
    });
    if (!staffCart.length) holder.append(empty(window.staffT('មិនទាន់មានមុខទំនិញទេ')));
    $('staffCartCount').textContent = String(totalCount);
    $('staffCartTotal').textContent = amount(totalCents / 100);
    $('staffSubmitOrderBtn').disabled = !staffCart.length || staffOrderSubmitting || !$('staffOrderTable').value;
  }

  function renderStaffOrderCategories() {
    const strip = $('staffOrderCategories');
    if (!strip) return;
    strip.replaceChildren();
    const list = [{id: 'ALL', name_km: window.staffT('ទាំងអស់'), name_en: 'All'}, ...staffMenuData.categories];
    list.forEach(cat => {
      const btn = el('button', 'staff-cat-pill' + (String(cat.id) === String(staffOrderCategory) ? ' active' : ''), localizedName(cat));
      btn.type = 'button';
      btn.addEventListener('click', () => {
        staffOrderCategory = String(cat.id);
        renderStaffOrderCategories();
        renderStaffOrderMenu();
      });
      strip.append(btn);
    });
  }

  function renderStaffOrderMenu() {
    const holder = $('staffOrderMenu');
    if (!holder) return;
    const q = staffOrderSearch.trim().toLowerCase();
    const list = staffMenuData.items.filter(item => {
      if (staffOrderCategory !== 'ALL' && String(item.category_id) !== String(staffOrderCategory)) return false;
      if (!q) return true;
      return [item.name_km, item.name_en].some(v => String(v || '').toLowerCase().includes(q));
    });
    holder.replaceChildren();
    if (!list.length) { holder.append(empty(window.staffT('មិនមានទិន្នន័យ'))); return; }
    list.forEach(item => {
      const available = Number(item.is_available) === 1;
      const hasOpts = (item.options || []).length > 0;
      const card = el('div', 'staff-menu-card' + (available ? '' : ' is-out'));
      const top = el('div', 'staff-menu-top');
      const info = el('div', 'staff-menu-info');
      info.append(el('strong', '', localizedName(item)), el('span', '', amount(item.price) + (available ? '' : ' · ' + window.staffT('អស់ស្តុក'))));
      const addBtn = el('button', 'staff-add-btn', hasOpts ? window.staffT('ជ្រើស') : '+');
      addBtn.type = 'button';
      addBtn.disabled = !available;
      top.append(info, addBtn);
      card.append(top);

      if (hasOpts && available) {
        const optBox = el('div', 'staff-option-box');
        optBox.hidden = true;
        const sel = defaultOptionSelection(item);
        item.options.forEach(group => {
          const row = el('div', 'staff-option-row');
          row.append(el('span', 'staff-option-label', localizedName(group)));
          const chips = el('div', 'staff-option-chips');
          group.choices.forEach(choice => {
            const chip = el('button', 'staff-opt-chip' + ((!group.multiple && sel[group.id] === choice.id) ? ' active' : ''), localizedName(choice));
            chip.type = 'button';
            chip.addEventListener('click', () => {
              if (group.multiple) {
                const idx = sel[group.id].indexOf(choice.id);
                if (idx >= 0) sel[group.id].splice(idx, 1); else sel[group.id].push(choice.id);
                chip.classList.toggle('active', sel[group.id].includes(choice.id));
              } else {
                sel[group.id] = choice.id;
                chips.querySelectorAll('.staff-opt-chip').forEach(c => c.classList.remove('active'));
                chip.classList.add('active');
              }
            });
            chips.append(chip);
          });
          row.append(chips);
          optBox.append(row);
        });
        const confirmBtn = el('button', 'service-control service-control-primary staff-opt-confirm', window.staffT('បន្ថែម'));
        confirmBtn.type = 'button';
        confirmBtn.addEventListener('click', () => {
          addStaffCartItem(item, sel);
          optBox.hidden = true;
        });
        optBox.append(confirmBtn);
        card.append(optBox);
        addBtn.addEventListener('click', () => { optBox.hidden = !optBox.hidden; });
      } else {
        addBtn.addEventListener('click', () => addStaffCartItem(item, {}));
      }
      holder.append(card);
    });
  }

  async function openStaffOrderModal(preselectTable = '') {
    const dialog = $('staffOrderModal');
    if (!dialog) return;
    const select = $('staffOrderTable');
    select.replaceChildren();
    const activeTables = tables.filter(t => Number(t.is_active) === 1);
    activeTables.forEach(t => {
      const opt = document.createElement('option');
      opt.value = t.table_code;
      opt.textContent = t.table_code + (t.table_name && t.table_name !== t.table_code ? ' — ' + t.table_name : '');
      select.append(opt);
    });
    if (preselectTable && activeTables.some(t => t.table_code === preselectTable)) {
      select.value = preselectTable;
    } else if (selectedTable && activeTables.some(t => t.table_code === selectedTable)) {
      select.value = selectedTable;
    }
    staffCart = [];
    staffOrderCategory = 'ALL';
    staffOrderSearch = '';
    staffOrderRequestKey = '';
    if ($('staffOrderSearch')) $('staffOrderSearch').value = '';
    if ($('staffOrderNote')) $('staffOrderNote').value = '';
    if ($('staffOrderTakeaway')) $('staffOrderTakeaway').checked = false;
    renderStaffCart();
    $('staffOrderMenu').replaceChildren(empty(window.staffT('កំពុងទាញទិន្នន័យ...')));
    dialog.showModal();
    try {
      if (await loadStaffMenu()) {
        renderStaffOrderCategories();
        renderStaffOrderMenu();
      }
    } catch (err) {
      $('staffOrderMenu').replaceChildren(empty(err.message));
    }
  }

  async function submitStaffOrder() {
    if (staffOrderSubmitting || !staffCart.length) return;
    const tableCode = $('staffOrderTable')?.value || '';
    if (!tableCode) return;
    staffOrderSubmitting = true;
    $('staffSubmitOrderBtn').disabled = true;
    if (!staffOrderRequestKey) staffOrderRequestKey = newRequestKey();
    const rawNote = ($('staffOrderNote')?.value || '').trim();
    const customerNote = $('staffOrderTakeaway')?.checked
      ? (rawNote.startsWith('[TAKEAWAY]') ? rawNote : ('[TAKEAWAY] ' + rawNote).trim())
      : rawNote;
    try {
      const res = await fetch('../api/staff_place_order.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrfToken},
        body: JSON.stringify({
          table_code: tableCode,
          customer_note: customerNote,
          request_key: staffOrderRequestKey,
          items: staffCart.map(line => ({
            id: Number(line.item.id),
            qty: line.qty,
            note: line.note || '',
            options: line.options
          }))
        })
      });
      if (res.status === 401) { redirectLogin(401); return; }
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.message || window.staffT('មិនអាចរក្សាទុកបាន'));
      $('staffOrderModal').close();
      toast(data.message || window.staffT('រក្សាទុកដោយជោគជ័យ'));
      pollLive();
    } catch (err) {
      toast(err.message, true);
    } finally {
      staffOrderSubmitting = false;
      renderStaffCart();
    }
  }

  $('menuAvailBtn')?.addEventListener('click', openAvailModal);
  $('takeOrderBtn')?.addEventListener('click', () => openStaffOrderModal(selectedTable));
  $('availSearch')?.addEventListener('input', renderAvailList);
  $('availFilterTabs')?.addEventListener('click', event => {
    const btn = event.target.closest('[data-avail-filter]');
    if (!btn) return;
    availFilter = btn.dataset.availFilter;
    $('availFilterTabs').querySelectorAll('button').forEach(b => b.classList.toggle('active', b === btn));
    renderAvailList();
  });
  $('staffOrderSearch')?.addEventListener('input', event => { staffOrderSearch = event.target.value; renderStaffOrderMenu(); });
  $('staffOrderTable')?.addEventListener('change', renderStaffCart);
  $('staffSubmitOrderBtn')?.addEventListener('click', submitStaffOrder);
  document.querySelectorAll('[data-close-modal]').forEach(btn => {
    btn.addEventListener('click', () => $(btn.dataset.closeModal)?.close());
  });

  window.addEventListener('online',pollLive);
  window.addEventListener('offline',() => setConnection('offline'));
  setInterval(updateAllElapsed,1000);
  loadFloorLayout();
  pollLive();
})();
