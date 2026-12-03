document.querySelectorAll('[data-file-input]').forEach((input) => {
  input.addEventListener('change', () => {
    const dropCopy = input.closest('.file-drop')?.querySelector('.file-copy small');
    const miniCopy = input.closest('.mini-file')?.querySelector('[data-file-name]');
    if (input.files[0] && dropCopy) dropCopy.textContent = input.files[0].name;
    if (input.files[0] && miniCopy) miniCopy.textContent = input.files[0].name;
  });
});

document.querySelectorAll('[data-table-search]').forEach((input) => {
  input.addEventListener('input', () => {
    const table = document.getElementById(input.dataset.tableSearch);
    if (!table) return;
    const needle = input.value.trim().toLocaleLowerCase('th');
    table.querySelectorAll('tbody tr').forEach((row) => {
      row.hidden = !row.textContent.toLocaleLowerCase('th').includes(needle);
    });
  });
});

document.querySelectorAll('[data-unmapped-form], [data-jhcis-exclusion-form]').forEach((form) => {
  const drugSelect = form.querySelector('[data-unmapped-drug]');
  const nameInput = form.querySelector('[data-unmapped-name]');
  const list = drugSelect?.list;
  let suggestedName = '';
  drugSelect?.addEventListener('input', () => {
    if (!nameInput) return;
    const option = list?.querySelector(`option[value="${CSS.escape(drugSelect.value)}"]`);
    if (option?.dataset.name) {
      suggestedName = option.dataset.name;
      nameInput.value = suggestedName;
    } else if (form.hasAttribute('data-jhcis-exclusion-form') && nameInput.value === suggestedName) {
      nameInput.value = '';
    }
  });
  form.querySelectorAll('input[list]').forEach(enhanceCodeSuggestions);
});

function enhanceCodeSuggestions(input) {
  const list = input.list;
  if (!list?.options.length || typeof HTMLElement.prototype.showPopover !== 'function') return;

  const menu = document.createElement('div');
  menu.id = `${list.id}-suggestions`;
  menu.className = 'code-suggestions';
  menu.popover = 'manual';
  menu.setAttribute('role', 'listbox');
  menu.setAttribute('aria-label', 'รหัสยาที่แนะนำ');
  input.after(menu);

  input.removeAttribute('list');
  input.setAttribute('role', 'combobox');
  input.setAttribute('aria-autocomplete', 'list');
  input.setAttribute('aria-controls', menu.id);
  input.setAttribute('aria-expanded', 'false');

  const normalize = (value) => value.trim().toLocaleLowerCase('th');
  const options = Array.from(list.options, (option) => ({
    code: option.value,
    detail: option.label,
    search: normalize(`${option.value} ${option.label} ${option.dataset.name || ''}`),
  }));
  let matches = [];
  let active = -1;
  const isOpen = () => menu.matches(':popover-open');

  function position() {
    if (!isOpen()) return;
    const field = input.getBoundingClientRect();
    const viewport = window.visualViewport;
    const top = (viewport?.offsetTop ?? 0) + 8;
    const bottom = (viewport?.offsetTop ?? 0) + (viewport?.height ?? window.innerHeight) - 8;
    const below = bottom - field.bottom - 5;
    const above = field.top - top - 5;
    const opensAbove = below < Math.min(180, menu.scrollHeight + 2) && above > below;
    menu.style.left = `${field.left}px`;
    menu.style.width = `${field.width}px`;
    menu.style.maxHeight = `${Math.max(0, Math.min(252, opensAbove ? above : below))}px`;
    menu.style.top = `${opensAbove ? field.top - 5 - menu.offsetHeight : field.bottom + 5}px`;
  }

  function close() {
    if (isOpen()) menu.hidePopover();
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
    active = -1;
  }

  function show(query) {
    const terms = normalize(query).split(/\s+/);
    matches = options.filter((option) => terms.every((term) => option.search.includes(term)));
    active = -1;
    input.removeAttribute('aria-activedescendant');
    if (!matches.length) { close(); return; }

    menu.replaceChildren(...matches.map((option, index) => {
      const item = document.createElement('div');
      item.id = `${menu.id}-${index}`;
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', 'false');
      item.dataset.index = index;
      const code = document.createElement('strong');
      code.textContent = option.code;
      const detail = document.createElement('small');
      detail.textContent = option.detail;
      item.append(code, detail);
      return item;
    }));
    if (!isOpen()) menu.showPopover();
    menu.scrollTop = 0;
    input.setAttribute('aria-expanded', 'true');
    position();
  }

  function choose(index) {
    input.value = matches[index].code;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    close();
  }

  input.addEventListener('click', () => { if (!isOpen()) show(''); });
  input.addEventListener('input', (event) => { if (event.isTrusted) show(input.value); });
  input.addEventListener('blur', close);
  menu.addEventListener('mousedown', (event) => {
    if (event.target.closest('[role="option"]')) event.preventDefault();
  });
  menu.addEventListener('click', (event) => {
    const item = event.target.closest('[role="option"]');
    if (item) choose(Number(item.dataset.index));
  });
  input.addEventListener('keydown', (event) => {
    if (event.isComposing) return;
    if (event.key === 'Escape' && isOpen()) {
      event.preventDefault();
      close();
    } else if (event.key === 'Enter' && isOpen() && active !== -1) {
      event.preventDefault();
      choose(active);
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      if (!isOpen()) show('');
      if (!isOpen()) return;
      event.preventDefault();
      menu.children[active]?.setAttribute('aria-selected', 'false');
      const step = event.key === 'ArrowDown' ? 1 : -1;
      active = active === -1 ? (step === 1 ? 0 : matches.length - 1)
        : (active + step + matches.length) % matches.length;
      const item = menu.children[active];
      item.setAttribute('aria-selected', 'true');
      input.setAttribute('aria-activedescendant', item.id);
      item.scrollIntoView({ block: 'nearest' });
    }
  });
  window.addEventListener('scroll', position, { passive: true });
  window.addEventListener('resize', position);
  window.visualViewport?.addEventListener('resize', position);
}

