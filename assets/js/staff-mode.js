(() => {
  const root=document.documentElement;
  const key='sauber_staff_mode';
  const buttons=Array.from(document.querySelectorAll('[data-staff-mode-toggle]'));
  function effectiveMode() {
    return root.dataset.shopMode || 'light';
  }
  function render() {
    const dark=effectiveMode()==='dark';
    buttons.forEach(button=>{
      button.querySelector('[data-mode-label]').textContent=dark?window.staffT('របៀបភ្លឺ'):window.staffT('របៀបងងឹត');
      button.setAttribute('aria-label',dark?'Switch to Light Mode':'Switch to Dark Mode');
      button.setAttribute('aria-pressed',String(dark));
      button.title=button.getAttribute('aria-label');
    });
  }
  buttons.forEach(button=>button.addEventListener('click',()=>{
    const mode=effectiveMode()==='dark'?'light':'dark';
    root.dataset.shopMode=mode;
    try {
      if (mode===root.dataset.shopDefaultMode) localStorage.removeItem(key);
      else localStorage.setItem(key,mode);
    } catch {}
    render();
  }));
  window.addEventListener('storage',event=>{
    if(event.key!==key)return;
    if(event.newValue==='light'||event.newValue==='dark')root.dataset.shopMode=event.newValue;
    else if(['light','dark'].includes(root.dataset.shopDefaultMode))root.dataset.shopMode=root.dataset.shopDefaultMode;
    else delete root.dataset.shopMode;
    render();
  });
  render();
})();
