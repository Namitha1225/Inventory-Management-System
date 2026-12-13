document.addEventListener('DOMContentLoaded', () => {
  const menuToggle = document.getElementById('menuToggle');
  menuToggle?.addEventListener('click', () => document.getElementById('sidebar')?.classList.toggle('open'));

  document.querySelectorAll('.password-toggle').forEach((button) => {
    button.addEventListener('click', () => {
      const input = button.parentElement?.querySelector('input');
      if (!input) return;
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      button.setAttribute('aria-pressed', String(visible));
      button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
      button.querySelector('.eye-icon')?.toggleAttribute('hidden', visible);
      button.querySelector('.eye-off-icon')?.toggleAttribute('hidden', !visible);
    });
  });

  const authTabs = [...document.querySelectorAll('.auth-tab')];
  const activateAuthTab = (name) => {
    authTabs.forEach((tab) => {
      const active = tab.id === `${name}Tab`;
      tab.setAttribute('aria-selected', String(active));
      document.getElementById(tab.getAttribute('aria-controls'))?.toggleAttribute('hidden', !active);
    });
  };
  authTabs.forEach((tab) => tab.addEventListener('click', () => activateAuthTab(tab.id === 'registerTab' ? 'register' : 'signIn')));
  if (new URLSearchParams(window.location.search).get('tab') === 'register') activateAuthTab('register');

  document.getElementById('fillDemoCredentials')?.addEventListener('click', () => {
    const identity = document.getElementById('identity');
    const password = document.getElementById('loginPassword');
    if (identity) identity.value = 'admin@inventory.io';
    if (password) password.value = 'Admin@123';
  });

  const registrationForm = document.getElementById('publicRegistrationForm');
  if (registrationForm) {
    const password = registrationForm.querySelector('[data-password]');
    const confirmation = registrationForm.querySelector('[data-password-confirm]');
    const strength = registrationForm.querySelector('.password-strength');
    const strengthLabel = strength?.querySelector('[data-strength-label]');
    const matchMessage = registrationForm.querySelector('[data-password-match]');
    const duplicateMessage = registrationForm.querySelector('[data-registration-duplicate]');
    const identityFields = [...registrationForm.querySelectorAll('[name="username"], [name="email"]')];
    const duplicateKey = 'stockroom.registered-identities.v1';
    const hashes = (() => {
      try { return new Set(JSON.parse(localStorage.getItem(duplicateKey) || '[]')); }
      catch (error) {
        console.warn('Registration duplicate hints could not be read from local storage.', error);
        return new Set();
      }
    })();
    const fingerprint = async (type, value) => {
      if (!window.crypto?.subtle || !value) return null;
      const bytes = new TextEncoder().encode(`${type}:${value.trim().toLowerCase()}`);
      const digest = await window.crypto.subtle.digest('SHA-256', bytes);
      return [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('');
    };
    const saveHashes = () => {
      try { localStorage.setItem(duplicateKey, JSON.stringify([...hashes])); }
      catch (error) { console.warn('Registration duplicate hints could not be saved locally.', error); }
    };
    const updatePasswordState = () => {
      if (!password || !confirmation) return;
      const value = password.value;
      const checks = [
        value.length >= 12,
        value.length >= 16,
        /[a-z]/.test(value) && /[A-Z]/.test(value),
        /\d/.test(value) && /[^A-Za-z0-9]/.test(value),
      ];
      const score = value ? Math.max(1, checks.filter(Boolean).length) : 0;
      const labels = ['Weak', 'Fair', 'Good', 'Strong'];
      strength?.setAttribute('data-strength', String(score));
      if (strengthLabel) strengthLabel.textContent = `Strength: ${labels[Math.max(0, score - 1)]}`;
      const matches = !confirmation.value || value === confirmation.value;
      confirmation.setCustomValidity(matches ? '' : 'Passwords do not match.');
      if (matchMessage) {
        matchMessage.textContent = confirmation.value ? (matches ? 'Passwords match.' : 'Passwords do not match.') : '';
        matchMessage.classList.toggle('is-match', Boolean(confirmation.value && matches));
        matchMessage.classList.toggle('is-mismatch', Boolean(confirmation.value && !matches));
      }
    };
    password?.addEventListener('input', updatePasswordState);
    confirmation?.addEventListener('input', updatePasswordState);

    const checkLocalDuplicate = async () => {
      for (const field of identityFields) {
        const key = await fingerprint(field.name, field.value);
        if (key && hashes.has(key)) return true;
      }
      return false;
    };
    identityFields.forEach((field) => field.addEventListener('input', async () => {
      if (!duplicateMessage) return;
      duplicateMessage.textContent = await checkLocalDuplicate()
        ? 'This username or email was already registered on this browser.'
        : '';
    }));

    try {
      const lastIdentity = JSON.parse(document.getElementById('last-registered-identity')?.textContent || 'null');
      if (lastIdentity) {
        Promise.all([
          fingerprint('username', lastIdentity.username),
          fingerprint('email', lastIdentity.email),
        ]).then((values) => {
          values.filter(Boolean).forEach((value) => hashes.add(value));
          saveHashes();
        }).catch((error) => console.warn('Could not cache the latest registered identity.', error));
      }
    } catch (error) {
      console.warn('Could not read the latest registered identity.', error);
    }

    registrationForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      updatePasswordState();
      if (!registrationForm.reportValidity()) return;
      if (await checkLocalDuplicate()) {
        if (duplicateMessage) duplicateMessage.textContent = 'This username or email was already registered on this browser.';
        return;
      }
      registrationForm.submit();
    });
  }

  document.querySelectorAll('.password-form:not(#publicRegistrationForm)').forEach((form) => {
    const password = form.querySelector('[data-password]');
    const confirmation = form.querySelector('[data-password-confirm]');
    const strength = form.querySelector('.password-strength');
    const strengthLabel = strength?.querySelector('[data-strength-label]');
    const matchMessage = form.querySelector('[data-password-match]');
    const update = () => {
      if (!password || !confirmation) return;
      const value = password.value;
      const checks = [
        value.length >= 12,
        value.length >= 16,
        /[a-z]/.test(value) && /[A-Z]/.test(value),
        /\d/.test(value) && /[^A-Za-z0-9]/.test(value),
      ];
      const score = value ? Math.max(1, checks.filter(Boolean).length) : 0;
      const labels = ['Weak', 'Fair', 'Good', 'Strong'];
      strength?.setAttribute('data-strength', String(score));
      if (strengthLabel) strengthLabel.textContent = `Strength: ${labels[Math.max(0, score - 1)]}`;
      const matches = !confirmation.value || value === confirmation.value;
      confirmation.setCustomValidity(matches ? '' : 'Passwords do not match.');
      if (matchMessage) {
        matchMessage.textContent = confirmation.value ? (matches ? 'Passwords match.' : 'Passwords do not match.') : '';
        matchMessage.classList.toggle('is-match', Boolean(confirmation.value && matches));
        matchMessage.classList.toggle('is-mismatch', Boolean(confirmation.value && !matches));
      }
    };
    password?.addEventListener('input', update);
    confirmation?.addEventListener('input', update);
  });

  document.querySelectorAll('.alert-close').forEach((button) => {
    button.addEventListener('click', () => button.parentElement?.remove());
  });

  if (window.JsBarcode) {
    document.querySelectorAll('svg.barcode').forEach((node) => {
      try { window.JsBarcode(node, node.dataset.barcode || '', { format: 'CODE128', height: 24, width: 1.15, margin: 0, displayValue: false }); }
      catch { node.textContent = node.dataset.barcode || ''; }
    });
  }
  if (window.QRCode) {
    document.querySelectorAll('.qr-code').forEach((node) => {
      new window.QRCode(node, { text: node.dataset.qr || '', width: 72, height: 72, correctLevel: window.QRCode.CorrectLevel.M });
    });
  }

  document.querySelectorAll('form[action$="/transfers/create"]').forEach((form) => {
    const source = form.querySelector('[name="source_location_id"]');
    const batch = form.querySelector('[name="batch_id"]');
    const filterBatches = () => {
      const selectedLocation = source?.value;
      let firstAvailable = null;
      batch?.querySelectorAll('option').forEach((option) => {
        const available = option.dataset.location === selectedLocation;
        option.hidden = !available;
        option.disabled = !available;
        if (available && !firstAvailable) firstAvailable = option;
      });
      if (firstAvailable && batch) batch.value = firstAvailable.value;
    };
    source?.addEventListener('change', filterBatches);
    filterBatches();
  });

  document.getElementById('addOrderLine')?.addEventListener('click', () => {
    const lines = document.getElementById('orderLines');
    const first = lines?.querySelector('.order-line');
    if (!lines || !first || lines.children.length >= 30) return;
    const copy = first.cloneNode(true);
    copy.querySelectorAll('select').forEach((select) => { select.value = ''; });
    copy.querySelectorAll('input').forEach((input) => { input.value = '1'; });
    lines.append(copy);
  });

  document.getElementById('orderBarcode')?.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    const input = event.currentTarget;
    const code = input.value.trim().toLowerCase();
    if (!code) return;
    const lines = document.getElementById('orderLines');
    let targetLine = null;
    for (const line of lines?.querySelectorAll('.order-line') || []) {
      const select = line.querySelector('select');
      const chosen = select?.selectedOptions[0];
      if (chosen && [chosen.dataset.barcode, chosen.dataset.sku].some((value) => value?.toLowerCase() === code)) {
        targetLine = line;
        const quantity = line.querySelector('[name="quantity[]"]');
        if (quantity) quantity.value = String(Number(quantity.value || 0) + 1);
        break;
      }
      if (!targetLine && select && !select.value) targetLine = line;
    }
    if (targetLine) {
      const select = targetLine.querySelector('select');
      const option = [...(select?.options || [])].find((item) =>
        [item.dataset.barcode, item.dataset.sku].some((value) => value?.toLowerCase() === code));
      if (option && select) {
        select.value = option.value;
        const quantity = targetLine.querySelector('[name="quantity[]"]');
        if (quantity && Number(quantity.value) < 1) quantity.value = '1';
      }
    }
    input.value = '';
  });

  document.querySelectorAll('.pick-scan-form input[name="barcode"]').forEach((input) => {
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        input.form?.requestSubmit();
      }
    });
  });

  document.querySelectorAll('.receive-scan').forEach((input) => {
    input.addEventListener('input', () => {
      const hidden = input.form?.querySelector('[name="scan_code"]');
      if (hidden) hidden.value = input.value.trim();
    });
  });

  document.querySelectorAll('form[action$="/returns/process"]').forEach((form) => {
    const orderItem = form.querySelector('[name="sales_order_item_id"]');
    const batch = form.querySelector('[name="batch_id"]');
    const filterBatches = () => {
      const selectedProduct = orderItem?.selectedOptions[0]?.dataset.product;
      let firstAvailable = null;
      batch?.querySelectorAll('option').forEach((option) => {
        const available = option.dataset.product === selectedProduct;
        option.hidden = !available;
        option.disabled = !available;
        if (available && !firstAvailable) firstAvailable = option;
      });
      if (firstAvailable && batch) batch.value = firstAvailable.value;
    };
    orderItem?.addEventListener('change', filterBatches);
    filterBatches();
  });

  const chartData = (id) => {
    const element = document.getElementById(id);
    try { return JSON.parse(element?.textContent || '[]'); } catch { return []; }
  };
  const makeChart = (canvasId, dataId) => {
    const canvas = document.getElementById(canvasId);
    if (!canvas || !window.Chart) return;
    const rows = chartData(dataId);
    const formatInr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 });
    new window.Chart(canvas, {
      type: 'bar',
      data: {
        labels: rows.map((row) => row.month),
        datasets: [
          { label: 'Revenue', data: rows.map((row) => Number(row.revenue)), backgroundColor: '#4168ed', borderRadius: 4 },
          { label: 'COGS', data: rows.map((row) => Number(row.cogs)), backgroundColor: '#cad4ed', borderRadius: 4 },
        ],
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 9, usePointStyle: true, pointStyle: 'circle' } }, tooltip: { callbacks: { label: (context) => `${context.dataset.label}: ${formatInr.format(Number(context.raw))}` } } }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: '#edf0f5' }, ticks: { callback: (value) => formatInr.format(Number(value)) } } } },
    });
  };
  makeChart('revenueChart', 'revenue-data');
  makeChart('reportChart', 'report-data');
});
