(() => {
  'use strict';

  const isAdmin = window.PRISM_ROLE === 'admin';
  let csrf = '';
  let suppliers = [];
  let parts = [];
  const PAGE_SIZE = 20;
  let supplierPage = 1;
  let poPage = 1;

  const $  = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const fmtRM   = (n) => 'RM ' + Number(n || 0).toFixed(2);
  const fmtDate = (d) => d ? new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day:'2-digit', month:'short', year:'numeric' }) : '—';

  function drawPager(selector, page, total, noun, changePage) {
    const pager = $(selector);
    if (!pager) return 1;
    const pages = Math.max(1, Math.ceil(total / PAGE_SIZE));
    page = Math.min(page, pages);
    const first = total ? (page - 1) * PAGE_SIZE + 1 : 0;
    const last = Math.min(page * PAGE_SIZE, total);
    pager.innerHTML = `
      <span class="pager-info">Showing ${first}–${last} of ${total} ${noun}</span>
      <div class="pager-controls">
        <button class="btn secondary sm" type="button" data-pager-prev ${page <= 1 ? 'disabled' : ''}>Previous</button>
        <span class="pager-page">Page ${page} of ${pages}</span>
        <button class="btn secondary sm" type="button" data-pager-next ${page >= pages ? 'disabled' : ''}>Next</button>
      </div>`;
    pager.querySelector('[data-pager-prev]')?.addEventListener('click', () => changePage(page - 1));
    pager.querySelector('[data-pager-next]')?.addEventListener('click', () => changePage(page + 1));
    return page;
  }

  const API_SUPPLIERS = '/prism_prototype/PRISM_PROTOTYPE/api/suppliers.php';
  const API_POS       = '/prism_prototype/PRISM_PROTOTYPE/api/purchase-orders.php';
  const API_PARTS     = '/prism_prototype/PRISM_PROTOTYPE/api/parts-list.php';

  const toast = (msg, type = 'ok') => {
    const root = $('#toast-root') || document.body;
    const t = document.createElement('div');
    t.className = 'toast ' + (type === 'err' ? 'toast-err' : 'toast-ok');
    t.textContent = msg;
    root.appendChild(t);
    setTimeout(() => t.remove(), 3200);
  };

  function updatePurchasingSummary(total, primary, secondary) {
    [total, primary, secondary].forEach((value, index) => {
      const target = document.getElementById([
        'purchasing-summary-total',
        'purchasing-summary-primary',
        'purchasing-summary-secondary'
      ][index]);
      if (target) target.textContent = Number(value || 0).toLocaleString();
    });
  }

  async function api(url, opts = {}) {
    const headers = { 'Accept': 'application/json', ...(opts.headers || {}) };
    if (opts.body && typeof opts.body !== 'string') {
      opts.body = JSON.stringify(opts.body);
      headers['Content-Type'] = 'application/json';
    }
    if (opts.method === 'POST' && csrf) headers['X-CSRF-Token'] = csrf;
    const res = await fetch(url, { ...opts, headers, credentials: 'same-origin' });
    const data = await res.json().catch(() => ({ success: false, message: 'Invalid server response.' }));
    return data;
  }

  // ---------- SUPPLIERS ----------
  async function loadSuppliers() {
    const data = await api(API_SUPPLIERS);
    if (!data.success) { toast(data.message, 'err'); return; }
    csrf = data.csrf || csrf;
    suppliers = data.suppliers || [];
    const active = suppliers.filter(s => String(s.status || 'Active').toLowerCase() === 'active').length;
    if ($('#supplier-table')) updatePurchasingSummary(suppliers.length, active, suppliers.length - active);
    renderSuppliers();
    renderSupplierOptions(); // Call this to fill the PO dropdown
  }

  function renderSuppliers() {
    const tbody = $('#supplier-table tbody');
    if (!tbody) return;
    if (!suppliers.length) {
      tbody.innerHTML = `<tr data-list-empty><td class="empty-row" colspan="${isAdmin ? 7 : 6}">No suppliers yet.</td></tr>`;
      supplierPage = drawPager('#supplier-pager', 1, 0, 'suppliers', () => {});
      return;
    }
    
    let html = '';
    suppliers.forEach(s => {
      const status = String(s.status || 'Active');
      const isInactive = status.toLowerCase() === 'inactive';
      let actions = '';
      if (isAdmin) {
        actions = `
        <td class="purchasing-actions-cell">
          <div class="row-actions purchasing-actions">
            <button type="button" class="purchasing-action js-edit-supplier" title="Edit supplier" aria-label="Edit supplier"
              data-id="${s.id}" data-name="${s.name}" data-contact="${s.contact_person || ''}"
              data-email="${s.email || ''}" data-address="${s.address || ''}" data-status="${status}"><i data-lucide="pencil" width="18" height="18"></i></button>
            <button type="button" class="purchasing-action is-danger js-delete-supplier" title="Delete supplier" aria-label="Delete supplier"
              data-id="${s.id}" data-name="${s.name}" ${isInactive ? '' : 'disabled'}><i data-lucide="trash-2" width="18" height="18"></i>
            </button>
          </div>
        </td>`;
      }
      
      html += `
        <tr data-search="${(s.code + ' ' + s.name).toLowerCase()}" data-status="${status}">
          <td class="mono"><a href="#" class="js-view-supplier" data-id="${s.id}" style="color:#16b8c6;text-decoration:underline;cursor:pointer;">${s.code}</a></td>
          <td><b>${s.name}</b></td>
          <td>${s.contact_person || ''}</td>
          <td>${s.email || ''}</td>
          <td>${s.address || ''}</td>
          <td><span class="pill ${isInactive ? 'dim' : 'good'}">${status}</span></td>
          ${actions}
        </tr>`;
    });
    
    tbody.innerHTML = html;
    if (window.lucide) lucide.createIcons();
    applySupplierFilter();
  }

  function applySupplierFilter() {
    supplierPage = 1;
    updateSupplierFilterView();
  }

  function updateSupplierFilterView() {
    const q  = ($('#supplier-search')?.value || '').toLowerCase().trim();
    const st = $('#supplier-status-filter')?.value || '';
    const tbody = $('#supplier-table tbody');
    if (!tbody) return;
    const rows = $$('#supplier-table tbody tr[data-search]');
    const matches = rows.filter(tr => (!q || tr.dataset.search.includes(q)) && (!st || tr.dataset.status === st));
    const pages = Math.max(1, Math.ceil(matches.length / PAGE_SIZE));
    supplierPage = Math.min(supplierPage, pages);
    const visible = new Set(matches.slice((supplierPage - 1) * PAGE_SIZE, supplierPage * PAGE_SIZE));
    rows.forEach(tr => { tr.style.display = visible.has(tr) ? '' : 'none'; });

    let empty = tbody.querySelector('[data-list-empty]');
    if (!matches.length) {
      if (!empty) {
        empty = document.createElement('tr');
        empty.dataset.listEmpty = '';
        const cell = document.createElement('td');
        cell.className = 'empty-row';
        cell.colSpan = isAdmin ? 7 : 6;
        empty.appendChild(cell);
        tbody.appendChild(empty);
      }
      empty.querySelector('td').textContent = rows.length ? 'No matching suppliers found.' : 'No suppliers yet.';
    } else {
      empty?.remove();
    }
    supplierPage = drawPager('#supplier-pager', supplierPage, matches.length, 'suppliers', next => {
      supplierPage = next;
      updateSupplierFilterView();
    });
  }

  // ---------- POPULATE SUPPLIER DROPDOWN ----------
  function renderSupplierOptions() {
    const sel = $('#po-supplier');
    if (!sel) return;
    
    let html = `<option value="">— Choose supplier —</option>`;
    suppliers.forEach(s => {
        html += `<option value="${s.id}">${s.code} — ${s.name}</option>`;
    });
    sel.innerHTML = html;
  }

  const supModal = $('#supplier-modal');
  const supForm  = $('#supplier-form');

  function openSupplierModal(mode, data = {}) {
    if (!supModal) return;
    $('#supplier-modal-title').textContent = mode === 'edit' ? 'Edit Supplier' : 'Add Supplier';
    $('#supplier-id').value       = data.id || '';
    $('#supplier-name').value     = data.name || '';
    $('#supplier-contact').value  = data.contact || '';
    $('#supplier-email').value    = data.email || '';
    $('#supplier-address').value  = data.address || '';
    $('#supplier-status').value   = data.status || 'Active';
    $('#supplier-form-error').textContent = '';
    supModal.hidden = false;
    document.body.classList.add('modal-open');
  }
  const closeSup = () => { if (supModal) { supModal.hidden = true; document.body.classList.remove('modal-open'); } };

  $('#add-supplier-btn')?.addEventListener('click', () => openSupplierModal('add'));
  $$('.js-close-supplier').forEach(b => b.addEventListener('click', closeSup));

  document.addEventListener('click', (e) => {
    const edit = e.target.closest('.js-edit-supplier');
    if (edit) openSupplierModal('edit', {
      id: edit.dataset.id, name: edit.dataset.name, contact: edit.dataset.contact,
      email: edit.dataset.email, address: edit.dataset.address, status: edit.dataset.status
    });

    const del = e.target.closest('.js-delete-supplier');
    if (del && !del.disabled) confirmDeleteSupplier(del.dataset.id, del.dataset.name);
  });

  supForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = $('#supplier-id').value;
    const payload = {
      action: id ? 'update' : 'create',
      id: id || undefined,
      name: $('#supplier-name').value,
      contact: $('#supplier-contact').value,
      email: $('#supplier-email').value,
      address: $('#supplier-address').value,
      status: $('#supplier-status').value
    };
    const data = await api(API_SUPPLIERS, { method: 'POST', body: payload });
    if (!data.success) {
      let msg = data.message || 'Unable to save supplier.';
      if (data.errors) msg += ' ' + Object.values(data.errors).join(' ');
      $('#supplier-form-error').textContent = msg;
      return;
    }
    closeSup();
    toast(data.message || 'Supplier saved.');
    await loadSuppliers();
  });

  const delBox = $('#confirm-delete-supplier');
  let pendingDeleteId = null;
  function confirmDeleteSupplier(id, name) {
    if (!delBox) return;
    pendingDeleteId = id;
    $('#confirm-supplier-text').textContent = `Delete "${name}"? Only inactive suppliers with no purchase orders can be deleted.`;
    delBox.hidden = false;
  }
  delBox?.addEventListener('click', async (e) => {
    if (e.target.matches('[data-cancel]') || e.target === delBox) { delBox.hidden = true; return; }
    if (e.target.matches('[data-confirm]') && pendingDeleteId) {
      const data = await api(API_SUPPLIERS, { method: 'POST', body: { action: 'delete', id: pendingDeleteId } });
      delBox.hidden = true;
      toast(data.message || 'Done', data.success ? 'ok' : 'err');
      if (data.success) await loadSuppliers();
    }
  });

  $('#supplier-search')?.addEventListener('input', applySupplierFilter);
  $('#supplier-status-filter')?.addEventListener('change', applySupplierFilter);
  $('#supplier-search-button')?.addEventListener('click', applySupplierFilter);
  $('#supplier-clear')?.addEventListener('click', () => {
    if ($('#supplier-search')) $('#supplier-search').value = '';
    if ($('#supplier-status-filter')) $('#supplier-status-filter').value = '';
    applySupplierFilter();
  });

  // ---------- VIEW SUPPLIER DETAILS ----------
  const viewSupModal = $('#view-supplier-modal');
  const closeViewSup = () => { if (viewSupModal) viewSupModal.hidden = true; };
  $$('.js-close-view-supplier').forEach(b => b.addEventListener('click', closeViewSup));

  document.addEventListener('click', async (e) => {
    const viewLink = e.target.closest('.js-view-supplier');
    if (viewLink) {
      e.preventDefault();
      const id = viewLink.dataset.id;
      const sup = suppliers.find(s => String(s.id) === String(id));
      if (!sup) return;
      $('#view-supplier-content').innerHTML = `
        <div style="margin-bottom: 15px; line-height: 1.6;">
            <p><b>Supplier ID:</b> ${sup.code}</p>
            <p><b>Company Name:</b> ${sup.name}</p>
            <p><b>Contact Person:</b> ${sup.contact_person || '—'}</p>
            <p><b>Email:</b> ${sup.email || '—'}</p>
            <p><b>Address:</b> ${sup.address || '—'}</p>
            <p><b>Status:</b> <span class="pill ${sup.status.toLowerCase() === 'active' ? 'good' : 'dim'}">${sup.status}</span></p>
        </div>
      `;
      viewSupModal.hidden = false;
    }
  });

  // ---------- PURCHASE ORDERS ----------
  async function loadParts() {
    try {
      const res = await fetch(API_PARTS, { credentials: 'same-origin' });
      const data = await res.json();
      parts = (data && data.success && Array.isArray(data.items)) ? data.items : [];
    } catch (err) {
      parts = [];
    }
  }

  async function loadPOs() {
    const data = await api(API_POS);
    if (!data.success) { toast(data.message, 'err'); return; }
    csrf = data.csrf || csrf;
    renderPOs(data.purchases || []);
  }

  function renderPOs(list) {
    const tbody = $('#po-table tbody');
    if (!tbody) return;
    const pending = list.filter(po => String(po.status || 'Pending').toLowerCase() === 'pending').length;
    const received = list.filter(po => String(po.status || '').toLowerCase() === 'received').length;
    updatePurchasingSummary(list.length, pending, received);
    if (!list.length) {
      tbody.innerHTML = `<tr data-list-empty><td class="empty-row" colspan="${isAdmin ? 7 : 6}">No purchase orders yet.</td></tr>`;
      poPage = drawPager('#po-pager', 1, 0, 'purchase orders', () => {});
      return;
    }
    
    let html = '';
    list.forEach(po => {
      const status = String(po.status || 'Pending');
      const lower  = status.toLowerCase();
      const pill   = lower === 'pending' ? 'warn' : lower === 'received' ? 'good' : 'out';
      
      let actions = '';
      if (isAdmin) {
          if (lower === 'pending') {
              actions = `
                <td class="purchasing-actions-cell">
                  <div class="row-actions purchasing-actions">
                    <button type="button" class="purchasing-action js-edit-po" data-id="${po.id}" title="Edit purchase order" aria-label="Edit purchase order"><i data-lucide="pencil" width="18" height="18"></i></button>
                    <button type="button" class="purchasing-action is-danger js-cancel-po" data-id="${po.id}" title="Cancel purchase order" aria-label="Cancel purchase order"><i data-lucide="circle-x" width="18" height="18"></i></button>
                    <button type="button" class="purchasing-action is-success js-receive-po" data-id="${po.id}" title="Receive purchase order" aria-label="Receive purchase order"><i data-lucide="package-check" width="18" height="18"></i></button>
                  </div>
                </td>`;
          } else {
              actions = `<td><span class="muted" style="font-size:11px;">No changes allowed</span></td>`;
          }
      }

      html += `
        <tr data-search="${(po.number + ' ' + po.supplier_name).toLowerCase()}" data-status="${status}">
          <td class="mono"><a href="#" class="js-view-po" data-id="${po.id}" style="color:#16b8c6;text-decoration:underline;cursor:pointer;">${po.number}</a></td>
          <td><b>${po.supplier_name}</b></td>
          <td>${fmtDate(po.order_date)}</td>
          <td>${fmtDate(po.expected_date)}</td>
          <td>${fmtRM(po.total)}</td>
          <td><span class="pill ${pill}">${status}</span></td>
          ${actions}
        </tr>`;
    });
    
    tbody.innerHTML = html;
    if (window.lucide) lucide.createIcons();
    applyPOFilter();
  }

  function applyPOFilter() {
    poPage = 1;
    updatePOFilterView();
  }

  function updatePOFilterView() {
    const q  = ($('#po-search')?.value || '').toLowerCase().trim();
    const st = $('#po-status-filter')?.value || '';
    const tbody = $('#po-table tbody');
    if (!tbody) return;
    const rows = $$('#po-table tbody tr[data-search]');
    const matches = rows.filter(tr => (!q || tr.dataset.search.includes(q)) && (!st || tr.dataset.status === st));
    const pages = Math.max(1, Math.ceil(matches.length / PAGE_SIZE));
    poPage = Math.min(poPage, pages);
    const visible = new Set(matches.slice((poPage - 1) * PAGE_SIZE, poPage * PAGE_SIZE));
    rows.forEach(tr => { tr.style.display = visible.has(tr) ? '' : 'none'; });

    let empty = tbody.querySelector('[data-list-empty]');
    if (!matches.length) {
      if (!empty) {
        empty = document.createElement('tr');
        empty.dataset.listEmpty = '';
        const cell = document.createElement('td');
        cell.className = 'empty-row';
        cell.colSpan = isAdmin ? 7 : 6;
        empty.appendChild(cell);
        tbody.appendChild(empty);
      }
      empty.querySelector('td').textContent = rows.length ? 'No matching purchase orders found.' : 'No purchase orders yet.';
    } else {
      empty?.remove();
    }
    poPage = drawPager('#po-pager', poPage, matches.length, 'purchase orders', next => {
      poPage = next;
      updatePOFilterView();
    });
  }
  $('#po-search')?.addEventListener('input', applyPOFilter);
  $('#po-status-filter')?.addEventListener('change', applyPOFilter);
  $('#po-search-button')?.addEventListener('click', applyPOFilter);
  $('#po-clear')?.addEventListener('click', () => {
    if ($('#po-search')) $('#po-search').value = '';
    if ($('#po-status-filter')) $('#po-status-filter').value = '';
    applyPOFilter();
  });

  const poModal = $('#po-modal');
  const poForm  = $('#po-form');
  const poList  = $('#po-items-list');
  const poTpl   = $('#po-item-template');

  function recalcTotal() {
    if (!$('#po-total')) return;
    let total = 0;
    $$('.po-item-row', poList || document).forEach(row => {
      const sel = row.querySelector('.po-item-part');
      const rawQty = Number(row.querySelector('.po-item-qty').value);
      const qty = Number.isSafeInteger(rawQty) && rawQty > 0 ? rawQty : 0;
      const price = parseFloat(sel.selectedOptions[0]?.dataset.price || '0') || 0;
      total += price * qty;
    });
    $('#po-total').textContent = fmtRM(total);
  }

  function addPoRow(preselect = null, qty = 1) {
    if (!poTpl || !poList) return;
    const node = poTpl.content.cloneNode(true);
    const row = node.querySelector('.po-item-row');
    const sel = row.querySelector('.po-item-part');
    
    let html = `<option value="" data-price="0">— Choose part —</option>`;
    if (parts && parts.length > 0) {
        parts.forEach(p => {
            html += `<option value="${p.parts_id}" data-price="${p.parts_price}">${p.sku} — ${p.parts_name}</option>`;
        });
    }
    
    sel.innerHTML = html;
    if (preselect) sel.value = String(preselect);
    const quantityInput = row.querySelector('.po-item-qty');
    quantityInput.value = qty;
    const validateQuantity = () => {
      const value = Number(quantityInput.value);
      const valid = Number.isSafeInteger(value) && value >= 1;
      quantityInput.setCustomValidity(valid ? '' : 'Enter a whole number greater than zero.');
      quantityInput.setAttribute('aria-invalid', valid ? 'false' : 'true');
      return valid;
    };
    validateQuantity();
    poList.appendChild(node);
    
    if (window.lucide) lucide.createIcons();
    
    row.querySelector('.js-remove-po-item').addEventListener('click', () => { row.remove(); refreshRemoveButtons(); recalcTotal(); });
    sel.addEventListener('change', recalcTotal);
    quantityInput.addEventListener('input', () => { validateQuantity(); recalcTotal(); });
    
    refreshRemoveButtons();
    recalcTotal();
  }

  function refreshRemoveButtons() {
    if (!poList) return;
    const rows = $$('.po-item-row', poList);
    rows.forEach(r => {
      const btn = r.querySelector('.js-remove-po-item');
      if (btn) btn.disabled = rows.length === 1;
    });
  }

  async function openPoModal(mode, id = null) {
    if (!poModal) return;
    await loadParts(); 
    
    $('#po-form-error').textContent = '';
    poList.innerHTML = '';
    $('#po-order-date').value = new Date().toISOString().slice(0, 10);

    if (mode === 'edit' && id) {
      $('#po-modal-title').textContent = 'Edit Purchase Order';
      const data = await api(API_POS + '?id=' + id);
      if (!data.success) { toast(data.message || 'Unable to load PO', 'err'); return; }
      const po = data.purchase;
      $('#po-id').value = po.id;
      $('#po-supplier').value = String(po.supplier_id);
      $('#po-expected').value = po.expected_date || '';
      $('#po-remark').value = po.remark || '';
      (po.items || []).forEach(it => addPoRow(it.parts_id, it.quantity));
    } else {
      $('#po-modal-title').textContent = 'Create Purchase Order';
      $('#po-id').value = '';
      $('#po-supplier').value = '';
      $('#po-expected').value = '';
      $('#po-remark').value = '';
      addPoRow();
    }
    poModal.hidden = false;
    document.body.classList.add('modal-open');
  }

  const closePo = () => { if (poModal) { poModal.hidden = true; document.body.classList.remove('modal-open'); } };

  $('#add-po-btn')?.addEventListener('click', () => openPoModal('create'));
  $$('.js-close-po').forEach(b => b.addEventListener('click', closePo));
  $('#add-po-item')?.addEventListener('click', () => addPoRow());

  document.addEventListener('click', async (e) => {
    const edit = e.target.closest('.js-edit-po');
    if (edit) { openPoModal('edit', edit.dataset.id); return; }

    const cancel = e.target.closest('.js-cancel-po');
    if (cancel) {
      if (!confirm('Cancel this purchase order?')) return;
      const data = await api(API_POS, { method: 'POST', body: { action: 'cancel', id: cancel.dataset.id } });
      toast(data.message || 'Done', data.success ? 'ok' : 'err');
      if (data.success) loadPOs();
      return;
    }

    const receive = e.target.closest('.js-receive-po');
    if (receive) {
      if (!confirm('Mark this PO as received? Stock will be added to inventory.')) return;
      const data = await api(API_POS, { method: 'POST', body: { action: 'receive', id: receive.dataset.id } });
      toast(data.message || 'Done', data.success ? 'ok' : 'err');
      if (data.success) loadPOs();
      return;
    }
  });

  poForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = $('#po-id').value;
    const supplierId = parseInt($('#po-supplier').value, 10) || 0;

    if (supplierId <= 0) {
      $('#po-form-error').textContent = 'Please select a supplier.';
      return;
    }

    const rows = $$('.po-item-row', poList);
    const invalidRow = rows.find(row => {
      const partId = Number(row.querySelector('.po-item-part').value);
      const quantity = Number(row.querySelector('.po-item-qty').value);
      return !Number.isSafeInteger(partId) || partId < 1 || !Number.isSafeInteger(quantity) || quantity < 1;
    });
    if (invalidRow) {
      const partSelect = invalidRow.querySelector('.po-item-part');
      const quantityInput = invalidRow.querySelector('.po-item-qty');
      $('#po-form-error').textContent = Number(quantityInput.value) < 1 || !Number.isInteger(Number(quantityInput.value))
        ? 'Each part quantity must be a whole number greater than zero.'
        : 'Choose a part for every order row.';
      (Number(quantityInput.value) < 1 || !Number.isInteger(Number(quantityInput.value)) ? quantityInput : partSelect).focus();
      return;
    }

    const items = rows.map(row => ({
      parts_id: Number(row.querySelector('.po-item-part').value),
      quantity: Number(row.querySelector('.po-item-qty').value)
    }));
    
    const payload = {
      action: id ? 'update' : 'create',
      id: id || undefined,
      supplier_id: supplierId,
      expected_date: $('#po-expected').value || '',
      purchase_remark: $('#po-remark').value || '',
      items
    };
    
    const data = await api(API_POS, { method: 'POST', body: payload });
    if (!data.success) { $('#po-form-error').textContent = data.message || 'Unable to save.'; return; }
    closePo();
    toast(data.message || 'Saved.');
    loadPOs();
  });

  [supModal, poModal].forEach(m => m?.addEventListener('click', (e) => { if (e.target === m) m.hidden = true; }));

  // ---------- VIEW PO DETAILS ----------
  const viewPoModal = $('#view-po-modal');
  const closeViewPo = () => { if (viewPoModal) viewPoModal.hidden = true; };
  $$('.js-close-view-po').forEach(b => b.addEventListener('click', closeViewPo));

  document.addEventListener('click', async (e) => {
    const viewLink = e.target.closest('.js-view-po');
    if (viewLink) {
      e.preventDefault();
      const id = viewLink.dataset.id;
      const data = await api(API_POS + '?id=' + id);
      if (!data.success) { toast('Unable to load PO', 'err'); return; }
      
      const po = data.purchase;
      let itemsHtml = '';
      po.items.forEach(it => {
        itemsHtml += `
        <tr>
            <td style="padding:8px; border-bottom:1px solid #eee;">${it.sku}</td>
            <td style="padding:8px; border-bottom:1px solid #eee;">${it.parts_name}</td>
            <td style="padding:8px; border-bottom:1px solid #eee; text-align:center;">${it.quantity}</td>
            <td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">RM ${parseFloat(it.parts_price).toFixed(2)}</td>
        </tr>
      `;
      });

      $('#view-po-content').innerHTML = `
        <div style="margin-bottom: 15px;">
            <p><b>PO Number:</b> ${po.number}</p>
            <p><b>Supplier:</b> ${po.supplier_name}</p>
            <p><b>Status:</b> <span class="pill ${po.status === 'Pending' ? 'warn' : po.status === 'Received' ? 'good' : 'out'}">${po.status}</span></p>
            <p><b>Date:</b> ${fmtDate(po.order_date)}</p>
        </div>
        <h4 style="font-weight:bold; margin-bottom:8px; border-bottom:1px solid #ddd; padding-bottom:4px;">Items</h4>
        <table style="width:100%; font-size:13px; text-align:left; margin-bottom:10px;">
            <thead>
                <tr>
                    <th style="padding:8px; border-bottom:2px solid #ddd;">SKU</th>
                    <th style="padding:8px; border-bottom:2px solid #ddd;">Part Name</th>
                    <th style="padding:8px; border-bottom:2px solid #ddd; text-align:center;">Qty</th>
                    <th style="padding:8px; border-bottom:2px solid #ddd; text-align:right;">Price</th>
                </tr>
            </thead>
            <tbody>
                ${itemsHtml}
            </tbody>
        </table>
        <p style="text-align:right; font-size:16px; font-weight:bold; margin-top:10px;">Total: RM ${parseFloat(po.total).toFixed(2)}</p>
      `;
      viewPoModal.hidden = false;
    }
  });

  $('#signout-side')?.addEventListener('click', async () => {
    try { await fetch('/prism_prototype/PRISM_PROTOTYPE/api/logout.php', { method: 'POST' }); } catch (_) {}
    window.location.href = '/prism_prototype/PRISM_PROTOTYPE/index.php';
  });

  // Initial Load
  if ($('#supplier-table')) {
      loadSuppliers();
  }
  if ($('#po-table')) {
      loadSuppliers().then(() => { 
          loadPOs(); 
          loadParts(); 
      });
  }
})();