const settingsAlert = document.querySelector('[data-settings-alert]');
if (settingsAlert) {
  settingsAlert.addEventListener('cancel', (event) => event.preventDefault());
  settingsAlert.querySelector('[data-close-settings-alert]')?.addEventListener('click', () => settingsAlert.close());
  settingsAlert.showModal();
}

const closedDrawer = document.querySelector('[data-closed-drawer]');
if (closedDrawer) {
  const openButton = document.querySelector('[data-open-closed-drawer]');
  const backdrop = document.querySelector('[data-closed-drawer-backdrop]');
  const closeButton = closedDrawer.querySelector('[data-close-closed-drawer]');
  const setOpen = (open) => {
    closedDrawer.classList.toggle('open', open);
    closedDrawer.setAttribute('aria-hidden', String(!open));
    openButton?.setAttribute('aria-expanded', String(open));
    if (backdrop) backdrop.hidden = !open;
    document.body.classList.toggle('drawer-open', open);
    if (open) closeButton?.focus(); else openButton?.focus();
  };
  openButton?.addEventListener('click', () => setOpen(true));
  closeButton?.addEventListener('click', () => setOpen(false));
  backdrop?.addEventListener('click', () => setOpen(false));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && closedDrawer.classList.contains('open')) setOpen(false);
  });
}

const mappingDialog = document.getElementById('mapping-dialog');
if (mappingDialog) {
  const form = document.getElementById('mapping-form');
  const openDialog = (data = null) => {
    form.reset();
    form.querySelector('[data-form-action]').value = data ? 'update_mapping' : 'create_mapping';
    form.querySelector('[data-form-id]').value = data?.id || '';
    form.querySelector('[data-field-name]').value = data?.drugName || '';
    form.querySelector('[data-field-working]').value = data?.workingCode || '';
    form.querySelector('[data-field-drug]').value = data?.drugcode || '';
    form.querySelector('[data-dialog-title]').textContent = data ? 'แก้ไขรายการยา' : 'เพิ่มรายการยา';
    mappingDialog.showModal();
  };
  document.querySelector('[data-open-mapping]')?.addEventListener('click', () => openDialog());
  document.querySelectorAll('[data-edit-mapping]').forEach((button) => {
    button.addEventListener('click', () => openDialog(button.dataset));
  });
  document.querySelectorAll('[data-close-mapping]').forEach((button) => button.addEventListener('click', () => mappingDialog.close()));
  mappingDialog.addEventListener('click', (event) => {
    if (event.target === mappingDialog) mappingDialog.close();
  });
}

