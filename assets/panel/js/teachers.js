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
        if (p && cells[1] !== undefined) p.value = window.btPhone ? window.btPhone.format(cells[1].trim()) : cells[1].trim();
      });
    });
  }

  // ── Öğretmen düzenle penceresi (v32) ─────────────────────────────
  const editModal = document.getElementById('teacherEditModal');
  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-teacher-edit]');
    if (!btn || !editModal) return;
    e.preventDefault();
    let d = {};
    try { d = JSON.parse(btn.dataset.teacherEdit || '{}'); } catch (err) { d = {}; }
    const form = editModal.querySelector('[data-teacher-form]');
    form.action = form.dataset.actionBase + encodeURIComponent(String(d.id || '')) + '/duzenle';
    form.querySelector('[name="name"]').value = d.name || '';
    form.querySelector('[name="phone"]').value = d.phone || '';
    form.querySelector('[name="phone_username"]').checked = !!d.phoneUser;
    form.querySelector('[name="status"]').value = d.status === 'passive' ? 'passive' : 'active';
    editModal.querySelector('[data-te-username]').textContent = d.username || '';
    const ids = (Array.isArray(d.branches) ? d.branches : []).map(String);
    form.querySelectorAll('input[name="branches[]"]').forEach(cb => { cb.checked = ids.indexOf(cb.value) !== -1; });
    if (window.btModal) window.btModal.open(editModal);
  });

  // En az bir branş seçili olmalı (liste varsa)
  if (editModal) {
    editModal.querySelector('[data-teacher-form]').addEventListener('submit', e => {
      const boxes = editModal.querySelectorAll('input[name="branches[]"]');
      if (boxes.length && !Array.from(boxes).some(cb => cb.checked)) {
        e.preventDefault();
        alert('En az bir branş seçin.');
      }
    });
  }
})();
