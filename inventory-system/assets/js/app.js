(() => {
  document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.passwordToggle);
      if (!input) return;

      const showPassword = input.type === 'password';
      input.type = showPassword ? 'text' : 'password';
      button.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
      button.title = showPassword ? 'Hide password' : 'Show password';
      const eyeSlash = button.querySelector('.eye-slash');
      if (!eyeSlash) {
        button.textContent = showPassword ? 'Hide' : 'Show';
      }
      button.setAttribute('aria-pressed', String(showPassword));
    });
  });

  const authTabs = Array.from(document.querySelectorAll('.auth-tab'));
  const setAuthMode = (mode) => {
    ['signin', 'signup'].forEach((name) => {
      const selected = name === mode;
      const panel = document.getElementById(`panel-${name}`);
      if (panel) panel.hidden = !selected;
    });

    authTabs.forEach((tab) => {
      const selected = tab.dataset.authTab === mode;
      tab.classList.toggle('active', selected);
      tab.setAttribute('aria-selected', String(selected));
      tab.tabIndex = selected ? 0 : -1;
    });

    window.history.replaceState(null, '', `${window.location.pathname}?mode=${mode}`);
  };

  document.querySelectorAll('[data-auth-tab]').forEach((button) => {
    button.addEventListener('click', () => setAuthMode(button.dataset.authTab));
  });

  document.querySelectorAll('.stock-adjust-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const buttons = Array.from(form.querySelectorAll('button[type="submit"], button:not([type])'));
      const feedback = document.getElementById('stock-feedback');
      buttons.forEach((button) => { button.disabled = true; });

      try {
        const response = await fetch(form.action, {
          method: 'POST',
          body: new FormData(form, event.submitter),
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        const result = await response.json();
        if (!response.ok) {
          throw new Error(result.error || 'Could not update stock.');
        }

        const row = form.closest('tr');
        if (row && result.product) {
          row.querySelector('[data-quantity]').textContent = Number(result.product.quantity).toLocaleString();
          const badge = row.querySelector('[data-status]');
          badge.classList.remove('in', 'low', 'out');
          badge.classList.add(result.product.status_class);
          badge.textContent = result.product.status_label;
          const updated = row.querySelector('[data-updated]');
          updated.textContent = result.product.updated_label;
          updated.title = result.product.updated_at;

          const selectedStatus = document.getElementById('staff-status')?.value;
          if (selectedStatus && selectedStatus !== result.product.status_class) {
            const tableWrap = row.closest('.table-wrap');
            row.remove();
            const count = document.getElementById('product-count');
            const remaining = document.querySelectorAll('#staff-product-rows tr').length;
            if (count) count.textContent = `(${remaining})`;
            if (remaining === 0) {
              const empty = document.createElement('p');
              empty.className = 'empty';
              empty.textContent = 'No products match these filters.';
              tableWrap?.append(empty);
            }
          }
        }

        if (result.summary) {
          Object.entries(result.summary).forEach(([key, value]) => {
            const target = document.querySelector(`[data-summary="${key}"]`);
            if (target) {
              const formatted = Number(value).toLocaleString();
              target.textContent = key === 'total_units' ? `${formatted} items` : formatted;
            }
          });
        }
        feedback.className = 'flash success';
        feedback.setAttribute('role', 'status');
        feedback.textContent = result.message;
        feedback.hidden = false;
      } catch (error) {
        feedback.className = 'flash error';
        feedback.setAttribute('role', 'alert');
        feedback.textContent = error instanceof Error ? error.message : 'Could not update stock.';
        feedback.hidden = false;
      } finally {
        buttons.forEach((button) => { button.disabled = false; });
      }
    });
  });

  authTabs.forEach((tab, index) => {
    tab.addEventListener('keydown', (event) => {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
      event.preventDefault();
      const nextIndex = event.key === 'Home' ? 0
        : event.key === 'End' ? authTabs.length - 1
          : (index + (event.key === 'ArrowRight' ? 1 : authTabs.length - 1)) % authTabs.length;
      const nextTab = authTabs[nextIndex];
      setAuthMode(nextTab.dataset.authTab);
      nextTab.focus();
    });
  });

  const searchInput = document.querySelector('.global-search input');
  const productRows = Array.from(document.querySelectorAll('#product-rows tr'));
  const productCount = document.getElementById('product-count');
  const searchEmpty = document.getElementById('search-empty');

  if (searchInput && productCount && searchEmpty) {
    const filterProducts = () => {
      const term = searchInput.value.trim().toLocaleLowerCase();
      let visible = 0;

      productRows.forEach((row) => {
        const matches = (row.dataset.productSearch || '').toLocaleLowerCase().includes(term);
        row.hidden = !matches;
        if (matches) visible += 1;
      });

      productCount.textContent = `(${visible})`;
      searchEmpty.hidden = visible !== 0 || productRows.length === 0;
    };

    searchInput.addEventListener('input', filterProducts);
    filterProducts();
  }

  const sidebar = document.getElementById('sidebar');
  const menuToggle = document.getElementById('menu-toggle');
  const sidebarScrim = document.getElementById('sidebar-scrim');

  if (!sidebar || !menuToggle || !sidebarScrim) return;

  const closeMenu = () => {
    sidebar.classList.remove('open');
    sidebarScrim.classList.remove('open');
    menuToggle.setAttribute('aria-expanded', 'false');
    menuToggle.setAttribute('aria-label', 'Open navigation');
  };

  menuToggle.addEventListener('click', () => {
    const isOpen = sidebar.classList.toggle('open');
    sidebarScrim.classList.toggle('open', isOpen);
    menuToggle.setAttribute('aria-expanded', String(isOpen));
    menuToggle.setAttribute('aria-label', isOpen ? 'Close navigation' : 'Open navigation');
  });

  sidebarScrim.addEventListener('click', closeMenu);
  sidebar.querySelectorAll('nav a').forEach((link) => link.addEventListener('click', closeMenu));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeMenu();
  });
})();
