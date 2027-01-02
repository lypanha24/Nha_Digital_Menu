(() => {
  const mode=document.currentScript?.dataset.alertMode||'poll';
  const preference='sauber_staff_sound';
  const labels={CALL_STAFF:window.staffT('ហៅបុគ្គលិក'),REQUEST_BILL:window.staffT('សុំគិតលុយ'),WATER:window.staffT('សុំទឹកផឹក'),OTHER:window.staffT('សំណើផ្សេងៗ')};
  let orders=[],calls=[],known=new Set(),online=false,initialized=false,opened=false,manual=false,stopped=false;
  let timer,polling=false,nextRing=0,audio=null,wantSound=false;
  try { wantSound=localStorage.getItem(preference)==='1'; } catch {}
  function el(tag,cls,value) {
    const node=document.createElement(tag);
    if(cls)node.className=cls;
    if(value!=null)node.textContent=String(value);
    return node;
  }
  function btn(cls,label) { const b=el('button',cls,label);b.type='button';return b; }
  const dock=el('div','staff-alert-dock');
  dock.id='staffAlertDock';
  const trigger=btn('staff-alert-trigger',window.staffT('ការជូនដំណឹង'));
  trigger.dataset.uiIcon='concierge-bell';trigger.id='staffAlertToggle';trigger.setAttribute('aria-controls','staffAlertPanel');trigger.setAttribute('aria-expanded','false');
  const badge=el('span','staff-alert-badge','0');badge.id='staffAlertCount';trigger.append(badge);
  const panel=el('section','staff-alert-panel');
  panel.id='staffAlertPanel';panel.hidden=true;panel.setAttribute('aria-label',window.staffT('ការជូនដំណឹង'));
  const popover=typeof panel.showPopover==='function';
  if(popover)panel.setAttribute('popover','manual');
  const head=el('div','staff-alert-head');
  const title=el('div','');title.append(el('strong','',window.staffT('ការជូនដំណឹង')),el('small','staff-alert-subtitle',window.staffT('កំពុងភ្ជាប់...')));
  const state=title.lastChild;
  const close=btn('staff-alert-close','');close.dataset.uiIcon='x';close.setAttribute('aria-label',window.staffT('បិទការជូនដំណឹង'));
  head.append(title,close);
  const list=el('div','staff-alert-list');
  const footer=el('div','staff-alert-footer');
  const service=el('a','staff-alert-service',window.staffT('បើក Service'));service.dataset.uiIcon='arrow-right';service.href='../service/dashboard';
  const sound=btn('staff-alert-sound',window.staffT('បើកសំឡេង'));sound.dataset.uiIcon='volume-x';sound.id='staffGlobalSound';
  footer.append(sound,service);
  const announce=el('span','staff-alert-sr');announce.setAttribute('role','status');announce.setAttribute('aria-live','polite');
  panel.append(head,list,footer);dock.append(trigger,panel,announce);document.body.append(dock);

  function activeDialog() { return document.querySelector('dialog[open]'); }
  function placePanel() {
    const parent=activeDialog()||dock;
    if(panel.parentNode===parent)return;
    if(popover && panel.matches(':popover-open'))panel.hidePopover();
    parent.append(panel);
    if(opened && popover)panel.showPopover();
  }
  function showPanel(value,user=false) {
    if(value && stopped)return;
    opened=value;
    if(user)manual=value;
    trigger.setAttribute('aria-expanded',String(value));
    if(value) {
      panel.hidden=false;placePanel();
      if(popover&&!panel.matches(':popover-open'))panel.showPopover();
    } else {
      if(popover&&panel.matches(':popover-open'))panel.hidePopover();
      panel.hidden=true;
      if(panel.parentNode!==dock)dock.append(panel);
    }
  }
  trigger.addEventListener('click',()=>showPanel(!opened,true));
  close.addEventListener('click',()=>showPanel(false,true));
  document.addEventListener('pointerdown',event=>{
    if(opened&&!panel.contains(event.target)&&!trigger.contains(event.target))showPanel(false,true);
  },true);
  new MutationObserver(records=>{
    if(opened&&records.some(record=>record.target instanceof HTMLDialogElement)) {
      // Put the live panel in the active native modal so it stays visible and operable.
      placePanel();
      if(popover&&!panel.matches(':popover-open'))panel.showPopover();
    }
  }).observe(document.body,{subtree:true,attributes:true,attributeFilter:['open']});

  function audioReady() { return !!audio && audio.state==='running'; }
  function soundCalls() { return mode==='kitchen'?[]:calls; }
  function syncSound() {
    const enabled=wantSound&&audioReady();
    const label=enabled?window.staffT('សំឡេងបើក'):window.staffT('បើកសំឡេង');
    [sound,document.getElementById('soundToggleBtn')].filter(Boolean).forEach(button=>{
      button.textContent=label;button.dataset.uiIcon=enabled?'volume-2':'volume-x';button.setAttribute('aria-pressed',String(enabled));
    });
    const banner=document.getElementById('soundBanner');
    if(banner)banner.hidden=!online||enabled||!(orders.length||soundCalls().length);
  }
  async function prepareAudio() {
    const Audio=window.AudioContext||window.webkitAudioContext;
    if(!Audio)return false;
    audio??=new Audio();
    if(audio.state==='suspended')await audio.resume();
    return audioReady();
  }
  function play(type) {
    if(!audioReady())return;
    const now=audio.currentTime,notes=type==='alert'?[880,1100,880,1100]:[660,880,1046],step=type==='alert'?0.16:0.20;
    notes.forEach((frequency,index)=>{
      const at=now+step*index,osc=audio.createOscillator(),gain=audio.createGain();
      osc.type=type==='alert'?'triangle':'sine';
      osc.frequency.setValueAtTime(frequency,at);
      gain.gain.setValueAtTime(0.001,at);
      gain.gain.exponentialRampToValueAtTime(0.28,at+0.025);
      gain.gain.exponentialRampToValueAtTime(0.001,at+step+0.1);
      osc.connect(gain);gain.connect(audio.destination);osc.start(at);osc.stop(at+step+0.12);
    });
  }
  function isDesktopApp() { return Boolean(window.pywebview?.api?.notify_desktop); }
  function ring() {
    if(!online||!wantSound||!audioReady()||(document.hidden&&!isDesktopApp()))return;
    if(!orders.length&&!soundCalls().length){nextRing=0;return;}
    if(Date.now()<nextRing)return;
    play(soundCalls().length?'alert':'order');nextRing=Date.now()+8000;
  }
  function savePreference(value) { wantSound=value;try{localStorage.setItem(preference,value?'1':'0');}catch{} }
  async function toggleSound() {
    if(wantSound&&audioReady()){savePreference(false);syncSound();return;}
    savePreference(true);
    try {
      if(await prepareAudio()) {
        nextRing=0;syncSound();
        if(orders.length||soundCalls().length)ring();else play('order');
      }
    } catch {savePreference(false);syncSound();announce.textContent=window.staffT('មិនអាចបើកសំឡេងបាន។');}
  }
  sound.addEventListener('click',toggleSound);
  document.getElementById('soundToggleBtn')?.addEventListener('click',toggleSound);
  document.getElementById('testSoundBtn')?.addEventListener('click',async()=>{
    try { if(await prepareAudio())play('alert'); }catch{announce.textContent=window.staffT('មិនអាចចាក់សំឡេងបាន។');}
    syncSound();
  });
  // Some browsers require a user gesture again after navigating to a different page.
  document.addEventListener('pointerdown',event=>{
    if(event.target.closest?.('#staffGlobalSound,#soundToggleBtn,#testSoundBtn'))return;
    if(wantSound&&!audioReady())prepareAudio().then(()=>{syncSound();ring();}).catch(()=>{});
  },true);
  window.addEventListener('storage',event=>{
    if(event.key!==preference)return;
    wantSound=event.newValue==='1';syncSound();ring();
  });

  function row(entry,kind) {
    const item=el('article','staff-alert-item '+kind);
    const icon=el('div','staff-alert-icon');icon.dataset.uiIcon=kind==='order'?'utensils':'concierge-bell';
    const desc=el('div','staff-alert-info');
    desc.append(el('strong','',window.staffT('តុ ')+entry.table_code),el('span','',kind==='order'?window.staffT('កម្ម៉ង់ថ្មី'):(labels[entry.alert_type]||entry.alert_type||window.staffT('សំណើភ្ញៀវ'))));
    if(kind==='order')desc.append(el('small','',entry.order_code));
    else if(entry.message)desc.append(el('small','',entry.message));
    item.dataset.alertId=String(entry.id);item.append(icon,desc);
    return item;
  }
  function render(fresh = new Set()) {
    const count=orders.length+calls.length;
    badge.textContent=String(count);
    trigger.classList.toggle('has-alerts',count>0);
    trigger.classList.toggle('is-offline',!online&&initialized);
    trigger.setAttribute('aria-label',window.staffT('ការជូនដំណឹង ')+count);
    state.textContent=!online&&initialized?window.staffT('Offline · ព័ត៌មានចុងក្រោយ'):orders.length+' Order • '+calls.length+window.staffT(' សំណើ');
    list.replaceChildren();
    function appendEntry(entry,kind,key) {
      const item=row(entry,kind);
      if(fresh.has(key)) item.classList.add('staff-live-enter');
      list.append(item);
    }
    calls.forEach(call=>appendEntry(call,'call','a'+call.id));
    orders.forEach(order=>appendEntry(order,'order','o'+order.id));
    if(!count)list.append(el('p','staff-alert-empty',online?window.staffT('មិនមានកម្ម៉ង់ ឬសំណើថ្មីទេ'):window.staffT('កំពុងភ្ជាប់...')));
    syncSound();
  }
  function notifyDesktopFresh(freshKeys, nextOrders, nextCalls) {
    if (!isDesktopApp() || !freshKeys.length) return;
    const newCalls = nextCalls.filter(a => freshKeys.includes('a' + a.id));
    const newOrders = nextOrders.filter(o => freshKeys.includes('o' + o.id));
    if (!newCalls.length && !newOrders.length) return;
    const urgent = newCalls.length > 0;
    let title = '', body = '';
    if (newCalls.length === 1 && newOrders.length === 0) {
      const c = newCalls[0];
      title = '🔔 ' + window.staffT('តុ ') + c.table_code + ' · ' + (labels[c.alert_type] || c.alert_type);
      body = c.message || window.staffT('មានសំណើថ្មីពីភ្ញៀវ');
    } else if (newOrders.length === 1 && newCalls.length === 0) {
      const o = newOrders[0];
      title = '🛎 ' + window.staffT('កម្ម៉ង់ថ្មី') + ' · ' + window.staffT('តុ ') + o.table_code;
      body = (o.order_code || '') + ' — ' + window.staffT('ចុចដើម្បីបើកមើល Order');
    } else {
      title = '🔔 ' + window.staffT('មានការជូនដំណឹងថ្មី ') + (newCalls.length + newOrders.length);
      const parts = [];
      if (newOrders.length) parts.push(newOrders.length + ' Order');
      if (newCalls.length) parts.push(newCalls.length + ' ' + window.staffT('សំណើ'));
      body = parts.join(' · ') + ' — ' + window.staffT('ចុចដើម្បីបើកកម្មវិធី');
    }
    try { window.pywebview.api.notify_desktop(title, body, urgent); } catch {}
  }

  function update(incomingOrders,incomingAlerts) {
    if(stopped)return;
    const wasInitialized = initialized;
    const nextOrders=(incomingOrders||[]).filter(order=>!order.status||order.status==='PENDING');
    const nextCalls=(incomingAlerts||[]).filter(alert=>!alert.status||alert.status==='OPEN');
    const signature=JSON.stringify([nextOrders.map(o=>[o.id,o.table_code,o.order_code]),nextCalls.map(a=>[a.id,a.table_code,a.alert_type,a.message])]);
    const keys=new Set([...nextOrders.map(o=>'o'+o.id),...nextCalls.map(a=>'a'+a.id)]);
    const fresh=[...keys].filter(key=>!known.has(key));
    const changed=signature!==update.signature||!online;
    orders=nextOrders;calls=nextCalls;known=keys;online=true;initialized=true;update.signature=signature;
    if(changed)render(new Set(fresh));else syncSound();
    if(fresh.length){
      if(!matchMedia('(prefers-reduced-motion: reduce)').matches && typeof badge.animate==='function') badge.animate([{transform:'scale(.85)'},{transform:'scale(1.2)'},{transform:'scale(1)'}],{duration:280,easing:'ease-out'});
      nextRing=0;announce.textContent=window.staffT('មានការជូនដំណឹងថ្មី ')+fresh.length;showPanel(true);
      if (wasInitialized) notifyDesktopFresh(fresh, nextOrders, nextCalls);
    }else if(!keys.size&&!manual)showPanel(false);
    ring();
  }
  function offline() { if(stopped)return;online=false;initialized=true;render(); }
  function stop() {
    stopped=true;clearTimeout(timer);orders=[];calls=[];known.clear();online=false;showPanel(false);dock.hidden=true;
  }
  async function poll() {
    if(stopped||polling)return;
    clearTimeout(timer);polling=true;
    const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),5000);
    try{
      const response=await fetch('../api/get_staff_alerts.php',{cache:'no-store',signal:controller.signal});
      if(response.status===401||response.status===403){stop();return;}
      if(!response.ok)throw new Error('Unable to connect');
      const data=await response.json();
      if(!data.success)throw new Error('Invalid response');
      update(data.orders,data.alerts);
    }catch{offline();}
    finally{clearTimeout(timeout);polling=false;if(!stopped)timer=setTimeout(poll,3000);}
  }
  window.StaffAlerts={update,offline};
  syncSound();
  if(wantSound)prepareAudio().then(()=>{syncSound();ring();}).catch(()=>{});
  setInterval(ring,1000);
  document.addEventListener('visibilitychange',()=>{
    if(!document.hidden){nextRing=0;if(mode==='poll')poll();ring();}
  });
  if(mode==='poll'){
    window.addEventListener('online',poll);window.addEventListener('offline',offline);poll();
  }
})();
