/**
 * Finans v2 — öğrenci kartı peşinat + taksit planı düzenleyicisi (Aşama 5a)
 * Taslak yalnızca tarayıcıda tutulur; «Kesinleştir» tam planı sunucuya gönderir (toplam = anlaşılan fiyat).
 * Hesap kuralları core/FinanceV2.php ile aynıdır: tam lira, lira farkı son satıra, sabit satırlar korunur.
 */
(function () {
  'use strict';
  var dataEl = document.getElementById('finPlanData');
  var editor = document.getElementById('finEditor');
  if (!dataEl || !editor) return;

  var cfg;
  try { cfg = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }

  var agreed  = parseInt(cfg.agreed, 10) || 0;
  var maxRows = parseInt(cfg.maxRows, 10) || 48;
  var rows    = [];
  var uid     = 0;

  var $ = function (id) { return document.getElementById(id); };
  var tbody   = $('finRows');
  var balance = $('finBalance');
  var saveBtn = $('finSave');
  var view    = $('finPlanView');
  var build   = $('finBuildPanel');

  // ── Hesap yardımcıları (FinanceV2 ile aynı) ─────────────────────
  function parseLira(v) {
    var s = String(v == null ? '' : v).replace(/[₺\s]|TL/gi, '');
    if (s === '') return 0;
    if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) s = s.replace(/\./g, '').replace(',', '.');
    else if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) s = s.replace(/,/g, '');
    else s = s.replace(',', '.');
    var n = parseFloat(s);
    return isFinite(n) && n > 0 ? Math.round(n) : 0;
  }
  function money(n) { return (Math.round(n) || 0).toLocaleString('tr-TR') + ' ₺'; }
  function splitEven(total, count) {
    if (count <= 0) return [];
    var base = Math.floor(total / count), out = [];
    for (var i = 0; i < count; i++) out.push(base);
    out[count - 1] += total - base * count;
    return out;
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function validDate(s) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(s || '')) return null;
    var p = s.split('-'), d = new Date(+p[0], +p[1] - 1, +p[2]);
    return (d.getFullYear() === +p[0] && d.getMonth() === +p[1] - 1 && d.getDate() === +p[2]) ? s : null;
  }
  function dueDate(first, offset, day) {
    var p = first.split('-'), y = +p[0], m = +p[1] - 1, d0 = +p[2];
    if (offset <= 0) return first;
    var dd = (day >= 1 && day <= 31) ? day : d0;
    var t = new Date(y, m + offset, 1);
    var last = new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate();
    return t.getFullYear() + '-' + pad(t.getMonth() + 1) + '-' + pad(Math.min(dd, last));
  }
  function addMonth(s) {
    var v = validDate(s) || cfg.today;
    return dueDate(v, 1, +v.split('-')[2]);
  }
  function sortRows() {
    rows.forEach(function (r, i) { r._i = i; });
    rows.sort(function (a, b) {
      var ka = a.kind === 'pesinat' ? 0 : 1, kb = b.kind === 'pesinat' ? 0 : 1;
      if (ka !== kb) return ka - kb;
      if (a.due_date !== b.due_date) return a.due_date < b.due_date ? -1 : 1;
      return a._i - b._i;
    });
  }
  function recalc() {
    var pinned = 0, free = [];
    rows.forEach(function (r, i) { if (r.pinned) pinned += r.amount; else free.push(i); });
    var rest = agreed - pinned;
    if (!free.length) return rest === 0;
    if (rest < 0) return false;
    splitEven(rest, free.length).forEach(function (amt, k) { rows[free[k]].amount = amt; });
    return true;
  }
  function row(o) {
    return { key: ++uid, id: o.id || 0, kind: o.kind === 'pesinat' ? 'pesinat' : 'taksit',
             due_date: o.due_date, amount: parseInt(o.amount, 10) || 0, pinned: !!o.pinned, paid: +o.paid || 0 };
  }
  function toast(msg, type) {
    if (typeof window.showToast === 'function') window.showToast(msg, type || 'info');
    else alert(msg);
  }

  // ── Çizim ───────────────────────────────────────────────────────
  var pinSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
  var delSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>';

  function render() {
    var n = 0, html = '';
    rows.forEach(function (r) {
      var label = r.kind === 'pesinat' ? 'Peşinat' : (++n) + '. Taksit';
      var paid  = r.paid > 0 ? '<span class="fin-paid">Ödenen: ' + money(r.paid) + '</span>' : '';
      html += '<tr data-key="' + r.key + '">'
        + '<td class="fw-600 nowrap">' + label + '</td>'
        + '<td><input type="date" class="form-control fin-date" value="' + r.due_date + '" aria-label="' + label + ' vadesi"></td>'
        + '<td class="text-right"><input type="text" inputmode="numeric" class="form-control fin-amt" value="' + (r.amount ? r.amount.toLocaleString('tr-TR') : '') + '" aria-label="' + label + ' tutarı">' + paid + '</td>'
        + '<td class="text-center"><button type="button" class="fin-pin' + (r.pinned ? ' on' : '') + '" aria-pressed="' + (r.pinned ? 'true' : 'false') + '" title="' + (r.pinned ? 'Sabit: Tekrar hesapla bu satırı değiştirmez' : 'Sabitle') + '">' + pinSvg + '</button></td>'
        + '<td class="text-center"><button type="button" class="fin-del" title="' + (r.paid > 0 ? 'Ödeme alınmış satır silinemez' : 'Satırı sil') + '"' + (r.paid > 0 ? ' disabled' : '') + '>' + delSvg + '</button></td>'
        + '</tr>';
    });
    tbody.innerHTML = html || '<tr><td colspan="5" class="text-muted">Satır yok. «Satır ekle» ile başlayın.</td></tr>';
    $('finAddDown').hidden = rows.some(function (r) { return r.kind === 'pesinat'; });
    updateBalance();
  }

  function problems() {
    if (!rows.length) return 'Plan en az bir satır içermeli.';
    if (rows.length > maxRows) return 'Bir planda en çok ' + maxRows + ' satır olabilir.';
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      if (!validDate(r.due_date)) return 'Bir satırın vade tarihi eksik.';
      if (r.amount <= 0) return 'Her satırın tutarı sıfırdan büyük olmalı.';
      if (r.paid > 0 && r.amount < Math.ceil(r.paid - 0.001)) return 'Ödeme alınmış satırın tutarı ödenen miktarın altına inemez.';
    }
    return '';
  }

  function updateBalance() {
    var total = rows.reduce(function (s, r) { return s + r.amount; }, 0);
    var diff = agreed - total, msg = problems();
    var ok = diff === 0 && !msg;
    var text = 'Toplam ' + money(total) + ' / Anlaşılan ' + money(agreed);
    if (diff === 0) text += ' ✓';
    else text += diff > 0 ? ' · ' + money(diff) + ' eksik' : ' · ' + money(-diff) + ' fazla';
    if (msg && diff === 0) text += ' · ' + msg;
    balance.textContent = text;
    balance.className = 'fin-balance ' + (ok ? 'ok' : 'bad');
    saveBtn.disabled = !ok;
  }

  function find(tr) {
    var key = +tr.getAttribute('data-key');
    for (var i = 0; i < rows.length; i++) if (rows[i].key === key) return rows[i];
    return null;
  }

  // ── Olaylar ─────────────────────────────────────────────────────
  tbody.addEventListener('input', function (e) {
    var tr = e.target.closest('tr'); var r = tr && find(tr); if (!r) return;
    if (e.target.classList.contains('fin-amt')) {
      r.amount = parseLira(e.target.value);
      if (!r.pinned) {
        r.pinned = true;
        var pin = tr.querySelector('.fin-pin');
        if (pin) { pin.classList.add('on'); pin.setAttribute('aria-pressed', 'true'); }
      }
      updateBalance();
    }
  });
  tbody.addEventListener('change', function (e) {
    var tr = e.target.closest('tr'); var r = tr && find(tr); if (!r) return;
    if (e.target.classList.contains('fin-date')) {
      r.due_date = validDate(e.target.value) || r.due_date;
      sortRows(); render();
    } else if (e.target.classList.contains('fin-amt')) {
      e.target.value = r.amount ? r.amount.toLocaleString('tr-TR') : '';
    }
  });
  tbody.addEventListener('click', function (e) {
    var btn = e.target.closest('button'); if (!btn) return;
    var tr = btn.closest('tr'); var r = tr && find(tr); if (!r) return;
    if (btn.classList.contains('fin-pin')) {
      r.pinned = !r.pinned; render();
    } else if (btn.classList.contains('fin-del')) {
      if (r.paid > 0) return;
      rows = rows.filter(function (x) { return x !== r; });
      recalc(); render();
    }
  });

  $('finAddRow').addEventListener('click', function () {
    if (rows.length >= maxRows) { toast('Bir planda en çok ' + maxRows + ' satır olabilir.', 'error'); return; }
    var last = rows.length ? rows[rows.length - 1].due_date : cfg.today;
    rows.push(row({ kind: 'taksit', due_date: rows.length ? addMonth(last) : cfg.today, amount: 0 }));
    if (!recalc()) toast('Kalan tutar yok: yeni satıra tutar yazın ya da bir satırın sabitini kaldırın.', 'info');
    render();
  });
  $('finAddDown').addEventListener('click', function () {
    if (rows.some(function (r) { return r.kind === 'pesinat'; })) return;
    if (rows.length >= maxRows) { toast('Bir planda en çok ' + maxRows + ' satır olabilir.', 'error'); return; }
    rows.unshift(row({ kind: 'pesinat', due_date: cfg.today, amount: 0, pinned: true }));
    render();
    var first = tbody.querySelector('.fin-amt'); if (first) first.focus();
  });
  $('finRecalc').addEventListener('click', function () {
    if (!rows.some(function (r) { return !r.pinned; })) { toast('Sabit olmayan satır yok. Bir satırın kilidini açın.', 'error'); return; }
    if (!recalc()) { toast('Sabit satırların toplamı anlaşılan fiyatı aşıyor.', 'error'); return; }
    render();
  });
  $('finCancel').addEventListener('click', function () {
    editor.hidden = true;
    if (view) view.hidden = false;
    if (build) build.hidden = false;
    rows = [];
  });

  var buildBtn = $('finBuildBtn');
  if (buildBtn) {
    buildBtn.addEventListener('click', function () {
      var down  = parseLira($('finDown').value);
      var dDate = validDate($('finDownDate').value) || cfg.today;
      var count = parseInt($('finCount').value, 10) || 0;
      var first = validDate($('finFirst').value) || cfg.today;
      var day   = parseInt($('finDay').value, 10) || 0;
      if (down > agreed) { toast('Peşinat anlaşılan fiyattan büyük olamaz.', 'error'); return; }
      if (count < 0 || count + (down > 0 ? 1 : 0) > maxRows) { toast('Taksit sayısı en çok ' + (maxRows - 1) + ' olabilir.', 'error'); return; }
      if (count === 0 && down !== agreed) { toast('Taksit sayısı girin (peşinat tüm tutarı karşılamıyorsa).', 'error'); return; }
      rows = [];
      if (down > 0) rows.push(row({ kind: 'pesinat', due_date: dDate, amount: down, pinned: true }));
      splitEven(agreed - down, count).forEach(function (amt, i) {
        rows.push(row({ kind: 'taksit', due_date: dueDate(first, i, day), amount: amt }));
      });
      editor.hidden = false;
      render();
      if (editor.scrollIntoView) editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  var editBtn = $('finEditBtn');
  if (editBtn) {
    editBtn.addEventListener('click', function () {
      rows = (cfg.rows || []).map(row);
      editor.hidden = false;
      if (view) view.hidden = true;
      render();
    });
  }

  saveBtn.addEventListener('click', function () {
    if (saveBtn.disabled) return;
    if (!cfg.isFinal && !confirm('Plan kesinleştirilecek. Kesinleştikten sonra satırlar yalnızca «Taksitleri düzenle» yetkisiyle değiştirilebilir. Devam edilsin mi?')) return;
    saveBtn.disabled = true;
    var fd = new FormData();
    var tokenEl = document.querySelector('meta[name="csrf-token"]');
    fd.append('_csrf_token', tokenEl ? tokenEl.content : '');
    fd.append('rows', JSON.stringify(rows.map(function (r) {
      return { id: r.id, kind: r.kind, due_date: r.due_date, amount: r.amount, pinned: r.pinned };
    })));
    fetch(cfg.saveUrl, {
      method: 'POST', body: fd, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
      .then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (d) { return { status: res.status, d: d }; });
      })
      .then(function (o) {
        if (o.d && o.d.success && o.d.redirect) { window.location.href = o.d.redirect; return; }
        var msg = (o.d && (o.d.message || o.d.error)) || (o.status === 423 ? 'Panel kilitli; PIN ile açıp tekrar deneyin.' : 'Plan kaydedilemedi.');
        toast(msg, 'error');
        updateBalance();
      })
      .catch(function () { toast('Bağlantı hatası; plan kaydedilemedi.', 'error'); updateBalance(); });
  });

  // Kesinleşmemiş ama satırı olan plan (ör. eski taslak) doğrudan düzenleyicide açılır
  if (!cfg.isFinal && (cfg.rows || []).length) {
    rows = cfg.rows.map(row);
    editor.hidden = false;
    render();
  }
})();
