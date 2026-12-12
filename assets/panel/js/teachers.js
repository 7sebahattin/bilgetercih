/**
 * Öğretmenler ekranı (v23) — toplu ekleme tablosu ve branş düzenleme penceresi.
 */
(function () {
  'use strict';

  // ── Branş seçici: özet satırını seçimlere göre güncelle ──────────
  function refreshSummary(picker) {
    const summary = picker.querySelector('summary');
    if (!summary) return;
    const names = Array.from(picker.querySelectorAll('input[type="checkbox"]:checked'))
      .map(cb => cb.parentElement.textContent.trim());
    summary.textContent = names.length ? names.join(', ') : (summary.dataset.empty || 'Branş seçin');
  }

  document.addEventListener('change', e => {
    const picker = e.target.closest('.branch-pick');
    if (picker) refreshSummary(picker);
  });

  // Dışarı tıklanınca açık seçicileri kapat
  document.addEventListener('click', e => {
    document.querySelectorAll('details.branch-pick[open]').forEach(d => {
      if (!d.contains(e.target)) d.open = false;
    });
  });

  // ── Toplu ekleme tablosu: satır ekle / sil ──────────────────────
  const tbody = document.getElementById('bulkRows');
  const tpl = document.getElementById('bulkRowTpl');

  function renumber() {
    if (!tbody) return;
    Array.from(tbody.querySelectorAll('[data-row-no]')).forEach((td, i) => { td.textContent = String(i + 1); });
  }

  function addRow() {
    if (!tbody || !tpl) return;
    if (tbody.rows.length >= 200) return;
    const next = parseInt(tbody.dataset.next || '0', 10) || 0;
    tbody.dataset.next = String(next + 1);
    const html = tpl.innerHTML.replace(/__i__/g, String(next));
    const holder = document.createElement('tbody');
    holder.innerHTML = html.trim();
    const row = holder.firstElementChild;
    tbody.appendChild(row);
    renumber();
    const first = row.querySelector('input[type="text"]');
    if (first) first.focus();
  }

  document.addEventListener('click', e => {
    if (e.target.closest('[data-row-add]')) {
      e.preventDefault();
      addRow();
      return;
    }
    const rm = e.target.closest('[data-row-remove]');
    if (rm && tbody && tbody.contains(rm)) {
      e.preventDefault();
      const tr = rm.closest('tr');
      if (tbody.rows.length > 1) {
        tr.remove();
      } else {
        tr.querySelectorAll('input[type="text"], input[type="tel"]').forEach(i => { i.value = ''; });
        tr.querySelectorAll('input[type="checkbox"]').forEach(cb => { cb.checked = false; });
        const p = tr.querySelector('.branch-pick');
        if (p) refreshSummary(p);
        const errs = tr.querySelector('.bulk-errors');
        if (errs) errs.remove();
        tr.classList.remove('bulk-row-error');
      }
      renumber();
    }
  });

  // Excel'den yapıştırma: ilk ad hücresine çok satırlı metin yapıştırılırsa satırlara dağıt
  if (tbody) {
    tbody.addEventListener('paste', e => {
      const input = e.target;
      if (!input.matches('input[name^="name["]')) return;
      const text = (e.clipboardData || window.clipboardData).getData('text');
      if (!text || text.indexOf('\n') === -1) return;
      e.preventDefault();
      const lines = text.replace(/\r/g, '').split('\n').filter(l => l.trim() !== '');
      let tr = input.closest('tr');
      lines.forEach((line, idx) => {
        if (idx > 0) {
          let nextTr = tr.nextElementSibling;
          if (!nextTr) { addRow(); nextTr = tbody.lastElementChild; }
          tr = nextTr;
        }
        const cells = line.split('\t');
        const n = tr.querySelector('input[name^="name["]');
        const p = tr.querySelector('input[name^="phone["]');
        if (n) n.value = (cells[0] || '').trim();
        if (p && cells[1] !== undefined) p.value = cells[1].trim();
      });
    });
  }

  // ── Branş düzenle penceresi ─────────────────────────────────────
  const modal = document.getElementById('branchModal');
  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-branch-edit]');
    if (!btn || !modal) return;
    e.preventDefault();
    const form = modal.querySelector('[data-branch-form]');
    form.action = form.dataset.actionBase + encodeURIComponent(btn.dataset.branchEdit) + '/brans';
    modal.querySelector('[data-branch-title]').textContent = btn.dataset.branchName || '';
    let ids = [];
    try { ids = JSON.parse(btn.dataset.branchIds || '[]').map(String); } catch (err) { ids = []; }
    form.querySelectorAll('input[name="branches[]"]').forEach(cb => { cb.checked = ids.indexOf(cb.value) !== -1; });
    if (window.btModal) window.btModal.open(modal);
  });
})();
