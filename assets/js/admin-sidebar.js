(() => {
  const root = document.documentElement;
  const toggle = document.querySelector('[data-admin-sidebar-toggle]');
  const sidebar = document.getElementById('admin-sidebar');
  if (!toggle || !sidebar) return;
  const overlay = document.querySelector('[data-admin-sidebar-overlay]');
  const closeButton = sidebar.querySelector('[data-admin-sidebar-close]');
  const header = toggle.closest('header');
  const content = document.querySelector('.admin-content');
  const mobile = window.matchMedia('(max-width: 820px)');
  const preference = 'sauber_admin_sidebar';
  let drawerOpen = false;

  function label(km, en) {
    return window.staffLanguage === 'en' ? en : km;
  }

  function render() {
    const expanded = mobile.matches ? drawerOpen : root.dataset.adminSidebar !== 'collapsed';
    toggle.setAttribute('aria-expanded', String(expanded));
    const description = expanded
      ? label('បង្រួម Sidebar', 'Collapse sidebar')
      : label('បើក Sidebar', 'Expand sidebar');
    toggle.setAttribute('aria-label', description);
    toggle.title = description;
    sidebar.inert = mobile.matches && !drawerOpen;
    overlay.hidden = !drawerOpen;
    root.classList.toggle('admin-drawer-open', drawerOpen);
    if (header) header.inert = drawerOpen;
    if (content) content.inert = drawerOpen;
  }

  function setDrawer(open, restoreFocus = true) {
    drawerOpen = open && mobile.matches;
    render();
    if (drawerOpen) closeButton.focus();
    else if (restoreFocus) toggle.focus();
  }

  toggle.addEventListener('click', () => {
    if (mobile.matches) {
      setDrawer(!drawerOpen);
      return;
    }
    const collapsed = root.dataset.adminSidebar !== 'collapsed';
    root.dataset.adminSidebar = collapsed ? 'collapsed' : 'expanded';
    try { localStorage.setItem(preference, root.dataset.adminSidebar); } catch {}
    render();
  });

  closeButton.addEventListener('click', () => setDrawer(false));
  overlay.addEventListener('click', () => setDrawer(false));
  sidebar.addEventListener('click', event => {
    if (drawerOpen && event.target.closest('a')) setDrawer(false, false);
  });
  document.addEventListener('keydown', event => {
    if (!drawerOpen) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      setDrawer(false);
    } else if (event.key === 'Tab') {
      const links = [...sidebar.querySelectorAll('button, a[href]')];
      const first = links[0], last = links[links.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault(); last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault(); first.focus();
      }
    }
  });
  mobile.addEventListener('change', () => setDrawer(false, false));
  render();
})();