const stockLoader = document.querySelector('[data-stock-loader]');
const invcPreview = document.getElementById('invc-preview-dialog');
if (stockLoader && invcPreview) {
  const trigger = stockLoader.querySelector('[data-fetch-invc]');
  const confirm = invcPreview.querySelector('[data-use-invc]');
  const status = invcPreview.querySelector('[data-invc-preview-status]');
  const meta = invcPreview.querySelector('[data-invc-preview-meta]');
  const table = invcPreview.querySelector('[data-invc-preview-table]');
  const tbody = table.querySelector('tbody');
  const formatCount = new Intl.NumberFormat('th-TH');
  let preview;

  async function requestInvc(payload) {
    const response = await fetch('api/invc-preview.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': stockLoader.dataset.csrf },
      body: JSON.stringify(payload),
      signal: AbortSignal.timeout(220000),
    });
    const result = await response.json().catch(() => null);
    if (!response.ok || !result?.ok) {
      throw new Error(result?.message || 'ไม่สามารถอ่านข้อมูล INVC ได้');
    }
    return result.data;
  }

  trigger.addEventListener('click', async () => {
    trigger.disabled = true;
    confirm.disabled = true;
    table.hidden = true;
    tbody.replaceChildren();
    meta.textContent = '';
    status.textContent = 'กำลังดึงข้อมูลจาก INVC…';
    preview = null;
    invcPreview.showModal();
    try {
      preview = await requestInvc({ action: 'preview' });
      meta.textContent = `${preview.source} · ${formatCount.format(preview.row_count)} แถว · ${preview.fetched_at}`;
      if (!preview.row_count) {
        status.textContent = 'ไม่พบรายการ INVC ที่เข้าเงื่อนไข ข้อมูลชั่วคราวเดิมยังอยู่';
        return;
      }
      for (const row of preview.rows) {
        const tr = tbody.insertRow();
        [row['working-code'], row.drug_name, row['qty-on-hand'], row.packing_missing ? '—' : row.packing,
          row.sale_unit, row['sum-qty']].forEach((value, index) => {
          const cell = tr.insertCell();
          if ([2, 3, 5].includes(index)) cell.className = 'number';
          cell.textContent = value;
        });
      }
      const notes = [];
      if (preview.row_count > preview.rows.length) notes.push(`แสดง ${preview.rows.length} แถวแรก เมื่อยืนยันจะใช้ครบทุกแถว`);
      if (preview.packing_missing_count) notes.push(`${preview.packing_missing_count} แถวไม่มีขนาดบรรจุ ใช้ยอดหน่วยย่อยที่ดึงมาโดยตรง`);
      status.textContent = notes.join(' · ') || 'ตรวจสอบข้อมูลก่อนยืนยัน';
      table.hidden = false;
      confirm.disabled = false;
    } catch (error) {
      status.textContent = error.name === 'TimeoutError' ? 'หมดเวลารอดึงข้อมูล INVC' : error.message;
    } finally {
      trigger.disabled = false;
    }
  });

  confirm.addEventListener('click', async () => {
    confirm.disabled = true;
    trigger.disabled = true;
    status.textContent = 'กำลังบันทึกข้อมูลชั่วคราว…';
    try {
      const result = await requestInvc({ action: 'confirm', token: preview.token });
      const source = stockLoader.querySelector('[data-source-invc]');
      source.classList.add('loaded');
      source.querySelector('[data-source-detail]').textContent =
        `${preview.source} · ${formatCount.format(result.count)} แถว · ${preview.fetched_at}`;
      source.querySelector('[data-source-state]').textContent = 'พร้อม';
      stockLoader.dataset.invcReady = '1';
      if (stockLoader.querySelector('[data-source-jhcis]').classList.contains('loaded')) {
        stockLoader.querySelector('[data-process-button]').disabled = false;
        stockLoader.querySelector('[data-draft-state]').textContent = 'พร้อมเทียบ';
      }
      invcPreview.close();
    } catch (error) {
      status.textContent = error.message;
      confirm.disabled = false;
    } finally {
      trigger.disabled = false;
    }
  });
}

