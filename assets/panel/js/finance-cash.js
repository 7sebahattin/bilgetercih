/**
 * Kasa, Borçlular, Tahsilatlar (Finans v2, Aşama 5c)
 * - Serbest metin alanları Türkçe BÜYÜK HARF (i→İ), imleç yeri korunur
 * - Günü kapat: sayılan tutara göre farkı anında gösterir, fark varsa açıklamayı zorunlu yapar
 * - Çift gönderim koruması
 */
(function () {
  'use strict';

  document.addEventListener('input', (ev) => {
    const el = ev.target;
    if (!el || !el.matches || !el.matches('input[data-upper], textarea[data-upper]')) return;
    const up = el.value.toLocaleUpperCase('tr-TR');
    if (up === el.value) return;
    const pos = el.selectionStart;
    el.value = up;
    if (pos != null) { try { el.setSelectionRange(pos, pos); } catch (e) { /* yoksay */ } }
  });

  const fmt = (n) => Number(n || 0).toLocaleString('tr-TR', { maximumFractionDigits: 2 }) + ' ₺';
  const parseLira = (v) => {
    // Tutar kutuları «10.000,00» biçimindedir (money-input.js); tam liraya yuvarlanır.
    const t = String(v == null ? '' : v).trim();
    if (!/\d/.test(t)) return NaN;
    const n = window.btMoney ? window.btMoney.parse(t) : parseFloat(t.replace(/\./g, '').replace(',', '.'));
    return Number.isFinite(n) ? Math.round(n) : NaN;
  };

  const form = document.getElementById('kasaCloseForm');
  if (form) {
    const note = document.getElementById('kasaCloseNote');
    const update = () => {
      let any = false;
      form.querySelectorAll('tr[data-expected]').forEach((tr) => {
        const exp = parseFloat(tr.dataset.expected || '0');
        const inp = tr.querySelector('.kasa-count');
        const cell = tr.querySelector('.kasa-diff');
        const raw = inp ? inp.value.trim() : '';
        const val = raw === '' ? exp : parseLira(raw);
        if (!cell) return;
        if (Number.isNaN(val)) { cell.textContent = '?'; cell.className = 'text-right kasa-diff bad'; return; }
        const d = Math.round((val - exp) * 100) / 100;
        if (Math.abs(d) < 0.005) { cell.textContent = '—'; cell.className = 'text-right kasa-diff'; return; }
        any = true;
        cell.textContent = (d > 0 ? '+' : '−') + fmt(Math.abs(d));
        cell.className = 'text-right kasa-diff ' + (d > 0 ? 'plus' : 'minus');
      });
      if (note) note.required = any;
    };
    form.addEventListener('input', update);
    update();
  }

  const hoForm = document.getElementById('kasaHandoverForm');
  if (hoForm) {
    const exp  = parseFloat(hoForm.dataset.expected || '0');
    const rec  = document.getElementById('kasaHoReceived');
    const note = document.getElementById('kasaHoNote');
    const box  = document.getElementById('kasaHoDiffBox');
    const updateHo = () => {
      const val = rec ? parseLira(rec.value) : NaN;
      if (Number.isNaN(val)) {
        if (box) box.textContent = '';
        if (note) note.required = false;
        return;
      }
      const d = Math.round((exp - val) * 100) / 100;
      if (Math.abs(d) < 0.005) {
        if (box) box.textContent = '';
        if (note) note.required = false;
        return;
      }
      if (box) {
        box.textContent = 'Devir farkı: ' + fmt(Math.abs(d)) + (d > 0 ? ' eksik (açıklama zorunlu)' : ' fazla (açıklama zorunlu)');
      }
      if (note) note.required = true;
    };
    hoForm.addEventListener('input', updateHo);
    updateHo();
  }

  document.querySelectorAll('form[method="POST"]').forEach((f) => {
    f.addEventListener('submit', (ev) => {
      if (f.dataset.sent === '1') { ev.preventDefault(); return; }
      f.dataset.sent = '1';
      f.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = true; });
      setTimeout(() => { f.dataset.sent = ''; f.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = false; }); }, 8000);
    });
  });
})();
