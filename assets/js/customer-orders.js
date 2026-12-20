(() => {
  const cfg=window.SAUBER_CONFIG;
  const ui=window.CustomerUI;
  const t=ui.t;
  const $=id=>document.getElementById(id);
  let current=null, loading=false, lastSignature='', lastStatus='';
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
  function renderStatus(order, animate = false) {
    updateTable({table_code:order.table_code});
    const receipt=$('statusContainer');
    if (animate) receipt.classList.add('customer-order-enter');
    receipt.replaceChildren(billHeader(t('receipt'),t('table')+' '+order.table_code));
    const intro=ui.text('div','order-summary');
    const identity=ui.text('div','');
    identity.append(ui.text('span','caption',t('order_code')),ui.text('h3','',order.order_code));
    const badge=ui.statusBadge(order.status);
    if (lastStatus && lastStatus !== order.status) badge.classList.add('is-popping');
    lastStatus = order.status;
    intro.append(identity,badge);
    receipt.append(intro,ui.text('p','status-description no-print',ui.statusDescription(order.status)));
    const progress=timeline(order.status);
    if(progress)receipt.appendChild(progress);
    const date=ui.text('div','bill-meta');
    date.append(ui.text('span','',t('created')+' · '+order.created_at));
    if(order.paid_at)date.append(ui.text('span','',t('paid_at')+' · '+order.paid_at));
    receipt.append(date,ui.text('h3','bill-section-title',t('item_list')));
    (order.items||[]).forEach(item=>receipt.appendChild(itemLine(item)));
    if(order.customer_note)receipt.appendChild(noteLine(order.customer_note));
    if (order.status==='PAID' && order.receipt_code) {
      receipt.appendChild(totalRow(t('subtotal'),order.total_amount));
      receipt.appendChild(totalRow(t('discount'),-Number(order.discount_amount||0)));
      receipt.appendChild(totalRow(t('paid_amount'),order.paid_amount,true));
      const payment=ui.text('div','bill-meta');
      payment.append(ui.text('span','',t('receipt_code')+' · '+order.receipt_code),
        ui.text('span','',t('payment_method')+' · '+order.payment_method+' / '+order.payment_currency));
      receipt.appendChild(payment);
    } else receipt.appendChild(totalRow(t('total'),order.total_amount,true));
    $('printReceipt').disabled=false;
  }
  function renderHistory(data, animate = false) {
    updateTable(data.table);
    const totals=$('historyTotals');
    totals.replaceChildren();
    const unpaid=ui.text('div','summary-tile due' + (animate ? ' customer-order-enter' : ''));
    unpaid.append(ui.text('span','',t('unpaid')),ui.text('strong','',ui.money(data.totals.unpaid)),ui.text('small','summary-khr',ui.khr(data.totals.unpaid)));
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
    const billItems=data.bill_items||[];
    bill.hidden=!billItems.length;
    if(billItems.length){
      bill.append(billHeader(t('current_bill'),t('table')+' '+data.table.table_code),ui.text('p','bill-hint no-print',t('invoice_note')));
      let last=null;
      billItems.forEach(item=>{
        if(last!==item.order_code){bill.appendChild(ui.text('h3','bill-section-title',item.order_code));last=item.order_code;}
        bill.appendChild(itemLine(item));
      });
      bill.appendChild(totalRow(t('unpaid'),data.totals.unpaid,true));
    }else{
      bill.hidden=false;
      bill.appendChild(ui.text('p','customer-empty',t('bill_empty')));
    }
    $('printReceipt').disabled=!billItems.length;
    const list=$('historyList');
    list.replaceChildren();
    if(!data.orders?.length){
      list.appendChild(ui.text('p','customer-empty',t('no_history')));
      return;
    }
    data.orders.forEach((order, idx)=>{
      const row=ui.text('a','history-order' + (animate && idx < 10 ? ' customer-order-enter' : ''));
      if (animate && idx < 10) row.style.setProperty('--card-delay', Math.min(90 + idx * 35, 280) + 'ms');
      row.href='order?code='+encodeURIComponent(order.order_code)+'&table='+encodeURIComponent(data.table.table_code);
      const info=ui.text('div','history-order-info');
      info.append(ui.text('strong','',order.order_code),ui.text('span','',order.created_at),ui.statusBadge(order.status));
      const end=ui.text('div','history-order-end');
      const arrow=ui.text('span','history-arrow');arrow.dataset.uiIcon='chevron-right';arrow.setAttribute('aria-hidden','true');
      end.append(ui.text('strong','',ui.money(order.status==='PAID' && order.paid_amount!=null ? order.paid_amount : order.total_amount)),arrow);
      row.append(info,end);
      list.appendChild(row);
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
