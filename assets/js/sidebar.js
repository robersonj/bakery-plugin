(() => {
  const sidebar = document.querySelector('.bo-sidebar');
  const tabbar = document.querySelector('.bo-mobile-tabbar');
  if (!sidebar || !tabbar) return;

  const collapseButton = sidebar.querySelector('.bo-sidebar-collapse-btn');
  const desktop = window.matchMedia('(min-width: 651px)');
  const narrow = window.matchMedia('(max-width: 1100px)');
  const phone = window.matchMedia('(max-width: 768px)');
  const hover = window.matchMedia('(hover: hover) and (pointer: fine)');
  const groups = [...sidebar.querySelectorAll('[data-bo-nav-group]')];
  let stored = null;
  let collapsedPreference = false;
  try {
    const savedGroups = localStorage.getItem('bo_sidebar_open_groups');
    const value = savedGroups === null ? null : JSON.parse(savedGroups);
    if (Array.isArray(value)) stored = value;
    collapsedPreference = localStorage.getItem('bo_sidebar_collapsed') === '1';
  } catch (_) {}
  const openGroups = new Set(stored ?? []);
  groups.forEach((group) => { if (group.dataset.boNavActive) openGroups.add(group.dataset.boNavGroup); });

  let flyout = null;
  let closeTimer;
  const collapsed = () => sidebar.classList.contains('is-sidebar-collapsed');
  const setOpen = (group, open) => {
    group.classList.toggle('is-open', open);
    group.querySelector('.bo-nav-group-toggle').setAttribute('aria-expanded', String(open));
    group.querySelector('.bo-nav-sub').hidden = !open;
  };
  const cancelClose = () => window.clearTimeout(closeTimer);
  const closeFlyout = (restoreFocus = false) => {
    cancelClose();
    const group = flyout;
    flyout = null;
    if (!group) return;
    const panel = group.querySelector('.bo-nav-sub');
    ['top', 'left', 'right', 'bottom', 'position', 'max-height', 'display', 'margin', 'padding',
      'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
      'padding-top', 'padding-right', 'padding-bottom', 'padding-left'].forEach((property) => panel.style.removeProperty(property));
    group.classList.remove('is-flyout-open');
    setOpen(group, false);
    if (restoreFocus) group.querySelector('.bo-nav-group-toggle').focus();
  };
  const positionFlyout = (group) => {
    const button = group.querySelector('.bo-nav-group-toggle');
    const panel = group.querySelector('.bo-nav-sub');
    const anchor = button.getBoundingClientRect();
    const box = panel.getBoundingClientRect();
    panel.style.left = Math.max(8, Math.min(anchor.right + 8, window.innerWidth - box.width - 8)) + 'px';
    panel.style.top = Math.max(8, Math.min(anchor.top, window.innerHeight - box.height - 8)) + 'px';
  };
  const openFlyout = (group) => {
    cancelClose();
    if (flyout === group) return;
    closeFlyout();
    flyout = group;
    group.classList.add('is-flyout-open');
    setOpen(group, true);
    positionFlyout(group);
  };
  const scheduleClose = (group) => {
    cancelClose();
    if (flyout !== group || !hover.matches) return;
    closeTimer = window.setTimeout(() => {
      if (flyout === group && !group.matches(':hover') &&
          !group.querySelector('.bo-nav-sub').contains(document.activeElement)) closeFlyout();
    }, 160);
  };
  const syncSidebar = () => {
    closeFlyout();
    const isCollapsed = desktop.matches && (narrow.matches || collapsedPreference);
    sidebar.classList.toggle('is-sidebar-collapsed', isCollapsed);
    collapseButton.setAttribute('aria-expanded', String(!isCollapsed));
    const label = isCollapsed ? 'Expand sidebar' : 'Collapse sidebar';
    collapseButton.setAttribute('aria-label', label);
    collapseButton.title = label;
    groups.forEach((group) => {
      if (!isCollapsed) {
        const panel = group.querySelector('.bo-nav-sub');
        ['top', 'left', 'right', 'bottom', 'position', 'max-height', 'display', 'margin', 'padding'].forEach((property) => panel.style.removeProperty(property));
        group.classList.remove('is-flyout-open');
      }
      setOpen(group, !isCollapsed && openGroups.has(group.dataset.boNavGroup));
    });
  };

  groups.forEach((group) => {
    const button = group.querySelector('.bo-nav-group-toggle');
    const panel = group.querySelector('.bo-nav-sub');
    group.addEventListener('mouseenter', () => {
      if (collapsed() && hover.matches && !phone.matches) openFlyout(group);
    });
    group.addEventListener('mouseleave', () => scheduleClose(group));
    panel.addEventListener('mouseenter', cancelClose);
    panel.addEventListener('mouseleave', () => scheduleClose(group));
    group.addEventListener('focusin', cancelClose);
    group.addEventListener('focusout', (event) => {
      if (flyout === group && !group.contains(event.relatedTarget)) closeFlyout();
    });
    button.addEventListener('click', () => {
      if (collapsed()) {
        if (flyout === group) closeFlyout();
        else openFlyout(group);
        return;
      }
      if (group.dataset.boNavActive && group.classList.contains('is-open')) return;
      const open = !group.classList.contains('is-open');
      setOpen(group, open);
      if (open) openGroups.add(group.dataset.boNavGroup);
      else openGroups.delete(group.dataset.boNavGroup);
      try { localStorage.setItem('bo_sidebar_open_groups', JSON.stringify([...openGroups])); } catch (_) {}
    });
  });
  collapseButton.addEventListener('click', () => {
    if (!desktop.matches || narrow.matches) return;
    collapsedPreference = !collapsed();
    try { localStorage.setItem('bo_sidebar_collapsed', collapsedPreference ? '1' : '0'); } catch (_) {}
    syncSidebar();
  });
  document.addEventListener('pointerdown', (event) => {
    if (flyout && !flyout.contains(event.target)) closeFlyout();
  });
  sidebar.querySelector('.bo-nav').addEventListener('scroll', () => closeFlyout());
  desktop.addEventListener('change', syncSidebar);
  narrow.addEventListener('change', syncSidebar);
  hover.addEventListener('change', () => closeFlyout());
  syncSidebar();

  const sheet = document.querySelector('.bo-mobile-more-sheet');
  const backdrop = document.querySelector('.bo-mobile-more-backdrop');
  const more = tabbar.querySelector('[data-bo-mobile-more-toggle]');
  const close = sheet.querySelector('[data-bo-mobile-more-close]');
  const submenuButtons = [...tabbar.querySelectorAll('[data-bo-mobile-submenu]')];
  let submenu = null;
  const closeSubmenu = (restoreFocus = false) => {
    if (!submenu) return;
    const { button, panel } = submenu;
    submenu = null;
    panel.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    if (restoreFocus) button.focus();
  };
  const positionSubmenu = () => {
    if (!submenu) return;
    const { button, panel } = submenu;
    const anchor = button.getBoundingClientRect();
    const box = panel.getBoundingClientRect();
    panel.style.left = Math.max(8, Math.min(anchor.left + anchor.width / 2 - box.width / 2, window.innerWidth - box.width - 8)) + 'px';
    panel.style.bottom = Math.max(8, window.innerHeight - anchor.top + 8) + 'px';
  };
  const setMore = (open, restoreFocus = true) => {
    closeSubmenu();
    sheet.hidden = !open;
    backdrop.hidden = !open;
    more.setAttribute('aria-expanded', String(open));
    if (open) close.focus();
    else if (restoreFocus) more.focus();
  };
  submenuButtons.forEach((button) => {
    const panel = document.getElementById(button.getAttribute('aria-controls'));
    if (!panel) return;
    button.addEventListener('click', () => {
      const wasOpen = submenu?.button === button;
      closeSubmenu();
      if (!sheet.hidden) setMore(false, false);
      if (!wasOpen) {
        submenu = { button, panel };
        panel.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        positionSubmenu();
      }
    });
    panel.addEventListener('click', (event) => {
      if (event.target.closest('[data-bo-preview]')) closeSubmenu();
    });
  });
  more.addEventListener('click', () => setMore(sheet.hidden));
  close.addEventListener('click', () => setMore(false));
  sheet.addEventListener('click', (event) => {
    if (event.target.closest('[data-bo-preview]')) setMore(false, false);
  });
  backdrop.addEventListener('click', () => setMore(false));
  document.addEventListener('pointerdown', (event) => {
    if (submenu && !submenu.button.contains(event.target) && !submenu.panel.contains(event.target)) closeSubmenu();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      if (submenu) { event.preventDefault(); closeSubmenu(true); }
      else if (!sheet.hidden) { event.preventDefault(); setMore(false); }
      else if (flyout) { event.preventDefault(); closeFlyout(true); }
    } else if (event.key === 'Tab' && !sheet.hidden) {
      const items = [...sheet.querySelectorAll('a[href], button:not([disabled])')];
      if (event.shiftKey && document.activeElement === items[0]) {
        event.preventDefault();
        items[items.length - 1]?.focus();
      } else if (!event.shiftKey && document.activeElement === items[items.length - 1]) {
        event.preventDefault();
        items[0]?.focus();
      }
    }
  });
  window.addEventListener('resize', () => {
    if (flyout) positionFlyout(flyout);
    if (submenu) {
      if (phone.matches) positionSubmenu();
      else closeSubmenu();
    }
    if (!phone.matches && !sheet.hidden) setMore(false, false);
  });
  phone.addEventListener('change', () => {
    if (!phone.matches) {
      closeSubmenu();
      if (!sheet.hidden) setMore(false, false);
    } else closeFlyout();
  });
})();
