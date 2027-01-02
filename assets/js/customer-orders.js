(() => {
  const cfg=window.SAUBER_CONFIG;
  const ui=window.CustomerUI;
  const t=ui.t;
  const $=id=>document.getElementById(id);
  let current=null, loading=false, lastSignature='', lastStatus='', bubbleTimer=null, elapsedTimer=null, hypeCount=0;
  let billScope='auto', customerSplit=1;
  const statusPage=cfg.page==='status';
  const target=statusPage?$('statusContainer'):$('historyTotals');

  function updateTable(table) {
    ui.setTable(table);
    if (!table?.table_code) return;
    document.querySelectorAll('.customer-nav a, .customer-return').forEach(link=>{
      const url=new URL(link.href);
      if (url.searchParams.has('table')) {
        url.searchParams.set('table',table.table_code);
        link.href=url.href;
      }
    });
  }
  function billHeader(title,subtitle) {
    const header=ui.text('div','bill-header');
    header.append(ui.picture(cfg.logo,'bill-logo',''),ui.text('h2','',title));
    if (subtitle) header.appendChild(ui.text('p','',subtitle));
    return header;
  }
  function totalRow(label,value,showKhr=false) {
    const line=ui.text('div','bill-total');
    const formatted=Number(value)<0?'−'+ui.money(Math.abs(Number(value))):ui.money(value);
    if (showKhr) {
      const stack=ui.text('div','bill-total-stack');
      stack.append(ui.text('strong','',formatted),ui.text('small','',ui.khr(value)));
      line.append(ui.text('span','',label),stack);
    } else {
      line.append(ui.text('span','',label),ui.text('strong','',formatted));
    }
    return line;
  }
  function itemLine(item) {
    const row=ui.text('div','bill-item');
    const details=ui.text('div','bill-item-info');
    details.appendChild(ui.text('strong','',item.quantity+'× '+ui.label(item,'item_name')));
    const options=ui.optionText(item.options);
    if(options)details.appendChild(ui.text('p','bill-item-options',options));
    if(item.item_note)details.appendChild(ui.text('p','bill-item-options',item.item_note));
    details.appendChild(ui.text('span','bill-unit',ui.money(item.unit_price)+' × '+item.quantity));
    row.append(details,ui.text('strong','bill-item-price',ui.money(item.subtotal)));
    return row;
  }
  function noteLine(note) {
    const block=ui.text('div','bill-note');
    block.append(ui.text('strong','',t('order_note_label')),ui.text('p','',note));
    return block;
  }
  function timeline(status) {
    if (status==='CANCELLED') return null;
    const sequence=['PENDING','PREPARING','READY','SERVED','PAID'];
    const index=sequence.indexOf(status);
    const line=ui.text('ol','customer-timeline no-print');
    sequence.forEach((state,i)=>{
      const step=ui.text('li','timeline-step'+(i<index?' complete':i===index?' active':''));
      if (i===index) step.setAttribute('aria-current','step');
      const dot=ui.text('span','timeline-dot',i<index?'':String(i+1)); if(i<index) dot.dataset.uiIcon='check';
      step.append(dot,ui.text('span','timeline-label',ui.statusLabel(state)));
      line.appendChild(step);
    });
    return line;
  }
  function triggerReorder(tableCode, orderItems) {
    if (!tableCode || !Array.isArray(orderItems) || !orderItems.length) return;
    const payload = orderItems
      .filter(item => Number(item.menu_item_id) > 0)
      .map(item => ({
        id: Number(item.menu_item_id),
        qty: Math.min(99, Math.max(1, Number(item.quantity) || 1)),
        note: String(item.item_note || '').slice(0, 200),
        options: Array.isArray(item.options) ? item.options.map(o => ({
          group_km: o.group_km || '', group_en: o.group_en || '',
          name_km: o.name_km || '', name_en: o.name_en || ''
        })) : []
      }));
    if (!payload.length) {
      ui.notify(t('reorder_unavailable'), true);
      return;
    }
    ui.storage.set('sauber_reorder_' + tableCode, JSON.stringify(payload));
    location.href = 'menu?table=' + encodeURIComponent(tableCode) + '&reorder=1';
  }

  function detectOrderKind(items) {
    if (!Array.isArray(items) || !items.length) return 'mixed';
    const drinkPattern = /coffee|latte|americano|tea|matcha|milk|juice|smoothie|soda|frappe|espresso|mocha|cocoa|drink|iced|boba|water|កាហ្វេ|តែ|ឡាតេ|ម៉ាត់ឆា|ភេសជ្ជៈ|ទឹកផ្លែឈើ|ទឹកដោះគោ|អាមេរិកាណូ/i;
    let drinks = 0, foods = 0;
    items.forEach(item => {
      const hasDrinkOpts = Array.isArray(item.options) && item.options.length > 0;
      const text = (item.item_name_km || '') + ' ' + (item.item_name_en || '');
      if (hasDrinkOpts || drinkPattern.test(text)) drinks++;
      else foods++;
    });
    if (drinks > 0 && foods === 0) return 'drink';
    if (foods > 0 && drinks === 0) return 'food';
    return 'mixed';
  }

  function launchConfetti(container) {
    if (!container || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const colors = ['#f97316', '#fbbf24', '#38bdf8', '#22c55e', '#f472b6', '#a78bfa'];
    for (let i = 0; i < 24; i++) {
      const piece = ui.text('span', 'genz-confetti');
      piece.style.left = (10 + Math.random() * 80).toFixed(1) + '%';
      piece.style.background = colors[i % colors.length];
      piece.style.setProperty('--cx', (Math.random() * 140 - 70).toFixed(0) + 'px');
      piece.style.setProperty('--cr', (Math.random() * 520 - 260).toFixed(0) + 'deg');
      piece.style.animationDelay = (Math.random() * 260).toFixed(0) + 'ms';
      container.appendChild(piece);
      piece.addEventListener('animationend', () => piece.remove(), {once: true});
    }
  }

  function formatElapsed(createdAt) {
    if (!createdAt) return '';
    const parsed = new Date(String(createdAt).replace(' ', 'T'));
    if (Number.isNaN(parsed.getTime())) return '';
    const diff = Math.max(0, Math.floor((Date.now() - parsed.getTime()) / 1000));
    const mins = Math.floor(diff / 60);
    const secs = diff % 60;
    if (mins >= 60) {
      const hrs = Math.floor(mins / 60);
      return `${hrs}h ${String(mins % 60).padStart(2, '0')}m`;
    }
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
  }

  function cuteStatusScene(status, orderItems = [], createdAt = '', celebrate = false) {
    clearInterval(bubbleTimer);
    clearInterval(elapsedTimer);
    bubbleTimer = null;
    elapsedTimer = null;
    const isEn = ui.lang === 'en';
    const kind = detectOrderKind(orderItems);
    const isDrink = kind === 'drink';
    const isMixed = kind === 'mixed';
    const meta = {
      PENDING: {
        pill: isEn ? 'ORDER IN · QUEUED ✨' : 'ទទួលបាន Order ហើយ ✨',
        bubbles: isDrink
          ? (isEn
            ? ['Got it! Sending to barista~ ☕', 'Your drink is next in line! 🧋', 'Almost time to brew! ✨']
            : ['ទទួលបានហើយ! ផ្ញើទៅ Barista ភ្លាម~ ☕', 'កំពុងដល់វេនឆុងភេសជ្ជៈរបស់អ្នកហើយ! 🧋', 'រង់ចាំបន្តិចណា~ ✨'])
          : (isEn
            ? ['Got it! Sending to kitchen~ 📝', 'Chef is checking your ticket! 👀', 'Starting super soon! ✨']
            : ['ទទួលបានហើយ! ផ្ញើទៅផ្ទះបាយភ្លាម~ 📝', 'ចុងភៅកំពុងមើលសំបុត្រ Order របស់អ្នក! 👀', 'ចាប់ផ្ដើមធ្វើភ្លាមៗនេះហើយ! ✨']),
        hint: isEn ? 'Tap to hype the team ✨' : 'ចុចលេងដើម្បីលើកទឹកចិត្តបុគ្គលិក ✨',
        pct: 22,
        burst: isDrink ? ['✨', '☕', '🧋', '💛'] : ['✨', '📝', '☕', '💛']
      },
      PREPARING: isDrink ? {
        pill: isEn ? 'BREWING FRESH ☕' : 'កំពុងឆុងថ្មីៗឈ្ងុយៗ ☕',
        bubbles: isEn
          ? ['Shaking & brewing fresh! 🧋✨', 'Fresh aroma filling the bar~ ☕', 'Adding extra love & ice! 🧊💖']
          : ['ចាំបន្តិចណា កំពុងឆុងឆ្ងាញ់ៗ! 🧋✨', 'ក្លិនកាហ្វេឈ្ងុយពេញហាងហើយ~ ☕', 'ជិតរួចរាល់ហើយណា! 🧊✨'],
        hint: isEn ? 'Tap to cheer the barista ☕' : 'ចុចលើកទឹកចិត្ត Barista ☕',
        pct: 56,
        burst: ['☕', '🧋', '🧊', '✨', '💖']
      } : isMixed ? {
        pill: isEn ? 'COOKING & BREWING 🔥☕' : 'កំពុងចម្អិន និងឆុងថ្មីៗ 🔥☕',
        bubbles: isEn
          ? ['Cooking & brewing your order! ✨', 'Chef & barista on fire! 🔥☕', 'Fresh & delicious coming up! 😋']
          : ['កំពុងរៀបចំម្ហូប និងភេសជ្ជៈឆ្ងាញ់ៗ! ✨', 'ចុងភៅ និង Barista កំពុងសម្រុកធ្វើ! 🔥☕', 'ជិតដល់តុហើយណា~ 😋'],
        hint: isEn ? 'Tap to cheer the team ✨' : 'ចុចលើកទឹកចិត្តក្រុមការងារ ✨',
        pct: 56,
        burst: ['🔥', '☕', '🍳', '🧋', '✨']
      } : {
        pill: isEn ? 'COOKING FRESH 🔥' : 'កំពុងធ្វើថ្មីៗក្ដៅៗ 🔥',
        bubbles: isEn
          ? ['Let me cook! 🔥', 'Sizzling fresh in the wok~ 🍳', 'Smells amazing! Almost done 😋']
          : ['ចាំបន្តិចណា កំពុងឆាឆ្ងាញ់ៗ! 🔥', 'ក្លិនឈ្ងុយឡើងឆ្ងាញ់ហ្មង~ 🍳', 'ជិតរួចរាល់ហើយណា! 😋✨'],
        hint: isEn ? 'Tap to cheer the chef 🔥' : 'ចុចលើកទឹកចិត្តចុងភៅ 🔥',
        pct: 56,
        burst: ['🔥', '🍳', '✨', '😋', '🍽️']
      },
      READY: {
        pill: isEn ? 'READY TO SERVE ⚡' : 'រួចរាល់ហើយណា! ⚡',
        bubbles: isDrink
          ? (isEn ? ['Chilled & ready! On the way~ 🧋✨'] : ['ឆុងរួចរាល់ហើយ! កំពុងលើកមកជូន~ 🧋✨'])
          : (isEn ? ['Fresh & hot! On the way~ ✨'] : ['ក្ដៅៗហុយៗ! កំពុងលើកមកជូន~ ✨']),
        hint: isEn ? 'Tap to celebrate 🎉' : 'ចុចអបអរសាទរ 🎉',
        pct: 84,
        burst: isDrink ? ['✨', '🧋', '🎉', '⚡'] : ['✨', '🎉', '⚡', '🍽️']
      },
      SERVED: {
        pill: isEn ? 'SERVED · ENJOY 💖' : 'ដល់តុហើយ · ញ៉ាំឱ្យឆ្ងាញ់ 💖',
        bubbles: isDrink
          ? (isEn ? ['Sip & enjoy! 💖🧋'] : ['ឈ្ងុយឆ្ងាញ់! ពិសាដោយរីករាយ 💖🧋'])
          : (isEn ? ['Bon appétit! 💖'] : ['ឆ្ងាញ់ណាស់ ពិសាដោយរីករាយ! 💖']),
        hint: isEn ? 'Tap to send love 💖' : 'ចុចផ្ញើបេះដូង 💖',
        pct: 96,
        burst: ['💖', '😋', '✨', '🥂']
      },
      PAID: {
        pill: isEn ? 'ALL PAID · THANK YOU ✨' : 'ទូទាត់រួចរាល់ · អរគុណ ✨',
        bubbles: isEn ? ['See you again soon! 💚'] : ['អរគុណច្រើនណា! ជួបគ្នាលើកក្រោយ 💚'],
        hint: '',
        pct: 100,
        burst: ['💚', '✨', '🎉', '⭐']
      }
    };
    const info = meta[status];
    if (!info) return null;

    const preparingDrinkSvg = `
        <svg class="cute-svg scene-preparing-drink" viewBox="0 0 210 132" fill="none" aria-hidden="true">
          <ellipse class="scene-shadow" cx="105" cy="120" rx="60" ry="6"/>
          <!-- Sparkles & Ice cubes popping -->
          <path class="scene-star st1" d="M28 32l2.5 5 5 2.5-5 2.5-2.5 5-2.5-5-5-2.5 5-2.5z" fill="#fbbf24"/>
          <path class="scene-star st2" d="M180 28l2.5 5 5 2.5-5 2.5-2.5 5-2.5-5-5-2.5 5-2.5z" fill="#38bdf8"/>
          <rect class="ice-pop i1" x="136" y="42" width="9" height="9" rx="2.5" fill="#e0f2fe" stroke="#38bdf8" stroke-width="1.8"/>
          <rect class="ice-pop i2" x="155" y="36" width="8" height="8" rx="2" fill="#bae6fd" stroke="#0284c7" stroke-width="1.6"/>
          <!-- Cute Gen Z Chibi Barista -->
          <g class="chibi-chef">
            <path d="M40 86c0-11 11-17 26-17s26 6 26 17v27H40V86z" fill="#fff7ed" stroke="#3b1d0e" stroke-width="2.5"/>
            <path d="M48 80h36v33H48V80z" fill="#7c2d12" stroke="#3b1d0e" stroke-width="2.2"/>
            <rect x="57" y="92" width="18" height="10" rx="3" fill="#fed7aa" opacity=".88"/>
            <g class="chibi-head-cook">
              <circle cx="66" cy="51" r="23" fill="#fde2c4" stroke="#3b1d0e" stroke-width="2.5"/>
              <path d="M43 49c0-14 10-23 23-23s23 9 23 23c-4-5-9-7-15-5-4-4-11-4-15 0-6-2-12 0-16 5z" fill="#29150c"/>
              <!-- Trendy Barista Cap -->
              <path d="M46 31c4-11 36-11 40 0H46z" fill="#92400e" stroke="#3b1d0e" stroke-width="2.2"/>
              <path d="M44 31h48c3 0 3 5-2 5H46c-5 0-5-5-2-5z" fill="#b45309" stroke="#3b1d0e" stroke-width="2"/>
              <g class="chibi-eyes">
                <circle cx="57" cy="53" r="3.2" fill="#29150c"/>
                <circle cx="75" cy="53" r="3.2" fill="#29150c"/>
                <circle cx="55.8" cy="51.6" r="1.2" fill="#fff"/>
                <circle cx="73.8" cy="51.6" r="1.2" fill="#fff"/>
              </g>
              <ellipse cx="50" cy="58" rx="4.2" ry="2.4" fill="#fb7185" opacity=".62"/>
              <ellipse cx="82" cy="58" rx="4.2" ry="2.4" fill="#fb7185" opacity=".62"/>
              <path d="M61 59c2.5 3.2 7.5 3.2 10 0" stroke="#3b1d0e" stroke-width="2.2" stroke-linecap="round"/>
            </g>
          </g>
          <!-- Barista shaking iced boba / coffee cup -->
          <g class="barista-shake">
            <path d="M90 88l24-8" stroke="#3b1d0e" stroke-width="9" stroke-linecap="round"/>
            <path d="M90 88l24-8" stroke="#fde2c4" stroke-width="5" stroke-linecap="round"/>
            <!-- Iced Coffee / Boba Cup -->
            <path d="M146 46l5-13" stroke="#16a34a" stroke-width="3.6" stroke-linecap="round"/>
            <path d="M124 54h44l-5 56h-34l-5-56z" fill="#fff7ed" stroke="#5c3317" stroke-width="2.5"/>
            <path d="M126 70h40l-3.8 40h-32.4L126 70z" fill="#c27849"/>
            <path d="M126 70c10-4 28 4 40 0v6c-12 4-30-4-40 0v-6z" fill="#fde68a" opacity=".65"/>
            <!-- Boba pearls at bottom -->
            <circle cx="137" cy="102" r="3.4" fill="#29150c"/>
            <circle cx="146" cy="103" r="3.4" fill="#29150c"/>
            <circle cx="155" cy="102" r="3.4" fill="#29150c"/>
            <path d="M122 54c0-10 10-16 24-16s24 6 24 16h-48z" fill="#e0f2fe" opacity=".82" stroke="#5c3317" stroke-width="2.2"/>
          </g>
        </svg>`;

    const scenes = {
      PENDING: `
        <svg class="cute-svg scene-pending" viewBox="0 0 210 132" fill="none" aria-hidden="true">
          <ellipse class="scene-shadow" cx="105" cy="119" rx="48" ry="6"/>
          <path class="scene-star st1" d="M30 34l2.5 5 5 2.5-5 2.5-2.5 5-2.5-5-5-2.5 5-2.5z" fill="#fbbf24"/>
          <path class="scene-star st2" d="M180 28l2 4.5 4.5 2-4.5 2-2 4.5-2-4.5-4.5-2 4.5-2z" fill="#f472b6"/>
          <g class="chibi-body">
            <!-- Streetwear cafe hoodie + apron -->
            <path d="M77 86c0-11 12-17 28-17s28 6 28 17v27H77V86z" fill="#fef3c7" stroke="#3b1d0e" stroke-width="2.6"/>
            <path d="M86 80h38v33H86V80z" fill="#7c2d12" stroke="#3b1d0e" stroke-width="2.3"/>
            <rect x="96" y="92" width="18" height="10" rx="3" fill="#fed7aa" opacity=".85"/>
            <!-- Waving left arm -->
            <g class="chibi-wave">
              <path d="M78 88c-13-4-21-15-19-26" stroke="#3b1d0e" stroke-width="9.5" stroke-linecap="round"/>
              <path d="M78 88c-13-4-21-15-19-26" stroke="#fde2c4" stroke-width="5.4" stroke-linecap="round"/>
              <circle cx="59" cy="61" r="5.2" fill="#fde2c4" stroke="#3b1d0e" stroke-width="2.1"/>
            </g>
            <!-- Right arm holding glowing order tablet -->
            <g class="chibi-notepad">
              <path d="M131 88c9 2 16-2 19-9" stroke="#3b1d0e" stroke-width="9" stroke-linecap="round"/>
              <path d="M131 88c9 2 16-2 19-9" stroke="#fde2c4" stroke-width="5.2" stroke-linecap="round"/>
              <rect x="140" y="54" width="27" height="34" rx="6" fill="#1e293b" stroke="#3b1d0e" stroke-width="2.2"/>
              <rect x="144" y="59" width="19" height="23" rx="3" fill="#fef9c3"/>
              <line x1="147" y1="65" x2="160" y2="65" stroke="#f59e0b" stroke-width="2.4" stroke-linecap="round"/>
              <line x1="147" y1="71" x2="157" y2="71" stroke="#fb923c" stroke-width="2.2" stroke-linecap="round"/>
              <circle cx="153.5" cy="77" r="2.2" fill="#22c55e"/>
            </g>
            <!-- Gen Z Head with trendy headphones & hair -->
            <g class="chibi-head">
              <!-- Headphones band -->
              <path d="M77 48c0-17 12-28 28-28s28 11 28 28" stroke="#f59e0b" stroke-width="4.5" stroke-linecap="round"/>
              <rect x="73" y="42" width="8" height="16" rx="4" fill="#fbbf24" stroke="#3b1d0e" stroke-width="2"/>
              <rect x="129" y="42" width="8" height="16" rx="4" fill="#fbbf24" stroke="#3b1d0e" stroke-width="2"/>
              <circle cx="105" cy="49" r="25" fill="#fde2c4" stroke="#3b1d0e" stroke-width="2.5"/>
              <path d="M80 46c0-16 11-26 25-26s25 10 25 26c-4-7-10-10-16-8-5-6-13-6-18 0-6-2-12 2-16 8z" fill="#29150c"/>
              <!-- Blinking kawaii eyes + rosy blush -->
              <g class="chibi-eyes">
                <circle cx="95" cy="51" r="3.4" fill="#29150c"/>
                <circle cx="115" cy="51" r="3.4" fill="#29150c"/>
                <circle cx="93.8" cy="49.5" r="1.2" fill="#fff"/>
                <circle cx="113.8" cy="49.5" r="1.2" fill="#fff"/>
              </g>
              <ellipse cx="88" cy="57" rx="4.6" ry="2.6" fill="#fb7185" opacity=".62"/>
              <ellipse cx="122" cy="57" rx="4.6" ry="2.6" fill="#fb7185" opacity=".62"/>
              <path d="M100 58c2.6 3.2 7.4 3.2 10 0" stroke="#3b1d0e" stroke-width="2.3" stroke-linecap="round"/>
            </g>
          </g>
        </svg>`,
      PREPARING: `
        <svg class="cute-svg scene-preparing" viewBox="0 0 210 132" fill="none" aria-hidden="true">
          <ellipse class="scene-shadow" cx="105" cy="120" rx="62" ry="6"/>
          <!-- Neon-warm stove flames -->
          <rect x="120" y="106" width="58" height="8" rx="4" fill="#334155"/>
          <g class="stove-flames">
            <path class="flame f1" d="M132 106c-3-6 0-12 4-15 3 4 4.5 9 1.5 15h-5.5z" fill="#fb923c"/>
            <path class="flame f2" d="M146 106c-3.5-8 0-14 4.5-18 3.5 5 5 10.5 2 18h-6.5z" fill="#ef4444"/>
            <path class="flame f3" d="M161 106c-3-6 0-12 4-15 3 4 4.5 9 1.5 15h-5.5z" fill="#fbbf24"/>
          </g>
          <!-- Rising aroma steam -->
          <g class="scene-steam">
            <path class="st s1" d="M136 56c-3.5-7 3.5-11 0-19" stroke="#f97316" stroke-width="2.5" stroke-linecap="round"/>
            <path class="st s2" d="M151 52c-3.5-8 3.5-12 0-21" stroke="#fb7185" stroke-width="2.6" stroke-linecap="round"/>
            <path class="st s3" d="M165 57c-3.5-7 3.5-11 0-18" stroke="#fbbf24" stroke-width="2.4" stroke-linecap="round"/>
          </g>
          <!-- Trendy Chibi Chef with cool bandana + fluffy chef hat -->
          <g class="chibi-chef">
            <path d="M40 86c0-11 11-17 26-17s26 6 26 17v27H40V86z" fill="#ffffff" stroke="#3b1d0e" stroke-width="2.5"/>
            <path d="M56 71l10 8 10-8" fill="#f97316" stroke="#9a3412" stroke-width="1.8"/>
            <circle cx="60" cy="90" r="2.1" fill="#94a3b8"/>
            <circle cx="60" cy="99" r="2.1" fill="#94a3b8"/>
            <circle cx="72" cy="90" r="2.1" fill="#94a3b8"/>
            <circle cx="72" cy="99" r="2.1" fill="#94a3b8"/>
            <g class="chibi-head-cook">
              <circle cx="66" cy="51" r="23" fill="#fde2c4" stroke="#3b1d0e" stroke-width="2.5"/>
              <path d="M43 49c0-14 10-23 23-23s23 9 23 23c-4-5-9-7-15-5-4-4-11-4-15 0-6-2-12 0-16 5z" fill="#29150c"/>
              <!-- Oversized Fluffy Chef Toque -->
              <path d="M47 30c-7-2-9-11-2-15 3-8 14-10 21-6 7-4 18-2 21 6 7 4 5 13-2 15H47z" fill="#ffffff" stroke="#3b1d0e" stroke-width="2.4"/>
              <rect x="47" y="27" width="38" height="8" rx="3.5" fill="#ffedd5" stroke="#3b1d0e" stroke-width="2.2"/>
              <!-- Sparkling Determined Chef Eyes -->
              <g class="chibi-eyes">
                <circle cx="57" cy="53" r="3.2" fill="#29150c"/>
                <circle cx="75" cy="53" r="3.2" fill="#29150c"/>
                <circle cx="55.8" cy="51.6" r="1.2" fill="#fff"/>
                <circle cx="73.8" cy="51.6" r="1.2" fill="#fff"/>
              </g>
              <ellipse cx="50" cy="58" rx="4.2" ry="2.4" fill="#fb7185" opacity=".62"/>
              <ellipse cx="82" cy="58" rx="4.2" ry="2.4" fill="#fb7185" opacity=".62"/>
              <path d="M61 59c2.5 3 7.5 3 10 0" stroke="#3b1d0e" stroke-width="2.2" stroke-linecap="round"/>
            </g>
          </g>
          <!-- Tossing vibrant ingredients -->
          <circle class="toss-bit b1" cx="137" cy="73" r="4.6" fill="#22c55e"/>
          <circle class="toss-bit b2" cx="151" cy="69" r="5" fill="#fb7185"/>
          <rect class="toss-bit b3" x="160" y="69" width="8" height="8" rx="3" fill="#fbbf24"/>
          <!-- Chef arm + Wok -->
          <g class="wok-toss">
            <path d="M90 88l28-6" stroke="#3b1d0e" stroke-width="9" stroke-linecap="round"/>
            <path d="M90 88l28-6" stroke="#fde2c4" stroke-width="5" stroke-linecap="round"/>
            <path d="M115 82h62c-2 15-13 21-31 21s-29-6-31-21z" fill="#1e293b" stroke="#0f172a" stroke-width="2.3"/>
            <ellipse cx="146" cy="82" rx="31" ry="5.5" fill="#334155" stroke="#0f172a" stroke-width="1.9"/>
          </g>
        </svg>`,
      READY: `
        <svg class="cute-svg scene-ready" viewBox="0 0 210 132" fill="none" aria-hidden="true">
          <ellipse class="scene-shadow" cx="105" cy="119" rx="56" ry="6"/>
          <path class="scene-star st1" d="M28 32l2.8 5.5 5.5 2.8-5.5 2.8-2.8 5.5-2.8-5.5-5.5-2.8 5.5-2.8z" fill="#fbbf24"/>
          <path class="scene-star st2" d="M180 28l2.8 5.5 5.5 2.8-5.5 2.8-2.8 5.5-2.8-5.5-5.5-2.8 5.5-2.8z" fill="#38bdf8"/>
          <g class="chibi-body">
            <path d="M52 86c0-11 11-17 26-17s26 6 26 17v27H52V86z" fill="#ffffff" stroke="#0c4a6e" stroke-width="2.5"/>
            <path d="M68 71l10 8 10-8" fill="#38bdf8" stroke="#0369a1" stroke-width="1.8"/>
            <g class="chibi-head">
              <circle cx="78" cy="51" r="23" fill="#fde2c4" stroke="#3b1d0e" stroke-width="2.5"/>
              <path d="M55 49c0-14 10-23 23-23s23 9 23 23c-4-5-9-7-15-5-4-4-11-4-15 0-6-2-12 0-16 5z" fill="#29150c"/>
              <path d="M59 30c-7-2-9-11-2-15 3-8 14-10 21-6 7-4 18-2 21 6 7 4 5 13-2 15H59z" fill="#ffffff" stroke="#3b1d0e" stroke-width="2.3"/>
              <rect x="59" y="27" width="38" height="8" rx="3.5" fill="#bae6fd" stroke="#3b1d0e" stroke-width="2.1"/>
              <!-- Starry proud eyes -->
              <path d="M66 52c2.2-3.2 5.8-3.2 8 0" stroke="#29150c" stroke-width="2.6" stroke-linecap="round"/>
              <path d="M83 52c2.2-3.2 5.8-3.2 8 0" stroke="#29150c" stroke-width="2.6" stroke-linecap="round"/>
              <ellipse cx="62" cy="57" rx="4.2" ry="2.4" fill="#f472b6" opacity=".6"/>
              <ellipse cx="94" cy="57" rx="4.2" ry="2.4" fill="#f472b6" opacity=".6"/>
              <path d="M73 59c2.5 3.6 7.5 3.6 10 0" stroke="#3b1d0e" stroke-width="2.3" stroke-linecap="round"/>
            </g>
            <path d="M102 90l24-4" stroke="#3b1d0e" stroke-width="8.5" stroke-linecap="round"/>
            <path d="M102 90l24-4" stroke="#fde2c4" stroke-width="4.8" stroke-linecap="round"/>
          </g>
          <g class="dish-reveal">
            <ellipse cx="150" cy="84" rx="23" ry="6.5" fill="#fef3c7" stroke="#d97706" stroke-width="2"/>
            <circle cx="143" cy="81" r="5.2" fill="#fb7185"/>
            <circle cx="152" cy="79" r="5.8" fill="#fbbf24"/>
            <circle cx="159" cy="82" r="4.8" fill="#22c55e"/>
          </g>
          <g class="cloche-lift">
            <circle cx="150" cy="49" r="4.2" fill="#0284c7"/>
            <path d="M121 82c0-16 13-28 29-28s29 12 29 28h-58z" fill="#e0f2fe" stroke="#0369a1" stroke-width="2.5"/>
            <path d="M132 66c4-5 10-8 18-8" stroke="#fff" stroke-width="2.8" stroke-linecap="round"/>
          </g>
          <rect x="115" y="86" width="70" height="7.5" rx="3.75" fill="#0284c7"/>
        </svg>`,
      SERVED: `
        <svg class="cute-svg scene-served" viewBox="0 0 210 132" fill="none" aria-hidden="true">
          <ellipse class="scene-shadow" cx="105" cy="119" rx="56" ry="6"/>
          <path class="scene-heart h1" d="M38 40c-3.2-4.2-9.5-2.1-9.5 3.2 0 4.2 9.5 9.5 9.5 9.5s9.5-5.3 9.5-9.5c0-5.3-6.3-7.4-9.5-3.2z" fill="#fb7185"/>
          <path class="scene-heart h2" d="M172 34c-2.6-3.4-7.6-1.7-7.6 2.6 0 3.4 7.6 7.6 7.6 7.6s7.6-4.2 7.6-7.6c0-4.3-5-6-7.6-2.6z" fill="#f472b6"/>
          <g class="chibi-body">
            <path d="M77 86c0-11 12-17 28-17s28 6 28 17v27H77V86z" fill="#dcfce7" stroke="#14532d" stroke-width="2.5"/>
            <path d="M88 81h34v32H88V81z" fill="#16a34a" stroke="#14532d" stroke-width="2.1"/>
            <g class="served-plate">
              <ellipse cx="52" cy="90" rx="20" ry="7.5" fill="#fff" stroke="#15803d" stroke-width="2.3"/>
              <circle cx="48" cy="87" r="4.8" fill="#fb923c"/>
              <circle cx="57" cy="87" r="4.4" fill="#22c55e"/>
            </g>
            <g class="served-drink">
              <path d="M156 58l4-9" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round"/>
              <path d="M144 67h22l-3 28h-16l-3-28z" fill="#fff7ed" stroke="#78350f" stroke-width="2.2"/>
              <path d="M146 76h18l-2 19h-14l-2-19z" fill="#c27849"/>
            </g>
            <g class="chibi-head">
              <circle cx="105" cy="49" r="25" fill="#fde2c4" stroke="#3b1d0e" stroke-width="2.5"/>
              <path d="M80 46c0-16 11-26 25-26s25 10 25 26c-4-7-10-10-16-8-5-6-13-6-18 0-6-2-12 2-16 8z" fill="#29150c"/>
              <path d="M91 51c2.4-3.2 6.2-3.2 8.6 0" stroke="#29150c" stroke-width="2.6" stroke-linecap="round"/>
              <path d="M110 51c2.4-3.2 6.2-3.2 8.6 0" stroke="#29150c" stroke-width="2.6" stroke-linecap="round"/>
              <ellipse cx="87" cy="57" rx="4.5" ry="2.5" fill="#fb7185" opacity=".62"/>
              <ellipse cx="123" cy="57" rx="4.5" ry="2.5" fill="#fb7185" opacity=".62"/>
              <path d="M99 58c3.2 4.2 8.8 4.2 12 0" stroke="#3b1d0e" stroke-width="2.4" stroke-linecap="round"/>
            </g>
          </g>
        </svg>`,
      PAID: `
        <svg class="cute-svg scene-paid" viewBox="0 0 210 132" fill="none" aria-hidden="true">
          <ellipse class="scene-shadow" cx="105" cy="119" rx="48" ry="6"/>
          <path class="scene-star st1" d="M34 34l2.8 5.5 5.5 2.8-5.5 2.8-2.8 5.5-2.8-5.5-5.5-2.8 5.5-2.8z" fill="#fbbf24"/>
          <path class="scene-star st2" d="M176 30l2.8 5.5 5.5 2.8-5.5 2.8-2.8 5.5-2.8-5.5-5.5-2.8 5.5-2.8z" fill="#4ade80"/>
          <g class="chibi-body">
            <path d="M77 86c0-11 12-17 28-17s28 6 28 17v27H77V86z" fill="#dcfce7" stroke="#14532d" stroke-width="2.5"/>
            <g class="chibi-head">
              <circle cx="105" cy="49" r="25" fill="#fde2c4" stroke="#3b1d0e" stroke-width="2.5"/>
              <path d="M80 46c0-16 11-26 25-26s25 10 25 26c-4-7-10-10-16-8-5-6-13-6-18 0-6-2-12 2-16 8z" fill="#29150c"/>
              <path d="M91 51c2.4-3.2 6.2-3.2 8.6 0" stroke="#29150c" stroke-width="2.6" stroke-linecap="round"/>
              <path d="M110 51c2.4-3.2 6.2-3.2 8.6 0" stroke="#29150c" stroke-width="2.6" stroke-linecap="round"/>
              <ellipse cx="87" cy="57" rx="4.5" ry="2.5" fill="#fb7185" opacity=".62"/>
              <ellipse cx="123" cy="57" rx="4.5" ry="2.5" fill="#fb7185" opacity=".62"/>
              <path d="M99 58c3.2 4.2 8.8 4.2 12 0" stroke="#3b1d0e" stroke-width="2.4" stroke-linecap="round"/>
            </g>
            <circle cx="105" cy="95" r="16" fill="#16a34a" stroke="#fff" stroke-width="2.6"/>
            <path class="paid-check" d="M97 95l5.5 5.5 11-11.5" stroke="#fff" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>
          </g>
        </svg>`
    };
    const svg = status === 'PREPARING' && isDrink ? preparingDrinkSvg : scenes[status];
    if (!svg) return null;

    const wrap = ui.text('div', 'cute-status-stage genz-stage no-print status-' + status.toLowerCase());
    const aura1 = ui.text('span', 'genz-aura aura-1'); aura1.setAttribute('aria-hidden', 'true');
    const aura2 = ui.text('span', 'genz-aura aura-2'); aura2.setAttribute('aria-hidden', 'true');
    wrap.append(aura1, aura2);

    const topBar = ui.text('div', 'genz-stage-top');
    const livePill = ui.text('span', 'genz-live-pill');
    livePill.append(ui.text('i', 'genz-live-dot'), ui.text('span', '', info.pill));
    topBar.appendChild(livePill);

    if (status === 'PENDING' || status === 'PREPARING') {
      const elapsedText = formatElapsed(createdAt);
      if (elapsedText) {
        const timerPill = ui.text('span', 'genz-timer-pill', '⏱ ' + elapsedText);
        topBar.appendChild(timerPill);
        elapsedTimer = setInterval(() => {
          if (!timerPill.isConnected) { clearInterval(elapsedTimer); return; }
          timerPill.textContent = '⏱ ' + formatElapsed(createdAt);
        }, 1000);
      }
    }

    let bubbleIdx = 0;
    const bubble = ui.text('div', 'genz-speech-bubble', info.bubbles[0]);
    if (info.bubbles.length > 1) {
      bubbleTimer = setInterval(() => {
        if (!bubble.isConnected) { clearInterval(bubbleTimer); return; }
        bubbleIdx = (bubbleIdx + 1) % info.bubbles.length;
        bubble.classList.remove('is-flipping');
        void bubble.offsetWidth;
        bubble.textContent = info.bubbles[bubbleIdx];
        bubble.classList.add('is-flipping');
      }, 4200);
    }

    const art = ui.text('div', 'genz-stage-art');
    art.innerHTML = svg;

    const progressTrack = ui.text('div', 'genz-progress-track');
    const progressFill = ui.text('div', 'genz-progress-fill');
    progressFill.style.width = info.pct + '%';
    progressTrack.appendChild(progressFill);

    const hypeBadge = ui.text('span', 'genz-hype-combo');
    hypeBadge.hidden = hypeCount === 0;
    if (hypeCount > 0) hypeBadge.textContent = `${info.burst[0]} ×${hypeCount}`;

    wrap.append(topBar, bubble, art, progressTrack, hypeBadge);

    if (info.hint) {
      const reactRow = ui.text('div', 'genz-react-row');
      info.burst.slice(0, 4).forEach(emoji => {
        const chip = ui.text('button', 'genz-react-btn', emoji);
        chip.type = 'button';
        chip.setAttribute('aria-label', info.hint);
        chip.addEventListener('click', ev => {
          ev.stopPropagation();
          triggerCheer(ev, emoji);
        });
        reactRow.appendChild(chip);
      });
      wrap.append(reactRow, ui.text('span', 'genz-tap-hint', info.hint));
    }

    function triggerCheer(event, forcedEmoji = null) {
      hypeCount++;
      hypeBadge.hidden = false;
      hypeBadge.textContent = `${forcedEmoji || info.burst[0]} ×${hypeCount}` + (hypeCount >= 10 ? ' 🔥' : '');
      hypeBadge.classList.remove('is-popping');
      void hypeBadge.offsetWidth;
      hypeBadge.classList.add('is-popping');

      const rect = wrap.getBoundingClientRect();
      const x = event.clientX ? event.clientX - rect.left : rect.width / 2;
      const y = event.clientY ? event.clientY - rect.top : rect.height / 2;
      for (let i = 0; i < 6; i++) {
        const emo = forcedEmoji && i < 3 ? forcedEmoji : info.burst[Math.floor(Math.random() * info.burst.length)];
        const pop = ui.text('span', 'genz-burst', emo);
        pop.style.left = (x + (Math.random() * 54 - 27)).toFixed(0) + 'px';
        pop.style.top = (y + (Math.random() * 18 - 9)).toFixed(0) + 'px';
        pop.style.setProperty('--bx', (Math.random() * 110 - 55).toFixed(0) + 'px');
        pop.style.setProperty('--bs', (0.85 + Math.random() * 0.55).toFixed(2));
        wrap.appendChild(pop);
        pop.addEventListener('animationend', () => pop.remove(), {once: true});
      }
      art.classList.remove('is-hyped');
      void art.offsetWidth;
      art.classList.add('is-hyped');
    }

    wrap.addEventListener('click', ev => triggerCheer(ev));
    if (celebrate || status === 'READY') {
      requestAnimationFrame(() => launchConfetti(wrap));
    }

    return wrap;
  }

  function renderStatus(order, animate = false) {
    updateTable({table_code:order.table_code});
    const receipt=$('statusContainer');
    if (animate) receipt.classList.add('customer-order-enter');
    receipt.replaceChildren(billHeader(t('receipt'),t('table')+' '+order.table_code));
    const intro=ui.text('div','order-summary');
    const identity=ui.text('div','');
    identity.append(ui.text('span','caption',t('order_code')),ui.text('h3','',order.order_code));
    const badge=ui.statusBadge(order.status);
    const statusChanged = Boolean(lastStatus && lastStatus !== order.status);
    if (statusChanged) badge.classList.add('is-popping');
    lastStatus = order.status;
    intro.append(identity,badge);
    const celebrate = statusChanged && ['READY', 'SERVED', 'PAID'].includes(order.status);
    const scene = cuteStatusScene(order.status, order.items, order.created_at, celebrate);
    receipt.append(intro);
    if (scene) receipt.appendChild(scene);
    receipt.append(ui.text('p','status-description no-print',ui.statusDescription(order.status)));
    const progress=timeline(order.status);
    if(progress)receipt.appendChild(progress);
    const date=ui.text('div','bill-meta');
    date.append(ui.text('span','',t('created')+' · '+order.created_at));
    if(order.paid_at)date.append(ui.text('span','',t('paid_at')+' · '+order.paid_at));
    receipt.append(date,ui.text('h3','bill-section-title',t('item_list')));
    (order.items||[]).forEach((item, idx)=>{
      const line = itemLine(item);
      if (animate && idx < 10) {
        line.classList.add('customer-order-enter');
        line.style.setProperty('--card-delay', Math.min(70 + idx * 40, 320) + 'ms');
      }
      receipt.appendChild(line);
    });
    if(order.customer_note)receipt.appendChild(noteLine(order.customer_note));
    if (order.status==='PAID' && order.receipt_code) {
      receipt.appendChild(totalRow(t('subtotal'),order.total_amount));
      receipt.appendChild(totalRow(t('discount'),-Number(order.discount_amount||0)));
      receipt.appendChild(totalRow(t('paid_amount'),order.paid_amount,true));
      const payment=ui.text('div','bill-meta');
      payment.append(ui.text('span','',t('receipt_code')+' · '+order.receipt_code),
        ui.text('span','',t('payment_method')+' · '+order.payment_method+' / '+order.payment_currency));
      receipt.appendChild(payment);
    } else {
      receipt.appendChild(totalRow(t('total'),order.total_amount,true));
      if (order.status !== 'CANCELLED' && cfg.khqrUrl) {
        const isEn = ui.lang === 'en';
        const khqrBox = ui.text('details', 'bill-khqr-box');
        khqrBox.open = true;
        const sum = ui.text('summary', 'bill-khqr-summary', isEn ? '📲 Shop KHQR Payment' : '📲 ស្កេន KHQR ហាងដើម្បីទូទាត់');
        const body = ui.text('div', 'bill-khqr-body');
        const img = document.createElement('img');
        img.src = cfg.khqrUrl;
        img.alt = 'Shop KHQR';
        const amt = ui.text('strong', 'bill-khqr-amount', `${ui.money(order.total_amount)} · ${ui.khr(order.total_amount)}`);
        const tip = ui.text('small', '', isEn ? 'Show payment slip to staff after transfer.' : 'សូមបង្ហាញវិក្កយបត្រផ្ទេរប្រាក់ជូនបុគ្គលិកក្រោយពេលបង់រួច។');
        body.append(img, amt, tip);
        khqrBox.append(sum, body);
        receipt.appendChild(khqrBox);
      }
    }
    if ((order.items || []).some(item => Number(item.menu_item_id) > 0)) {
      const reorderBtn = ui.text('button', 'customer-outline customer-reorder-btn no-print', t('order_again'));
      reorderBtn.type = 'button';
      reorderBtn.dataset.uiIcon = 'refresh-cw';
      reorderBtn.addEventListener('click', () => triggerReorder(order.table_code, order.items));
      receipt.appendChild(reorderBtn);
    }
    $('printReceipt').disabled=false;
  }
  function renderHistory(data, animate = false) {
    updateTable(data.table);
    const isEn = ui.lang === 'en';
    const myItems = data.bill_items || [];
    const tableItems = Array.isArray(data.table_bill_items) ? data.table_bill_items : myItems;
    const tableUnpaid = data.table_unpaid != null ? Number(data.table_unpaid) : Number(data.totals.unpaid || 0);
    const hasSharedOrders = tableItems.length > myItems.length;
    if (billScope === 'auto') billScope = hasSharedOrders ? 'table' : 'mine';
    const showTable = billScope === 'table';
    const activeItems = showTable ? tableItems : myItems;
    const activeUnpaid = showTable ? tableUnpaid : Number(data.totals.unpaid || 0);

    const totals=$('historyTotals');
    totals.replaceChildren();
    const unpaid=ui.text('div','summary-tile due' + (animate ? ' customer-order-enter' : ''));
    unpaid.append(
      ui.text('span','', showTable && hasSharedOrders ? (isEn ? 'Table Bill' : 'វិក្កយបត្រតុសរុប') : t('unpaid')),
      ui.text('strong','',ui.money(activeUnpaid)),
      ui.text('small','summary-khr',ui.khr(activeUnpaid))
    );
    const paid=ui.text('div','summary-tile' + (animate ? ' customer-order-enter' : ''));
    if (animate) paid.style.setProperty('--card-delay', '45ms');
    paid.append(ui.text('span','',t('paid_total')),ui.text('strong','',ui.money(data.totals.paid)),ui.text('small','summary-khr',ui.khr(data.totals.paid)));
    totals.append(unpaid,paid);

    const bill=$('currentBill');
    bill.replaceChildren();
    if (animate) {
      bill.classList.add('customer-order-enter');
      bill.style.setProperty('--card-delay', '80ms');
    }

    if (tableItems.length) {
      bill.hidden = false;
      bill.append(
        billHeader(showTable ? (isEn ? 'Live Table Bill' : 'វិក្កយបត្ររួមប្រចាំតុ') : t('current_bill'), t('table') + ' ' + data.table.table_code),
        ui.text('p', 'bill-hint no-print', t('invoice_note'))
      );

      // Toggle between Whole Table Bill (Group Order view) vs My Orders
      const switcher = ui.text('div', 'bill-scope-switch no-print');
      const btnTable = ui.text('button', 'bill-scope-btn' + (showTable ? ' active' : ''), (isEn ? '👥 Table Bill' : '👥 តុទាំងមូល') + ` (${tableItems.length})`);
      btnTable.type = 'button';
      btnTable.addEventListener('click', () => { billScope = 'table'; renderHistory(data, false); });
      const btnMine = ui.text('button', 'bill-scope-btn' + (!showTable ? ' active' : ''), (isEn ? '👤 My Orders' : '👤 របស់ខ្ញុំ') + ` (${myItems.length})`);
      btnMine.type = 'button';
      btnMine.addEventListener('click', () => { billScope = 'mine'; renderHistory(data, false); });
      switcher.append(btnTable, btnMine);
      bill.appendChild(switcher);

      if (!activeItems.length) {
        bill.appendChild(ui.text('p', 'customer-empty', t('bill_empty')));
      } else {
        let last = null;
        activeItems.forEach(item => {
          if (last !== item.order_code) {
            const sec = ui.text('h3', 'bill-section-title', item.order_code);
            if (showTable && hasSharedOrders && item.is_mine) {
              sec.append(ui.text('span', 'bill-mine-pill', isEn ? 'Mine' : 'របស់ខ្ញុំ'));
            }
            bill.appendChild(sec);
            last = item.order_code;
          }
          bill.appendChild(itemLine(item));
        });
        bill.appendChild(totalRow(showTable ? (isEn ? 'Table Total' : 'សរុបប្រចាំតុ') : t('unpaid'), activeUnpaid, true));

        // Quick Split Bill Preview on Customer Phone (÷2, ÷3, ÷4)
        if (activeUnpaid > 0) {
          const splitBar = ui.text('div', 'bill-split-bar no-print');
          const splitChips = ui.text('div', 'bill-split-chips');
          splitChips.append(ui.text('span', 'bill-split-label', isEn ? 'Split:' : 'ចែកគ្នា:'));
          [1, 2, 3, 4, 5].forEach(n => {
            const chip = ui.text('button', 'bill-split-chip' + (customerSplit === n ? ' active' : ''), n === 1 ? '1×' : '÷' + n);
            chip.type = 'button';
            chip.addEventListener('click', () => { customerSplit = n; renderHistory(data, false); });
            splitChips.append(chip);
          });
          splitBar.append(splitChips);
          if (customerSplit > 1) {
            const each = activeUnpaid / customerSplit;
            const res = ui.text('div', 'bill-split-result');
            res.append(
              ui.text('span', '', isEn ? `Each (${customerSplit} guests)` : `ម្នាក់ត្រូវបង់ (${customerSplit} នាក់)`),
              ui.text('strong', '', `${ui.money(each)} · ${ui.khr(each)}`)
            );
            splitBar.append(res);
          }
          bill.appendChild(splitBar);
        }

        if (activeUnpaid > 0 && cfg.khqrUrl) {
          const khqrBox = ui.text('details', 'bill-khqr-box');
          khqrBox.open = true;
          const sum = ui.text('summary', 'bill-khqr-summary', isEn ? '📲 Shop KHQR Payment' : '📲 ស្កេន KHQR ហាងដើម្បីទូទាត់');
          const body = ui.text('div', 'bill-khqr-body');
          const img = document.createElement('img');
          img.src = cfg.khqrUrl;
          img.alt = 'Shop KHQR';
          const amt = ui.text('strong', 'bill-khqr-amount', `${ui.money(activeUnpaid)} · ${ui.khr(activeUnpaid)}`);
          const tip = ui.text('small', '', isEn ? 'Show payment slip to staff after transfer.' : 'សូមបង្ហាញវិក្កយបត្រផ្ទេរប្រាក់ជូនបុគ្គលិកក្រោយពេលបង់រួច។');
          body.append(img, amt, tip);
          khqrBox.append(sum, body);
          bill.appendChild(khqrBox);
        }
      }
    } else {
      bill.hidden = false;
      bill.appendChild(ui.text('p', 'customer-empty', t('bill_empty')));
    }
    $('printReceipt').disabled = !activeItems.length;
    const list=$('historyList');
    list.replaceChildren();
    if(!data.orders?.length){
      list.appendChild(ui.text('p','customer-empty',t('no_history')));
      return;
    }
    data.orders.forEach((order, idx)=>{
      const card = ui.text('div', 'history-order-card' + (animate && idx < 10 ? ' customer-order-enter' : ''));
      if (animate && idx < 10) card.style.setProperty('--card-delay', Math.min(90 + idx * 35, 280) + 'ms');
      const row=ui.text('a','history-order');
      row.href='order?code='+encodeURIComponent(order.order_code)+'&table='+encodeURIComponent(data.table.table_code);
      const info=ui.text('div','history-order-info');
      info.append(ui.text('strong','',order.order_code),ui.text('span','',order.created_at),ui.statusBadge(order.status));
      const end=ui.text('div','history-order-end');
      const arrow=ui.text('span','history-arrow');arrow.dataset.uiIcon='chevron-right';arrow.setAttribute('aria-hidden','true');
      end.append(ui.text('strong','',ui.money(order.status==='PAID' && order.paid_amount!=null ? order.paid_amount : order.total_amount)),arrow);
      row.append(info,end);
      card.appendChild(row);
      if ((order.items || []).some(item => Number(item.menu_item_id) > 0)) {
        const footer = ui.text('div', 'history-order-footer');
        const preview = order.items.slice(0, 2).map(it => it.quantity + '× ' + ui.label(it, 'item_name')).join(', ')
          + (order.items.length > 2 ? ' +' + (order.items.length - 2) : '');
        const reorder = ui.text('button', 'history-reorder-btn', t('order_again'));
        reorder.type = 'button';
        reorder.dataset.uiIcon = 'refresh-cw';
        reorder.addEventListener('click', () => triggerReorder(data.table.table_code, order.items));
        footer.append(ui.text('span', 'history-order-preview', preview), reorder);
        card.appendChild(footer);
      }
      list.appendChild(card);
    });
    if(data.orders.length>=100)list.appendChild(ui.text('p','bill-hint',t('history_limit')));
  }
  function render(animate = false) { if(current)statusPage?renderStatus(current, animate):renderHistory(current, animate); }
  async function load() {
    if(loading || document.hidden)return;
    loading=true;
    try{
      const endpoint=statusPage?'api/get_order_status.php?code='+encodeURIComponent(cfg.orderCode):
        'api/get_order_history.php?table='+encodeURIComponent(cfg.tableCode);
      const response=await fetch(endpoint,{cache:'no-store'});
      const data=await response.json();
      if(!data.success)throw new Error(ui.message(data,statusPage?'error_status':'error_history'));
      if(data.exchange_rate)ui.setExchangeRate(data.exchange_rate);
      const activeCount=statusPage?(['PENDING','PREPARING','READY','SERVED'].includes(data.order?.status)?1:0):
        (data.orders||[]).filter(o=>['PENDING','PREPARING','READY','SERVED'].includes(o.status)).length;
      const navBadge=$('navOrdersCount');
      if(navBadge){navBadge.textContent=String(activeCount);navBadge.hidden=activeCount===0;}
      const nextData = statusPage ? data.order : data;
      const signature = JSON.stringify(nextData);
      if (signature !== lastSignature) {
        const isFirst = !lastSignature;
        lastSignature = signature;
        current = nextData;
        render(isFirst);
      }
    }catch(error){
      if(!current){
        const empty=ui.text('div','customer-empty',error.message);
        const button=ui.text('button','customer-outline',t('retry'));
        button.type='button';button.addEventListener('click',load);empty.appendChild(button);
        target.replaceChildren(empty);
      }
    }finally{loading=false;}
  }
  $('printReceipt').addEventListener('click',()=>window.print());
  document.addEventListener('customer-language',()=>render(false));
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)load();});
  load();
  setInterval(load,statusPage?4000:8000);
})();