const previewDialog = document.getElementById('jhcis-preview-dialog');
if (stockLoader && previewDialog) {
  const csrf = stockLoader.dataset.csrf;
  const loading = previewDialog.querySelector('[data-preview-loading]');
  const content = previewDialog.querySelector('[data-preview-content]');
  const summary = previewDialog.querySelector('[data-preview-summary]');
  const tbody = previewDialog.querySelector('[data-preview-rows]');
  const useButton = previewDialog.querySelector('[data-use-preview]');
  let previewToken = '';
  let previewData = null;

  const formatNumber = (value) => new Intl.NumberFormat('th-TH', { maximumFractionDigits: 4 }).format(Number(value || 0));
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[char]));

  document.querySelector('[data-fetch-jhcis]')?.addEventListener('click', async () => {
    previewDialog.showModal();
    loading.hidden = false;
    loading.textContent = 'กำลังอ่านข้อมูลจาก JHCISDB…';
    content.hidden = true;
    summary.hidden = true;
    previewDialog.querySelector('[data-preview-meta]').textContent = 'รายการคงคลังที่ดึงได้';
    try {
      const response = await fetch('api/jhcis-preview.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf } });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'ดึงข้อมูลไม่สำเร็จ');
      const data = result.data;
      previewData = data;
      previewToken = data.token;
      previewDialog.querySelector('[data-preview-count]').textContent = formatNumber(data.row_count);
      previewDialog.querySelector('[data-preview-total]').textContent = formatNumber(data.total_sum_qty);
      previewDialog.querySelector('[data-preview-sold-out]').textContent = formatNumber(data.sold_out_count);
      previewDialog.querySelector('[data-preview-meta]').textContent = `${data.source} · ดึงเมื่อ ${data.fetched_at}`;
      previewDialog.querySelector('[data-preview-note]').textContent = data.truncated
        ? 'แสดง 500 แถวแรก · เฉพาะล็อตที่มียอดคงเหลือ และรายการหมดคลังแสดงเพียง 1 แถว (ระบบใช้ข้อมูลทั้งหมดในการเทียบ)'
        : 'แสดงเฉพาะล็อตที่มียอดคงเหลือ · รายการหมดคลังแสดงเพียง 1 แถว';
      tbody.innerHTML = data.rows.map((row) => {
        const soldOut = row.stock_status === 'sold_out';
        const lot = soldOut
          ? '<span class="sold-out-copy">ไม่มีล็อตคงเหลือ</span>'
          : `<b>${escapeHtml(row.lot_no || '-')}</b><small>${escapeHtml(row.date_expire || 'ไม่ระบุวันหมดอายุ')}</small>`;
        return `<tr class="${soldOut ? 'sold-out-row' : ''}"><td>${escapeHtml(row.drug_type)}</td><td><code>${escapeHtml(row.drugcode)}</code></td><td>${escapeHtml(row.drug_name)}</td><td class="lot-cell">${lot}</td><td class="number">${formatNumber(row.qty1)}</td><td class="number">${formatNumber(row.packing)}</td><td class="number"><b>${formatNumber(row.sum_qty)}</b></td><td><span class="stock-badge ${soldOut ? 'sold-out' : 'in-stock'}">${soldOut ? 'หมดคลัง (Sold out)' : 'มีสินค้า'}</span></td></tr>`;
      }).join('');
      loading.hidden = true;
      summary.hidden = false;
      content.hidden = false;
    } catch (error) {
      loading.textContent = `${error.message} — กรุณาตรวจสอบที่หน้า Settings`;
    }
  });

  previewDialog.querySelector('[data-preview-search]')?.addEventListener('input', (event) => {
    const needle = event.target.value.trim().toLocaleLowerCase('th');
    tbody.querySelectorAll('tr').forEach((row) => { row.hidden = !row.textContent.toLocaleLowerCase('th').includes(needle); });
  });

  useButton?.addEventListener('click', async () => {
    useButton.disabled = true;
    useButton.textContent = 'กำลังบันทึก…';
    try {
      const response = await fetch('api/use-jhcis-preview.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ token: previewToken }),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'บันทึกข้อมูลไม่สำเร็จ');
      const source = stockLoader.querySelector('[data-source-jhcis]');
      source?.classList.add('loaded');
      const detail = source?.querySelector('[data-source-detail]');
      const state = source?.querySelector('[data-source-state]');
      if (detail) detail.textContent = `${previewData?.source || 'JHCISDB'} · ${formatNumber(result.count)} แถว`;
      if (state) state.textContent = 'พร้อม';
      if (stockLoader.dataset.invcReady === '1') {
        const processButton = stockLoader.querySelector('[data-process-button]');
        if (processButton) processButton.disabled = false;
        const draftState = stockLoader.querySelector('[data-draft-state]');
        if (draftState) draftState.textContent = 'พร้อมเทียบ';
      }
      previewDialog.close();
      useButton.disabled = false;
      useButton.textContent = 'ใช้ข้อมูลชุดนี้สำหรับเทียบคงคลัง';
    } catch (error) {
      alert(error.message);
      useButton.disabled = false;
      useButton.textContent = 'ใช้ข้อมูลชุดนี้สำหรับเทียบคงคลัง';
    }
  });

  previewDialog.querySelectorAll('[data-close-preview]').forEach((button) => button.addEventListener('click', () => previewDialog.close()));
}
