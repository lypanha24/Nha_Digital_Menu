(() => {
  const picker = document.querySelector('[data-icon-picker]');
  if (!picker) return;
  const value = picker.querySelector('[name=icon]');
  const toggle = picker.querySelector('[data-icon-picker-toggle]');
  const panel = picker.querySelector('.icon-picker-panel');
  const search = picker.querySelector('[data-icon-search]');
  const group = picker.querySelector('[data-icon-group]');
  const quickGroups = [...picker.querySelectorAll('[data-icon-quick-group]')];
  const clear = picker.querySelector('[data-icon-search-clear]');
  const grid = picker.querySelector('[data-icon-grid]');
  const count = picker.querySelector('[data-icon-count]');
  const empty = picker.querySelector('[data-icon-empty]');
  const more = picker.querySelector('[data-icon-more]');
  const status = picker.querySelector('[data-icon-status]');
  const ns = 'http://www.w3.org/2000/svg';
  const sprite = '../assets/vendor/lucide/catalog.svg#';
  const pageSize = 80;
  let catalog = null, loading = null, filtered = [], shown = 0;

  function localized(km, en) { return document.documentElement.lang === 'en' ? en : km; }
  function iconLabel(icon) { return localized(icon.khmer || icon.label, icon.label); }
  function normalize(text) { return text.toLowerCase().replace(/-/g, ' ').trim(); }

  function svgIcon(name) {
    const svg = document.createElementNS(ns, 'svg');
    const use = document.createElementNS(ns, 'use');
    const attrs = {class:'lucide-icon',viewBox:'0 0 24 24',fill:'none',stroke:'currentColor','stroke-width':'1.8','stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true',focusable:'false'};
    Object.entries(attrs).forEach(([key,val])=>svg.setAttribute(key,val));
    use.setAttribute('href',sprite+name);
    svg.append(use);
    return svg;
  }

  function makeOption([name, icon]) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'icon-picker-option';
    button.dataset.iconOption = name;
    const active = name === value.value;
    button.classList.toggle('selected',active);
    button.setAttribute('aria-pressed',String(active));
    button.setAttribute('aria-label',iconLabel(icon));
    button.title = name;
    const preview = document.createElement('span');
    preview.className = 'icon-picker-option-icon';
    preview.append(svgIcon(name));
    const label = document.createElement('span');
    label.className = 'icon-picker-option-label';
    label.textContent = iconLabel(icon);
    const indicator = document.createElement('span');
    indicator.className = 'icon-picker-selected-indicator';
    indicator.dataset.uiIcon = 'check';
    indicator.setAttribute('aria-hidden','true');
    button.append(preview,label,indicator);
    return button;
  }

  function appendPage() {
    const fragment = document.createDocumentFragment();
    filtered.slice(shown,shown+pageSize).forEach(entry=>fragment.append(makeOption(entry)));
    shown = Math.min(filtered.length,shown+pageSize);
    grid.append(fragment);
    more.hidden = shown >= filtered.length;
    status.textContent = filtered.length ? ' · '+shown+' / '+filtered.length : '';
  }

  function filter() {
    if (!catalog) return;
    const terms = normalize(search.value).split(/\s+/).filter(Boolean);
    const category = group.value;
    filtered = Object.entries(catalog.icons).filter(([name,icon]) => {
      if(category !== 'all' && !icon.groups.includes(category)) return false;
      const groupLabels = icon.groups.flatMap(key => {
        const info = catalog.groups[key];
        return info ? [info.title,info.khmer] : [];
      });
      const haystack = normalize([name, icon.label, icon.khmer, ...icon.tags, ...groupLabels].join(' '));
      return terms.every(term=>haystack.includes(term));
    });
    grid.replaceChildren();
    picker.querySelector('[data-icon-results]').scrollTop=0;
    shown=0;
    count.textContent=filtered.length;
    empty.hidden=filtered.length !== 0;
    clear.hidden=!search.value;
    quickGroups.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.iconQuickGroup===category)));
    appendPage();
  }

  function syncSelection() {
    if (!catalog) return;
    const icon=catalog.icons[value.value];
    if (!icon) return;
    picker.querySelector('[data-icon-preview]').replaceChildren(svgIcon(value.value));
    picker.querySelector('[data-icon-preview-label]').textContent=iconLabel(icon);
    picker.querySelector('[data-icon-preview-name]').textContent=value.value;
    grid.querySelectorAll('[data-icon-option]').forEach(option=>{
      const active=option.dataset.iconOption===value.value;
      option.classList.toggle('selected',active);
      option.setAttribute('aria-pressed',String(active));
    });
  }

  async function loadCatalog() {
    if (catalog) return true;
    if (!loading) {
      status.textContent=localized('កំពុងទាញបញ្ជី Icon...','Loading icons...');
      loading=fetch('../assets/vendor/lucide/catalog.json')
        .then(response=>{if(!response.ok) throw new Error('Catalog unavailable');return response.json();})
        .then(data=>{catalog=data;return true;})
        .catch(()=>{status.textContent=localized('មិនអាចទាញ Icon បាន។ សូមបិទ ហើយបើកម្តងទៀត។','Unable to load icons. Close and reopen to retry.');return false;})
        .finally(()=>{loading=null;});
    }
    return loading;
  }

  async function setOpen(open, restoreFocus=false) {
    panel.hidden=!open;
    toggle.setAttribute('aria-expanded',String(open));
    if (open) {
      search.value='';
      group.value='all';
      search.focus();
      if(await loadCatalog() && !panel.hidden) filter();
    } else if(restoreFocus) toggle.focus();
  }

  function choose(name) {
    if(!catalog?.icons[name]) return;
    value.value=name;
    value.dispatchEvent(new Event('change',{bubbles:true}));
    syncSelection();
    setOpen(false,true);
  }

  toggle.addEventListener('click',()=>setOpen(panel.hidden));
  search.addEventListener('input',filter);
  group.addEventListener('change',filter);
  quickGroups.forEach(button=>button.addEventListener('click',()=>{group.value=button.dataset.iconQuickGroup;filter();}));
  clear.addEventListener('click',()=>{search.value='';filter();search.focus();});
  more.addEventListener('click',appendPage);
  grid.addEventListener('click',event=>{
    const option=event.target.closest('[data-icon-option]');
    if(option)choose(option.dataset.iconOption);
  });
  search.addEventListener('keydown',event=>{
    if(event.key!=='Enter')return;
    event.preventDefault();
    if(filtered.length)choose(filtered[0][0]);
  });
  picker.addEventListener('keydown',event=>{
    if(event.key!=='Escape'||panel.hidden)return;
    event.preventDefault();event.stopPropagation();setOpen(false,true);
  });
  picker.closest('dialog')?.addEventListener('editor-reset',()=>{
    syncSelection();
    setOpen(false);
  });
})();
