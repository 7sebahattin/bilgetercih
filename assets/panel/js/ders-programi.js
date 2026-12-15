/* ================================================================
   Ders Programı — menü ve pencereler (1. aşama)
   Veri: #dpBoot (sayfaya gömülü) → her değişiklik /panel/ders-programi/islem
   ucuna gider, sunucu güncel veriyi döndürür, açık pencereler yeniden çizilir.
   Kısayollar (pencere açıkken): F4 Kaydet · F7 Programdan çıkar · Enter Düzelt ·
   F5 Önceki şubeden kopyala · Esc Kapat · Ctrl+Z Geri al · Ctrl+Y Yinele
   ================================================================ */
(function () {
  'use strict';

  const app = document.getElementById('dpApp');
  const bootEl = document.getElementById('dpBoot');
  if (!app || !bootEl) return;

  const BASE = app.dataset.base || '';
  let S = JSON.parse(bootEl.textContent || '{}');
  const CAN = !!(S.can && S.can.update);

  const WIN = {
    ayarlar: 'dpWinAyarlar',
    dersler: 'dpWinDersler',
    siniflar: 'dpWinSiniflar',
    ogretmenler: 'dpWinOgretmenler',
    'gunluk-ders-sayilari': 'dpWinGunluk',
    saatler: 'dpWinSaatler',
    gecmis: 'dpWinGecmis',
  };

  /** Pencere başına ekran durumu (seçili satır, form kirli mi…). */
  const ui = {
    ayarlar: { dirty: false },
    dersler: { sel: null, removed: false, dirty: false, codeTouched: false },
    siniflar: { sel: null, removed: false, dirty: false },
    ogretmenler: { sel: null, removed: false, dirty: false, shortTouched: false, filter: '' },
    'gunluk-ders-sayilari': { sel: null, dirty: false, prev: null },
    saatler: { dirty: false },
    gecmis: { dirty: false },
  };
  const stack = []; // açık pencereler (en üstteki sonda)
  let busy = false;

  // ── Yardımcılar ───────────────────────────────────────────────
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const toast = (msg, type = 'info') => {
    if (typeof window.showToast === 'function') window.showToast(esc(msg), type, type === 'error' ? 6000 : 3500);
  };
  const up = (s) => (typeof window.btTrUpper === 'function' ? window.btTrUpper(String(s)) : String(s).replace(/i/g, 'İ').replace(/ı/g, 'I').toUpperCase());
  const keyOf = (s) => String(s ?? '').trim().replace(/\s+/g, ' ').replace(/I/g, 'ı').replace(/İ/g, 'i').toLocaleLowerCase('tr-TR');
  const mobile = () => window.matchMedia('(max-width: 899px)').matches;
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const winEl = (name) => document.getElementById(WIN[name]);
  const body = (name) => winEl(name)?.querySelector('[data-dp-body]');
  const top = () => stack[stack.length - 1] || null;
  const dis = CAN ? '' : ' disabled';
  const icon = (paths, size = 16) => `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
  const I = {
    up: '<polyline points="18 15 12 9 6 15"/>',
    down: '<polyline points="6 9 12 15 18 9"/>',
    plus: '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
    save: '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
    out: '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/>',
    back: '<polyline points="1 4 1 10 7 10"/><path d="M3.5 15a9 9 0 1 0 2.1-9.4L1 10"/>',
    copy: '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    clock: '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',
  };
  const kbd = (k) => `<kbd class="dp-kbd">${esc(k)}</kbd>`;

  const settings = () => S.settings || { day_count: 6, period_count: 14, short_len: 6, assign_mode: 'ders', lesson_minutes: 40 };
  const dayName = (no) => (S.days || []).find((d) => d.no === no) || { long: String(no), short: String(no) };

  /** Bir şubenin gün aralığı: satır yoksa gün tam açık. */
  function classRange(cid, day) {
    const pc = settings().period_count;
    const r = (S.class_days && S.class_days[cid] && S.class_days[cid][day]) || null;
    if (!r) return [1, pc];
    return [Math.min(r[0], pc), Math.min(r[1], pc)];
  }
  function classArea(cid) {
    let n = 0;
    for (let d = 1; d <= settings().day_count; d++) {
      const [f, l] = classRange(cid, d);
      if (f > 0 && l >= f) n += l - f + 1;
    }
    return n;
  }

  /** Ders kısa adı önerisi (sunucudaki DersProgrami::suggestShort ile aynı). */
  function suggestShort(name, teacher) {
    const n = up(String(name).trim().replace(/\s+/g, ' '));
    if (!n) return '';
    const len = Math.max(2, Math.min(12, settings().short_len));
    const base = teacher ? n.split(' ').pop() : n.replace(/[^\p{L}\p{N}]/gu, '');
    return Array.from(base).slice(0, len).join('');
  }

  function normTime(raw) {
    const s = String(raw || '').trim().replace(/[.,]/g, ':');
    if (!s) return '';
    let h, m;
    let mt = s.match(/^(\d{1,2}):(\d{2})$/);
    if (mt) { h = +mt[1]; m = +mt[2]; }
    else if ((mt = s.match(/^(\d{3,4})$/))) { h = +mt[1].slice(0, -2); m = +mt[1].slice(-2); }
    else if ((mt = s.match(/^(\d{1,2})$/))) { h = +mt[1]; m = 0; }
    else return null;
    if (h > 23 || m > 59) return null;
    return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
  }
  const minutes = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };
  const addMin = (t, n) => { const v = (minutes(t) + n + 1440) % 1440; return String(Math.floor(v / 60)).padStart(2, '0') + ':' + String(v % 60).padStart(2, '0'); };

  // ── Sunucu ────────────────────────────────────────────────────
  function appendFields(fd, obj, prefix) {
    Object.entries(obj || {}).forEach(([k, v]) => {
      const name = prefix ? `${prefix}[${k}]` : k;
      if (Array.isArray(v)) v.forEach((x) => fd.append(name + '[]', x));
      else if (v !== null && typeof v === 'object') appendFields(fd, v, name);
      else fd.append(name, v ?? '');
    });
  }

  async function post(op, fields = {}) {
    if (busy) return null;
    busy = true;
    app.classList.add('dp-busy');
    document.querySelectorAll('.dp-win').forEach((w) => w.classList.add('dp-busy'));
    const fd = new FormData();
    fd.append('_csrf_token', csrf());
    fd.append('op', op);
    fd.append('rev', String(S.rev ?? ''));
    appendFields(fd, fields);
    let res = null;
    let j = null;
    try {
      res = await fetch(BASE + '/panel/ders-programi/islem', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() },
      });
      j = await res.json();
    } catch (e) {
      j = { success: false, error: res && res.status === 423 ? 'Ekran kilitli; PIN girip tekrar deneyin.' : 'Sunucuya ulaşılamadı; değişiklik kaydedilmedi.' };
    } finally {
      busy = false;
      app.classList.remove('dp-busy');
      document.querySelectorAll('.dp-win').forEach((w) => w.classList.remove('dp-busy'));
    }
    if (j && j.data) {
      if (res && res.status === 409) Object.keys(ui).forEach((k) => { ui[k].dirty = false; });
      setData(j.data);
    }
    if (!j || !j.success) {
      toast((j && j.error) || 'İşlem yapılamadı.', 'error');
      if (j && j.field) markField(j.field);
      return null;
    }
    toast(j.message || 'Kaydedildi.', 'success');
    return j;
  }

  function setData(d) {
    const can = S.can;
    S = Object.assign({}, S, d, { can });
    refreshTools();
    stack.forEach((name) => render(name, true));
  }

  function markField(field) {
    const w = winEl(top());
    if (!w) return;
    const el = w.querySelector(`[name="${CSS.escape(field)}"], [data-field="${CSS.escape(field)}"]`);
    if (!el) return;
    el.classList.add('dp-invalid');
    if (el.focus) el.focus();
    setTimeout(() => el.classList.remove('dp-invalid'), 2500);
  }

  // ── Üst araçlar, «şu an çalışıyor» bandı ──────────────────────
  function refreshTools() {
    const h = S.history || [];
    const canUndo = CAN && h.some((x) => !x.undone);
    const canRedo = CAN && h.some((x) => x.undone);
    app.querySelector('[data-dp-action="geri_al"]')?.toggleAttribute('disabled', !canUndo);
    app.querySelector('[data-dp-action="yinele"]')?.toggleAttribute('disabled', !canRedo);
    document.querySelectorAll('[data-dp-hist="geri_al"]').forEach((b) => b.toggleAttribute('disabled', !canUndo));
    document.querySelectorAll('[data-dp-hist="yinele"]').forEach((b) => b.toggleAttribute('disabled', !canRedo));
    const p = document.getElementById('dpPresence');
    if (p) {
      if (S.editor && S.editor.name) {
        p.hidden = false;
        p.innerHTML = icon('<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 12 0v1"/><circle cx="19" cy="8" r="2" fill="currentColor"/>', 18)
          + `<span><strong>${esc(S.editor.name)}</strong> şu an ders programında çalışıyor. Aynı anda değişiklik yaparsanız ekran yenilenip işleminizi tekrar yapmanız istenebilir.</span>`;
      } else {
        p.hidden = true;
        p.textContent = '';
      }
    }
  }

  async function undoRedo(op) {
    if (!CAN) return;
    if (stack.some((n) => ui[n].dirty) && !window.confirm('Kaydedilmemiş değişiklik var; geri al / yinele ile kaybolur. Devam edilsin mi?')) return;
    Object.keys(ui).forEach((k) => { ui[k].dirty = false; });
    await post(op);
  }

  // ── Pencere aç / kapat ────────────────────────────────────────
  function openWin(name) {
    if (!WIN[name]) return;
    if (mobile() && name !== 'gecmis') {
      toast('Bu pencere bilgisayarda açılır.', 'info');
      return;
    }
    if (!stack.includes(name)) stack.push(name);
    render(name, false);
    window.btModal.open(WIN[name]);
    setTimeout(() => focusFirst(name), 60);
  }

  function closeWin(name, force) {
    if (!name) return;
    if (!force && ui[name].dirty && !window.confirm('Kaydedilmemiş değişiklik var. Kaydetmeden kapatılsın mı?')) return;
    ui[name].dirty = false;
    const i = stack.indexOf(name);
    if (i >= 0) stack.splice(i, 1);
    window.btModal.close(WIN[name]);
    if (name === 'saatler' && stack.includes('gunluk-ders-sayilari')) render('gunluk-ders-sayilari', true);
  }

  function focusFirst(name) {
    const w = winEl(name);
    const el = w?.querySelector('[data-autofocus]:not([disabled])') || w?.querySelector('.dp-row.is-sel') || w?.querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled])');
    el?.focus();
  }

  function render(name, keepFocus) {
    const b = body(name);
    if (!b) return;
    const active = keepFocus ? document.activeElement : null;
    const activeName = active && b.contains(active) ? active.getAttribute('name') : null;
    ({
      ayarlar: renderAyarlar,
      dersler: renderDersler,
      siniflar: renderSiniflar,
      ogretmenler: renderOgretmenler,
      'gunluk-ders-sayilari': renderGunluk,
      saatler: renderSaatler,
      gecmis: renderGecmis,
    })[name](b);
    refreshTools();
    if (activeName) b.querySelector(`[name="${CSS.escape(activeName)}"]`)?.focus();
  }

  const footer = (left, right) => `<div class="modal-footer dp-win-foot"><div class="dp-foot-left">${left || ''}</div><div class="dp-foot-right">${right || ''}</div></div>`;
  const readOnlyNote = () => (CAN ? '' : '<div class="dp-ro-note">Bu pencereyi yalnız görüntüleyebilirsiniz; düzenleme yetkisi rollerden verilir.</div>');
  const field = (label, control, hint, wide) => `<label class="dp-field${wide ? ' dp-field-wide' : ''}"><span class="dp-field-label">${label}</span>${control}${hint ? `<span class="dp-field-hint">${hint}</span>` : ''}</label>`;
  const options = (from, to, sel, first) => (first ? `<option value="0"${sel === 0 ? ' selected' : ''}>${esc(first)}</option>` : '')
    + Array.from({ length: to - from + 1 }, (_, i) => from + i).map((n) => `<option value="${n}"${n === sel ? ' selected' : ''}>${n}</option>`).join('');

  /** Liste satırlarında seçim + klavye (yukarı/aşağı, Enter). */
  function bindList(b, name, onPick) {
    const rows = () => Array.from(b.querySelectorAll('.dp-row'));
    b.querySelectorAll('.dp-row').forEach((tr) => {
      tr.addEventListener('click', () => onPick(+tr.dataset.id, false));
      tr.addEventListener('dblclick', () => onPick(+tr.dataset.id, true));
      tr.addEventListener('keydown', (e) => {
        const list = rows();
        const i = list.indexOf(tr);
        if (e.key === 'ArrowDown' && list[i + 1]) { e.preventDefault(); onPick(+list[i + 1].dataset.id, false); }
        else if (e.key === 'ArrowUp' && list[i - 1]) { e.preventDefault(); onPick(+list[i - 1].dataset.id, false); }
        else if (e.key === 'Enter') { e.preventDefault(); onPick(+tr.dataset.id, true); }
      });
    });
  }

  /** Seçimi değiştirmeden önce kirli formu sorar. */
  function leaveForm(name) {
    if (!ui[name].dirty) return true;
    if (!window.confirm('Formda kaydedilmemiş değişiklik var. Kaydetmeden devam edilsin mi?')) return false;
    ui[name].dirty = false;
    return true;
  }

  function trackDirty(b, name, form) {
    form.addEventListener('input', () => { ui[name].dirty = true; });
    form.addEventListener('change', () => { ui[name].dirty = true; });
  }

  function selectRowFocus(b) {
    const tr = b.querySelector('.dp-row.is-sel');
    if (tr) { tr.focus({ preventScroll: true }); tr.scrollIntoView({ block: 'nearest' }); }
  }

  // ── Ayarlar ───────────────────────────────────────────────────
  function renderAyarlar(b) {
    const s = settings();
    b.innerHTML = `
      <form class="dp-form-shell" data-form>
        <div class="modal-body">
          ${readOnlyNote()}
          <div class="dp-fields dp-fields-2">
            ${field('Haftadaki gün sayısı', `<select class="form-control" name="day_count" data-autofocus${dis}>${options(1, 7, s.day_count)}</select>`)}
            ${field('Gündeki ders saati sayısı', `<select class="form-control" name="period_count"${dis}>${options(1, 18, s.period_count)}</select>`)}
            ${field('Kısa ad karakter sayısı', `<select class="form-control" name="short_len"${dis}>${options(2, 12, s.short_len)}</select>`, 'Ders ve öğretmen kısa adları en çok bu kadar karakter olur.', true)}
            ${field('Ders süresi (dakika)', `<input class="form-control dp-w-dur" type="number" name="lesson_minutes" min="20" max="90" step="1" inputmode="numeric" value="${esc(String(s.lesson_minutes || 40))}"${dis}>`, 'Kışın ya da ramazanda kısaltabilirsiniz (ör. 30). Değiştirince Günler ve Saatler\'deki bitiş saatleri yeni süreye göre yazılır; Geri al ile dönülür.', true)}
          </div>
          <fieldset class="dp-radio-group">
            <legend class="dp-field-label">Öğretmenlere ders atanması</legend>
            <label class="dp-radio"><input type="radio" name="assign_mode" value="ders"${s.assign_mode !== 'sinif' ? ' checked' : ''}${dis}> Derslere göre</label>
            <label class="dp-radio"><input type="radio" name="assign_mode" value="sinif"${s.assign_mode === 'sinif' ? ' checked' : ''}${dis}> Sınıflara göre</label>
          </fieldset>
          <dl class="dp-info">
            <div><dt>Kurum adı</dt><dd>${esc(S.institution || '')} <span class="dp-muted">(Sistem Ayarları'ndan gelir)</span></dd></div>
            <div><dt>Dönem</dt><dd>${esc((S.term && S.term.name) || '—')}</dd></div>
          </dl>
        </div>
        ${footer('', `<button type="button" class="btn btn-secondary" data-dp-close>Vazgeç</button>${CAN ? `<button type="submit" class="btn btn-primary">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}`)}
      </form>`;
    const form = b.querySelector('form');
    trackDirty(b, 'ayarlar', form);
    form.addEventListener('submit', (e) => { e.preventDefault(); saveAyarlar(); });
  }
  async function saveAyarlar() {
    if (!CAN) return;
    const f = body('ayarlar').querySelector('form');
    const j = await post('ayarlar', {
      day_count: f.day_count.value, period_count: f.period_count.value, short_len: f.short_len.value,
      lesson_minutes: f.lesson_minutes.value,
      assign_mode: f.querySelector('[name=assign_mode]:checked')?.value || 'ders',
    });
    if (j) { ui.ayarlar.dirty = false; closeWin('ayarlar', true); }
  }

  // ── Dersler ───────────────────────────────────────────────────
  function renderDersler(b) {
    const u = ui.dersler;
    const all = S.courses || [];
    const list = all.filter((c) => !c.removed || u.removed);
    if (u.sel !== null && !all.some((c) => c.id === u.sel)) u.sel = null;
    const cur = all.find((c) => c.id === u.sel) || null;
    const total = all.filter((c) => !c.removed).reduce((a, c) => a + c.hours, 0);
    const removedCount = all.filter((c) => c.removed).length;
    let no = 0;
    b.innerHTML = `
      <div class="modal-body dp-split">
        <div class="dp-list-wrap">
          <div class="dp-list-scroll">
            <table class="dp-table" data-no-scroll-wrap>
              <thead><tr><th class="dp-c-no">No</th><th>Dersin Adı</th><th>Kısa Adı</th><th class="dp-c-num">HDS</th><th>Yer. Biç.</th><th>Grubu</th></tr></thead>
              <tbody>
                ${list.map((c) => `
                  <tr class="dp-row${c.id === u.sel ? ' is-sel' : ''}${c.removed ? ' is-removed' : ''}" data-id="${c.id}" tabindex="0">
                    <td class="dp-c-no">${c.removed ? '–' : ++no}</td>
                    <td><span class="dp-swatch" style="--dp-sw:${esc(c.color || 'transparent')}"></span>${esc(c.name)}${c.removed ? ' <span class="dp-tag">Çıkarıldı</span>' : ''}</td>
                    <td class="dp-mono">${esc(c.code)}</td>
                    <td class="dp-c-num">${c.hours}</td>
                    <td class="dp-mono">${esc(c.pattern)}</td>
                    <td>${esc(c.group)}</td>
                  </tr>`).join('') || '<tr><td colspan="6" class="dp-empty-row">Henüz ders yok. Sağdaki formdan ekleyin.</td></tr>'}
              </tbody>
            </table>
          </div>
          <div class="dp-list-foot">
            <span>${all.filter((c) => !c.removed).length} ders · Toplam <strong>${total}</strong> saat</span>
            ${removedCount ? `<label class="dp-check"><input type="checkbox" data-show-removed${u.removed ? ' checked' : ''}> Çıkarılanları göster (${removedCount})</label>` : ''}
          </div>
        </div>
        <form class="dp-form" data-form autocomplete="off">
          <div class="dp-form-title">${cur ? 'Dersi düzelt' : 'Yeni ders'}</div>
          ${readOnlyNote()}
          ${field('Dersin Adı', `<input class="form-control" name="name" maxlength="100" value="${esc(cur ? cur.name : '')}" data-autofocus${dis}>`)}
          <div class="dp-fields dp-fields-2">
            ${field('Kısa Adı', `<input class="form-control dp-mono" name="code" maxlength="20" value="${esc(cur ? cur.code : '')}"${dis}>`, `En çok ${settings().short_len} karakter`)}
            ${field('HDS', `<input class="form-control" name="hours" type="number" min="0" max="40" step="1" inputmode="numeric" value="${cur ? cur.hours : ''}"${dis}>`, 'Haftalık ders saati')}
          </div>
          ${field('Yerleşme Biçimi', `<input class="form-control dp-mono" name="pattern" maxlength="20" value="${esc(cur ? cur.pattern : '')}" data-buyuk-harf="hayir"${dis}>`, 'Örn. 2+2+1. Toplamı HDS kadar olur; boş bırakılabilir.')}
          ${field('Grubu', `<input class="form-control" name="group" maxlength="40" value="${esc(cur ? cur.group : '')}"${dis}>`)}
          ${cur && cur.removed ? '<div class="dp-form-note">Bu ders programdan çıkarılmış. Geri almak için «Programa geri al».</div>' : ''}
          <button type="submit" hidden></button>
        </form>
      </div>
      ${footer(
        CAN ? `<button type="button" class="btn btn-secondary" data-act="new">${icon(I.plus)} Yeni</button>`
          + (cur ? (cur.removed
            ? `<button type="button" class="btn btn-secondary" data-act="restore">${icon(I.back)} Programa geri al</button>`
            : `<button type="button" class="btn btn-danger-soft" data-act="remove">${icon(I.out)} Programdan çıkar ${kbd('F7')}</button>`) : '') : '',
        `<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>${CAN ? `<button type="button" class="btn btn-primary" data-act="save">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}`
      )}`;
    const form = b.querySelector('form');
    trackDirty(b, 'dersler', form);
    u.codeTouched = !!cur;
    form.name.addEventListener('input', () => { if (!u.codeTouched) form.code.value = suggestShort(form.name.value, false); });
    form.code.addEventListener('input', () => { u.codeTouched = true; });
    form.addEventListener('submit', (e) => { e.preventDefault(); act('dersler', 'save'); });
    b.querySelector('[data-show-removed]')?.addEventListener('change', (e) => { u.removed = e.target.checked; render('dersler'); });
    bindList(b, 'dersler', (id, edit) => pick('dersler', id, edit));
    bindActs(b, 'dersler');
  }

  // ── Sınıflar ──────────────────────────────────────────────────
  function renderSiniflar(b) {
    const u = ui.siniflar;
    const all = S.classes || [];
    const list = all.filter((c) => !c.removed || u.removed);
    if (u.sel !== null && !all.some((c) => c.id === u.sel)) u.sel = null;
    const cur = all.find((c) => c.id === u.sel) || null;
    const removedCount = all.filter((c) => c.removed).length;
    let no = 0;
    b.innerHTML = `
      <div class="modal-body dp-split dp-split-narrow">
        <div class="dp-list-wrap">
          <div class="dp-list-scroll">
            <table class="dp-table" data-no-scroll-wrap>
              <thead><tr><th class="dp-c-no">No</th><th>Şube Adı</th><th class="dp-c-num" title="Haftada açık ders saati (Günlük Ders Sayıları)">Alan</th></tr></thead>
              <tbody>
                ${list.map((c) => `
                  <tr class="dp-row${c.id === u.sel ? ' is-sel' : ''}${c.removed ? ' is-removed' : ''}" data-id="${c.id}" tabindex="0">
                    <td class="dp-c-no">${c.removed ? '–' : ++no}</td>
                    <td>${esc(c.name)}${c.removed ? ' <span class="dp-tag">Çıkarıldı</span>' : ''}</td>
                    <td class="dp-c-num">${c.removed ? '' : classArea(c.id)}</td>
                  </tr>`).join('') || '<tr><td colspan="3" class="dp-empty-row">Bu dönemde şube yok. Sağdaki formdan ekleyin.</td></tr>'}
              </tbody>
            </table>
          </div>
          <div class="dp-list-foot">
            <span>${all.filter((c) => !c.removed).length} şube</span>
            ${removedCount ? `<label class="dp-check"><input type="checkbox" data-show-removed${u.removed ? ' checked' : ''}> Çıkarılanları göster (${removedCount})</label>` : ''}
          </div>
        </div>
        <form class="dp-form" data-form autocomplete="off">
          <div class="dp-form-title">${cur ? 'Şubeyi düzelt' : 'Yeni şube'}</div>
          ${readOnlyNote()}
          ${field('Şube Adı', `<input class="form-control" name="name" maxlength="50" value="${esc(cur ? cur.name : '')}" data-autofocus${dis}>`, 'Örn. 9-A. Şube dönemin şubeleri arasına eklenir.')}
          ${CAN && cur && !cur.removed ? `
          <div class="dp-move">
            <span class="dp-field-label">Sıra</span>
            <div class="dp-move-btns">
              <button type="button" class="btn btn-secondary btn-sm" data-act="up" title="Yukarı (Alt+↑)">${icon(I.up)} Yukarı</button>
              <button type="button" class="btn btn-secondary btn-sm" data-act="down" title="Aşağı (Alt+↓)">${icon(I.down)} Aşağı</button>
            </div>
          </div>` : ''}
          ${cur && cur.removed ? '<div class="dp-form-note">Bu şube programdan çıkarılmış. Geri almak için «Programa geri al».</div>' : ''}
          <button type="submit" hidden></button>
        </form>
      </div>
      ${footer(
        CAN ? `<button type="button" class="btn btn-secondary" data-act="new">${icon(I.plus)} Yeni</button>`
          + (cur ? (cur.removed
            ? `<button type="button" class="btn btn-secondary" data-act="restore">${icon(I.back)} Programa geri al</button>`
            : `<button type="button" class="btn btn-danger-soft" data-act="remove">${icon(I.out)} Programdan çıkar ${kbd('F7')}</button>`) : '') : '',
        `<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>${CAN ? `<button type="button" class="btn btn-primary" data-act="save">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}`
      )}`;
    const form = b.querySelector('form');
    trackDirty(b, 'siniflar', form);
    form.addEventListener('submit', (e) => { e.preventDefault(); act('siniflar', 'save'); });
    b.querySelector('[data-show-removed]')?.addEventListener('change', (e) => { u.removed = e.target.checked; render('siniflar'); });
    bindList(b, 'siniflar', (id, edit) => pick('siniflar', id, edit));
    bindActs(b, 'siniflar');
  }

  // ── Öğretmenler ───────────────────────────────────────────────
  function renderOgretmenler(b) {
    const u = ui.ogretmenler;
    const all = S.teachers || [];
    const list = all.filter((t) => !t.removed || u.removed);
    if (u.sel !== null && !all.some((t) => t.id === u.sel)) u.sel = null;
    const cur = all.find((t) => t.id === u.sel) || null;
    const removedCount = all.filter((t) => t.removed).length;
    const courseById = new Map((S.courses || []).map((c) => [c.id, c]));
    const branchText = (ids) => ids.map((id) => courseById.get(id)?.name).filter(Boolean).join(', ');
    const courses = (S.courses || []).filter((c) => !c.removed || (cur && cur.branches.includes(c.id)));
    const ready = !!S.branches_ready;
    let no = 0;
    b.innerHTML = `
      <div class="modal-body dp-split">
        <div class="dp-list-wrap">
          <div class="dp-list-scroll">
            <table class="dp-table" data-no-scroll-wrap>
              <thead><tr><th class="dp-c-no">No</th><th>Adı Soyadı</th><th>Kısa Adı</th><th>Branşı</th><th>Telefon</th></tr></thead>
              <tbody>
                ${list.map((t) => `
                  <tr class="dp-row${t.id === u.sel ? ' is-sel' : ''}${t.removed ? ' is-removed' : ''}" data-id="${t.id}" tabindex="0">
                    <td class="dp-c-no">${t.removed ? '–' : ++no}</td>
                    <td>${esc(t.first + ' ' + t.last)}${t.removed ? ' <span class="dp-tag">Çıkarıldı</span>' : ''}</td>
                    <td class="dp-mono">${esc(t.short)}</td>
                    <td class="dp-c-wrap">${esc(branchText(t.branches))}</td>
                    <td class="dp-nowrap">${esc(t.phone)}</td>
                  </tr>`).join('') || '<tr><td colspan="5" class="dp-empty-row">Henüz öğretmen yok. Sağdaki formdan ekleyin.</td></tr>'}
              </tbody>
            </table>
          </div>
          <div class="dp-list-foot">
            <span>${all.filter((t) => !t.removed).length} öğretmen</span>
            ${removedCount ? `<label class="dp-check"><input type="checkbox" data-show-removed${u.removed ? ' checked' : ''}> Çıkarılanları göster (${removedCount})</label>` : ''}
          </div>
        </div>
        <form class="dp-form" data-form autocomplete="off">
          <div class="dp-form-title">${cur ? 'Öğretmeni düzelt' : 'Yeni öğretmen'}</div>
          ${readOnlyNote()}
          ${field('Adı Soyadı', `<input class="form-control" name="name" maxlength="100" value="${esc(cur ? cur.first + ' ' + cur.last : '')}" data-autofocus${dis}>`)}
          <div class="dp-fields dp-fields-2">
            ${field('Kısa Adı', `<input class="form-control dp-mono" name="short_name" maxlength="20" value="${esc(cur ? cur.short : '')}"${dis}>`, `En çok ${settings().short_len} karakter`)}
            ${cur
              ? field('Telefon', `<div class="dp-static">${esc(cur.phone || '—')}</div>`, 'Öğretmenler sayfasından değişir.')
              : field('Telefon', `<input class="form-control" type="tel" name="phone" maxlength="20" autocomplete="off"${dis || (ready ? '' : ' disabled')}>`, 'Kullanıcı adı olur.')}
          </div>
          <div class="dp-field dp-field-wide" data-field="branches">
            <span class="dp-field-label">Branşı</span>
            ${ready ? `
              <input class="form-control form-control-sm dp-branch-search" type="search" placeholder="Ders ara" data-branch-search value="${esc(u.filter)}" data-buyuk-harf="hayir">
              <div class="dp-chips" data-branches>
                ${courses.map((c) => `<label class="dp-chip" data-k="${esc(keyOf(c.name + ' ' + c.code))}"><input type="checkbox" name="branches" value="${c.id}"${cur && cur.branches.includes(c.id) ? ' checked' : ''}${dis}><span>${esc(c.name)}</span></label>`).join('') || '<span class="dp-muted">Önce Dersler penceresinden ders ekleyin.</span>'}
              </div>` : '<div class="dp-form-note">Branş ve yeni öğretmen için önce «Toplu Öğretmen» migrasyon kartı çalıştırılmalı.</div>'}
          </div>
          ${CAN && cur && !cur.removed ? `
          <div class="dp-move">
            <span class="dp-field-label">Sıra</span>
            <div class="dp-move-btns">
              <button type="button" class="btn btn-secondary btn-sm" data-act="up" title="Yukarı (Alt+↑)">${icon(I.up)} Yukarı</button>
              <button type="button" class="btn btn-secondary btn-sm" data-act="down" title="Aşağı (Alt+↓)">${icon(I.down)} Aşağı</button>
            </div>
          </div>` : ''}
          ${!cur && CAN ? '<div class="dp-form-note dp-form-note-info">Yeni hesap kimsenin bilmediği bir şifreyle açılır. Giriş bilgisini Öğretmenler sayfasındaki «Şifre paylaş» ile gönderebilirsiniz.</div>' : ''}
          ${cur && cur.removed ? '<div class="dp-form-note">Bu öğretmen programdan çıkarılmış (hesabı açık). Geri almak için «Programa geri al».</div>' : ''}
          <button type="submit" hidden></button>
        </form>
      </div>
      ${footer(
        CAN ? `<button type="button" class="btn btn-secondary" data-act="new">${icon(I.plus)} Yeni</button>`
          + (cur ? (cur.removed
            ? `<button type="button" class="btn btn-secondary" data-act="restore">${icon(I.back)} Programa geri al</button>`
            : `<button type="button" class="btn btn-danger-soft" data-act="remove">${icon(I.out)} Programdan çıkar ${kbd('F7')}</button>`) : '') : '',
        `<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>${CAN ? `<button type="button" class="btn btn-primary" data-act="save">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}`
      )}`;
    const form = b.querySelector('form');
    trackDirty(b, 'ogretmenler', form);
    u.shortTouched = !!cur;
    form.name.addEventListener('input', () => { if (!u.shortTouched) form.short_name.value = suggestShort(form.name.value, true); });
    form.short_name.addEventListener('input', () => { u.shortTouched = true; });
    const search = b.querySelector('[data-branch-search]');
    const applyFilter = () => {
      const q = keyOf(search ? search.value : '');
      b.querySelectorAll('.dp-chip').forEach((ch) => { ch.hidden = q !== '' && !ch.dataset.k.includes(q) && !ch.querySelector('input').checked; });
    };
    if (search) {
      search.addEventListener('input', (e) => { e.stopPropagation(); u.filter = search.value; applyFilter(); });
      search.addEventListener('change', (e) => e.stopPropagation());
      search.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
      applyFilter();
    }
    form.addEventListener('submit', (e) => { e.preventDefault(); act('ogretmenler', 'save'); });
    b.querySelector('[data-show-removed]')?.addEventListener('change', (e) => { u.removed = e.target.checked; render('ogretmenler'); });
    bindList(b, 'ogretmenler', (id, edit) => pick('ogretmenler', id, edit));
    bindActs(b, 'ogretmenler');
  }

  // ── Ortak: seçim ve düğmeler (Dersler, Sınıflar, Öğretmenler) ──
  function pick(name, id, edit) {
    const u = ui[name];
    if (u.sel !== id) {
      if (!leaveForm(name)) return;
      u.sel = id;
      render(name);
    }
    const b = body(name);
    if (edit) {
      const inp = b.querySelector('form [name=name]');
      if (inp && !inp.disabled) { inp.focus(); inp.select(); }
    } else selectRowFocus(b);
  }

  function bindActs(b, name) {
    b.querySelectorAll('[data-act]').forEach((btn) => btn.addEventListener('click', () => act(name, btn.dataset.act)));
  }

  const OPS = {
    dersler: { save: 'ders_kaydet', remove: 'ders_sil', restore: 'ders_geri' },
    siniflar: { save: 'sinif_kaydet', remove: 'sinif_sil', restore: 'sinif_geri', move: 'sinif_sira' },
    ogretmenler: { save: 'ogretmen_kaydet', remove: 'ogretmen_sil', restore: 'ogretmen_geri', move: 'ogretmen_sira' },
  };

  async function act(name, what) {
    if (!CAN) return;
    const u = ui[name];
    const b = body(name);
    const f = b.querySelector('form');
    if (what === 'new') {
      if (!leaveForm(name)) return;
      u.sel = null;
      render(name);
      b.querySelector('form [name=name]')?.focus();
      return;
    }
    if (what === 'save') {
      let fields = { id: u.sel || 0, name: f.name.value };
      if (name === 'dersler') Object.assign(fields, { code: f.code.value, hours: f.hours.value, pattern: f.pattern.value, group: f.group.value });
      if (name === 'ogretmenler') {
        const br = Array.from(f.querySelectorAll('[name=branches]:checked')).map((x) => x.value);
        Object.assign(fields, { short_name: f.short_name.value, branches: br, branches_sent: S.branches_ready ? 1 : '' });
        if (!u.sel && f.phone) fields.phone = f.phone.value;
      }
      const j = await post(OPS[name].save, fields);
      if (j) {
        u.dirty = false;
        if (j.select) u.sel = j.select;
        render(name);
        selectRowFocus(body(name));
      }
      return;
    }
    if (!u.sel) return;
    if (what === 'remove' || what === 'restore') {
      const j = await post(OPS[name][what], { id: u.sel });
      if (j) {
        u.dirty = false;
        if (what === 'remove' && !u.removed) {
          // Bir sonraki satıra geç
          const list = (name === 'dersler' ? S.courses : name === 'siniflar' ? S.classes : S.teachers).filter((x) => !x.removed);
          u.sel = list.length ? list[0].id : null;
        }
        render(name);
        selectRowFocus(body(name));
      }
      return;
    }
    if ((what === 'up' || what === 'down') && OPS[name].move) {
      if (!leaveForm(name)) return;
      const j = await post(OPS[name].move, { id: u.sel, dir: what === 'up' ? -1 : 1 });
      if (j) { render(name); selectRowFocus(body(name)); }
    }
  }

  // ── Günlük Ders Sayıları ──────────────────────────────────────
  function renderGunluk(b) {
    const u = ui['gunluk-ders-sayilari'];
    const s = settings();
    const list = (S.classes || []).filter((c) => !c.removed);
    if (!list.some((c) => c.id === u.sel)) u.sel = list.length ? list[0].id : null;
    const cur = list.find((c) => c.id === u.sel) || null;
    const idx = cur ? list.indexOf(cur) : -1;
    const prev = idx > 0 ? list[idx - 1] : null;
    const pc = s.period_count;
    const strip = (f, l) => Array.from({ length: pc }, (_, i) => `<span class="dp-box${f > 0 && i + 1 >= f && i + 1 <= l ? ' is-open' : ''}">${i + 1}</span>`).join('');
    const rows = cur ? Array.from({ length: s.day_count }, (_, i) => i + 1).map((d) => {
      const [f, l] = classRange(cur.id, d);
      const dn = dayName(d);
      return `
        <tr data-day="${d}" data-field="days[${d}]">
          <th scope="row" class="dp-day-name"><span class="dp-day-long">${esc(dn.long)}</span><span class="dp-day-short">${esc(dn.short)}</span></th>
          <td><select class="form-control form-control-sm" name="first_${d}" aria-label="${esc(dn.long)} ilk saat"${dis}>${options(1, pc, f, 'Kapalı')}</select></td>
          <td><select class="form-control form-control-sm" name="last_${d}" aria-label="${esc(dn.long)} son saat"${dis}>${options(1, pc, l, 'Kapalı')}</select></td>
          <td class="dp-c-num" data-count>${f > 0 && l >= f ? l - f + 1 : 0}</td>
          <td><div class="dp-strip" data-strip>${strip(f, l)}</div></td>
        </tr>`;
    }).join('') : '';
    b.innerHTML = `
      <div class="modal-body dp-split dp-split-gunluk">
        <div class="dp-list-wrap">
          <div class="dp-list-scroll">
            <table class="dp-table" data-no-scroll-wrap>
              <thead><tr><th class="dp-c-no">No</th><th>Şube</th><th class="dp-c-num">Alan</th></tr></thead>
              <tbody>
                ${list.map((c, i) => `<tr class="dp-row${c.id === u.sel ? ' is-sel' : ''}" data-id="${c.id}" tabindex="0"><td class="dp-c-no">${i + 1}</td><td>${esc(c.name)}</td><td class="dp-c-num">${classArea(c.id)}</td></tr>`).join('')
                  || '<tr><td colspan="3" class="dp-empty-row">Şube yok. Önce Sınıflar penceresinden ekleyin.</td></tr>'}
              </tbody>
            </table>
          </div>
        </div>
        <form class="dp-form dp-form-wide" data-form>
          ${cur ? `
          <div class="dp-form-title">${esc(cur.name)} <span class="dp-muted">· haftada <strong data-total>${classArea(cur.id)}</strong> saat açık</span></div>
          ${readOnlyNote()}
          <table class="dp-table dp-days" data-no-scroll-wrap>
            <thead><tr><th>Gün</th><th>İlk saat</th><th>Son saat</th><th class="dp-c-num">Saat</th><th>Açık saatler</th></tr></thead>
            <tbody>${rows}</tbody>
          </table>
          <p class="dp-field-hint">Şubenin o gün ders yapabileceği saatler. Gün tümüyle boşsa «Kapalı» seçin.</p>` : '<div class="dp-empty-row">Bir şube seçin.</div>'}
          <button type="submit" hidden></button>
        </form>
      </div>
      ${footer(
        `<button type="button" class="btn btn-secondary" data-g="saatler">${icon(I.clock)} Saatler</button>`
          + (CAN && cur ? `<button type="button" class="btn btn-secondary" data-g="copy"${prev ? '' : ' disabled'} title="${prev ? esc(prev.name) + ' şubesinin saatlerini al' : 'İlk şubede önceki şube yok'}">${icon(I.copy)} Önceki şubeden kopyala ${kbd('F5')}</button>` : ''),
        `<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>${CAN && cur ? `<button type="button" class="btn btn-primary" data-g="save">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}`
      )}`;
    const form = b.querySelector('form');
    trackDirty(b, 'gunluk-ders-sayilari', form);
    form.addEventListener('submit', (e) => { e.preventDefault(); saveGunluk(); });
    form.addEventListener('change', (e) => {
      const tr = e.target.closest('tr[data-day]');
      if (!tr) return;
      const d = tr.dataset.day;
      const fs = form[`first_${d}`];
      const ls = form[`last_${d}`];
      if (e.target === fs && +fs.value === 0) ls.value = '0';
      if (e.target === ls && +ls.value === 0) fs.value = '0';
      if (e.target === fs && +fs.value > 0 && (+ls.value === 0 || +ls.value < +fs.value)) ls.value = String(pc);
      if (e.target === ls && +ls.value > 0 && +fs.value === 0) fs.value = '1';
      refreshDayRow(form, tr, pc);
    });
    b.querySelector('[data-g="saatler"]')?.addEventListener('click', () => openWin('saatler'));
    b.querySelector('[data-g="copy"]')?.addEventListener('click', copyPrevClass);
    b.querySelector('[data-g="save"]')?.addEventListener('click', saveGunluk);
    bindList(b, 'gunluk-ders-sayilari', async (id, edit) => {
      if (u.sel !== id) {
        if (u.dirty && CAN) {
          const ok = await saveGunluk();
          if (!ok) return;
        }
        u.sel = id;
        render('gunluk-ders-sayilari');
      }
      const nb = body('gunluk-ders-sayilari');
      if (edit) nb.querySelector('form select:not([disabled])')?.focus();
      else selectRowFocus(nb);
    });
  }

  function refreshDayRow(form, tr, pc) {
    const d = tr.dataset.day;
    const f = +form[`first_${d}`].value;
    const l = +form[`last_${d}`].value;
    tr.querySelector('[data-count]').textContent = f > 0 && l >= f ? l - f + 1 : 0;
    tr.querySelectorAll('.dp-box').forEach((box, i) => box.classList.toggle('is-open', f > 0 && i + 1 >= f && i + 1 <= l));
    tr.classList.toggle('dp-invalid-row', f > 0 && l < f);
    let total = 0;
    form.querySelectorAll('tr[data-day]').forEach((r) => {
      const a = +form[`first_${r.dataset.day}`].value;
      const z = +form[`last_${r.dataset.day}`].value;
      if (a > 0 && z >= a) total += z - a + 1;
    });
    const t = form.querySelector('[data-total]');
    if (t) t.textContent = total;
  }

  function copyPrevClass() {
    if (!CAN) return;
    const u = ui['gunluk-ders-sayilari'];
    const list = (S.classes || []).filter((c) => !c.removed);
    const idx = list.findIndex((c) => c.id === u.sel);
    if (idx < 1) { toast('Önceki şube yok.', 'warning'); return; }
    const prev = list[idx - 1];
    const form = body('gunluk-ders-sayilari').querySelector('form');
    const pc = settings().period_count;
    form.querySelectorAll('tr[data-day]').forEach((tr) => {
      const d = +tr.dataset.day;
      const [f, l] = classRange(prev.id, d);
      form[`first_${d}`].value = String(f);
      form[`last_${d}`].value = String(l);
      refreshDayRow(form, tr, pc);
    });
    u.dirty = true;
    toast(`${prev.name} şubesinin saatleri alındı. Kaydetmeyi unutmayın.`, 'info');
  }

  async function saveGunluk() {
    if (!CAN) return false;
    const u = ui['gunluk-ders-sayilari'];
    if (!u.sel) return false;
    const form = body('gunluk-ders-sayilari').querySelector('form');
    const days = {};
    form.querySelectorAll('tr[data-day]').forEach((tr) => {
      const d = tr.dataset.day;
      days[d] = { first: form[`first_${d}`].value, last: form[`last_${d}`].value };
    });
    const j = await post('gunler_kaydet', { class_id: u.sel, days });
    if (j) { u.dirty = false; render('gunluk-ders-sayilari'); return true; }
    return false;
  }

  // ── Günler ve Saatler ─────────────────────────────────────────
  function renderSaatler(b) {
    const s = settings();
    const per = new Map((S.periods || []).map((p) => [p.no, p]));
    const dur = (a, z) => (a && z ? ((minutes(z) - minutes(a) + 1440) % 1440) + ' dk' : '');
    b.innerHTML = `
      <form class="dp-form-shell" data-form autocomplete="off">
        <div class="modal-body">
          ${readOnlyNote()}
          <div class="dp-saat-grid">
            <section>
              <h4 class="dp-sub">Günler</h4>
              <table class="dp-table dp-table-compact" data-no-scroll-wrap>
                <thead><tr><th class="dp-c-no">No</th><th>Günün Adı</th><th>Kısa Adı</th></tr></thead>
                <tbody>
                  ${(S.days || []).map((d) => `
                    <tr class="${d.no > s.day_count ? 'is-unused' : ''}" data-field="days[${d.no}]">
                      <td class="dp-c-no">${d.no}</td>
                      <td><input class="form-control form-control-sm" name="dl_${d.no}" maxlength="20" value="${esc(d.long)}"${dis}></td>
                      <td><input class="form-control form-control-sm dp-w-short" name="ds_${d.no}" maxlength="4" value="${esc(d.short)}"${dis}></td>
                    </tr>`).join('')}
                </tbody>
              </table>
              <p class="dp-field-hint">Ayarlar'da haftada ${s.day_count} gün seçili; soluk satırlar kullanılmıyor.</p>
            </section>
            <section>
              <h4 class="dp-sub">Ders saatleri</h4>
              ${CAN ? `
              <div class="dp-fill">
                <label class="dp-fill-label" for="dpDur">Ders süresi</label>
                <input id="dpDur" class="form-control form-control-sm dp-w-dur" type="number" min="20" max="90" step="1" value="${esc(String(s.lesson_minutes || 40))}" inputmode="numeric">
                <span class="dp-muted">dk</span>
                <button type="button" class="btn btn-secondary btn-sm" data-fill>Bitişleri doldur</button>
              </div>` : ''}
              <table class="dp-table dp-table-compact" data-no-scroll-wrap>
                <thead><tr><th class="dp-c-no">Saat</th><th>Başlangıç</th><th>Bitiş</th><th class="dp-c-num">Süre</th></tr></thead>
                <tbody>
                  ${Array.from({ length: 18 }, (_, i) => i + 1).map((no) => {
                    const p = per.get(no) || { start: '', end: '' };
                    return `
                    <tr class="${no > s.period_count ? 'is-unused' : ''}" data-no="${no}" data-field="periods[${no}]">
                      <td class="dp-c-no">${no}</td>
                      <td><input class="form-control form-control-sm dp-time" name="ps_${no}" maxlength="5" inputmode="numeric" value="${esc(p.start)}" data-buyuk-harf="hayir"${dis}></td>
                      <td><input class="form-control form-control-sm dp-time" name="pe_${no}" maxlength="5" inputmode="numeric" value="${esc(p.end)}" data-buyuk-harf="hayir"${dis}></td>
                      <td class="dp-c-num dp-muted" data-dur>${dur(p.start, p.end)}</td>
                    </tr>`;
                  }).join('')}
                </tbody>
              </table>
              <p class="dp-field-hint">Saatleri 09:00 biçiminde yazın. Ayarlar'da günde ${s.period_count} ders saati seçili.</p>
            </section>
          </div>
        </div>
        ${footer('', `<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>${CAN ? `<button type="submit" class="btn btn-primary">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}`)}
      </form>`;
    const form = b.querySelector('form');
    trackDirty(b, 'saatler', form);
    const refreshDur = (tr) => {
      const a = normTime(form[`ps_${tr.dataset.no}`].value);
      const z = normTime(form[`pe_${tr.dataset.no}`].value);
      tr.querySelector('[data-dur]').textContent = a && z ? ((minutes(z) - minutes(a) + 1440) % 1440) + ' dk' : '';
    };
    form.querySelectorAll('.dp-time').forEach((inp) => inp.addEventListener('blur', () => {
      const v = normTime(inp.value);
      if (v !== null) inp.value = v;
      inp.classList.toggle('dp-invalid', v === null);
      refreshDur(inp.closest('tr'));
    }));
    b.querySelector('[data-fill]')?.addEventListener('click', () => {
      const n = parseInt(b.querySelector('#dpDur').value, 10);
      if (!(n >= 20 && n <= 90)) { toast('Ders süresini 20 ile 90 dakika arasında yazın.', 'warning'); return; }
      // Bitiş = başlangıç + süre; sonraki saatin başlangıcını geçerse orada kesilir (sunucudaki fillEnds ile aynı).
      const rows = [...form.querySelectorAll('tr[data-no]')];
      const starts = rows.map((tr) => normTime(form[`ps_${tr.dataset.no}`].value) || '');
      rows.forEach((tr, i) => {
        const a = starts[i];
        if (!a) return;
        let e = addMin(a, n);
        const next = starts.slice(i + 1).find((x) => x);
        if (next && minutes(next) > minutes(a) && minutes(next) < minutes(e)) e = next;
        form[`pe_${tr.dataset.no}`].value = e;
        refreshDur(tr);
      });
      ui.saatler.dirty = true;
    });
    form.addEventListener('submit', (e) => { e.preventDefault(); saveSaatler(); });
  }

  async function saveSaatler() {
    if (!CAN) return;
    const form = body('saatler').querySelector('form');
    const days = {};
    (S.days || []).forEach((d) => { days[d.no] = { long: form[`dl_${d.no}`].value, short: form[`ds_${d.no}`].value }; });
    const periods = {};
    for (let no = 1; no <= 18; no++) periods[no] = { start: form[`ps_${no}`].value, end: form[`pe_${no}`].value };
    const j = await post('saatler_kaydet', { days, periods });
    if (j) { ui.saatler.dirty = false; closeWin('saatler', true); }
  }

  // ── İşlem geçmişi ─────────────────────────────────────────────
  function renderGecmis(b) {
    const h = S.history || [];
    const currentSeq = (h.find((x) => !x.undone) || { seq: 0 }).seq;
    b.innerHTML = `
      <div class="modal-body">
        <div class="dp-hist-tools">
          <button type="button" class="btn btn-secondary btn-sm" data-dp-hist="geri_al"${dis}>${icon('<polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/>')} Geri al</button>
          <button type="button" class="btn btn-secondary btn-sm" data-dp-hist="yinele"${dis}>${icon('<polyline points="15 14 20 9 15 4"/><path d="M4 20v-7a4 4 0 0 1 4-4h12"/>')} Yinele</button>
          <span class="dp-muted">Son 200 adım gösterilir; 90 günden eski adımlar silinir.</span>
        </div>
        ${h.length ? `
        <ol class="dp-hist">
          ${h.map((x) => `
            <li class="dp-hist-item${x.undone ? ' is-undone' : ''}${x.seq === currentSeq ? ' is-current' : ''}">
              <span class="dp-hist-seq">${x.seq}</span>
              <span class="dp-hist-main">
                <span class="dp-hist-label">${esc(x.label)}</span>
                <span class="dp-hist-meta">${esc(x.at)}${x.user ? ' · ' + esc(x.user) : ''}${x.undone ? ' · <strong>geri alındı</strong>' : ''}${x.seq === currentSeq ? ' · <strong>şu anki hâl</strong>' : ''}</span>
              </span>
              ${CAN && x.seq !== currentSeq ? `<button type="button" class="btn btn-secondary btn-sm" data-goto="${x.seq}">Bu adıma dön</button>` : ''}
            </li>`).join('')}
        </ol>` : '<div class="dp-empty-row">Henüz değişiklik yapılmadı.</div>'}
      </div>
      ${footer('', '<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>')}`;
    b.querySelectorAll('[data-dp-hist]').forEach((btn) => btn.addEventListener('click', () => undoRedo(btn.dataset.dpHist)));
    b.querySelectorAll('[data-goto]').forEach((btn) => btn.addEventListener('click', async () => {
      const seq = btn.dataset.goto;
      if (!window.confirm(`Program ${seq}. adımdaki hâline döndürülsün mü? Sonraki adımlar geri alınır (yinele ile geri gelir).`)) return;
      if (stack.some((n) => n !== 'gecmis' && ui[n].dirty) && !window.confirm('Açık pencerelerde kaydedilmemiş değişiklik var; kaybolacak. Devam edilsin mi?')) return;
      Object.keys(ui).forEach((k) => { ui[k].dirty = false; });
      await post('geri_don', { seq });
    }));
  }

  // ── Olaylar ───────────────────────────────────────────────────
  app.addEventListener('click', (e) => {
    const opener = e.target.closest('[data-dp-open]');
    if (opener) { openWin(opener.dataset.dpOpen); return; }
    const later = e.target.closest('[data-dp-later]');
    if (later) { toast(`Bu bölüm ${later.dataset.dpLater}. aşamada gelecek.`, 'info'); return; }
    const action = e.target.closest('[data-dp-action]');
    if (action && !action.disabled) undoRedo(action.dataset.dpAction);
  });

  // Pencere kapatma düğmeleri (× ve «Kapat» / «Vazgeç»): kirli form sorulur
  document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-dp-close]');
    if (!c) return;
    const bd = c.closest('.dp-win-backdrop');
    const name = Object.keys(WIN).find((k) => WIN[k] === bd?.id);
    if (name) { e.preventDefault(); closeWin(name, false); }
  });

  document.addEventListener('keydown', (e) => {
    const name = top();
    const inField = e.target.matches && e.target.matches('input, textarea, select, [contenteditable="true"]');

    // Ctrl+Z / Ctrl+Y: yazı kutusunun dışında programı geri alır / yineler
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !inField) {
      const k = e.key.toLowerCase();
      if (k === 'z' && !e.shiftKey) { e.preventDefault(); undoRedo('geri_al'); return; }
      if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); undoRedo('yinele'); return; }
    }
    if (!name) return;

    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeWin(name, false); return; }
    if (e.key === 'F4') {
      e.preventDefault();
      if (name === 'ayarlar') saveAyarlar();
      else if (name === 'saatler') saveSaatler();
      else if (name === 'gunluk-ders-sayilari') saveGunluk();
      else if (OPS[name]) act(name, 'save');
      return;
    }
    if (e.key === 'F7') {
      e.preventDefault();
      if (OPS[name] && ui[name].sel) {
        const cur = (name === 'dersler' ? S.courses : name === 'siniflar' ? S.classes : S.teachers).find((x) => x.id === ui[name].sel);
        if (cur && !cur.removed) act(name, 'remove');
      }
      return;
    }
    if (e.key === 'F5') {
      e.preventDefault();
      if (name === 'gunluk-ders-sayilari') copyPrevClass();
      return;
    }
    if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown') && OPS[name] && OPS[name].move && ui[name].sel) {
      e.preventDefault();
      act(name, e.key === 'ArrowUp' ? 'up' : 'down');
    }
  }, true);

  window.addEventListener('beforeunload', (e) => {
    if (stack.some((n) => ui[n].dirty)) { e.preventDefault(); e.returnValue = ''; }
  });

  // ── «Şu an çalışıyor» işareti ve başkasının değişikliği ───────
  async function heartbeat() {
    if (document.hidden) return;
    try {
      const fd = new FormData();
      fd.append('_csrf_token', csrf());
      const res = await fetch(BASE + '/panel/ders-programi/nabiz', {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() },
      });
      if (!res.ok) return;
      const j = await res.json();
      if (!j || !j.success) return;
      S.editor = j.editor || null;
      if (j.rev !== S.rev && !busy && !stack.some((n) => ui[n].dirty)) {
        const r = await fetch(BASE + '/panel/ders-programi/veri', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const d = await r.json();
        if (d && d.success && d.data) setData(d.data);
      } else {
        refreshTools();
      }
    } catch (e) { /* sessiz: bir sonraki nabızda tekrar denenir */ }
  }

  refreshTools();
  heartbeat();
  setInterval(heartbeat, 60000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) heartbeat(); });
})();
