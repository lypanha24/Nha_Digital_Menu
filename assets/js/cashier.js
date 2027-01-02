(() => {
  const cfg=window.CASHIER_CONFIG;
  const $=id=>document.getElementById(id);
  const form=$('checkoutForm');
  let busy=false, pending=null, splitWays=1;
  const storageKey='sauber_checkout_'+cfg.table;
  const currentChoice=name=>form.querySelector('[name="'+name+'"]:checked').value;
  const usd=minor=>new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(minor/100);
  const khr=minor=>new Intl.NumberFormat('en-US',{maximumFractionDigits:0}).format(minor)+' ៛';
  const money=(minor,currency)=>currency==='USD'?usd(minor):khr(minor);
  function decimalMinor(value,whole=false) {
    value=value.trim();
    if (whole) return /^\d{1,15}$/.test(value)?Number(value):null;
    if (!/^\d{1,10}(?:\.\d{1,2})?$/.test(value)) return null;
    const [d,f='']=value.split('.');
    return Number(d)*100+Number(f.padEnd(2,'0'));
  }
  function exactText(value,currency) { return currency==='USD'?(value/100).toFixed(2):String(value); }
  function quote() {
    const currency=currentChoice('currency'),method=currentChoice('method');
    const discountType=$('discountType').value;
    const value=discountType==='NONE'?0:decimalMinor($('discountValue').value);
    const rate=Number($('exchangeRate').value);
    if (value===null || (discountType==='PERCENT' && value>10000)) return {error:window.staffT('Discount មិនត្រឹមត្រូវ។')};
    if (!Number.isInteger(rate)||rate<1||rate>100000) return {error:window.staffT('អត្រាប្ដូរប្រាក់មិនត្រឹមត្រូវ។')};
    const discount=discountType==='PERCENT'?Number((BigInt(cfg.gross)*BigInt(value)+5000n)/10000n):value;
    if (discount>cfg.gross) return {error:window.staffT('Discount មិនអាចលើសតម្លៃវិក្កយបត្របាន។')};
    const net=cfg.gross-discount;
    const riel=Number((BigInt(net)*BigInt(rate)+50n)/100n);
    return {currency,method,discountType,value,rate,discount,net,riel,due:currency==='USD'?net:riel};
  }
  function error(message) {
    $('checkoutError').textContent=message||'';
    $('checkoutError').hidden=!message;
  }
  function refresh(showError=false) {
    const q=quote();
    const method=currentChoice('method');
    const currency=currentChoice('currency');
    $('discountValue').disabled=$('discountType').value==='NONE'||!cfg.ready;
    $('khqrFields').hidden=method!=='KHQR';
    $('received').readOnly=method==='KHQR';
    $('received').inputMode=currency==='KHR'?'numeric':'decimal';
    $('received').placeholder=currency==='KHR'?'0':'0.00';
    $('discountTotal').textContent=q.error?'—':'−'+usd(q.discount);
    $('netTotal').textContent=q.error?'—':usd(q.net);
    $('rielTotal').textContent=q.error?'—':khr(q.riel);
    const splitRes = $('splitBillResult');
    if (splitRes) {
      const showSplit = !q.error && splitWays > 1;
      splitRes.hidden = !showSplit;
      if (showSplit) {
        const eachUsdCents = Math.ceil(q.net / splitWays);
        const eachKhr = Math.ceil(q.riel / splitWays);
        $('splitPerLabel').textContent = window.staffT('ម្នាក់ត្រូវបង់') + ` (${splitWays} ${window.staffT('នាក់')})`;
        $('splitPerAmount').textContent = `${usd(eachUsdCents)} · ${khr(eachKhr)}`;
      }
    }
    $('exactAmount').disabled=!!q.error||!cfg.ready;
    const received=decimalMinor($('received').value,currency==='KHR');
    const change=!q.error && received!==null && received>=q.due ? received-q.due : 0;
    $('changeAmount').textContent=money(change,currency);
    let reason=q.error||'';
    if (!reason && (received===null || received<q.due)) reason=window.staffT('សូមបញ្ចូលប្រាក់ដែលទទួលឱ្យគ្រប់ចំនួន។');
    if (!reason && method==='KHQR' && (q.net===0 || received!==q.due)) reason=window.staffT('ចំនួនប្រាក់ KHQR ត្រូវតែស្មើទឹកប្រាក់ត្រូវបង់។');
    if (!reason && method==='KHQR' && (!$('transferRef').value.trim()||!$('transferConfirmed').checked)) reason=window.staffT('សូមបញ្ចូលលេខយោង និងផ្ទៀងផ្ទាត់ប្រាក់ KHQR។');
    $('checkoutBtn').disabled=!cfg.ready||busy||!!reason;
    if (showError) error(reason);
    else if (!reason) error('');
    return {q,reason};
  }
  function resetTender(event) {
    const id=event.target.id;
    if (event.target.name==='currency' || event.target.name==='method') {
      $('received').value='';
      $('transferConfirmed').checked=false;
    }
    if (['discountType','discountValue','exchangeRate','transferRef'].includes(id)) $('transferConfirmed').checked=false;
    if ($('discountType').value==='NONE') $('discountValue').value='0';
    const q=quote();
    if (currentChoice('method')==='KHQR' && !q.error) $('received').value=exactText(q.due,q.currency);
    refresh(false);
  }
  form.addEventListener('input',resetTender);
  form.addEventListener('change',resetTender);
  $('exactAmount').addEventListener('click',()=>{
    const q=quote();
    if (!q.error) {$('received').value=exactText(q.due,q.currency);refresh(false);}
  });
  function setSplitWays(n, fromInput = false) {
    const raw = String(n ?? '').trim();
    if (fromInput && raw === '') {
      splitWays = 1;
      $('splitBillPills')?.querySelectorAll('[data-split]').forEach(b => {
        b.classList.toggle('active', Number(b.dataset.split) === 1);
      });
      refresh(false);
      return;
    }
    splitWays = Math.max(1, Math.min(30, Math.floor(Number(raw) || 1)));
    const inp = $('splitCustom');
    if (inp && (!fromInput || Number(raw) > 30 || Number(raw) < 1)) inp.value = String(splitWays);
    $('splitBillPills')?.querySelectorAll('[data-split]').forEach(b => {
      b.classList.toggle('active', Number(b.dataset.split) === splitWays);
    });
    refresh(false);
  }
  $('splitBillPills')?.addEventListener('click', e => {
    const btn = e.target.closest('[data-split]');
    if (!btn) return;
    setSplitWays(btn.dataset.split, false);
  });
  $('splitCustom')?.addEventListener('input', e => setSplitWays(e.target.value, true));
  $('splitCustom')?.addEventListener('blur', e => setSplitWays(e.target.value, false));
  function requestKey(payload) {
    const signature=JSON.stringify(payload);
    try { pending=JSON.parse(sessionStorage.getItem(storageKey)||'null')||pending; } catch {}
    if (!pending||pending.signature!==signature) {
      pending={signature,key:Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('')};
      try {sessionStorage.setItem(storageKey,JSON.stringify(pending));} catch {}
    }
    return pending.key;
  }
  form.addEventListener('submit',async event=>{
    event.preventDefault();
    if (busy||!cfg.ready) return;
    const {q,reason}=refresh(true);
    if (reason) return;
    busy=true;refresh();
    try {
      const payload={table_code:cfg.table,order_ids:cfg.orderIds,expected_gross_cents:cfg.gross,
        discount_type:q.discountType,discount_value:exactText(q.value,'USD'),exchange_rate:q.rate,
        currency:q.currency,method:q.method,received:$('received').value.trim(),
        transfer_ref:$('transferRef').value.trim(),transfer_confirmed:$('transferConfirmed').checked};
      const summary=window.staffT('តុ ')+cfg.table+' · '+money(q.due,q.currency)+' · '+q.method;
      const approved=window.Swal? (await Swal.fire({icon:'question',title:window.staffT('បញ្ជាក់ការទូទាត់?'),text:summary,
        showCancelButton:true,confirmButtonText:window.staffT('បញ្ជាក់'),cancelButtonText:window.staffT('ត្រឡប់ក្រោយ'),confirmButtonColor:getComputedStyle(document.documentElement).getPropertyValue('--shop-primary').trim()||'#482116'})).isConfirmed :
        window.confirm(summary);
      if (!approved) return;
      payload.request_key=requestKey(payload);
      const response=await fetch('../api/checkout.php',{method:'POST',
        headers:{'Content-Type':'application/json','X-CSRF-Token':cfg.csrfToken},body:JSON.stringify(payload)});
      const data=await response.json();
      if (!response.ok||!data.success) throw new Error(data.message||window.staffT('ការទូទាត់មិនបានជោគជ័យ។'));
      try {sessionStorage.removeItem(storageKey);} catch {}
      location.href='receipt?code='+encodeURIComponent(data.receipt_code);
    } catch (e) {
      error(e.message||window.staffT('មិនអាចទូទាត់បាន សូមពិនិត្យឡើងវិញ។'));
    } finally {
      busy=false;
      const previousError=$('checkoutError').textContent;
      refresh(false);
      if (previousError) error(previousError);
    }
  });
  refresh(false);
})();
