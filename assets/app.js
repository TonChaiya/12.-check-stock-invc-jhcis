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

const unmappedForm = document.querySelector('[data-unmapped-form]');
if (unmappedForm) {
  const drugSelect = unmappedForm.querySelector('[data-unmapped-drug]');
  const nameInput = unmappedForm.querySelector('[data-unmapped-name]');
  drugSelect?.addEventListener('input', () => {
    const option = document.querySelector(`#unmapped-jhcis-codes option[value="${CSS.escape(drugSelect.value)}"]`);
    if (nameInput && option?.dataset.name) nameInput.value = option.dataset.name;
  });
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
