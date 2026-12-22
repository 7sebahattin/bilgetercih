/* ================================================================
   Ders Programı — menü ve pencereler (1. aşama tanımlar, 2. aşama ders dağıtımı)
   Veri: #dpBoot (sayfaya gömülü) → her değişiklik /panel/ders-programi/islem
   ucuna gider, sunucu güncel veriyi döndürür, açık pencereler yeniden çizilir.
   Kısayollar (pencere açıkken): F4 Kaydet · F7 Programdan çıkar · Enter Düzelt ·
   F5 Önceki şubeden kopyala · Esc Kapat · Ctrl+Z Geri al · Ctrl+Y Yinele
   Ders dağıtımı: Enter Ders ver / Öğretmene ver · F2 Yazdır · F4 Ders kopyala ·
   F6 Ortak ders / Boş dersler · F7 Sil · ← → sütunlar arası · sürükle-bırak ile
   ders verme ve öğretmene atama · Günler ve Saatler'de F6 imleçten itibaren hesapla
   5. aşama: Kaydet ve yayınla (sürüm + uygulama tarihi + bildirim), Yedekleme
   (yedek al / dosyadan yükle / indir / geri yükle), Ayarlar › ders öncesi bildirim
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
    'siniflarda-okutulan-dersler': 'dpWinOkutulan',
    'ders-kopyala': 'dpWinKopyala',
    'ortak-ders': 'dpWinOrtak',
    'ogretmenlere-ders-atanmasi': 'dpWinAtama',
    'bos-dersler': 'dpWinBos',
    program: 'dpWinProgram',
    'yeni-tablo': 'dpWinYeniTablo',
    'ozel-ayarlar': 'dpWinOzel',
    'program-sil': 'dpWinSil',
    otomat: 'dpWinOtomat',
    rapor: 'dpWinRapor',
    'otomat-ayar': 'dpWinOtomatAyar',
    yayinla: 'dpWinYayinla',
    yedekleme: 'dpWinYedekleme',
    baski: 'dpWinBaski',
    excel: 'dpWinExcel',
    'bilgi-panosu': 'dpWinPano',
  };

  /** Pencere başına ekran durumu (seçili satır, form kirli mi…). */
  const ui = {
    ayarlar: { dirty: false },
    dersler: { sel: null, removed: false, dirty: false, codeTouched: false },
    siniflar: { sel: null, removed: false, dirty: false },
    ogretmenler: { sel: null, removed: false, dirty: false, shortTouched: false, filter: '' },
    'gunluk-ders-sayilari': { sel: null, dirty: false, prev: null },
    saatler: { cur: null, dur: null, dirty: false },
    gecmis: { dirty: false },
    'siniflarda-okutulan-dersler': { cls: null, lesson: null, course: null, dirty: false },
    'ders-kopyala': { to: [], dirty: false },
    'ortak-ders': { course: null, pick: null, staged: [], group: null, dirty: false },
    'ogretmenlere-ders-atanmasi': { teacher: null, mine: null, course: null, cls: null, lesson: null, dirty: false },
    'bos-dersler': { sel: null, dirty: false },
    program: { tab: 'ogretmen', teacher: null, cls: null, lesson: null, block: null, cur: { d: 1, p: 1 }, drag: null, clickKey: null, clickPlaced: false, dirty: false },
    'yeni-tablo': { dirty: false },
    'ozel-ayarlar': { dirty: false },
    'program-sil': { dirty: false },
    otomat: { mode: 'otomat', teacher: 0, eng: null, running: false, saving: false, saved: false, cancel: false, result: null, error: '', rev0: null, t0: 0, t1: 0, prog: null, timer: null, dirty: false },
    rapor: { sel: null, dirty: false },
    'otomat-ayar': { more: false, dirty: false },
    yayinla: { name: '', date: '', notify: true, confirm: false, dirty: false },
    yedekleme: { sel: null, name: '', dirty: false },
    baski: { kind: 'ogretmen', sel: null, dirty: false },
    excel: { dirty: false },
    'bilgi-panosu': { mode: 'now', day: 1, period: 1, timer: null, data: null, source: null, err: '', at: 0, loading: false, dirty: false },
  };
  const stack = []; // açık pencereler (en üstteki sonda)
  let busy = false;
  let dnd = null; // ders dağıtımında sürüklenen satır { kind: 'ders'|'atama', id }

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
    link: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    unlink: '<path d="M18.8 13.4l1.7-1.7a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M5.2 10.6l-1.7 1.7a5 5 0 0 0 7 7l1.7-1.7"/><line x1="8" y1="2" x2="8" y2="5"/><line x1="2" y1="8" x2="5" y2="8"/><line x1="16" y1="19" x2="16" y2="22"/><line x1="19" y1="16" x2="22" y2="16"/>',
    print: '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
    list: '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
    lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    ban: '<circle cx="12" cy="12" r="9"/><line x1="5.6" y1="5.6" x2="18.4" y2="18.4"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    grid: '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="9" y1="3" x2="9" y2="21"/><line x1="15" y1="3" x2="15" y2="21"/>',
    bolt: '<polygon points="13 2 4 14 12 14 11 22 20 10 12 10 13 2"/>',
    gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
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
    document.querySelectorAll('[data-dp-action="geri_al"]').forEach((b) => b.toggleAttribute('disabled', !canUndo));
    document.querySelectorAll('[data-dp-action="yinele"]').forEach((b) => b.toggleAttribute('disabled', !canRedo));
    document.querySelectorAll('[data-dp-hist="geri_al"]').forEach((b) => b.toggleAttribute('disabled', !canUndo));
    document.querySelectorAll('[data-dp-hist="yinele"]').forEach((b) => b.toggleAttribute('disabled', !canRedo));
    const p = document.getElementById('dpPresence');
    if (p) {
      if (S.editor && S.editor.name) {
        p.hidden = false;
        p.classList.toggle('is-floating', stack.length > 0);
        p.innerHTML = icon('<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 12 0v1"/><circle cx="19" cy="8" r="2" fill="currentColor"/>', 18)
          + `<span><strong>${esc(S.editor.name)}</strong> şu an ders programında çalışıyor. Aynı anda değişiklik yaparsanız ekran yenilenip işleminizi tekrar yapmanız istenebilir.</span>`;
      } else {
        p.hidden = true;
        p.classList.remove('is-floating');
        p.textContent = '';
      }
    }
  }

  async function undoRedo(op) {
    if (!CAN) return;
    if (ui.otomat.running || ui.otomat.saving) { toast('Otomat çalışırken geri al / yinele yapılamaz.', 'info'); return; }
    if (stack.some((n) => ui[n].dirty) && !window.confirm('Kaydedilmemiş değişiklik var; geri al / yinele ile kaybolur. Devam edilsin mi?')) return;
    Object.keys(ui).forEach((k) => { ui[k].dirty = false; });
    await post(op);
  }

  // ── Pencere aç / kapat ────────────────────────────────────────
  /** Telefonda da açılan (yalnız okuyan) pencereler. */
  const MOBILE_WINS = ['gecmis', 'bilgi-panosu'];
  function openWin(name) {
    if (name in PROG_OPEN) { if (PROG_OPEN[name]) ui.program.tab = PROG_OPEN[name]; ui.program.lesson = null; ui.program.block = null; name = 'program'; }
    if (!WIN[name]) return;
    if (mobile() && !MOBILE_WINS.includes(name)) {
      toast('Bu pencere bilgisayarda açılır.', 'info');
      return;
    }
    if (!stack.includes(name)) stack.push(name);
    if (name === 'saatler') ui.saatler.cur = null;
    render(name, false);
    window.btModal.open(WIN[name]);
    refreshTools();
    setTimeout(() => focusFirst(name), 60);
    if (Y_WINS.includes(name)) loadYayin();
  }

  function closeWin(name, force) {
    if (!name) return;
    if (name === 'otomat' && ui.otomat.running) {
      if (!force && !window.confirm('Otomat çalışıyor. Durdurulup sonuç kaydedilmeden kapatılsın mı?')) return;
      stopAuto(true);
      ui.otomat.dirty = false;
    }
    if (name === 'otomat' && ui.otomat.saving) return;
    if (!force && ui[name].dirty && !window.confirm('Kaydedilmemiş değişiklik var. Kaydetmeden kapatılsın mı?')) return;
    ui[name].dirty = false;
    const i = stack.indexOf(name);
    if (i >= 0) stack.splice(i, 1);
    window.btModal.close(WIN[name]);
    refreshTools();
    if (name === 'bilgi-panosu') clearTimeout(ui[name].timer);
    if (name === 'saatler' && stack.includes('gunluk-ders-sayilari')) render('gunluk-ders-sayilari', true);
  }

  function focusFirst(name) {
    const w = winEl(name);
    const el = w?.querySelector('[data-autofocus]:not([disabled])') || w?.querySelector('.dp-row.is-sel') || w?.querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled])');
    el?.focus();
  }

  /* Yeniden çizim listeleri başa döndürür. Kaydırma yeri korunur; «sahip» listelerde
     (öğretmen, sınıf, ders) yeni seçilen satır ortaya alınır. Çift tıklamayla işlem yapılan
     listelerde satır yerinden oynamaz (ikinci tık başka satıra düşmesin). */
  const CENTER_COLS = new Set(['at', 'ac', 'cls', 'po']);
  const listBoxes = (b) => Array.from(b.querySelectorAll('.dp-list-scroll'))
    .map((box, i) => [box.dataset.col || `#${i}`, box]);
  const selState = (box) => {
    const tr = box.querySelector('.dp-row.is-sel');
    if (!tr) return { id: null, tr: null, visible: false };
    const head = box.querySelector('thead th')?.getBoundingClientRect().height || 0;
    const r = tr.getBoundingClientRect();
    const area = box.getBoundingClientRect();
    const top = area.top + head;
    return {
      id: tr.dataset.id, tr,
      visible: r.top >= top - 1 && r.bottom <= area.bottom + 1,
      delta: (r.top + r.bottom) / 2 - (top + area.bottom) / 2, // satır ortası − görünen alanın ortası
    };
  };
  const keepScroll = (b) => new Map(listBoxes(b).map(([key, box]) => {
    const s = selState(box);
    return [key, { top: box.scrollTop, id: s.id, visible: s.visible }];
  }));
  function restoreScroll(b, kept) {
    listBoxes(b).forEach(([key, box]) => {
      const prev = kept.get(key);
      if (prev) box.scrollTop = prev.top;
      const now = selState(box);
      if (!now.tr) return;
      const changed = !prev || prev.id !== now.id;
      if ((changed && CENTER_COLS.has(key)) || (!now.visible && (changed || prev.visible))) box.scrollTop += now.delta;
    });
  }

  function render(name, keepFocus) {
    const b = body(name);
    if (!b) return;
    const active = keepFocus ? document.activeElement : null;
    const activeName = active && b.contains(active) ? active.getAttribute('name') : null;
    const kept = keepScroll(b);
    ({
      ayarlar: renderAyarlar,
      dersler: renderDersler,
      siniflar: renderSiniflar,
      ogretmenler: renderOgretmenler,
      'gunluk-ders-sayilari': renderGunluk,
      saatler: renderSaatler,
      gecmis: renderGecmis,
      'siniflarda-okutulan-dersler': renderOkutulan,
      'ders-kopyala': renderKopyala,
      'ortak-ders': renderOrtak,
      'ogretmenlere-ders-atanmasi': renderAtama,
      'bos-dersler': renderBos,
      program: renderProgram,
      'yeni-tablo': renderYeniTablo,
      'ozel-ayarlar': renderOzel,
      'program-sil': renderSil,
      otomat: renderOtomat,
      rapor: renderRapor,
      'otomat-ayar': renderOtomatAyar,
      yayinla: renderYayinla,
      yedekleme: renderYedekleme,
      ...CK.render,
    })[name](b);
    restoreScroll(b, kept);
    refreshTools();
    if (activeName) b.querySelector(`[name="${CSS.escape(activeName)}"]`)?.focus();
  }

  const footer = (left, right) => `<div class="modal-footer dp-win-foot"><div class="dp-foot-left">${left || ''}</div><div class="dp-foot-right">${right || ''}</div></div>`;
  const readOnlyNote = () => (CAN ? '' : '<div class="dp-ro-note">Bu pencereyi yalnız görüntüleyebilirsiniz; düzenleme yetkisi rollerden verilir.</div>');
  const field = (label, control, hint, wide) => `<label class="dp-field${wide ? ' dp-field-wide' : ''}"><span class="dp-field-label">${label}</span>${control}${hint ? `<span class="dp-field-hint">${hint}</span>` : ''}</label>`;
  const options = (from, to, sel, first) => (first ? `<option value="0"${sel === 0 ? ' selected' : ''}>${esc(first)}</option>` : '')
    + Array.from({ length: to - from + 1 }, (_, i) => from + i).map((n) => `<option value="${n}"${n === sel ? ' selected' : ''}>${n}</option>`).join('');

  // Baskı önizleme, Excel'e aktar ve Bilgi Panosu (6. aşama, dp-cikti.js)
  const CK = typeof window.dpCikti === 'function'
    ? window.dpCikti({
      esc, toast, icon, I, kbd, footer, field, BASE, ui,
      S: () => S,
      render: (name, keep) => render(name, keep),
      openWin: (name) => openWin(name),
      body: (name) => body(name),
      isOpen: (name) => stack.includes(name),
    })
    : { render: {}, openBaski: () => toast('Sayfayı yenileyin; yazdırma dosyası yüklenmedi.', 'error'), keys: () => false };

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
          <div class="dp-remind" data-remind></div>
        </div>
        ${footer('', `<button type="button" class="btn btn-secondary" data-dp-close>Vazgeç</button>${CAN ? `<button type="submit" class="btn btn-primary">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}`)}
      </form>`;
    const form = b.querySelector('form');
    fillRemind(b.querySelector('[data-remind]'));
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
    if (!j) return;
    const rOnEl = f.querySelector('[name="remind_on"]');
    const rMinEl = f.querySelector('[name="remind_min"]');
    if (rOnEl && rMinEl && Y && Y.can_publish && Y.remind && Y.remind.settings) {
      const curOn = !!Y.remind.settings.on;
      const curMin = Number(Y.remind.settings.minutes || 5);
      const nextOn = !!rOnEl.checked;
      const nextMin = Number(rMinEl.value || 5);
      if (nextOn !== curOn || nextMin !== curMin) {
        const rj = await surumPost('hatirlatma', { acik: nextOn ? '1' : '0', dakika: String(nextMin) });
        if (!rj || !rj.success) return;
      }
    }
    ui.ayarlar.dirty = false;
    closeWin('ayarlar', true);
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
          ${CAN ? `
          <div class="dp-bulk">
            <span class="dp-field-label">Sınıflardaki derslere toplu uygula</span>
            <button type="button" class="btn btn-secondary btn-sm" data-bulk="ders"${cur && !cur.removed ? '' : ' disabled'}>Bu dersin biçimini tüm sınıflara uygula</button>
            <button type="button" class="btn btn-secondary btn-sm" data-bulk="ikili">1'erli bütün dersleri 2'li yap</button>
            <span class="dp-field-hint">«Kaydet» yalnız ders tanımını değiştirir; bu düğmeler sınıflara verilmiş dersleri de değiştirir. Geri al ile dönülür.</span>
          </div>` : ''}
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
    b.querySelectorAll('[data-bulk]').forEach((btn) => btn.addEventListener('click', () => applyPattern(btn.dataset.bulk, cur, form)));
    bindList(b, 'dersler', (id, edit) => pick('dersler', id, edit));
    bindActs(b, 'dersler');
  }

  /** Yerleşme biçimini sınıflara verilmiş derslere toplu uygular (tek geri alınabilir adım). */
  async function applyPattern(scope, cur, form) {
    if (!CAN) return;
    let fields = { scope, course_id: cur ? cur.id : 0 };
    if (scope === 'ders') {
      if (!cur) return;
      const pattern = form.pattern.value.replace(/\s+/g, '');
      if (!pattern) { toast('Önce Yerleşme Biçimi yazın (örn. 2+2).', 'warning'); form.pattern.focus(); return; }
      if (form.name.value !== cur.name || form.code.value !== cur.code || form.hours.value !== String(cur.hours) || form.group.value !== cur.group) {
        toast('Dersin öteki alanlarında kaydedilmemiş değişiklik var; önce Kaydet deyin.', 'warning');
        return;
      }
      const count = (S.lessons || []).filter((l) => l.course === cur.id).length;
      if (!window.confirm(`${cur.name}: «${pattern}» biçimi, bu dersi okuyan ${count} sınıf dersine uygulansın mı? Haftalık saati uymayanlar atlanır.`)) return;
      fields = { ...fields, pattern };
    } else {
      if (!leaveForm('dersler')) return;
      if (!window.confirm('1\'er saat dağılan bütün dersler (tüm sınıflar) 2\'li bloklara çevrilsin mi? Örnek: 4 saat → 2+2, 3 saat → 2+1. Elle verdiğiniz 2\'li ve 3\'lü biçimler değişmez.')) return;
    }
    const j = await post('bicim_uygula', fields);
    if (!j) return;
    ui.dersler.dirty = false;
    render('dersler');
    // Atlanan / yerleşmiş ders bilgisi kısa bildirimde kaybolmasın
    if (/Atlanan|Programa yerleşmiş/.test(j.message || '')) window.alert(j.message);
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
          ${field('Adı Soyadı', `<input class="form-control" name="name" maxlength="100" value="${esc(cur ? cur.first + ' ' + cur.last : '')}" data-autofocus${cur && cur.staff ? ' readonly' : ''}${dis}>`, cur && cur.staff ? 'Adı Kullanıcılar ekranından değişir.' : '')}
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
    const gap = window.dpSaat.commonGap((S.periods || []).filter((p) => p.no <= s.period_count), 10);
    ui.saatler.dur = null;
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
                <label class="dp-fill-label" for="dpGap">Teneffüs</label>
                <input id="dpGap" class="form-control form-control-sm dp-w-dur" type="number" min="0" max="60" step="1" value="${gap}" inputmode="numeric">
                <span class="dp-muted">dk</span>
              </div>
              <div class="dp-fill">
                <button type="button" class="btn btn-primary btn-sm" data-fill-from disabled><span data-fill-label>İmleçten itibaren hesapla</span> ${kbd('F6')}</button>
                <button type="button" class="btn btn-secondary btn-sm" data-fill-all title="1. saatin başlangıcından günün sonuna kadar">Baştan hesapla</button>
                <button type="button" class="btn btn-secondary btn-sm" data-fill title="Başlangıçlar kalır, yalnız bitişler ders süresine göre yazılır">Yalnız bitişler</button>
              </div>
              <p class="dp-field-hint dp-saat-hint">Farklı olan saati elle düzeltin, imleç oradayken «itibaren hesapla» deyin: yazdığınız saat kalır, sonrası yeniden yazılır.</p>` : ''}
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
    form.querySelectorAll('.dp-time').forEach((inp) => {
      const tidy = () => {
        const v = normTime(inp.value);
        if (v !== null) inp.value = v;
        inp.classList.toggle('dp-invalid', v === null);
        refreshDur(inp.closest('tr'));
      };
      inp.addEventListener('blur', tidy);
      inp.addEventListener('input', () => { inp.dataset.edited = '1'; });
      // Enter pencereyi kaydedip kapatmasın; saat düzeltilir, imleç yerinde kalır
      inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); tidy(); } });
    });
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
      ui.saatler.dur = n;
      ui.saatler.dirty = true;
    });
    // İmlecin durduğu kutu: hesap buradan başlar (düğmeye basınca odak gitse de hatırlanır)
    const fromBtn = b.querySelector('[data-fill-from]');
    const showCur = () => {
      const c = ui.saatler.cur;
      form.querySelectorAll('tr.is-cur').forEach((tr) => tr.classList.remove('is-cur'));
      if (!c || !fromBtn) return;
      form.querySelector(`tr[data-no="${c.no}"]`)?.classList.add('is-cur');
      fromBtn.disabled = false;
      fromBtn.querySelector('[data-fill-label]').textContent = `${c.no}. saatten itibaren hesapla`;
    };
    form.querySelectorAll('.dp-time').forEach((inp) => inp.addEventListener('focus', () => {
      ui.saatler.cur = { no: +inp.closest('tr').dataset.no, kind: inp.name.startsWith('pe_') ? 'end' : 'start' };
      showCur();
    }));
    showCur();
    fromBtn?.addEventListener('click', () => fillSaatler(ui.saatler.cur));
    b.querySelector('[data-fill-all]')?.addEventListener('click', () => fillSaatler({ no: 1, kind: 'start' }));
    form.addEventListener('submit', (e) => { e.preventDefault(); saveSaatler(); });
  }

  /** Verilen saatten günün sonuna kadar zil saatlerini ders süresi + teneffüse göre yazar (kaydetmez). */
  function fillSaatler(from) {
    if (!CAN) return;
    const b = body('saatler');
    const form = b.querySelector('form');
    if (!from) { toast('Önce hesabın başlayacağı saat kutusuna tıklayın.', 'info'); return; }
    const num = (sel) => { const v = b.querySelector(sel).value.trim(); return /^\d+$/.test(v) ? +v : NaN; };
    const n = num('#dpDur');
    const gap = num('#dpGap');
    if (!(n >= 20 && n <= 90)) { toast('Ders süresini 20 ile 90 dakika arasında yazın.', 'warning'); b.querySelector('#dpDur').focus(); return; }
    if (!(gap >= 0 && gap <= 60)) { toast('Teneffüsü 0 ile 60 dakika arasında yazın.', 'warning'); b.querySelector('#dpGap').focus(); return; }
    const rows = Array.from({ length: 18 }, (_, i) => i + 1).map((no) => ({ no, start: normTime(form[`ps_${no}`].value), end: normTime(form[`pe_${no}`].value) }));
    // Elle yazılan saat esastır: kutudan Tab ile çıkılıp yan kutuya geçilmiş olsa da o saat korunur
    const typed = (f) => !!form[f]?.dataset.edited;
    let { kind } = from;
    if (kind === 'end' && typed(`ps_${from.no}`) && !typed(`pe_${from.no}`)) kind = 'start';
    else if (kind === 'start' && !typed(`ps_${from.no}`) && typed(`pe_${from.no - 1}`)) rows[from.no - 1].start = '';
    const r = window.dpSaat.fill(rows, { from: from.no, kind, dur: n, gap, last: settings().period_count });
    if (r.error) { toast(r.error, 'error'); if (r.no) markField(`periods[${r.no}]`); return; }
    r.rows.forEach((x) => {
      if (x.start === null || x.end === null) return; // önceki satırlardaki okunamayan yazıya dokunma
      const tr = form.querySelector(`tr[data-no="${x.no}"]`);
      [[form[`ps_${x.no}`], x.start], [form[`pe_${x.no}`], x.end]].forEach(([inp, v]) => {
        inp.value = v;
        inp.classList.remove('dp-invalid');
        delete inp.dataset.edited;
      });
      tr.querySelector('[data-dur]').textContent = x.start && x.end ? (minutes(x.end) - minutes(x.start)) + ' dk' : '';
    });
    ui.saatler.dur = n;
    ui.saatler.dirty = true;
    toast(`${from.no}. saatten itibaren ${n} dk ders, ${gap} dk teneffüsle yazıldı${r.trimmed ? `; ${r.trimmed}. saatin bitişi kısaltıldı` : ''}. Kaydetmeyi unutmayın.`, 'success');
  }

  async function saveSaatler() {
    if (!CAN) return;
    const form = body('saatler').querySelector('form');
    const days = {};
    (S.days || []).forEach((d) => { days[d.no] = { long: form[`dl_${d.no}`].value, short: form[`ds_${d.no}`].value }; });
    const periods = {};
    for (let no = 1; no <= 18; no++) periods[no] = { start: form[`ps_${no}`].value, end: form[`pe_${no}`].value };
    // Hesapta kullanılan ders süresi Ayarlar'daki «Ders süresi»ne de yazılır
    const j = await post('saatler_kaydet', { days, periods, lesson_minutes: ui.saatler.dur || '' });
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

  // ════════════════════════════════════════════════════════════════
  // 2. AŞAMA — DERS DAĞITIMI
  // Sınıflarda Okutulan Dersler · Ders Kopyala · Ortak Ders Tanımlama ·
  // Öğretmenlere Ders Atanması · Boş Dersler · Yazdır
  // ════════════════════════════════════════════════════════════════
  const lessons = () => S.lessons || [];
  const liveClasses = () => (S.classes || []).filter((c) => !c.removed);
  const liveCourses = () => (S.courses || []).filter((c) => !c.removed);
  const liveTeachers = () => (S.teachers || []).filter((t) => !t.removed);
  const mapOf = (arr) => new Map((arr || []).map((x) => [x.id, x]));
  const tName = (t) => (t ? `${t.first} ${t.last}` : '');
  const classTop = (cid) => lessons().filter((l) => l.class === cid).reduce((a, l) => a + l.hours, 0);
  /** Program penceresinde sınıfın toplamı: yalnız öğretmeni atanmış dersler. */
  const classTopAssigned = (cid) => lessons().filter((l) => l.class === cid && l.teacher).reduce((a, l) => a + l.hours, 0);
  /** Öğretmenin toplam saati: ortak ders (aynı grup) bir kez sayılır (sunucudaki teacherTotals ile aynı). */
  function teacherTop(tid) {
    let n = 0;
    const groups = new Map();
    lessons().forEach((l) => {
      if (l.teacher !== tid) return;
      if (l.group) groups.set(l.group, Math.max(groups.get(l.group) || 0, l.hours));
      else n += l.hours;
    });
    groups.forEach((h) => { n += h; });
    return n;
  }
  /** Öğretmen kapasitesi: gün × ders saati − F8 ile kapatılan kutular (sunucudaki teacherArea ile aynı). */
  const teacherArea = (tid) => Math.max(0, settings().day_count * settings().period_count - closedCount('ogretmen', tid));
  /** Ortak dersin öteki sınıfları. */
  function groupMates(l) {
    if (!l || !l.group) return [];
    const cls = mapOf(S.classes);
    return lessons().filter((x) => x.group === l.group && x.id !== l.id).map((x) => cls.get(x.class)?.name || '?');
  }
  const ortakTag = (l) => (l.group ? `<span class="dp-tag dp-tag-ortak" title="${esc('Ortak ders: ' + groupMates(l).join(', '))}">Ortak</span>` : '');
  /** Bir derse ait (sınıf sırasıyla) satırlar. */
  function courseLessons(courseId) {
    const order = new Map((S.classes || []).map((c, i) => [c.id, i]));
    return lessons().filter((l) => l.course === courseId).sort((a, b) => (order.get(a.class) ?? 999) - (order.get(b.class) ?? 999) || a.id - b.id);
  }

  /**
   * Çok sütunlu pencerelerde liste: tıklama seçer, çift tık / Enter «işle», ↑↓ satır,
   * ←→ yan sütundaki seçili satıra geçer.
   */
  function bindCol(b, col, onPick, onEnter) {
    const box = b.querySelector(`[data-col="${col}"]`);
    if (!box) return;
    const rows = () => Array.from(box.querySelectorAll('.dp-row'));
    rows().forEach((tr) => {
      // Çift tık: ilk tıklama yeniden çizer, ikinci tıklama yeni satıra düşer → detail ile yakalanır
      tr.addEventListener('click', (e) => {
        if (e.detail >= 2) { if (onEnter) onEnter(+tr.dataset.id); return; }
        onPick(+tr.dataset.id);
      });
      tr.addEventListener('keydown', (e) => {
        const list = rows();
        const i = list.indexOf(tr);
        if (e.key === 'ArrowDown' && list[i + 1]) { e.preventDefault(); onPick(+list[i + 1].dataset.id); }
        else if (e.key === 'ArrowUp' && list[i - 1]) { e.preventDefault(); onPick(+list[i - 1].dataset.id); }
        else if (e.key === 'Enter' && onEnter) { e.preventDefault(); onEnter(+tr.dataset.id); }
        else if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
          const cols = Array.from(b.querySelectorAll('[data-col]'));
          const j = cols.indexOf(box) + (e.key === 'ArrowRight' ? 1 : -1);
          const target = cols[j] && (cols[j].querySelector('.dp-row.is-sel') || cols[j].querySelector('.dp-row'));
          if (target) { e.preventDefault(); target.focus(); target.scrollIntoView({ block: 'nearest' }); }
        }
      });
    });
  }
  /** Öğretmen bu dersi alabilir mi: yalnız branşındaki dersler (sunucudaki opAssign ile aynı). */
  const canTeach = (t, courseId) => !S.branches_ready || !!(t && t.branches.includes(courseId));

  /**
   * Sürükle-bırak kaynağı: [data-col=col] altındaki draggable satırlar.
   * onStart(id) hedefleri işaretler; bitince tüm işaretler temizlenir.
   */
  function dragRows(b, col, kind, label, onStart) {
    b.querySelectorAll(`[data-col="${col}"] .dp-row[draggable="true"]`).forEach((tr) => {
      tr.addEventListener('dragstart', (e) => {
        if (busy) { e.preventDefault(); return; }
        dnd = { kind, id: +tr.dataset.id };
        const chip = document.createElement('div');
        chip.className = 'dp-drag-chip';
        chip.textContent = label(dnd.id);
        document.body.appendChild(chip);
        try {
          e.dataTransfer.setData('text/plain', chip.textContent);
          e.dataTransfer.effectAllowed = 'copy';
          e.dataTransfer.setDragImage(chip, 14, 14);
        } catch (x) { /* eski tarayıcı */ }
        setTimeout(() => { chip.remove(); if (dnd) { tr.classList.add('is-dragsrc'); onStart(dnd.id); } }, 0);
      });
      tr.addEventListener('dragend', () => {
        dnd = null;
        b.querySelectorAll('.is-dragsrc, .is-drop-ok, .is-drop-no, .is-drop').forEach((x) => x.classList.remove('is-dragsrc', 'is-drop-ok', 'is-drop-no', 'is-drop'));
      });
    });
  }
  /** Bırakma hedefi: accept(id) uygunsa vurgulanır, bırakınca onDrop(id). */
  function dropTarget(el, kind, accept, onDrop) {
    if (!el) return;
    const ok = () => dnd && dnd.kind === kind && accept(dnd.id);
    el.addEventListener('dragover', (e) => {
      if (!ok()) return;
      e.preventDefault();
      e.dataTransfer.dropEffect = 'copy';
      el.classList.add('is-drop');
    });
    el.addEventListener('dragleave', (e) => { if (!el.contains(e.relatedTarget)) el.classList.remove('is-drop'); });
    el.addEventListener('drop', (e) => {
      if (!ok()) return;
      e.preventDefault();
      const { id } = dnd;
      el.classList.remove('is-drop');
      setTimeout(() => onDrop(id), 0); // sürükleme bittikten sonra (onay penceresi / yeniden çizim güvenli)
    });
  }

  function focusCol(name, col) {
    const box = body(name)?.querySelector(`[data-col="${col}"]`);
    const tr = box && (box.querySelector('.dp-row.is-sel') || box.querySelector('.dp-row'));
    if (tr) { tr.focus({ preventScroll: true }); tr.scrollIntoView({ block: 'nearest' }); }
  }
  /** Bölüm başlıklı tablo kutusu. */
  const panel = (title, col, head, rowsHtml, empty, extra = '') => `
    <section class="dp-pane" data-pane="${col}">
      <h4 class="dp-pane-title">${title}</h4>
      <div class="dp-list-scroll" data-col="${col}">
        <table class="dp-table dp-table-compact" data-no-scroll-wrap>
          <thead><tr>${head}</tr></thead>
          <tbody>${rowsHtml || `<tr><td colspan="9" class="dp-empty-row">${empty}</td></tr>`}</tbody>
        </table>
      </div>
      ${extra}
    </section>`;

  // ── Sınıflarda Okutulan Dersler ──────────────────────────────
  function renderOkutulan(b) {
    const u = ui['siniflarda-okutulan-dersler'];
    const classes = liveClasses();
    const courses = liveCourses();
    if (!classes.some((c) => c.id === u.cls)) u.cls = classes.length ? classes[0].id : null;
    if (!courses.some((c) => c.id === u.course)) u.course = courses.length ? courses[0].id : null;
    const courseMap = mapOf(S.courses);
    const tMap = mapOf(S.teachers);
    const mine = lessons().filter((l) => l.class === u.cls);
    if (!mine.some((l) => l.id === u.lesson)) u.lesson = mine.length ? mine[0].id : null;
    const curLesson = mine.find((l) => l.id === u.lesson) || null;
    const curClass = classes.find((c) => c.id === u.cls) || null;
    const area = curClass ? classArea(curClass.id) : 0;
    const top = curClass ? classTop(curClass.id) : 0;

    const left = panel('Sınıflar', 'cls',
      '<th class="dp-c-no">No</th><th>Sınıfın Adı</th><th class="dp-c-num" title="Haftada açık ders saati">Alan</th><th class="dp-c-num" title="Verilen derslerin toplam saati">Top.</th>',
      classes.map((c, i) => {
        const a = classArea(c.id);
        const t = classTop(c.id);
        return `<tr class="dp-row${c.id === u.cls ? ' is-sel' : ''}" data-id="${c.id}" tabindex="0">
          <td class="dp-c-no">${i + 1}</td><td>${esc(c.name)}</td><td class="dp-c-num">${a}</td>
          <td class="dp-c-num${t > a ? ' dp-num-over' : t === a && a > 0 ? ' dp-num-full' : ''}">${t || ''}</td></tr>`;
      }).join(''), 'Şube yok. Önce Sınıflar penceresinden ekleyin.');

    const middle = panel(`Sınıfta Okutulan Dersler${curClass ? ` <span class="dp-pane-sub">${esc(curClass.name)} · ${top} / ${area} saat</span>` : ''}`, 'les',
      '<th class="dp-c-no">No</th><th>Dersin Adı</th><th class="dp-c-num">HDS</th><th>Yer. Biç.</th><th title="Dersi okutan öğretmenin kısa adı">Öğretmen</th>',
      mine.map((l, i) => {
        const c = courseMap.get(l.course);
        const t = l.teacher ? tMap.get(l.teacher) : null;
        return `<tr class="dp-row${l.id === u.lesson ? ' is-sel' : ''}" data-id="${l.id}" tabindex="0">
          <td class="dp-c-no">${i + 1}</td><td>${esc(c ? c.name : '?')} ${ortakTag(l)}</td>
          <td class="dp-c-num">${l.hours}</td><td class="dp-mono">${esc(l.pattern)}</td>
          <td class="dp-mono" title="${esc(tName(t))}">${esc(t ? t.short || tName(t) : '')}</td></tr>`;
      }).join(''), curClass ? 'Bu sınıfa ders verilmedi. Sağdaki listeden dersi buraya sürükleyin ya da seçip Enter\'a basın.' : 'Sınıf seçin.',
      curLesson && CAN ? `
        <form class="dp-inline-edit" data-les-form autocomplete="off">
          <label class="dp-inline-field"><span>HDS</span><input class="form-control form-control-sm dp-w-num" type="number" name="hours" min="1" max="40" value="${curLesson.hours}" inputmode="numeric"></label>
          <label class="dp-inline-field"><span>Yer. Biç.</span><input class="form-control form-control-sm dp-mono dp-w-pat" name="pattern" maxlength="20" value="${esc(curLesson.pattern)}" data-buyuk-harf="hayir"></label>
          <button type="submit" class="btn btn-secondary btn-sm">${icon(I.save)} Kaydet</button>
          ${curLesson.group ? `<span class="dp-inline-note">Ortak ders: ${esc(groupMates(curLesson).join(', '))} sınıflarında da değişir.</span>` : ''}
        </form>` : '');

    const right = panel('Dersler', 'crs',
      '<th>Dersin Adı</th><th class="dp-c-num">HDS</th>',
      courses.map((c) => `<tr class="dp-row${c.id === u.course ? ' is-sel' : ''}${mine.some((l) => l.course === c.id) ? ' is-used' : ''}" data-id="${c.id}" tabindex="0"${CAN && curClass ? ' draggable="true" title="Ortadaki listeye sürükleyin"' : ''}>
          <td>${esc(c.name)}</td><td class="dp-c-num">${c.hours}</td></tr>`).join(''),
      'Ders yok. Önce Dersler penceresinden ekleyin.',
      CAN ? `<div class="dp-pane-foot"><button type="button" class="btn btn-primary btn-sm" data-o="give"${curClass ? '' : ' disabled'}>${icon(I.plus)} Ders ver ${kbd('Enter')}</button></div>` : '');

    b.innerHTML = `
      <div class="modal-body dp-cols-3">${readOnlyNote()}${left}${middle}${right}</div>
      ${footer(
        CAN ? `<button type="button" class="btn btn-secondary" data-o="copy"${curClass && mine.length ? '' : ' disabled'}>${icon(I.copy)} Ders Kopyala ${kbd('F4')}</button>`
          + `<button type="button" class="btn btn-secondary" data-o="ortak">${icon(I.link)} Ortak Ders Tanımlama ${kbd('F6')}</button>`
          + `<button type="button" class="btn btn-danger-soft" data-o="del"${curLesson ? '' : ' disabled'}>${icon(I.out)} Sil ${kbd('F7')}</button>` : '',
        `<button type="button" class="btn btn-secondary" data-o="print">${icon(I.print)} Yazdır ${kbd('F2')}</button><button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>`
      )}`;

    bindCol(b, 'cls', (id) => { if (id !== u.cls && !leaveForm('siniflarda-okutulan-dersler')) return; u.cls = id; u.lesson = null; u.focus = 'cls'; render('siniflarda-okutulan-dersler'); focusCol('siniflarda-okutulan-dersler', 'cls'); },
      () => focusCol('siniflarda-okutulan-dersler', 'crs'));
    bindCol(b, 'les', (id) => { if (id !== u.lesson && !leaveForm('siniflarda-okutulan-dersler')) return; u.lesson = id; u.focus = 'les'; render('siniflarda-okutulan-dersler'); focusCol('siniflarda-okutulan-dersler', 'les'); },
      () => { const inp = body('siniflarda-okutulan-dersler').querySelector('[data-les-form] [name=hours]'); if (inp) { inp.focus(); inp.select(); } });
    bindCol(b, 'crs', (id) => { if (!leaveForm('siniflarda-okutulan-dersler')) return; u.course = id; u.focus = 'crs'; render('siniflarda-okutulan-dersler'); focusCol('siniflarda-okutulan-dersler', 'crs'); },
      (id) => { u.course = id; giveLesson(); });
    const lesPane = b.querySelector('[data-pane="les"]');
    dragRows(b, 'crs', 'ders', (id) => { const c = courseMap.get(id); return c ? `${c.name} · ${c.hours} saat` : ''; }, () => lesPane.classList.add('is-drop-ok'));
    dropTarget(lesPane, 'ders', () => !!u.cls, (id) => { u.course = id; giveLesson(); });
    const lf = b.querySelector('[data-les-form]');
    if (lf) {
      lf.addEventListener('input', () => { u.dirty = true; });
      lf.addEventListener('submit', (e) => { e.preventDefault(); saveLessonRow(); });
      lf.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); u.dirty = false; render('siniflarda-okutulan-dersler'); focusCol('siniflarda-okutulan-dersler', 'les'); } });
    }
    b.querySelector('[data-o="give"]')?.addEventListener('click', giveLesson);
    b.querySelector('[data-o="copy"]')?.addEventListener('click', () => openWin('ders-kopyala'));
    b.querySelector('[data-o="ortak"]')?.addEventListener('click', () => openOrtak());
    b.querySelector('[data-o="del"]')?.addEventListener('click', removeLesson);
    b.querySelector('[data-o="print"]')?.addEventListener('click', printOkutulan);
  }

  async function giveLesson() {
    if (!CAN) return;
    const u = ui['siniflarda-okutulan-dersler'];
    if (!u.cls || !u.course || !leaveForm('siniflarda-okutulan-dersler')) return;
    const c = mapOf(S.courses).get(u.course);
    if (lessons().some((l) => l.class === u.cls && l.course === u.course)
      && !window.confirm(`${c ? c.name : 'Bu ders'} bu sınıfta zaten var. Bir kez daha verilsin mi?`)) return;
    const j = await post('ders_ver', { class_id: u.cls, course_id: u.course });
    if (j) {
      if (j.select) u.lesson = j.select;
      render('siniflarda-okutulan-dersler');
      focusCol('siniflarda-okutulan-dersler', 'crs');
    }
  }

  async function saveLessonRow() {
    if (!CAN) return;
    const u = ui['siniflarda-okutulan-dersler'];
    const f = body('siniflarda-okutulan-dersler').querySelector('[data-les-form]');
    if (!f || !u.lesson) return;
    const j = await post('ders_satir_kaydet', { id: u.lesson, hours: f.hours.value, pattern: f.pattern.value });
    if (j) { u.dirty = false; render('siniflarda-okutulan-dersler'); focusCol('siniflarda-okutulan-dersler', 'les'); }
  }

  async function removeLesson() {
    if (!CAN) return;
    const u = ui['siniflarda-okutulan-dersler'];
    if (!u.lesson) return;
    const mine = lessons().filter((l) => l.class === u.cls);
    const i = mine.findIndex((l) => l.id === u.lesson);
    const next = mine[i + 1] || mine[i - 1] || null;
    const j = await post('ders_cikar', { id: u.lesson });
    if (j) { u.dirty = false; u.lesson = next ? next.id : null; render('siniflarda-okutulan-dersler'); focusCol('siniflarda-okutulan-dersler', 'les'); }
  }

  // ── Ders Kopyala (Sınıflarda Okutulan Dersler → F4) ──────────
  function renderKopyala(b) {
    const src = ui['siniflarda-okutulan-dersler'].cls;
    const u = ui['ders-kopyala'];
    const cls = mapOf(S.classes).get(src);
    const srcLessons = lessons().filter((l) => l.class === src);
    const targets = liveClasses().filter((c) => c.id !== src);
    u.to = u.to.filter((id) => targets.some((c) => c.id === id));
    b.innerHTML = `
      <form class="dp-form-shell" data-form>
        <div class="modal-body">
          <p class="dp-lead">Kaynak: <strong>${esc(cls ? cls.name : '—')}</strong> · ${srcLessons.length} ders, ${srcLessons.reduce((a, l) => a + l.hours, 0)} saat.
          Seçtiğiniz sınıflara bu dersler verilir; sınıfta zaten olan ders atlanır. Öğretmen ve ortak ders kopyalanmaz.</p>
          <div class="dp-check-tools">
            <button type="button" class="btn btn-secondary btn-sm" data-k="all">Tümünü seç</button>
            <button type="button" class="btn btn-secondary btn-sm" data-k="none">Seçimi kaldır</button>
          </div>
          <div class="dp-check-grid" data-field="to">
            ${targets.map((c) => `<label class="dp-chip"><input type="checkbox" name="to" value="${c.id}"${u.to.includes(c.id) ? ' checked' : ''}><span>${esc(c.name)}</span><small class="dp-muted">${classTop(c.id)}/${classArea(c.id)}</small></label>`).join('')
              || '<span class="dp-muted">Kopyalanacak başka sınıf yok.</span>'}
          </div>
        </div>
        ${footer('', `<button type="button" class="btn btn-secondary" data-dp-close>Vazgeç</button><button type="submit" class="btn btn-primary">${icon(I.copy)} Kopyala ${kbd('F4')}</button>`)}
      </form>`;
    const f = b.querySelector('form');
    const sync = () => { u.to = Array.from(f.querySelectorAll('[name=to]:checked')).map((x) => +x.value); };
    f.addEventListener('change', sync);
    b.querySelector('[data-k="all"]').addEventListener('click', () => { f.querySelectorAll('[name=to]').forEach((x) => { x.checked = true; }); sync(); });
    b.querySelector('[data-k="none"]').addEventListener('click', () => { f.querySelectorAll('[name=to]').forEach((x) => { x.checked = false; }); sync(); });
    f.addEventListener('submit', (e) => { e.preventDefault(); copyLessons(); });
  }
  async function copyLessons() {
    if (!CAN) return;
    const u = ui['ders-kopyala'];
    if (!u.to.length) { toast('Derslerin kopyalanacağı sınıfı seçin.', 'warning'); return; }
    const j = await post('ders_kopyala', { from: ui['siniflarda-okutulan-dersler'].cls, to: u.to });
    if (j) { u.to = []; closeWin('ders-kopyala', true); }
  }

  // ── Ortak Ders Tanımlama (F6) ────────────────────────────────
  function openOrtak() {
    const u = ui['ortak-ders'];
    const l = lessons().find((x) => x.id === ui['siniflarda-okutulan-dersler'].lesson);
    if (l && u.course !== l.course) { u.course = l.course; u.staged = []; }
    openWin('ortak-ders');
  }
  function renderOrtak(b) {
    const u = ui['ortak-ders'];
    const courses = liveCourses().filter((c) => lessons().some((l) => l.course === c.id));
    if (!courses.some((c) => c.id === u.course)) { u.course = courses.length ? courses[0].id : null; u.staged = []; }
    const clsMap = mapOf(S.classes);
    const crsMap = mapOf(S.courses);
    const tMap = mapOf(S.teachers);
    const rows = u.course ? courseLessons(u.course) : [];
    u.staged = u.staged.filter((id) => rows.some((l) => l.id === id));
    if (!rows.some((l) => l.id === u.pick)) u.pick = rows.length ? rows[0].id : null;
    const lName = (l) => clsMap.get(l.class)?.name || '?';
    const groups = new Map();
    lessons().filter((l) => l.group).forEach((l) => { if (!groups.has(l.group)) groups.set(l.group, []); groups.get(l.group).push(l); });
    if (u.group && !groups.has(u.group)) u.group = null;
    if (!u.group && groups.size) u.group = groups.keys().next().value;
    const staged = rows.filter((l) => u.staged.includes(l.id));

    const left = `
      <div class="dp-pane-stack">
        ${panel('Dersler', 'oc', '<th class="dp-c-no">No</th><th>Dersin Adı</th><th class="dp-c-num">HDS</th>',
          courses.map((c, i) => `<tr class="dp-row${c.id === u.course ? ' is-sel' : ''}" data-id="${c.id}" tabindex="0"><td class="dp-c-no">${i + 1}</td><td>${esc(c.name)}</td><td class="dp-c-num">${c.hours}</td></tr>`).join(''),
          'Sınıflara henüz ders verilmedi.')}
        ${panel('Bu dersi okuyan sınıflar', 'ol', '<th>Sınıf</th><th>Dersin Adı</th><th class="dp-c-num">HDS</th>',
          rows.map((l) => `<tr class="dp-row${l.id === u.pick ? ' is-sel' : ''}${u.staged.includes(l.id) ? ' is-used' : ''}" data-id="${l.id}" tabindex="0"><td>${esc(lName(l))}</td><td>${esc(crsMap.get(l.course)?.name || '')} ${ortakTag(l)}</td><td class="dp-c-num">${l.hours}</td></tr>`).join(''),
          'Ders seçin.')}
      </div>`;
    const middle = panel('Birleştirilecek sınıflar', 'os', '<th>Sınıf</th><th>Dersin Adı</th><th class="dp-c-num">HDS</th><th>Öğretmen</th>',
      staged.map((l) => { const t = tMap.get(l.teacher); return `<tr class="dp-row" data-id="${l.id}" tabindex="0" title="Listeden çıkarmak için tıklayın"><td>${esc(lName(l))}</td><td>${esc(crsMap.get(l.course)?.name || '')}</td><td class="dp-c-num">${l.hours}</td><td class="dp-mono">${esc(t ? t.short || tName(t) : '')}</td></tr>`; }).join(''),
      'Soldaki listeden sınıfları seçin (Enter ya da çift tık).',
      CAN ? `<div class="dp-pane-foot"><button type="button" class="btn btn-primary btn-sm" data-r="merge"${staged.length >= 2 ? '' : ' disabled'}>${icon(I.link)} Birleştir</button></div>` : '');
    const gRows = [];
    groups.forEach((ls, gid) => ls.forEach((l, k) => gRows.push(
      `<tr class="dp-row${gid === u.group ? ' is-sel' : ''}${k === 0 ? ' dp-group-first' : ''}" data-id="${gid}" tabindex="${k === 0 ? 0 : -1}"><td>${esc(lName(l))}</td><td>${esc(crsMap.get(l.course)?.name || '')}</td><td class="dp-c-num">${l.hours}</td></tr>`)));
    const right = panel('Ortak dersler', 'og', '<th>Sınıf</th><th>Dersin Adı</th><th class="dp-c-num">HDS</th>', gRows.join(''), 'Tanımlı ortak ders yok.',
      CAN ? `<div class="dp-pane-foot"><button type="button" class="btn btn-danger-soft btn-sm" data-r="split"${u.group ? '' : ' disabled'}>${icon(I.unlink)} Çöz</button></div>` : '');

    b.innerHTML = `
      <div class="modal-body dp-cols-3">${readOnlyNote()}${left}${middle}${right}
        <p class="dp-field-hint dp-cols-span">Ortak derste sınıflar aynı saatte birlikte ders görür ve tek öğretmene atanır. Sınıflardan birine öğretmen verilmişse o öğretmen hepsine geçer.</p>
      </div>
      ${footer('', '<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>')}`;
    const re = (col) => { render('ortak-ders'); focusCol('ortak-ders', col); };
    bindCol(b, 'oc', (id) => { if (u.course !== id) { u.course = id; u.staged = []; u.pick = null; } re('oc'); }, () => focusCol('ortak-ders', 'ol'));
    const toggle = (id) => { u.pick = id; u.staged = u.staged.includes(id) ? u.staged.filter((x) => x !== id) : [...u.staged, id]; re('ol'); };
    bindCol(b, 'ol', (id) => { u.pick = id; re('ol'); }, toggle);
    bindCol(b, 'os', (id) => { u.staged = u.staged.filter((x) => x !== id); re('os'); }, (id) => { u.staged = u.staged.filter((x) => x !== id); re('os'); });
    bindCol(b, 'og', (id) => { u.group = id; re('og'); }, null);
    b.querySelector('[data-r="merge"]')?.addEventListener('click', async () => {
      const j = await post('ortak_birlestir', { ids: u.staged });
      if (j) { u.staged = []; const l = lessons().find((x) => x.id === j.select); if (l) u.group = l.group; render('ortak-ders'); focusCol('ortak-ders', 'og'); }
    });
    b.querySelector('[data-r="split"]')?.addEventListener('click', async () => {
      if (!u.group) return;
      const j = await post('ortak_coz', { group: u.group });
      if (j) { u.group = null; render('ortak-ders'); focusCol('ortak-ders', 'og'); }
    });
  }

  // ── Öğretmenlere Ders Atanması ───────────────────────────────
  function renderAtama(b) {
    const u = ui['ogretmenlere-ders-atanmasi'];
    const mode = settings().assign_mode === 'sinif' ? 'sinif' : 'ders';
    const teachers = liveTeachers();
    const clsMap = mapOf(S.classes);
    const crsMap = mapOf(S.courses);
    const tMap = mapOf(S.teachers);
    if (!teachers.some((t) => t.id === u.teacher)) { u.teacher = teachers.length ? teachers[0].id : null; u.course = null; u.lesson = null; }
    const curT = tMap.get(u.teacher) || null;
    const branches = new Set(curT ? curT.branches : []);
    const may = (courseId) => canTeach(curT, courseId);
    const order = new Map((S.classes || []).map((c, i) => [c.id, i]));
    const mine = lessons().filter((l) => l.teacher === u.teacher)
      .sort((a, b2) => (order.get(a.class) ?? 999) - (order.get(b2.class) ?? 999) || a.id - b2.id);
    if (!mine.some((l) => l.id === u.mine)) u.mine = null;
    const cName = (l) => clsMap.get(l.class)?.name || '?';
    const tCell = (l) => {
      const t = l.teacher ? tMap.get(l.teacher) : null;
      return t ? `<span title="${esc(tName(t))}">${esc(tName(t))}</span>` : '<span class="dp-muted">—</span>';
    };

    const topList = panel('Öğretmenler', 'at',
      '<th class="dp-c-no">No</th><th>Adı Soyadı</th><th>Branşı</th><th class="dp-c-num" title="Atanan toplam saat">Top.</th>',
      teachers.map((t, i) => {
        const n = teacherTop(t.id);
        const area = teacherArea(t.id);
        const full = n >= area;
        return `<tr class="dp-row${t.id === u.teacher ? ' is-sel' : ''}" data-id="${t.id}" tabindex="0">
          <td class="dp-c-no${full ? ' dp-num-over' : ''}" title="${full ? 'Boş yeri kalmadı' : ''}">${i + 1}</td><td>${esc(tName(t))}</td>
          <td class="dp-c-wrap dp-muted">${esc(t.branches.map((id) => crsMap.get(id)?.name).filter(Boolean).join(', '))}</td>
          <td class="dp-c-num">${n || ''}</td></tr>`;
      }).join(''), 'Öğretmen yok. Önce Öğretmenler penceresinden ekleyin.');
    const mineList = panel(`Öğretmenin okuttuğu dersler${curT ? ` <span class="dp-pane-sub">${teacherTop(curT.id)} / ${teacherArea(curT.id)} saat</span>` : ''}`, 'am',
      '<th>Sınıf</th><th>Dersin Adı</th><th>Kısa Adı</th><th class="dp-c-num">H</th>',
      mine.map((l) => `<tr class="dp-row${l.id === u.mine ? ' is-sel' : ''}" data-id="${l.id}" tabindex="0"><td>${esc(cName(l))}</td><td>${esc(crsMap.get(l.course)?.name || '')} ${ortakTag(l)}${may(l.course) ? '' : ' <span class="dp-tag dp-tag-off" title="Bu ders öğretmenin branşlarında yok">Branş dışı</span>'}</td><td class="dp-mono">${esc(crsMap.get(l.course)?.code || '')}</td><td class="dp-c-num">${l.hours}</td></tr>`).join(''),
      curT ? (CAN ? 'Bu öğretmene ders verilmedi. Ortadaki listeden dersi buraya sürükleyin.' : 'Bu öğretmene ders verilmedi.') : 'Öğretmen seçin.');
    const left = `<div class="dp-pane-stack">${topList}${mineList}</div>`;

    let rightRows;
    let midRows;
    if (mode === 'ders') {
      // Öğretmenin branşındaki dersler üstte
      midRows = liveCourses().filter((c) => lessons().some((l) => l.course === c.id))
        .sort((x, y) => (may(y.id) ? 1 : 0) - (may(x.id) ? 1 : 0));
      if (!midRows.some((c) => c.id === u.course)) {
        const hasEmpty = (c) => may(c.id) && lessons().some((l) => l.course === c.id && !l.teacher);
        u.course = (midRows.find(hasEmpty) || midRows[0] || { id: null }).id;
      }
      rightRows = u.course ? courseLessons(u.course) : [];
    } else {
      midRows = liveClasses();
      if (!midRows.some((c) => c.id === u.cls)) u.cls = midRows.length ? midRows[0].id : null;
      rightRows = lessons().filter((l) => l.class === u.cls);
    }
    if (!rightRows.some((l) => l.id === u.lesson)) u.lesson = (rightRows.find((l) => !l.teacher && may(l.course)) || rightRows.find((l) => !l.teacher) || rightRows[0] || { id: null }).id;
    const rightSel = rightRows.find((l) => l.id === u.lesson);
    const giveBtn = CAN ? `<div class="dp-pane-foot"><button type="button" class="btn btn-primary btn-sm" data-a="give"${curT && rightSel && may(rightSel.course) ? '' : ' disabled'}>${icon(I.plus)} Öğretmene ver ${kbd('Enter')}</button></div>` : '';
    const rCls = (l) => `dp-row${l.id === u.lesson ? ' is-sel' : ''}${l.teacher ? '' : ' is-empty'}${branches.has(l.course) ? ' is-branch' : ''}${may(l.course) ? '' : ' is-off'}`;
    const rAttr = (l) => `${CAN ? ' draggable="true"' : ''}${may(l.course) ? '' : ' title="Seçili öğretmenin branşı dışında"'}`;
    let middle;
    let right;
    if (mode === 'ders') {
      middle = panel('Dersler', 'ac', '<th>Dersin Adı</th><th class="dp-c-num">HDS</th><th class="dp-c-num" title="Öğretmeni atanmamış sınıf">Boş</th>',
        midRows.map((c) => {
          const empty = lessons().filter((l) => l.course === c.id && !l.teacher).length;
          return `<tr class="dp-row${c.id === u.course ? ' is-sel' : ''}${branches.has(c.id) ? ' is-branch' : ''}${may(c.id) ? '' : ' is-off'}" data-id="${c.id}" tabindex="0"${may(c.id) ? '' : ' title="Seçili öğretmenin branşı dışında"'}><td>${esc(c.name)}</td><td class="dp-c-num">${c.hours}</td><td class="dp-c-num">${empty || ''}</td></tr>`;
        }).join(''), 'Sınıflara henüz ders verilmedi (Sınıflarda Okutulan Dersler).');
      right = panel('Dersin okutulduğu sınıflar', 'ar', '<th class="dp-c-no">No</th><th>Sınıf</th><th class="dp-c-num">H</th><th>Öğretmen</th>',
        rightRows.map((l, i) => `<tr class="${rCls(l)}" data-id="${l.id}" tabindex="0"${rAttr(l)}><td class="dp-c-no">${i + 1}</td><td>${esc(cName(l))} ${ortakTag(l)}</td><td class="dp-c-num">${l.hours}</td><td>${tCell(l)}</td></tr>`).join(''),
        'Ders seçin.', giveBtn);
    } else {
      middle = panel('Sınıflar', 'ac', '<th>Sınıfın Adı</th><th class="dp-c-num">Top.</th><th class="dp-c-num" title="Öğretmeni atanmamış ders">Boş</th>',
        midRows.map((c) => {
          const empty = lessons().filter((l) => l.class === c.id && !l.teacher).length;
          return `<tr class="dp-row${c.id === u.cls ? ' is-sel' : ''}" data-id="${c.id}" tabindex="0"><td>${esc(c.name)}</td><td class="dp-c-num">${classTop(c.id) || ''}</td><td class="dp-c-num">${empty || ''}</td></tr>`;
        }).join(''), 'Şube yok.');
      right = panel('Sınıfta okutulan dersler', 'ar', '<th class="dp-c-no">No</th><th>Dersin Adı</th><th class="dp-c-num">HDS</th><th>Öğretmen</th>',
        rightRows.map((l, i) => `<tr class="${rCls(l)}" data-id="${l.id}" tabindex="0"${rAttr(l)}><td class="dp-c-no">${i + 1}</td><td>${esc(crsMap.get(l.course)?.name || '')} ${ortakTag(l)}</td><td class="dp-c-num">${l.hours}</td><td>${tCell(l)}</td></tr>`).join(''),
        'Bu sınıfa ders verilmedi.', giveBtn);
    }

    const hint = curT && S.branches_ready && !curT.branches.length
      ? `<strong class="dp-pg-warn">${esc(tName(curT))} için branş seçilmemiş; ders atamak için Öğretmenler penceresinden branşını ekleyin.</strong>`
      : 'Ortadaki listeden dersi öğretmenin üstüne ya da «okuttuğu dersler» kutusuna sürükleyin (veya seçip Enter). Öğretmen yalnız branşındaki dersleri alır.';
    b.innerHTML = `
      <div class="modal-body dp-cols-3">
        ${readOnlyNote()}
        <div class="dp-mode dp-cols-span" role="group" aria-label="Atama biçimi">
          <span class="dp-mode-label">Göster:</span>
          <button type="button" class="dp-seg${mode === 'ders' ? ' is-on' : ''}" data-mode="ders"${dis}>Derslere göre</button>
          <button type="button" class="dp-seg${mode === 'sinif' ? ' is-on' : ''}" data-mode="sinif"${dis}>Sınıflara göre</button>
          <span class="dp-muted dp-mode-hint">${hint}</span>
        </div>
        ${left}${right}${middle}
      </div>
      ${footer(
        CAN ? `<button type="button" class="btn btn-danger-soft" data-a="drop"${u.mine ? '' : ' disabled'}>${icon(I.out)} Öğretmenden al ${kbd('F7')}</button>` : '',
        `<button type="button" class="btn btn-secondary" data-a="empty">${icon(I.list)} Boş Dersler ${kbd('F6')}</button><button type="button" class="btn btn-secondary" data-a="print">${icon(I.print)} Yazdır ${kbd('F2')}</button><button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>`
      )}`;
    const N = 'ogretmenlere-ders-atanmasi';
    const re = (col) => { render(N); focusCol(N, col); };
    bindCol(b, 'at', (id) => { pickTeacher(id); re('at'); }, () => focusCol(N, 'ac'));
    bindCol(b, 'am', (id) => { u.mine = id; re('am'); }, null);
    bindCol(b, 'ac', (id) => { if (mode === 'ders') u.course = id; else u.cls = id; u.lesson = null; re('ac'); }, () => focusCol(N, 'ar'));
    bindCol(b, 'ar', (id) => { u.lesson = id; re('ar'); }, (id) => { u.lesson = id; assignLesson(); });
    b.querySelector('[data-a="give"]')?.addEventListener('click', () => assignLesson());
    // Sürükle-bırak: ortadaki ders → öğretmen satırı ya da «Öğretmenin okuttuğu dersler»
    const lessonOf = (id) => lessons().find((x) => x.id === id);
    const fits = (tid, id) => { const l = lessonOf(id); return !!l && l.teacher !== tid && canTeach(tMap.get(tid), l.course); };
    const minePane = b.querySelector('[data-pane="am"]');
    const tRows = Array.from(b.querySelectorAll('[data-col="at"] .dp-row'));
    dragRows(b, 'ar', 'atama', (id) => { const l = lessonOf(id); return l ? `${[cName(l), ...groupMates(l)].join(', ')} · ${crsMap.get(l.course)?.name || ''} · ${l.hours} saat` : ''; }, (id) => {
      minePane.classList.add(fits(u.teacher, id) ? 'is-drop-ok' : 'is-drop-no');
      tRows.forEach((tr) => tr.classList.add(fits(+tr.dataset.id, id) ? 'is-drop-ok' : 'is-drop-no'));
    });
    const giveTo = (tid) => (id) => { u.lesson = id; assignLesson(tid); };
    dropTarget(minePane, 'atama', (id) => fits(u.teacher, id), (id) => giveTo(u.teacher)(id));
    tRows.forEach((tr) => dropTarget(tr, 'atama', (id) => fits(+tr.dataset.id, id), giveTo(+tr.dataset.id)));
    b.querySelector('[data-a="drop"]')?.addEventListener('click', dropLesson);
    b.querySelector('[data-a="empty"]').addEventListener('click', () => openWin('bos-dersler'));
    b.querySelector('[data-a="print"]').addEventListener('click', printAtama);
    b.querySelectorAll('[data-mode]').forEach((btn) => btn.addEventListener('click', async () => {
      if (!CAN || btn.dataset.mode === mode) return;
      const j = await post('atama_bicimi', { assign_mode: btn.dataset.mode });
      if (j) { u.lesson = null; render(N); }
    }));
  }

  /** Öğretmen seçimi: ekrandaki ders branşında değilse branşındaki ilk derse geçilir. */
  function pickTeacher(id) {
    const u = ui['ogretmenlere-ders-atanmasi'];
    if (u.teacher === id) return;
    const t = (S.teachers || []).find((x) => x.id === id);
    u.teacher = id;
    u.mine = null;
    if (settings().assign_mode === 'sinif') u.lesson = null;
    else if (u.course && !canTeach(t, u.course)) { u.course = null; u.lesson = null; }
  }

  /** Seçili dersi öğretmene verir; teacherId verilirse (sürükle-bırak) o öğretmene. */
  async function assignLesson(teacherId) {
    if (!CAN) return;
    const u = ui['ogretmenlere-ders-atanmasi'];
    const tid = teacherId || u.teacher;
    if (!tid || !u.lesson) return;
    const l = lessons().find((x) => x.id === u.lesson);
    const tMap = mapOf(S.teachers);
    if (l && !canTeach(tMap.get(tid), l.course)) {
      toast(`${mapOf(S.courses).get(l.course)?.name || 'Bu ders'} dersi ${tName(tMap.get(tid))} öğretmeninin branşında değil.`, 'warning');
      return;
    }
    if (l && l.teacher && l.teacher !== tid) {
      if (!window.confirm(`Bu ders şu an ${tName(tMap.get(l.teacher))} öğretmeninde. ${tName(tMap.get(tid))} öğretmenine verilsin mi?`)) return;
    }
    const j = await post('ogretmen_ver', { lesson_id: u.lesson, teacher_id: tid });
    if (j) {
      u.teacher = tid;
      // Sıradaki boş satıra geç (art arda Enter ile atama)
      const N = 'ogretmenlere-ders-atanmasi';
      const rows = Array.from(body(N).querySelectorAll('[data-col="ar"] .dp-row')).map((tr) => +tr.dataset.id);
      const i = rows.indexOf(u.lesson);
      const next = rows.slice(i + 1).find((id) => { const x = lessons().find((y) => y.id === id); return x && !x.teacher && canTeach(tMap.get(tid), x.course); });
      if (next) u.lesson = next;
      render(N);
      focusCol(N, 'ar');
    }
  }
  async function dropLesson() {
    if (!CAN) return;
    const u = ui['ogretmenlere-ders-atanmasi'];
    if (!u.mine) return;
    const j = await post('ogretmen_birak', { lesson_id: u.mine });
    if (j) { u.mine = null; render('ogretmenlere-ders-atanmasi'); focusCol('ogretmenlere-ders-atanmasi', 'am'); }
  }

  // ── Boş Dersler (F6) ─────────────────────────────────────────
  function emptyLessons() {
    const seen = new Set();
    const order = new Map((S.classes || []).map((c, i) => [c.id, i]));
    return lessons().filter((l) => !l.teacher)
      .sort((a, b) => (order.get(a.class) ?? 999) - (order.get(b.class) ?? 999) || a.id - b.id)
      .filter((l) => { if (!l.group) return true; if (seen.has(l.group)) return false; seen.add(l.group); return true; });
  }
  function renderBos(b) {
    const u = ui['bos-dersler'];
    const list = emptyLessons();
    const clsMap = mapOf(S.classes);
    const crsMap = mapOf(S.courses);
    if (!list.some((l) => l.id === u.sel)) u.sel = list.length ? list[0].id : null;
    const names = (l) => [clsMap.get(l.class)?.name || '?', ...groupMates(l)].join(', ');
    b.innerHTML = `
      <div class="modal-body">
        <div class="dp-list-scroll dp-list-tall" data-col="bd">
          <table class="dp-table dp-table-compact" data-no-scroll-wrap>
            <thead><tr><th class="dp-c-no">No</th><th>Sınıf</th><th>Dersin Adı</th><th class="dp-c-num">HDS</th></tr></thead>
            <tbody>${list.map((l, i) => `<tr class="dp-row${l.id === u.sel ? ' is-sel' : ''}" data-id="${l.id}" tabindex="0"><td class="dp-c-no">${i + 1}</td><td>${esc(names(l))}</td><td>${esc(crsMap.get(l.course)?.name || '')} ${ortakTag(l)}</td><td class="dp-c-num">${l.hours}</td></tr>`).join('')
              || '<tr><td colspan="4" class="dp-empty-row">Öğretmeni atanmamış ders yok.</td></tr>'}</tbody>
          </table>
        </div>
        <div class="dp-list-foot"><span>${list.length} ders · ${list.reduce((a, l) => a + l.hours, 0)} saat öğretmen bekliyor</span></div>
      </div>
      ${footer('', `<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button><button type="button" class="btn btn-primary" data-b="go"${u.sel ? '' : ' disabled'}>Git ${kbd('Enter')}</button>`)}`;
    bindCol(b, 'bd', (id) => { u.sel = id; render('bos-dersler'); focusCol('bos-dersler', 'bd'); }, (id) => { u.sel = id; goEmpty(); });
    b.querySelector('[data-b="go"]').addEventListener('click', goEmpty);
  }
  function goEmpty() {
    const l = lessons().find((x) => x.id === ui['bos-dersler'].sel);
    if (!l) return;
    const a = ui['ogretmenlere-ders-atanmasi'];
    if (settings().assign_mode === 'sinif') a.cls = l.class; else a.course = l.course;
    a.lesson = l.id;
    // Seçili öğretmen bu dersi alamıyorsa branşı uyan ilk öğretmene geç
    const able = liveTeachers().filter((t) => canTeach(t, l.course));
    if (able.length && !able.some((t) => t.id === a.teacher)) { a.teacher = able[0].id; a.mine = null; }
    closeWin('bos-dersler', true);
    render('ogretmenlere-ders-atanmasi');
    focusCol('ogretmenlere-ders-atanmasi', 'ar');
  }

  // ════════════════════════════════════════════════════════════════
  // 3. AŞAMA — PROGRAM IZGARASI
  // Öğretmenlerin / Sınıfların Ders Programı (tek pencere, iki sekme) ·
  // elle yerleştirme (tıkla, sürükle-bırak) · renkli uygunluk · kilit ·
  // F8 kapat / aç · Tümünü temizle · Öğretmene Özel Ayarlar · Yeni Tablo
  // Uygunluk kuralları sunucudaki DersProgrami::cellState / remainingBlocks ile aynı.
  // ════════════════════════════════════════════════════════════════
  // Ana ekranda tek «Ders Programı» düğmesi; pencere son kullanılan sekmede açılır (eski adlar da çalışır)
  const PROG_OPEN = { 'ders-programi': '', 'ogretmen-programlari': 'ogretmen', 'sinif-programlari': 'sinif' };
  const STATE_TITLE = {
    ok: 'Uygun: öğretmen ve sınıf boş',
    one: 'Öğretmenin bu saatte başka dersi var, sınıf boş',
    both: 'Öğretmen de sınıf da bu saatte dolu',
    t_closed: 'Öğretmen bu saatte kapalı',
    c_busy: 'Sınıfın bu saatte başka dersi var',
    c_closed: 'Sınıf bu saatte ders almıyor ya da kapalı',
  };
  const keyDP = (d, p) => `${d}-${p}`;
  const unitKey = (l) => (l.group ? `g${l.group}` : `l${l.id}`);
  /** Ortak dersteki tüm satırlar (ortak değilse yalnız kendisi). */
  const membersOf = (l) => (l.group ? lessons().filter((x) => x.group === l.group) : [l]);
  /** Ortak dersin temsil satırı (sınıf sırasına göre ilk). */
  function repOf(l) {
    if (!l.group) return l;
    const order = new Map((S.classes || []).map((c, i) => [c.id, i]));
    return membersOf(l).sort((a, b) => (order.get(a.class) ?? 999) - (order.get(b.class) ?? 999) || a.id - b.id)[0];
  }
  function closedSet(type, id) {
    const rows = (S.closed && S.closed[type] && S.closed[type][id]) || [];
    return new Set(rows.map(([d, p]) => keyDP(d, p)));
  }
  const closedCount = (type, id) => closedSet(type, id).size;
  const classOpenAt = (cid, d, p) => {
    const r = S.class_days && S.class_days[cid] && S.class_days[cid][d];
    return !r || (r[0] >= 1 && p >= r[0] && p <= r[1]);
  };

  /** Yerleşim dizini: ders → bloklar; öğretmen / sınıf → dolu kutu → ders. */
  function progIndex() {
    const lMap = mapOf(lessons());
    const byLesson = new Map();
    const tBusy = new Map();
    const cBusy = new Map();
    const put = (map, id, k, lid) => { let m = map.get(id); if (!m) map.set(id, (m = new Map())); if (!m.has(k)) m.set(k, lid); };
    (S.placements || []).forEach((p) => {
      const l = lMap.get(p.lesson);
      if (!l) return;
      let bl = byLesson.get(p.lesson);
      if (!bl) byLesson.set(p.lesson, (bl = new Map()));
      let b = bl.get(p.block);
      if (!b) bl.set(p.block, (b = { block: p.block, day: p.day, periods: [], locked: false }));
      b.periods.push(p.period);
      b.locked = b.locked || !!p.locked;
      const k = keyDP(p.day, p.period);
      if (l.teacher) put(tBusy, l.teacher, k, p.lesson);
      put(cBusy, l.class, k, p.lesson);
    });
    byLesson.forEach((bl) => bl.forEach((b) => b.periods.sort((x, y) => x - y)));
    return { lMap, byLesson, tBusy, cBusy };
  }
  /** Dersin yerleşmiş saati. */
  const placedHours = (X, lid) => Array.from((X.byLesson.get(lid) || new Map()).values()).reduce((a, b) => a + b.periods.length, 0);
  /** Bir kutudaki bloğun numarası. */
  function blockAt(X, lid, d, p) {
    for (const b of (X.byLesson.get(lid) || new Map()).values()) if (b.day === d && b.periods.includes(p)) return b;
    return null;
  }

  /** Yerleşim biçiminin blokları (büyükten küçüğe; geçersiz biçim → 1'er saat). */
  function patternBlocks(pattern, hours) {
    if (hours < 1) return [];
    let parts = [];
    for (const raw of String(pattern || '').split('+')) {
      const s = raw.trim();
      if (!/^\d+$/.test(s) || +s < 1) { parts = []; break; }
      parts.push(+s);
    }
    if (!parts.length || parts.reduce((a, b) => a + b, 0) !== hours) parts = Array(hours).fill(1);
    return parts.sort((a, b) => b - a);
  }
  function remainingBlocks(pattern, hours, placedSizes) {
    let rest = patternBlocks(pattern, hours);
    const unmatched = [];
    placedSizes.forEach((s) => {
      const i = rest.indexOf(s);
      if (i < 0) unmatched.push(s); else rest.splice(i, 1);
    });
    unmatched.forEach((s0) => {
      let s = s0;
      rest.sort((a, b) => a - b);
      while (s > 0 && rest.length) {
        if (rest[0] <= s) s -= rest.shift();
        else { rest[0] -= s; s = 0; }
      }
    });
    return rest.filter((v) => v > 0).sort((a, b) => b - a);
  }
  const restOf = (X, l) => remainingBlocks(l.pattern, l.hours, Array.from((X.byLesson.get(l.id) || new Map()).values()).map((b) => b.periods.length));

  /** Seçili ders için uygunluk bağlamı; exBlock = taşınan bloğun kendi kutuları boş sayılır. */
  function ctxFor(l, exBlock) {
    const mem = membersOf(l);
    const ids = new Set(mem.map((m) => m.id));
    const lMap = mapOf(lessons());
    const clsMap = mapOf(S.classes);
    const tB = new Set();
    const cB = new Map(mem.map((m) => [m.class, new Set()]));
    (S.placements || []).forEach((p) => {
      if (exBlock != null && ids.has(p.lesson) && p.block === exBlock) return;
      const x = lMap.get(p.lesson);
      if (!x) return;
      const k = keyDP(p.day, p.period);
      if (l.teacher && x.teacher === l.teacher) tB.add(k);
      if (cB.has(x.class)) cB.get(x.class).add(k);
    });
    return {
      teacher: { closed: l.teacher ? closedSet('ogretmen', l.teacher) : new Set(), busy: tB },
      classes: mem.map((m) => ({ id: m.class, name: clsMap.get(m.class)?.name || '?', closed: closedSet('sinif', m.class), busy: cB.get(m.class) })),
    };
  }
  /** Boş kutunun renk durumu (DersProgrami::cellState ile aynı öncelik). */
  function cellState(ctx, d, p) {
    const k = keyDP(d, p);
    if (ctx.teacher.closed.has(k)) return 't_closed';
    let cClosed = false;
    let cBusy = false;
    ctx.classes.forEach((c) => {
      if (!classOpenAt(c.id, d, p) || c.closed.has(k)) cClosed = true;
      else if (c.busy.has(k)) cBusy = true;
    });
    if (cClosed) return 'c_closed';
    const tBusy = ctx.teacher.busy.has(k);
    if (tBusy && cBusy) return 'both';
    if (tBusy) return 'one';
    return cBusy ? 'c_busy' : 'ok';
  }

  /** Öğretmenin okuttuğu dersler: ortak ders bir satır (temsil satırı). */
  function teacherUnits(tid) {
    const seen = new Set();
    const order = new Map((S.classes || []).map((c, i) => [c.id, i]));
    return lessons().filter((l) => l.teacher === tid)
      .sort((a, b) => (order.get(a.class) ?? 999) - (order.get(b.class) ?? 999) || a.id - b.id)
      .filter((l) => { const k = unitKey(l); if (seen.has(k)) return false; seen.add(k); return true; });
  }
  const unitClasses = (l) => { const m = mapOf(S.classes); return membersOf(repOf(l)).map((x) => m.get(x.class)?.name || '?'); };
  const PALETTE = ['var(--dp-pal-1)', 'var(--dp-pal-2)', 'var(--dp-pal-3)', 'var(--dp-pal-4)', 'var(--dp-pal-5)', 'var(--dp-pal-6)', 'var(--dp-pal-7)', 'var(--dp-pal-8)'];
  function courseColor(cid) {
    const c = (S.courses || []).find((x) => x.id === cid);
    const hex = c && /^#[0-9a-fA-F]{6}$/.test(c.color || '') ? c.color : '';
    return hex || PALETTE[Math.abs(cid || 0) % PALETTE.length];
  }
  /** Tüm programın toplamı (ortak ders bir kez). */
  function programTotals(X) {
    const seen = new Set();
    let total = 0;
    let placed = 0;
    lessons().forEach((l) => {
      if (!l.teacher) return; // öğretmeni atanmamış ders programda gösterilmez (Rapor'da listelenir)
      const k = unitKey(l);
      if (seen.has(k)) return;
      seen.add(k);
      total += l.hours;
      placed += placedHours(X, l.id);
    });
    return { total, placed, rest: Math.max(0, total - placed) };
  }

  function renderProgram(b) {
    const u = ui.program;
    const X = progIndex();
    const tMap = mapOf(S.teachers);
    const crsMap = mapOf(S.courses);
    const clsMap = mapOf(S.classes);
    const teachers = liveTeachers();
    const classes = liveClasses();
    if (!teachers.some((t) => t.id === u.teacher)) u.teacher = teachers.length ? teachers[0].id : null;
    if (!classes.some((c) => c.id === u.cls)) u.cls = classes.length ? classes[0].id : null;
    const isT = u.tab === 'ogretmen';
    const ownerId = isT ? u.teacher : u.cls;

    // Seçili ders bu sekmenin sahibine ait değilse bırakılır
    let sel = u.lesson ? X.lMap.get(u.lesson) || null : null;
    if (sel && (isT ? sel.teacher !== u.teacher : sel.class !== u.cls || !sel.teacher)) sel = null;
    if (sel && isT) sel = repOf(sel);
    u.lesson = sel ? sel.id : null;
    if (!sel || !(X.byLesson.get(sel.id) || new Map()).has(u.block)) u.block = null;
    const sc = settings();
    const pc = sc.period_count;
    const dc = sc.day_count;
    u.cur = { d: Math.min(Math.max(1, u.cur.d), dc), p: Math.min(Math.max(1, u.cur.p), pc) };

    // ── Sol: sahip listesi, orta: dersler ──
    const ownerBusy = (isT ? X.tBusy : X.cBusy).get(ownerId) || new Map();
    let ownerList;
    let lessonRows;
    if (isT) {
      ownerList = panel('Öğretmenler', 'po',
        '<th class="dp-c-no">No</th><th>Adı Soyadı</th><th class="dp-c-num" title="Toplam ders saati">T</th><th class="dp-c-num" title="Yerleşmemiş saat">K</th>',
        teachers.map((t, i) => {
          const tot = teacherTop(t.id);
          const k = Math.max(0, tot - ((X.tBusy.get(t.id) || new Map()).size));
          return `<tr class="dp-row${t.id === u.teacher ? ' is-sel' : ''}" data-id="${t.id}" tabindex="0"><td class="dp-c-no">${i + 1}</td><td>${esc(tName(t))}</td><td class="dp-c-num">${tot || ''}</td><td class="dp-c-num${k ? ' dp-num-rest' : ''}">${tot ? k : ''}</td></tr>`;
        }).join(''), 'Öğretmen yok. Önce Öğretmenler penceresinden ekleyin.');
      const units = u.teacher ? teacherUnits(u.teacher) : [];
      lessonRows = panel('Öğretmenin dersleri', 'pl',
        '<th>Sınıf</th><th>Dersin Adı</th><th>Kısa Adı</th><th class="dp-c-num">H</th><th class="dp-c-num" title="Yerleşmemiş saat">K</th><th title="Yerleşmemiş bloklar">Kalan blok</th>',
        units.map((l) => {
          const rest = restOf(X, l);
          const k = l.hours - placedHours(X, l.id);
          return `<tr class="dp-row${l.id === u.lesson ? ' is-sel' : ''}${k <= 0 ? ' dp-row-done' : ''}" data-id="${l.id}" tabindex="0"${CAN && rest.length ? ' draggable="true"' : ''}>
            <td class="dp-c-wrap">${esc(unitClasses(l).join(', '))}</td><td>${esc(crsMap.get(l.course)?.name || '')} ${ortakTag(l)}</td>
            <td class="dp-mono">${esc(crsMap.get(l.course)?.code || '')}</td><td class="dp-c-num">${l.hours}</td>
            <td class="dp-c-num${k > 0 ? ' dp-num-rest' : ''}">${Math.max(0, k)}</td><td class="dp-mono dp-muted">${rest.join('+') || '✓'}</td></tr>`;
        }).join(''), u.teacher ? 'Bu öğretmene ders atanmadı (Öğretmenlere Ders Atanması).' : 'Öğretmen seçin.');
    } else {
      ownerList = panel('Sınıflar', 'po',
        '<th class="dp-c-no">No</th><th>Sınıfın Adı</th><th class="dp-c-num" title="Toplam ders saati">Top.</th><th class="dp-c-num" title="Yerleşmemiş saat">K</th>',
        classes.map((c, i) => {
          const tot = classTopAssigned(c.id);
          const k = Math.max(0, tot - ((X.cBusy.get(c.id) || new Map()).size));
          return `<tr class="dp-row${c.id === u.cls ? ' is-sel' : ''}" data-id="${c.id}" tabindex="0"><td class="dp-c-no">${i + 1}</td><td>${esc(c.name)}</td><td class="dp-c-num">${tot || ''}</td><td class="dp-c-num${k ? ' dp-num-rest' : ''}">${tot ? k : ''}</td></tr>`;
        }).join(''), 'Şube yok. Önce Sınıflar penceresinden ekleyin.');
      // Öğretmeni atanmamış dersler sınıf programında gösterilmez (yerleşemezler; Rapor'da listelenir)
      const mine = lessons().filter((l) => l.class === u.cls && l.teacher);
      lessonRows = panel('Sınıfın dersleri', 'pl',
        '<th>Dersin Adı</th><th class="dp-c-num">H</th><th>Öğretmen</th><th class="dp-c-num" title="Yerleşmemiş saat">K</th><th title="Yerleşmemiş bloklar">Kalan blok</th>',
        mine.map((l) => {
          const rest = restOf(X, l);
          const k = l.hours - placedHours(X, l.id);
          const t = l.teacher ? tMap.get(l.teacher) : null;
          return `<tr class="dp-row${l.id === u.lesson ? ' is-sel' : ''}${k <= 0 ? ' dp-row-done' : ''}" data-id="${l.id}" tabindex="0"${CAN && rest.length && l.teacher ? ' draggable="true"' : ''}>
            <td>${esc(crsMap.get(l.course)?.name || '')} ${ortakTag(l)}</td><td class="dp-c-num">${l.hours}</td>
            <td>${t ? esc(tName(t)) : '<span class="dp-num-over">Atanmadı</span>'}</td>
            <td class="dp-c-num${k > 0 ? ' dp-num-rest' : ''}">${Math.max(0, k)}</td><td class="dp-mono dp-muted">${rest.join('+') || '✓'}</td></tr>`;
        }).join(''), u.cls ? 'Bu sınıfın öğretmeni atanmış dersi yok (Öğretmenlere Ders Atanması).' : 'Sınıf seçin.');
    }

    // ── Sağ: özet + renkler ──
    const own = isT ? teacherTop(ownerId || 0) : classTopAssigned(ownerId || 0);
    const ownPlaced = ownerBusy.size;
    const all = programTotals(X);
    const legend = [
      ['ok', 'Uygun'], ['one', 'Öğretmen başka derste'], ['both', 'İkisi de dolu'], ['t_closed', 'Öğretmen kapalı'],
      ['c_busy', 'Sınıf dolu'], ['c_closed', 'Sınıf ders almıyor'],
    ].map(([s, t]) => `<li><span class="dp-cell-sw" data-state="${s}"></span>${t}</li>`).join('');
    const summary = `
      <section class="dp-pane dp-pg-side" data-pane="sum">
        <h4 class="dp-pane-title">${isT ? 'Öğretmen' : 'Sınıf'}</h4>
        <dl class="dp-pg-sum"><div><dt>Toplam</dt><dd>${own}</dd></div><div><dt>Yerleşen</dt><dd>${ownPlaced}</dd></div><div><dt>Kalan</dt><dd class="${own - ownPlaced > 0 ? 'dp-num-rest' : ''}">${Math.max(0, own - ownPlaced)}</dd></div></dl>
        <h4 class="dp-pane-title">Tüm program</h4>
        <dl class="dp-pg-sum"><div><dt>Toplam</dt><dd>${all.total}</dd></div><div><dt>Yerleşen</dt><dd>${all.placed}</dd></div><div><dt>Kalan</dt><dd class="${all.rest ? 'dp-num-rest' : ''}">${all.rest}</dd></div></dl>
        <h4 class="dp-pane-title">Renkler</h4>
        <ul class="dp-pg-legend">${legend}<li><span class="dp-cell-sw" data-state="placed"></span>Yerleşmiş ders</li><li><span class="dp-cell-sw" data-state="off">${icon(I.ban, 10)}</span>F8 ile kapatılan</li><li><span class="dp-cell-sw" data-state="lock">${icon(I.lock, 10)}</span>Kilitli</li></ul>
      </section>`;

    // ── Izgara ──
    const ownerName = isT ? tName(tMap.get(ownerId)) : (clsMap.get(ownerId)?.name || '');
    const head = (S.periods || []).filter((p) => p.no <= pc).map((p) => `<th class="dp-pg-ph" scope="col"><span class="dp-pg-pno">${p.no}</span><span class="dp-pg-ptm">${esc(p.start || '')}</span></th>`).join('');
    const rows = [];
    for (let d = 1; d <= dc; d++) {
      const cells = [];
      for (let p = 1; p <= pc; p++) {
        const k = keyDP(d, p);
        const lid = ownerId ? ownerBusy.get(k) : undefined;
        if (!lid) { cells.push(`<td class="dp-cell" data-d="${d}" data-p="${p}"></td>`); continue; }
        const l = X.lMap.get(lid);
        const blk = blockAt(X, lid, d, p);
        const crs = crsMap.get(l.course);
        const t = l.teacher ? tMap.get(l.teacher) : null;
        const prev = p > 1 && blk && blk.periods.includes(p - 1);
        const next = blk && blk.periods.includes(p + 1);
        const top = isT ? unitClasses(l).join(', ') : (crs?.code || '');
        const bottom = isT ? (crs?.code || '') : (t ? t.short : '');
        const isLk = !!(blk && blk.locked);
        const title = `${unitClasses(l).join(', ')} · ${crs?.name || ''}${t ? ' · ' + tName(t) : ''}${isLk ? ' · kilitli' : ''}`;
        cells.push(`<td class="dp-cell is-placed${prev ? ' j-l' : ''}${next ? ' j-r' : ''}" data-d="${d}" data-p="${p}" data-lesson="${lid}" data-block="${blk ? blk.block : 0}" style="--dp-c:${courseColor(l.course)}" title="${esc(title)}"${CAN && !isLk ? ' draggable="true"' : ' draggable="false"'}>
          <span class="dp-cell-a">${esc(top)}</span><span class="dp-cell-b">${esc(bottom)}</span>${isLk ? `<span class="dp-cell-lock" aria-label="Kilitli">${icon(I.lock, 11)}</span>` : ''}</td>`);
      }
      const dn = dayName(d);
      rows.push(`<tr><th class="dp-pg-day" scope="row" title="${esc(dn.long)}"><span class="dp-pg-dl">${esc(dn.long)}</span><span class="dp-pg-ds">${esc(dn.short)}</span></th>${cells.join('')}</tr>`);
    }

    // ── Seçim çubuğu ──
    let barText;
    if (sel) {
      const rest = restOf(X, sel);
      const t = sel.teacher ? tMap.get(sel.teacher) : null;
      barText = `<span class="dp-pg-sel-dot" style="--dp-c:${courseColor(sel.course)}"></span>
        <strong>${esc(unitClasses(sel).join(', '))} · ${esc(crsMap.get(sel.course)?.name || '')}</strong>
        <span class="dp-muted">${t ? esc(tName(t)) : ''}</span>
        ${!sel.teacher ? '<span class="dp-pg-warn">Bu derse öğretmen atanmamış; yerleştirmek için önce Öğretmenlere Ders Atanması\'ndan öğretmen verin.</span>'
          : rest.length ? `<span class="dp-pg-rest">Yerleşecek blok: <b class="dp-mono">${rest.join(' + ')}</b> saat</span>` : '<span class="dp-pg-rest is-done">Tüm saatleri yerleşti</span>'}
        ${CAN && sel.teacher && rest.length && rest[0] > 1 ? '<span class="dp-muted dp-pg-shift"><kbd>Shift</kbd> ile tıklayın ya da bırakın: tek saat (1+1)</span>' : ''}`;
    } else {
      barText = `<span class="dp-muted">${ownerId ? 'Listeden bir ders seçin; uygun kutular renklenir. Tıkla: yerleştir · sürükle: taşı · çift tık: kaldır.' : (isT ? 'Öğretmen yok.' : 'Şube yok.')}</span>`;
    }
    const selBlock = sel && u.block != null ? (X.byLesson.get(sel.id) || new Map()).get(u.block) : null;
    // Üst düğme satırı: Kilitle · Programdan kaldır · Kapat / Aç | Öğretmen · Otomat · Rapor · Otomat Ayarları · Özel Ayarlar
    const acts = [];
    if (CAN) {
      acts.push(`<button type="button" class="btn btn-secondary btn-sm" data-a="lock"${selBlock ? '' : ' disabled'}>${icon(I.lock)} ${selBlock && selBlock.locked ? 'Kilidi aç' : 'Kilitle'} ${kbd('F6')}</button>`,
        `<button type="button" class="btn btn-danger-soft btn-sm" data-a="unplace"${selBlock ? '' : ' disabled'}>${icon(I.out)} Programdan kaldır ${kbd('F7')}</button>`,
        `<button type="button" class="btn btn-secondary btn-sm" data-a="f8"${ownerId ? '' : ' disabled'} title="Imlecin bulunduğu kutuyu ${isT ? 'öğretmen' : 'sınıf'} için kapatır / açar">${icon(I.ban)} Kapat / Aç ${kbd('F8')}</button>`,
        '<span class="dp-pg-acts-sep" aria-hidden="true"></span>');
      if (isT) acts.push(`<button type="button" class="btn btn-secondary btn-sm" data-a="auto-t"${u.teacher ? '' : ' disabled'} title="Seçili öğretmenin yerleşmemiş derslerini yerleştirir">${icon(I.user)} Öğretmen</button>`);
      acts.push(`<button type="button" class="btn btn-primary btn-sm" data-a="auto" title="Tüm yerleşmemiş dersleri yerleştirir; kilitsiz dersler yer açmak için kayabilir">${icon(I.bolt)} Otomat</button>`);
    }
    acts.push(`<button type="button" class="btn btn-secondary btn-sm" data-a="rapor" title="Yerleşmeyen dersler ve nedenleri">${icon(I.list)} Rapor</button>`,
      `<button type="button" class="btn btn-secondary btn-sm" data-a="auto-set" title="Otomatın genel ayarları">${icon(I.gear)} Otomat Ayarları</button>`);
    if (isT && CAN) acts.push(`<button type="button" class="btn btn-secondary btn-sm" data-a="ozel"${u.teacher ? '' : ' disabled'} title="Seçili öğretmene özel otomat ayarları">${icon(I.gear)} Özel Ayarlar</button>`);
    const bar = `<div class="dp-pg-bar" role="status">
      <div class="dp-pg-bar-text">${barText}</div>
      <div class="dp-pg-bar-acts" role="toolbar" aria-label="Program düğmeleri">${acts.join('')}</div>
    </div>`;

    const prevGrid = b.querySelector('[data-grid]');
    const prevScroll = {
      gTop: prevGrid ? prevGrid.scrollTop : 0,
      gLeft: prevGrid ? prevGrid.scrollLeft : 0,
      cols: Array.from(b.querySelectorAll('.dp-pg-bottom .dp-list-scroll')).map((el) => el.scrollTop),
    };

    b.innerHTML = `
      <div class="modal-body dp-pg">
        ${readOnlyNote()}
        <div class="dp-pg-top">
          <div class="dp-mode dp-pg-mode" role="tablist" aria-label="Program türü">
            <button type="button" class="dp-seg${isT ? ' is-on' : ''}" role="tab" aria-selected="${isT}" data-tab="ogretmen">${icon(I.user, 20)} Öğretmenlerin Ders Programı</button>
            <button type="button" class="dp-seg${!isT ? ' is-on' : ''}" role="tab" aria-selected="${!isT}" data-tab="sinif">${icon(I.grid, 20)} Sınıfların Ders Programı</button>
          </div>
          <div class="dp-pg-owner">${esc(ownerName || '—')}</div>
        </div>
        ${bar}
        <div class="dp-pg-gridbox" data-grid tabindex="0" name="dp-grid" aria-label="Ders programı ızgarası; oklarla gezin, Enter yerleştir, F8 kapat / aç">
          <table class="dp-pgrid" data-no-scroll-wrap>
            <thead><tr><th class="dp-pg-corner" scope="col"><span>Gün</span><span>Saat</span></th>${head}</tr></thead>
            <tbody>${rows.join('')}</tbody>
          </table>
        </div>
        <div class="dp-pg-bottom">${ownerList}${lessonRows}${summary}</div>
      </div>
      ${footer(
        CAN ? `<button type="button" class="btn btn-danger-soft" data-a="sil" title="Programdaki tüm yerleşimleri kaldırır">${icon(I.out)} Tümünü temizle</button>` : '',
        `<button type="button" class="btn btn-secondary" data-a="excel" title="Programı Excel dosyası olarak indirir">${icon(I.list)} Excel'e aktar</button><button type="button" class="btn btn-secondary" data-a="print" title="Baskı önizleme: seçili öğretmen / sınıf; önizlemede başkaları da seçilebilir">${icon(I.print)} Yazdır ${kbd('F2')}</button><button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>`
      )}`;

    const newGrid = b.querySelector('[data-grid]');
    if (newGrid) { newGrid.scrollTop = prevScroll.gTop; newGrid.scrollLeft = prevScroll.gLeft; }
    b.querySelectorAll('.dp-pg-bottom .dp-list-scroll').forEach((el, idx) => {
      if (prevScroll.cols[idx]) el.scrollTop = prevScroll.cols[idx];
    });

    const N = 'program';
    const re = (col) => { render(N); if (col) focusCol(N, col); };
    bindCol(b, 'po', (id) => { if (isT) u.teacher = id; else u.cls = id; u.lesson = null; u.block = null; re('po'); }, () => focusCol(N, 'pl'));
    bindCol(b, 'pl', (id) => { u.lesson = id; u.block = null; re('pl'); }, (id) => { u.lesson = id; u.block = null; render(N); focusGrid(); });
    b.querySelectorAll('[data-tab]').forEach((btn) => btn.addEventListener('click', () => switchTab(btn.dataset.tab)));
    b.querySelector('[data-a="lock"]')?.addEventListener('click', () => lockBlock());
    b.querySelector('[data-a="unplace"]')?.addEventListener('click', () => unplaceSelected());
    b.querySelector('[data-a="f8"]')?.addEventListener('click', () => toggleClosed());
    b.querySelector('[data-a="sil"]')?.addEventListener('click', () => openWin('program-sil'));
    b.querySelector('[data-a="ozel"]')?.addEventListener('click', () => openWin('ozel-ayarlar'));
    b.querySelector('[data-a="auto-t"]')?.addEventListener('click', () => startAuto('ogretmen'));
    b.querySelector('[data-a="auto"]')?.addEventListener('click', () => startAuto('otomat'));
    b.querySelector('[data-a="rapor"]')?.addEventListener('click', () => openWin('rapor'));
    b.querySelector('[data-a="auto-set"]')?.addEventListener('click', () => openWin('otomat-ayar'));
    b.querySelector('[data-a="excel"]')?.addEventListener('click', () => openWin('excel'));
    b.querySelector('[data-a="print"]')?.addEventListener('click', () => CK.openBaski(isT ? 'ogretmen' : 'sinif', ownerId));
    // Liste satırını ızgaraya sürükleyerek yerleştirme
    b.querySelectorAll('[data-col="pl"] .dp-row[draggable="true"]').forEach((tr) => {
      // Shift basılıyken tarayıcı satırdan ya da yazının üstünden sürükleme başlatmaz:
      // sürüklenen hücre olur, yazısı fareye görünmez bir kapta durur.
      tr.querySelectorAll('td').forEach((td) => {
        const txt = document.createElement('span');
        txt.className = 'dp-drag-txt';
        txt.append(...td.childNodes);
        td.append(txt);
        td.draggable = true;
      });
      tr.addEventListener('dragstart', (e) => { startDrag(e, +tr.dataset.id, null); e.dataTransfer.setDragImage?.(tr, 12, 12); });
      tr.addEventListener('dragend', endDrag);
    });
    bindGrid(b);
    paintGrid(b);
  }

  function focusGrid() {
    const g = body('program')?.querySelector('[data-grid]');
    if (g) { g.focus({ preventScroll: true }); g.querySelector('td.is-cur')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
  }

  /** Kutuların durum renklerini, imleci ve seçimi yeniden boyar (yeniden çizmeden; sürüklerken de). */
  function paintGrid(b) {
    const u = ui.program;
    const isT = u.tab === 'ogretmen';
    const ownerId = isT ? u.teacher : u.cls;
    const lMap = mapOf(lessons());
    const lid = u.drag ? u.drag.lesson : u.lesson;
    const l = lid ? lMap.get(lid) : null;
    const ctx = l && (l.teacher || !u.drag) ? ctxFor(l, u.drag ? u.drag.block : null) : null;
    const own = ownerId ? closedSet(isT ? 'ogretmen' : 'sinif', ownerId) : new Set();
    const lk = l ? unitKey(l) : null;
    b.querySelectorAll('td.dp-cell').forEach((td) => {
      const d = +td.dataset.d;
      const p = +td.dataset.p;
      const k = keyDP(d, p);
      td.classList.toggle('is-cur', u.cur.d === d && u.cur.p === p);
      td.classList.toggle('is-off', own.has(k));
      if (td.dataset.lesson) {
        const occ = lMap.get(+td.dataset.lesson);
        const blk = +td.dataset.block;
        const mine = !!(occ && lk && unitKey(occ) === lk);
        td.classList.toggle('is-mine', mine);
        td.classList.toggle('is-selblock', mine && !u.drag && u.block === blk);
        const src = !!(u.drag && mine && u.drag.block === blk);
        td.classList.toggle('is-dragsrc', src);
        if (src && ctx) td.dataset.state = cellState(ctx, d, p); else delete td.dataset.state;
        return;
      }
      let st = '';
      if (isT && own.has(k)) st = 't_closed';
      if (!isT && ownerId && (!classOpenAt(ownerId, d, p) || own.has(k))) st = 'c_closed';
      if (ctx) st = cellState(ctx, d, p);
      if (st) td.dataset.state = st; else delete td.dataset.state;
      td.title = st ? STATE_TITLE[st] + (own.has(k) ? ' (F8 ile kapatıldı)' : '') : '';
    });
  }

  function bindGrid(b) {
    const u = ui.program;
    const g = b.querySelector('[data-grid]');
    if (!g) return;
    g.addEventListener('click', (e) => {
      const td = e.target.closest('td.dp-cell');
      if (!td) return;
      const d = +td.dataset.d;
      const p = +td.dataset.p;
      const k = keyDP(d, p);
      // Çift tık: ilk tıklama yeniden çizer; ikinci tıklama yalnız ilk tıklanan dolu kutuysa kaldırır
      if (e.detail >= 2) {
        if (CAN && u.clickKey === k && u.clickPlaced && td.dataset.lesson) unplace(+td.dataset.lesson, +td.dataset.block);
        return;
      }
      u.clickKey = k;
      u.clickPlaced = !!td.dataset.lesson;
      cellAct(d, p, e.shiftKey);
    });
    // Üzerine gelinen dersin bloğu birlikte yükselir (v114)
    const lift = (td) => g.querySelectorAll('td.dp-cell.is-placed').forEach((x) => x.classList.toggle('is-up',
      !!td && x.dataset.d === td.dataset.d && x.dataset.lesson === td.dataset.lesson && x.dataset.block === td.dataset.block));
    g.addEventListener('pointerover', (e) => { if (e.pointerType !== 'touch') lift(u.drag ? null : e.target.closest('td.dp-cell.is-placed')); });
    g.addEventListener('pointerleave', () => lift(null));
    g.addEventListener('dragstart', (e) => {
      const td = e.target.closest('td.dp-cell.is-placed');
      if (!td || !CAN) { e.preventDefault(); return; }
      startDrag(e, +td.dataset.lesson, +td.dataset.block);
    });
    g.addEventListener('dragend', endDrag);
    g.addEventListener('dragover', (e) => {
      if (!u.drag) return;
      const td = e.target.closest('td.dp-cell');
      if (!td) return;
      e.preventDefault();
      e.dataTransfer.dropEffect = 'move';
      b.querySelectorAll('td.is-drop').forEach((x) => x !== td && x.classList.remove('is-drop'));
      td.classList.add('is-drop');
    });
    g.addEventListener('dragleave', (e) => { e.target.closest?.('td.dp-cell')?.classList.remove('is-drop'); });
    g.addEventListener('drop', (e) => {
      const td = e.target.closest('td.dp-cell');
      if (!u.drag || !td) return;
      e.preventDefault();
      const dr = u.drag;
      u.drag = null;
      const d = +td.dataset.d;
      const p = +td.dataset.p;
      u.cur = { d, p };
      if (dr.block != null) post('tasi', { lesson_id: dr.lesson, block: dr.block, day: d, period: p }).then((j) => { if (j) { u.block = dr.block; render('program'); } else paintGrid(b); });
      else placeAt(dr.lesson, d, p, e.shiftKey); // Shift: bloğu bölüp tek saat koyar
    });
  }

  function startDrag(e, lid, block) {
    const u = ui.program;
    const l = lessons().find((x) => x.id === lid);
    if (!l) { e.preventDefault(); return; }
    u.drag = { lesson: l.id, block };
    u.lesson = u.tab === 'ogretmen' ? repOf(l).id : l.id;
    if (block != null) u.block = block;
    try { e.dataTransfer.setData('text/plain', String(lid)); e.dataTransfer.effectAllowed = 'move'; } catch (x) { /* eski tarayıcı */ }
    const b = body('program');
    if (b) setTimeout(() => paintGrid(b), 0);
  }
  function endDrag() {
    const u = ui.program;
    const b = body('program');
    b?.querySelectorAll('td.is-drop').forEach((x) => x.classList.remove('is-drop'));
    if (!u.drag) return;
    u.drag = null;
    if (b) render('program');
  }

  /** Kutuya tıklama / Enter: dolu kutu → bloğu seç; boş kutu → seçili dersi yerleştir (Shift: tek saat). */
  function cellAct(d, p, single) {
    const u = ui.program;
    const b = body('program');
    u.cur = { d, p };
    const td = b?.querySelector(`td.dp-cell[data-d="${d}"][data-p="${p}"]`);
    if (td && td.dataset.lesson) {
      const l = lessons().find((x) => x.id === +td.dataset.lesson);
      if (l) {
        u.lesson = u.tab === 'ogretmen' ? repOf(l).id : l.id;
        u.block = +td.dataset.block;
      }
      render('program');
      focusGrid();
      return;
    }
    if (!CAN || !u.lesson) { if (b) paintGrid(b); return; }
    const l = lessons().find((x) => x.id === u.lesson);
    if (l && !restOf(progIndex(), l).length) {
      if (b) paintGrid(b);
      toast('Bu dersin tüm saatleri yerleşti. Yerini değiştirmek için bloğu sürükleyin.', 'info');
      return;
    }
    placeAt(u.lesson, d, p, single);
  }

  async function placeAt(lid, d, p, single) {
    const u = ui.program;
    const j = await post('yerlestir', Object.assign({ lesson_id: lid, day: d, period: p }, single ? { tek: 1 } : {}));
    u.block = null;
    render('program');
    focusGrid();
    return j;
  }
  async function unplace(lid, block) {
    if (!CAN) return;
    const u = ui.program;
    const j = await post('kaldir', { lesson_id: lid, block });
    if (j) { u.block = null; u.clickKey = null; }
    render('program');
    focusGrid();
  }
  /** Seçili blok, yoksa imleçteki dolu kutu. */
  function targetBlock() {
    const u = ui.program;
    if (u.lesson && u.block != null) return { lesson: u.lesson, block: u.block };
    const td = body('program')?.querySelector(`td.dp-cell.is-placed[data-d="${u.cur.d}"][data-p="${u.cur.p}"]`);
    return td ? { lesson: +td.dataset.lesson, block: +td.dataset.block } : null;
  }
  function unplaceSelected() {
    const t = targetBlock();
    if (t) unplace(t.lesson, t.block);
  }
  async function lockBlock() {
    if (!CAN) return;
    const t = targetBlock();
    if (!t) return;
    const j = await post('kilit', { lesson_id: t.lesson, block: t.block });
    if (j) { ui.program.block = t.block; render('program'); focusGrid(); }
  }
  /** F8: imleçteki kutuyu seçili öğretmen / şube için kapatır ya da açar. */
  async function toggleClosed() {
    if (!CAN) return;
    const u = ui.program;
    const isT = u.tab === 'ogretmen';
    const id = isT ? u.teacher : u.cls;
    if (!id) return;
    await post('kapat_ac', { owner_type: isT ? 'ogretmen' : 'sinif', owner_id: id, day: u.cur.d, period: u.cur.p });
    render('program');
    focusGrid();
  }
  function switchTab(tab) {
    const u = ui.program;
    if (u.tab === tab) return;
    const l = u.lesson ? lessons().find((x) => x.id === u.lesson) : null;
    u.tab = tab;
    if (l) {
      if (tab === 'sinif') { u.cls = l.class; }
      else if (l.teacher) { u.teacher = l.teacher; u.lesson = repOf(l).id; }
      else { u.lesson = null; u.block = null; }
    }
    render('program');
  }

  /** Program penceresinin kısayolları; işlenirse true döner. */
  function PROG_KEYS(name, e) {
    if (name === 'ozel-ayarlar' && e.key === 'F4') { e.preventDefault(); saveOzel(); return true; }
    if (name === 'otomat-ayar' && e.key === 'F4') { e.preventDefault(); saveOtomatAyar(); return true; }
    if (name === 'rapor' && e.key === 'F2') { e.preventDefault(); printRapor(rapor()); return true; }
    if ((name === 'otomat' || name === 'rapor') && ['F4', 'F6', 'F7', 'F8'].includes(e.key)) { e.preventDefault(); return true; }
    if (name !== 'program') return false;
    const u = ui.program;
    const inField = e.target.matches && e.target.matches('input, textarea, select');
    const inGrid = !!(e.target.closest && e.target.closest('[data-grid]'));
    if (['F1', 'F3', 'F5'].includes(e.key)) { e.preventDefault(); return true; }
    if (e.key === 'Escape' && (u.lesson || u.block != null)) {
      e.preventDefault(); e.stopPropagation();
      u.lesson = null; u.block = null;
      render('program');
      return true;
    }
    if (e.key === 'F2') { e.preventDefault(); CK.openBaski(u.tab === 'sinif' ? 'sinif' : 'ogretmen', u.tab === 'sinif' ? u.cls : u.teacher); return true; }
    if (e.key === 'F8') { e.preventDefault(); toggleClosed(); return true; }
    if (e.key === 'F6') { e.preventDefault(); lockBlock(); return true; }
    if (e.key === 'F7' || (e.key === 'Delete' && inGrid)) { e.preventDefault(); if (!inField) unplaceSelected(); return true; }
    if (e.key === 'F4') { e.preventDefault(); return true; }
    if (!inGrid) return false;
    const moves = { ArrowLeft: [0, -1], ArrowRight: [0, 1], ArrowUp: [-1, 0], ArrowDown: [1, 0] };
    if (moves[e.key]) {
      e.preventDefault();
      const s = settings();
      u.cur = { d: Math.min(s.day_count, Math.max(1, u.cur.d + moves[e.key][0])), p: Math.min(s.period_count, Math.max(1, u.cur.p + moves[e.key][1])) };
      const b = body('program');
      if (b) { paintGrid(b); b.querySelector('td.is-cur')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
      return true;
    }
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); cellAct(u.cur.d, u.cur.p, e.shiftKey); return true; }
    return false;
  }

  // ── Tümünü temizle (tüm programın yerleşimleri) ──────────────
  function renderSil(b) {
    const u = ui.program;
    const X = progIndex();
    let hours = 0;
    let locked = 0;
    const seen = new Set();
    lessons().forEach((l) => {
      (X.byLesson.get(l.id) || new Map()).forEach((bl) => {
        const k = `${unitKey(l)}-${bl.block}`;
        if (seen.has(k)) return;
        seen.add(k);
        hours += bl.periods.length;
        if (bl.locked) locked += bl.periods.length;
      });
    });
    b.innerHTML = `
      <div class="modal-body">
        <div class="dp-sil-warn" role="alert">${icon(I.out, 22)}<div><strong>Tüm program temizlenecek.</strong> Bütün öğretmen ve sınıfların ızgaradaki yerleşimleri kaldırılır; dersler listeye döner.</div></div>
        <p class="dp-sil-lead">Dersler, öğretmen atamaları, kapalı kutular ve ayarlar silinmez. Yanlışlıkla temizlerseniz Geri al ile dönebilirsiniz.</p>
        <dl class="dp-pg-sum dp-sil-sum"><div><dt>Yerleşmiş</dt><dd>${hours} saat</dd></div><div><dt>Kilitli</dt><dd>${locked} saat</dd></div></dl>
        ${locked ? `<label class="dp-check"><input type="checkbox" name="with_locked" value="1"> Kilitli dersleri de temizle</label>` : ''}
      </div>
      ${footer('', `<button type="button" class="btn btn-secondary" data-dp-close data-autofocus>Vazgeç</button><button type="button" class="btn btn-danger" data-a="run"${hours ? '' : ' disabled'}>${icon(I.out)} Tümünü temizle</button>`)}`;
    b.querySelector('[data-a="run"]').addEventListener('click', async () => {
      const wl = b.querySelector('[name="with_locked"]')?.checked ? '1' : '';
      const j = await post('toplu_sil', { with_locked: wl });
      if (j) { u.block = null; closeWin('program-sil', true); render('program'); }
    });
  }

  // ── Öğretmene Özel Ayarlar ───────────────────────────────────
  function renderOzel(b) {
    const t = mapOf(S.teachers).get(ui.program.teacher);
    const s = (t && t.settings) || { bosluk: '', farkli_gun: '', gunluk_max: 0 };
    const yn = (name, v) => `<select class="form-control" name="${name}"${dis}>
      <option value=""${v === '' ? ' selected' : ''}>Genel ayar geçerli</option><option value="E"${v === 'E' ? ' selected' : ''}>Evet</option><option value="H"${v === 'H' ? ' selected' : ''}>Hayır</option></select>`;
    b.innerHTML = t ? `
      <form class="dp-form-shell" data-form>
        <div class="modal-body">
          ${readOnlyNote()}
          <p class="dp-ozel-who"><strong>${esc(tName(t))}</strong></p>
          <div class="dp-fields">
            ${field('Dersler arasında boşluk verilsin mi?', yn('bosluk', s.bosluk))}
            ${field('Aynı sınıfın birden fazla dersi farklı günlere gelsin mi?', yn('farkli_gun', s.farkli_gun))}
            ${field('Günde en fazla kaç saat ders verilsin?', `<select class="form-control" name="gunluk_max"${dis}>${options(1, settings().period_count, s.gunluk_max, 'Genel ayar geçerli')}</select>`)}
          </div>
          <p class="dp-field-hint">Bu ayarlar bu öğretmen için genel Otomat ayarlarının yerine geçer. Otomat günlük sınırı hiç aşmaz; elle yerleştirmede aşılırsa yalnız uyarı verilir.</p>
        </div>
        ${footer('', `${CAN ? `<button type="submit" class="btn btn-primary">${icon(I.save)} Kaydet ${kbd('F4')}</button>` : ''}<button type="button" class="btn btn-secondary" data-dp-close>Vazgeç</button>`)}
      </form>` : '<div class="modal-body"><p class="dp-muted">Öğretmen seçin.</p></div>';
    const form = b.querySelector('[data-form]');
    if (!form) return;
    trackDirty(b, 'ozel-ayarlar', form);
    form.addEventListener('submit', (e) => { e.preventDefault(); saveOzel(); });
  }
  async function saveOzel() {
    if (!CAN) return;
    const form = body('ozel-ayarlar')?.querySelector('[data-form]');
    const id = ui.program.teacher;
    if (!form || !id) return;
    const f = new FormData(form);
    const j = await post('ozel_ayar', { teacher_id: id, bosluk: f.get('bosluk') || '', farkli_gun: f.get('farkli_gun') || '', gunluk_max: f.get('gunluk_max') || '0' });
    if (j) { ui['ozel-ayarlar'].dirty = false; closeWin('ozel-ayarlar', true); }
  }

  // ── Yeni Tablo Oluşturulması ─────────────────────────────────
  function renderYeniTablo(b) {
    const units = new Set();
    let lockedH = 0;
    let placedH = 0;
    const lMap = mapOf(lessons());
    (S.placements || []).forEach((p) => {
      const l = lMap.get(p.lesson);
      if (!l) return;
      const k = `${unitKey(l)}-${p.day}-${p.period}`;
      if (units.has(k)) return;
      units.add(k);
      placedH++;
      if (p.locked) lockedH++;
    });
    const closedN = ['ogretmen', 'sinif'].reduce((a, type) => a + Object.values((S.closed && S.closed[type]) || {}).reduce((x, r) => x + r.length, 0), 0);
    const ozelN = (S.teachers || []).filter((t) => t.settings && (t.settings.bosluk || t.settings.farkli_gun || t.settings.gunluk_max)).length;
    b.innerHTML = `
      <form class="dp-form-shell" data-form>
        <div class="modal-body">
          ${readOnlyNote()}
          <p class="dp-yt-lead">Silinmesini istediğiniz seçenekleri işaretleyin. Bu işlem programı siler; dersleri, sınıfları, öğretmenleri ve atamaları silmez. Tek adımda Geri al ile dönülür.</p>
          <div class="dp-yt-opts">
            <label class="dp-check"><input type="checkbox" name="sil_program" value="1" data-autofocus${placedH ? ' checked' : ''}${dis}> Programı sil <span class="dp-muted">(${placedH} saat yerleşmiş)</span></label>
            <label class="dp-check dp-check-sub"><input type="checkbox" name="kilitli_kalsin" value="1" checked${dis}> Kilitli dersler yerinde kalsın <span class="dp-muted">(${lockedH} saat kilitli)</span></label>
            <label class="dp-check"><input type="checkbox" name="sil_kapali" value="1"${dis}> Kapalı alanları sil <span class="dp-muted">(${closedN} kutu)</span></label>
            <label class="dp-check"><input type="checkbox" name="sil_ozel" value="1"${dis}> Özel ayarları sil <span class="dp-muted">(${ozelN} öğretmen)</span></label>
          </div>
        </div>
        ${footer('', `${CAN ? `<button type="submit" class="btn btn-danger">${icon(I.out)} Tamam</button>` : ''}<button type="button" class="btn btn-secondary" data-dp-close>İptal</button>`)}
      </form>`;
    const form = b.querySelector('[data-form]');
    const prog = form.querySelector('[name="sil_program"]');
    const keep = form.querySelector('[name="kilitli_kalsin"]');
    const sync = () => { keep.disabled = !CAN || !prog.checked; };
    prog.addEventListener('change', sync);
    sync();
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!CAN) return;
      const f = new FormData(form);
      const pick = ['sil_program', 'sil_kapali', 'sil_ozel'].filter((k) => f.get(k) === '1');
      if (!pick.length) { toast('Silinecek en az bir seçeneği işaretleyin.', 'error'); return; }
      if (!window.confirm('İşaretlenenler silinsin mi? Geri al ile dönülebilir.')) return;
      const j = await post('yeni_tablo', {
        sil_program: f.get('sil_program') || '', kilitli_kalsin: f.get('kilitli_kalsin') || '',
        sil_kapali: f.get('sil_kapali') || '', sil_ozel: f.get('sil_ozel') || '',
      });
      if (j) closeWin('yeni-tablo', true);
    });
  }

  // ════════════════════════════════════════════════════════════════
  // 4. AŞAMA — OTOMAT
  // Öğretmen (seçili öğretmenin yerleşmemiş dersleri) · Otomat (tüm program) ·
  // Rapor (yerleşmeyen dersler + nedenleri) · Otomat Ayarları (+ Ayrıntılar)
  // Hesap tarayıcıda (dp-otomat.js) parça parça çalışır; sonuç tek istekle
  // gönderilir, sunucu kuralları yeniden denetler, tek geri alınabilir adım yazar.
  // ════════════════════════════════════════════════════════════════
  const AUTO = window.dpOtomat || null;
  const clock = (ms) => { const s = Math.floor(ms / 1000); return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`; };
  const planRows = (list) => (list || []).map((p) => [p.lesson, p.day, p.period, p.block, p.locked ? 1 : 0]);
  const planKey = (rows) => rows.map((r) => r.join(':')).sort().join('|');

  function startAuto(mode) {
    if (!CAN || busy || !AUTO) { if (!AUTO) toast('Otomat yüklenemedi; sayfayı yenileyin.', 'error'); return; }
    const u = ui.otomat;
    if (u.running || u.saving) return;
    const teacher = mode === 'ogretmen' ? ui.program.teacher : 0;
    if (mode === 'ogretmen' && !teacher) { toast('Önce bir öğretmen seçin.', 'error'); return; }
    if (stack.includes('otomat')) closeWin('otomat', true);
    Object.assign(u, { mode, teacher, running: true, saving: false, saved: false, cancel: false, result: null, error: '', rev0: S.rev, t0: Date.now(), t1: 0, prog: null, dirty: true });
    try {
      u.eng = AUTO.create(AUTO.fromData(S), { mode, teacher });
    } catch (e) {
      Object.assign(u, { running: false, dirty: false, eng: null, error: 'Otomat başlatılamadı. Sayfayı yenileyip tekrar deneyin.' });
    }
    openWin('otomat');
    if (u.eng) u.timer = setTimeout(autoTick, 30);
  }

  function autoTick() {
    const u = ui.otomat;
    if (!u.eng) return;
    let pr;
    try { pr = u.eng.step(40); } catch (e) { u.eng = null; u.running = false; u.dirty = false; u.error = 'Otomat bir hatayla durdu; program değişmedi.'; render('otomat'); return; }
    u.prog = pr;
    paintOtomat();
    if (pr.done) finishAuto();
    else u.timer = setTimeout(autoTick, 0);
  }

  function stopAuto(cancel) {
    const u = ui.otomat;
    if (!u.eng) return;
    u.cancel = !!cancel;
    u.eng.stop();
  }

  async function finishAuto() {
    const u = ui.otomat;
    const eng = u.eng;
    u.eng = null;
    u.running = false;
    u.t1 = Date.now();
    if (u.cancel) { u.dirty = false; return; }
    const res = eng.result();
    u.result = res;
    if (S.rev !== u.rev0) {
      u.dirty = false;
      u.error = 'Otomat çalışırken program başka bir ekrandan değişti; sonuç kaydedilmedi. Otomatı yeniden çalıştırın.';
      render('otomat');
      return;
    }
    const rows = planRows(res.placements);
    if (planKey(rows) === planKey(planRows(S.placements))) {
      u.dirty = false;
      render('otomat');
      return;
    }
    u.saving = true;
    render('otomat');
    const fields = { mode: u.mode, plan: JSON.stringify(rows) };
    if (u.mode === 'ogretmen') fields.teacher_id = u.teacher;
    const j = await post('otomat_uygula', fields);
    u.saving = false;
    u.dirty = false;
    if (j) u.saved = true;
    else u.error = 'Sonuç kaydedilmedi; program değişmedi.';
    if (stack.includes('otomat')) render('otomat');
  }

  /** Çalışırken yalnız sayaçları günceller (pencereyi yeniden çizmeden). */
  function paintOtomat() {
    const b = body('otomat');
    const u = ui.otomat;
    if (!b || !u.prog) return;
    const pr = u.prog;
    const set = (k, v) => { const el = b.querySelector(`[data-o="${k}"]`); if (el) el.textContent = v; };
    set('time', clock((u.t1 || Date.now()) - u.t0));
    set('total', pr.total);
    set('placed', pr.placed);
    set('rest', pr.rest);
    set('moving', pr.moving || 0);
    const bar = b.querySelector('[data-o="bar"]');
    if (bar) bar.style.setProperty('--dp-o-pct', `${pr.total ? Math.round((pr.placed / pr.total) * 100) : 100}%`);
  }

  function renderOtomat(b) {
    const u = ui.otomat;
    const t = u.mode === 'ogretmen' ? mapOf(S.teachers).get(u.teacher) : null;
    const who = u.mode === 'ogretmen' ? `Öğretmen: <strong>${esc(tName(t))}</strong>` : '<strong>Tüm program</strong>';
    const pr = u.prog || (u.result && u.result.progress) || { total: 0, placed: 0, rest: 0, moving: 0 };
    const counters = `
      <dl class="dp-pg-sum dp-o-sum">
        <div><dt>Toplam</dt><dd data-o="total">${pr.total}</dd></div>
        <div><dt>Yerleşen</dt><dd data-o="placed">${pr.placed}</dd></div>
        <div><dt>Kalan</dt><dd data-o="rest" class="${pr.rest ? 'dp-num-rest' : ''}">${pr.rest}</dd></div>
        <div><dt>Süre</dt><dd data-o="time" class="dp-mono">${clock((u.t1 || Date.now()) - (u.t0 || Date.now()))}</dd></div>
      </dl>
      <div class="dp-o-bar" data-o="bar" style="--dp-o-pct:${pr.total ? Math.round((pr.placed / pr.total) * 100) : 100}%"><span></span></div>`;

    if (u.running || u.saving) {
      b.innerHTML = `
        <div class="modal-body dp-o">
          <p class="dp-o-who">${icon(I.bolt)} ${who}</p>
          ${counters}
          <p class="dp-o-state" role="status">${u.saving ? 'Sonuç kaydediliyor…' : `Dersler yerleştiriliyor… <span class="dp-muted">Yer açmak için kilitsiz dersler kaydırılabilir (şu an <b data-o="moving">${pr.moving || 0}</b>).</span>`}</p>
        </div>
        ${footer('', u.saving ? '' : `<button type="button" class="btn btn-secondary" data-a="stop" data-autofocus>${icon(I.ban)} Durdur</button><button type="button" class="btn btn-secondary" data-a="cancel">Vazgeç</button>`)}`;
      b.querySelector('[data-a="stop"]')?.addEventListener('click', () => stopAuto(false));
      b.querySelector('[data-a="cancel"]')?.addEventListener('click', () => closeWin('otomat', false));
      return;
    }

    const res = u.result;
    let main;
    if (u.error) {
      main = `<div class="dp-o-msg is-error" role="alert">${esc(u.error)}</div>`;
    } else if (!res) {
      main = '';
    } else {
      const rep = res.report || { rows: [], warnings: [] };
      const nothing = !u.saved;
      const tMap = mapOf(S.teachers);
      const crsMap = mapOf(S.courses);
      const lMap = mapOf(lessons());
      const moved = (res.moved || []).slice(0, 40);
      const fmt = (x) => `${dayName(x[0]).short} ${x[1]}.`;
      main = `
        <div class="dp-o-msg ${rep.rows.length ? 'is-warn' : 'is-ok'}" role="status">
          ${nothing ? (pr.total ? 'Programda değişiklik olmadı.' : 'Yerleşecek ders yok.') : `<strong>${res.placedNow} saat</strong> yerleşti.`}
          ${rep.rows.length ? ` ${rep.rows.length} ders tam yerleşemedi; nedenleri Rapor'da.` : (pr.total ? ' Tüm dersler yerleşti.' : '')}
        </div>
        ${res.splits ? `<p class="dp-field-hint">${res.splits} ders yer bulmak için 2 yerine 1+1 olarak bölündü (Otomat Ayarları'nda kapatılabilir).</p>` : ''}
        ${rep.warnings.length ? `<p class="dp-field-hint">${rep.warnings.length} ayar uyarısı var (boşluk / günlük sınır); Rapor'da listelenir.</p>` : ''}
        ${moved.length ? `
          <h4 class="dp-pane-title">Yer açmak için kaydırılan dersler (${res.moved.length})</h4>
          <div class="dp-list-scroll dp-o-moved">
            <table class="dp-table dp-table-compact" data-no-scroll-wrap>
              <thead><tr><th>Sınıf</th><th>Dersin Adı</th><th>Öğretmen</th><th>Eski yer</th><th>Yeni yer</th></tr></thead>
              <tbody>${moved.map((m) => { const l = lMap.get(m.lesson); return `<tr><td class="dp-c-wrap">${esc(l ? unitClasses(l).join(', ') : '')}</td><td>${esc(l ? crsMap.get(l.course)?.name || '' : '')}</td><td>${esc(tName(tMap.get(m.teacher)))}</td><td class="dp-mono">${esc(fmt(m.from))}</td><td class="dp-mono">${esc(fmt(m.to))}</td></tr>`; }).join('')}</tbody>
            </table>
          </div>` : ''}
        ${u.saved ? '<p class="dp-field-hint">Beğenmezseniz üstteki Geri al (Ctrl+Z) ile tek adımda önceki programa dönersiniz.</p>' : ''}`;
    }
    b.innerHTML = `
      <div class="modal-body dp-o">
        <p class="dp-o-who">${icon(I.bolt)} ${who}</p>
        ${counters}
        ${main}
      </div>
      ${footer(`<button type="button" class="btn btn-secondary" data-a="rapor">${icon(I.list)} Rapor</button>`,
        `${u.error && CAN ? `<button type="button" class="btn btn-secondary" data-a="again">${icon(I.bolt)} Tekrar çalıştır</button>` : ''}<button type="button" class="btn btn-primary" data-dp-close data-autofocus>Kapat</button>`)}`;
    b.querySelector('[data-a="rapor"]')?.addEventListener('click', () => openWin('rapor'));
    b.querySelector('[data-a="again"]')?.addEventListener('click', () => startAuto(u.mode));
  }

  // ── Rapor: yerleşmeyen dersler ────────────────────────────────
  function rapor() {
    if (!AUTO) return { rows: [], warnings: [], total: 0, placed: 0, rest: 0 };
    try { return AUTO.analyze(AUTO.fromData(S)); } catch (e) { return { rows: [], warnings: [], total: 0, placed: 0, rest: 0 }; }
  }

  function renderRapor(b) {
    const u = ui.rapor;
    const rep = rapor();
    const tMap = mapOf(S.teachers);
    const crsMap = mapOf(S.courses);
    if (!rep.rows.some((r) => r.lesson === u.sel)) u.sel = rep.rows.length ? rep.rows[0].lesson : null;
    b.innerHTML = `
      <div class="modal-body dp-rp">
        <dl class="dp-pg-sum dp-o-sum"><div><dt>Toplam</dt><dd>${rep.total}</dd></div><div><dt>Yerleşen</dt><dd>${rep.placed}</dd></div><div><dt>Kalan</dt><dd class="${rep.rest ? 'dp-num-rest' : ''}">${rep.rest}</dd></div></dl>
        ${panel(`Yerleşmeyen dersler (${rep.rows.length})`, 'rp',
          '<th class="dp-c-no">No</th><th>Sınıf</th><th>Dersin Adı</th><th>Kısa Adı</th><th class="dp-c-num">H</th><th class="dp-c-num" title="Yerleşmemiş saat">K</th><th>Öğretmen</th><th>Neden</th>',
          rep.rows.map((r, i) => {
            const c = crsMap.get(r.course);
            const t = r.teacher ? tMap.get(r.teacher) : null;
            return `<tr class="dp-row${r.lesson === u.sel ? ' is-sel' : ''}" data-id="${r.lesson}" tabindex="0"><td class="dp-c-no">${i + 1}</td><td class="dp-c-wrap">${esc(r.classes.join(', '))}</td><td>${esc(c?.name || '')}</td><td class="dp-mono">${esc(c?.code || '')}</td><td class="dp-c-num">${r.hours}</td><td class="dp-c-num dp-num-rest">${r.rest}</td><td>${t ? esc(tName(t)) : '<span class="dp-num-over">Atanmadı</span>'}</td><td class="dp-rp-why">${esc(r.reason || '')}</td></tr>`;
          }).join(''), 'Yerleşmeyen ders yok.')}
        ${rep.warnings.length ? `<section class="dp-pane"><h4 class="dp-pane-title">Ayar uyarıları (${rep.warnings.length})</h4><ul class="dp-rp-warn">${rep.warnings.map((w) => `<li>${esc(w.text)}</li>`).join('')}</ul></section>` : ''}
      </div>
      ${footer(`<button type="button" class="btn btn-secondary" data-a="print">${icon(I.print)} Yazdır ${kbd('F2')}</button>`,
        `<button type="button" class="btn btn-primary" data-a="git"${u.sel ? '' : ' disabled'}>Git ${kbd('Enter')}</button><button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>`)}`;
    bindCol(b, 'rp', (id) => { u.sel = id; render('rapor'); focusCol('rapor', 'rp'); }, (id) => { u.sel = id; goLesson(id); });
    b.querySelector('[data-a="git"]')?.addEventListener('click', () => goLesson(u.sel));
    b.querySelector('[data-a="print"]').addEventListener('click', () => printRapor(rep));
  }

  /** Rapordaki dersi programda (öğretmensizse Öğretmenlere Ders Atanması'nda) açar. */
  function goLesson(lid) {
    const l = lessons().find((x) => x.id === lid);
    if (!l) return;
    if (!l.teacher) {
      const ua = ui['ogretmenlere-ders-atanmasi'];
      ua.cls = l.class;
      ua.course = l.course;
      ua.lesson = repOf(l).id;
      closeWin('rapor', true);
      if (stack.includes('otomat')) closeWin('otomat', true);
      openWin('ogretmenlere-ders-atanmasi');
      return;
    }
    const u = ui.program;
    u.tab = 'ogretmen';
    u.teacher = l.teacher;
    u.lesson = repOf(l).id;
    u.block = null;
    closeWin('rapor', true);
    if (stack.includes('otomat')) closeWin('otomat', true);
    if (stack.includes('program')) render('program');
    else openWin('program');
    setTimeout(focusGrid, 80);
  }

  function printRapor(rep) {
    const tMap = mapOf(S.teachers);
    const crsMap = mapOf(S.courses);
    const rows = rep.rows.map((r, i) => `<tr><td class="n">${i + 1}</td><td>${esc(r.classes.join(', '))}</td><td>${esc(crsMap.get(r.course)?.name || '')}</td><td class="n">${r.hours}</td><td class="n">${r.rest}</td><td>${esc(tName(tMap.get(r.teacher)))}</td><td>${esc(r.reason || '')}</td></tr>`).join('');
    const warn = rep.warnings.length ? `<div class="p-block"><h3><span>Ayar uyarıları</span><span>${rep.warnings.length}</span></h3><table><tbody>${rep.warnings.map((w) => `<tr><td>${esc(w.text)}</td></tr>`).join('')}</tbody></table></div>` : '';
    printHtml('Yerleşmeyen Dersler', `<p>Toplam ${rep.total} saat · Yerleşen ${rep.placed} · Kalan ${rep.rest}</p>`
      + (rows ? `<div class="p-block"><table><thead><tr><th class="n">No</th><th>Sınıf</th><th>Dersin Adı</th><th class="n">H</th><th class="n">K</th><th>Öğretmen</th><th>Neden</th></tr></thead><tbody>${rows}</tbody></table></div>` : '<p>Yerleşmeyen ders yok.</p>')
      + warn);
  }

  // ── Otomat Ayarları (+ Ayrıntılar) ────────────────────────────
  function renderOtomatAyar(b) {
    const u = ui['otomat-ayar'];
    const P = settings().period_count;
    const s = AUTO ? AUTO.normSettings(settings().auto || {}, P) : (settings().auto || {});
    const yn = (name, v, auto) => `<select class="form-control dp-w-yn" name="${name}"${auto ? ' data-autofocus' : ''}${dis}><option value="E"${v === 'E' ? ' selected' : ''}>Evet</option><option value="H"${v !== 'E' ? ' selected' : ''}>Hayır</option></select>`;
    const num = (name, v, max, zero) => `<select class="form-control dp-w-yn" name="${name}"${dis}>${options(1, max, v, zero)}</select>`;
    const q = (n, text, control, hint, cls) => `<div class="dp-oa-row${cls ? ' ' + cls : ''}"><span class="dp-oa-no">${n}</span><span class="dp-oa-q">${text}${hint ? `<span class="dp-field-hint">${hint}</span>` : ''}</span>${control}</div>`;
    b.innerHTML = `
      <form class="dp-form-shell" data-form>
        <div class="modal-body dp-oa">
          ${readOnlyNote()}
          ${q(1, 'Öğretmen programlarında dersler arasında boşluk verilsin mi?', yn('bosluk', s.bosluk, true), 'Hayır: Otomat öğretmenin günlük dersini art arda toplar.')}
          ${q(2, 'Bir haftada boşluk sayısı en fazla kaç olsun?', num('hafta_bosluk', s.hafta_bosluk, 40, 'Sınır yok'), '', 'dp-oa-sub')}
          ${q(3, 'İki ders arasında en fazla kaç saat boşluk olsun?', num('ara_bosluk', s.ara_bosluk, P, 'Sınır yok'), '', 'dp-oa-sub')}
          ${q(4, 'Öğretmen aynı sınıfın birden fazla dersine giriyorsa bu dersler farklı günlere gelsin mi?', yn('farkli_gun', s.farkli_gun))}
          ${q(5, 'Bir ders 2 biçiminde dağıtılıyorsa yer bulunamazsa 1+1 biçiminde bölünsün mü?', yn('bol', s.bol))}
          ${q(6, 'Bir öğretmene günde en fazla kaç saat ders verilsin?', num('gunluk_max', s.gunluk_max, P, 'Sınır yok'))}
          <div class="dp-oa-more"${u.more ? '' : ' hidden'} data-more>
            <h4 class="dp-pane-title">Ayrıntılar</h4>
            ${q(7, 'Bir sınıfta aynı gruptaki dersler (Dersler › Grubu) farklı günlere gelsin mi?', yn('grup_farkli', s.grup_farkli))}
            ${q(8, 'Bir ders birden fazla güne yerleşiyorsa parçaları arasında bir gün ara verilsin mi?', yn('gun_ara', s.gun_ara))}
          </div>
          <p class="dp-field-hint">Öğretmene Özel Ayarlar bu öğretmen için 1, 4 ve 6. soruların yerine geçer. Boşluk ve farklı gün istekleri yer bulmayı zorlaştırırsa ders yine yerleşir; aşılan istek Rapor'da uyarı olarak görünür. Günlük ders sınırı hiç aşılmaz. Kilitli dersler ve kapalı saatler her zaman korunur.</p>
        </div>
        ${footer(`<button type="button" class="btn btn-secondary" data-a="more" aria-expanded="${u.more}">${icon(u.more ? I.up : I.down)} Ayrıntılar</button>`,
          `${CAN ? `<button type="submit" class="btn btn-primary">${icon(I.save)} Tamam ${kbd('F4')}</button>` : ''}<button type="button" class="btn btn-secondary" data-dp-close>İptal</button>`)}
      </form>`;
    const form = b.querySelector('[data-form]');
    trackDirty(b, 'otomat-ayar', form);
    const gap = form.querySelector('[name="bosluk"]');
    const sync = () => form.querySelectorAll('[name="hafta_bosluk"], [name="ara_bosluk"]').forEach((el) => {
      el.disabled = !CAN || gap.value !== 'E';
      el.closest('.dp-oa-row')?.classList.toggle('is-off', gap.value !== 'E');
    });
    gap.addEventListener('change', sync);
    sync();
    b.querySelector('[data-a="more"]').addEventListener('click', (e) => {
      u.more = !u.more;
      form.querySelector('[data-more]').hidden = !u.more;
      e.currentTarget.setAttribute('aria-expanded', String(u.more));
      e.currentTarget.innerHTML = `${icon(u.more ? I.up : I.down)} Ayrıntılar`;
    });
    form.addEventListener('submit', (e) => { e.preventDefault(); saveOtomatAyar(); });
  }
  async function saveOtomatAyar() {
    if (!CAN) return;
    const form = body('otomat-ayar')?.querySelector('[data-form]');
    if (!form) return;
    const v = (n) => form.querySelector(`[name="${n}"]`)?.value ?? '';
    const j = await post('otomat_ayar', {
      bosluk: v('bosluk'), hafta_bosluk: v('hafta_bosluk') || '0', ara_bosluk: v('ara_bosluk') || '0',
      farkli_gun: v('farkli_gun'), bol: v('bol'), gunluk_max: v('gunluk_max') || '0',
      grup_farkli: v('grup_farkli'), gun_ara: v('gun_ara'),
    });
    if (j) { ui['otomat-ayar'].dirty = false; closeWin('otomat-ayar', true); }
  }

  // ── Yazdır ───────────────────────────────────────────────────
  // tema-sabit-basla: ayrı yazdırma penceresi temayı yüklemez
  const PRINT_CSS = [
    '@page{size:A4 portrait;margin:11mm 10mm}',
    '*{box-sizing:border-box}',
    'body{font-family:"Segoe UI",Arial,sans-serif;color:#111;margin:0;font-size:11px}',
    '.p-head{border-bottom:2px solid #111;padding-bottom:6px;margin-bottom:10px}',
    '.p-inst{font-size:14px;font-weight:800}',
    '.p-title{font-size:12.5px;font-weight:700;margin-top:2px}',
    '.p-meta{font-size:10.5px;color:#333;margin-top:3px}',
    '.p-grid{columns:2;column-gap:10mm}',
    '.p-block{break-inside:avoid;margin:0 0 8px}',
    '.p-block h3{font-size:11.5px;margin:0 0 3px;display:flex;justify-content:space-between}',
    'table{width:100%;border-collapse:collapse}',
    'th,td{border:1px solid #777;padding:2px 5px;text-align:left}',
    'th{background:#e5e7eb;font-size:10px}',
    '.n{text-align:right;white-space:nowrap}',
    '.o{font-size:9px;font-weight:700;border:1px solid #555;border-radius:3px;padding:0 3px;margin-left:3px}',
    '@media screen{body{padding:16px;max-width:860px;margin:0 auto}}',
  ].join('\n'); // tema-sabit-bitir
  function stampNow() {
    const d = new Date();
    const p = (n) => String(n).padStart(2, '0');
    return `${p(d.getDate())}.${p(d.getMonth() + 1)}.${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`;
  }
  function printHtml(title, inner) {
    const w = window.open('', '_blank', 'width=900,height=900');
    if (!w) { toast('Yazdırma penceresi engellendi. Bu site için açılır pencerelere izin verin.', 'error'); return; }
    w.document.open();
    w.document.write(`<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>${esc(title)}</title><style>${PRINT_CSS}</style></head><body>
      <div class="p-head"><div class="p-inst">${esc(S.institution || '')}</div><div class="p-title">${esc(title)}</div>
      <div class="p-meta">Dönem: ${esc((S.term && S.term.name) || '—')} · Yazdırma: ${esc(stampNow())}</div></div>${inner}</body></html>`);
    w.document.close();
    w.focus();
    setTimeout(() => { try { w.print(); } catch (e) { /* yoksay */ } }, 300);
  }
  function printOkutulan() {
    const crsMap = mapOf(S.courses);
    const tMap = mapOf(S.teachers);
    const blocks = liveClasses().map((c) => {
      const ls = lessons().filter((l) => l.class === c.id);
      if (!ls.length) return '';
      return `<div class="p-block"><h3><span>${esc(c.name)}</span><span>${classTop(c.id)} / ${classArea(c.id)} saat</span></h3>
        <table><thead><tr><th>Dersin Adı</th><th class="n">HDS</th><th>Yer. Biç.</th><th>Öğretmen</th></tr></thead><tbody>
        ${ls.map((l) => `<tr><td>${esc(crsMap.get(l.course)?.name || '')}${l.group ? '<span class="o">ORTAK</span>' : ''}</td><td class="n">${l.hours}</td><td>${esc(l.pattern)}</td><td>${esc(tName(tMap.get(l.teacher)))}</td></tr>`).join('')}
        </tbody></table></div>`;
    }).join('');
    printHtml('Sınıflarda Okutulan Dersler', blocks ? `<div class="p-grid">${blocks}</div>` : '<p>Sınıflara henüz ders verilmedi.</p>');
  }
  function printAtama() {
    const clsMap = mapOf(S.classes);
    const crsMap = mapOf(S.courses);
    const blocks = liveTeachers().map((t) => {
      const ls = lessons().filter((l) => l.teacher === t.id);
      if (!ls.length) return '';
      return `<div class="p-block"><h3><span>${esc(tName(t))}</span><span>${teacherTop(t.id)} / ${teacherArea(t.id)} saat</span></h3>
        <table><thead><tr><th>Sınıf</th><th>Dersin Adı</th><th class="n">H</th></tr></thead><tbody>
        ${ls.map((l) => `<tr><td>${esc(clsMap.get(l.class)?.name || '')}</td><td>${esc(crsMap.get(l.course)?.name || '')}${l.group ? '<span class="o">ORTAK</span>' : ''}</td><td class="n">${l.hours}</td></tr>`).join('')}
        </tbody></table></div>`;
    }).join('');
    const empty = emptyLessons();
    const tail = empty.length ? `<div class="p-block"><h3><span>Öğretmeni atanmamış dersler</span><span>${empty.length}</span></h3><table><thead><tr><th>Sınıf</th><th>Dersin Adı</th><th class="n">HDS</th></tr></thead><tbody>
      ${empty.map((l) => `<tr><td>${esc([clsMap.get(l.class)?.name || '', ...groupMates(l)].join(', '))}</td><td>${esc(crsMap.get(l.course)?.name || '')}</td><td class="n">${l.hours}</td></tr>`).join('')}</tbody></table></div>` : '';
    printHtml('Öğretmenlere Ders Atanması', (blocks || tail) ? `<div class="p-grid">${blocks}${tail}</div>` : '<p>Henüz öğretmene ders atanmadı.</p>');
  }

  /** Ders dağıtımı pencerelerinin kısayolları; işlenirse true döner. */
  function DAGITIM_KEYS(name, e) {
    const inField = e.target.matches && e.target.matches('input, textarea, select');
    if (name === 'siniflarda-okutulan-dersler') {
      if (e.key === 'F2') { e.preventDefault(); printOkutulan(); return true; }
      if (e.key === 'F4') {
        e.preventDefault();
        if (CAN && lessons().some((l) => l.class === ui[name].cls)) openWin('ders-kopyala');
        return true;
      }
      if (e.key === 'F6') { e.preventDefault(); if (CAN) openOrtak(); return true; }
      if (e.key === 'F7') { e.preventDefault(); if (!inField) removeLesson(); return true; }
    }
    if (name === 'ders-kopyala' && e.key === 'F4') { e.preventDefault(); copyLessons(); return true; }
    if (name === 'ogretmenlere-ders-atanmasi') {
      if (e.key === 'F2') { e.preventDefault(); printAtama(); return true; }
      if (e.key === 'F6') { e.preventDefault(); openWin('bos-dersler'); return true; }
      if (e.key === 'F7') { e.preventDefault(); dropLesson(); return true; }
    }
    if ((name === 'ortak-ders' || name === 'bos-dersler') && ['F2', 'F4', 'F6', 'F7'].includes(e.key)) { e.preventDefault(); return true; }
    return false;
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

  // Ders Programı penceresinin başlığındaki Geri al · Yinele · İşlem geçmişi (pencereler #dpApp dışında)
  document.addEventListener('click', (e) => {
    const t = e.target.closest('.dp-win-head-tools [data-dp-action], .dp-win-head-tools [data-dp-open]');
    if (!t || t.disabled) return;
    if (t.dataset.dpOpen) openWin(t.dataset.dpOpen);
    else undoRedo(t.dataset.dpAction);
  });

  // Pencerelerin içindeki «sonraki aşama» düğmeleri (pencereler #dpApp dışında)
  document.addEventListener('click', (e) => {
    const later = e.target.closest('.dp-win [data-dp-later]');
    if (later && !app.contains(later)) toast(`Bu bölüm ${later.dataset.dpLater}. aşamada gelecek.`, 'info');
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

    if (CK.keys(name, e)) return;
    if (PROG_KEYS(name, e)) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeWin(name, false); return; }
    if (DAGITIM_KEYS(name, e)) return;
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
    if (e.key === 'F6' && name === 'saatler') { e.preventDefault(); fillSaatler(ui.saatler.cur); return; }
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
      if (j.rev !== S.rev && !busy && !dnd && !ui.program.drag && !ui.otomat.running && !ui.otomat.saving && !stack.some((n) => ui[n].dirty)) {
        const r = await fetch(BASE + '/panel/ders-programi/veri', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const d = await r.json();
        if (d && d.success && d.data) setData(d.data);
      } else {
        refreshTools();
      }
    } catch (e) { /* sessiz: bir sonraki nabızda tekrar denenir */ }
  }


  // ── 5. aşama: Kaydet ve yayınla · Yedekleme · Ders öncesi bildirim ──
  // Veri: GET /panel/ders-programi/surumler (sürümler, yayın denetimi, bildirim ayarı)
  // Yazma: POST /panel/ders-programi/surum (islem = yedek_al | dosya_yukle | sil | iptal | yayinla | hatirlatma)
  let Y = null;
  let yLoading = false;
  const yReady = () => !!(S.yayin && S.yayin.ready);
  const canPublish = () => !!(S.yayin && S.yayin.can_publish);
  const Y_WINS = ['yayinla', 'yedekleme', 'ayarlar'];
  const setupNote = () => '<div class="dp-form-note">Yayınlama ve yedekleme için Süper Admin › Migrasyon Merkezi › «Ders Programı Modülü» kartının yeniden çalıştırılması gerekiyor.</div>';
  const loadingNote = () => '<div class="dp-yy-loading">Yükleniyor…</div>';

  async function loadYayin() {
    if (!yReady() || yLoading) return;
    yLoading = true;
    try {
      const r = await fetch(BASE + '/panel/ders-programi/surumler', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      const j = await r.json();
      if (j && j.success) Y = j.yayin;
      else toast((j && j.error) || 'Sürümler okunamadı.', 'error');
    } catch (e) {
      toast('Sürümler okunamadı; sayfayı yenileyip tekrar deneyin.', 'error');
    } finally {
      yLoading = false;
    }
    Y_WINS.forEach((n) => { if (stack.includes(n)) render(n, true); });
  }

  async function surumPost(islem, fields = {}, file = null) {
    if (busy) return null;
    busy = true;
    app.classList.add('dp-busy');
    document.querySelectorAll('.dp-win').forEach((w) => w.classList.add('dp-busy'));
    const fd = new FormData();
    fd.append('_csrf_token', csrf());
    fd.append('islem', islem);
    fd.append('rev', String(S.rev ?? ''));
    appendFields(fd, fields);
    if (file) fd.append('dosya', file);
    let res = null;
    let j = null;
    try {
      res = await fetch(BASE + '/panel/ders-programi/surum', {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() },
      });
      j = await res.json();
    } catch (e) {
      j = { success: false, error: res && res.status === 423 ? 'Ekran kilitli; PIN girip tekrar deneyin.' : 'Sunucuya ulaşılamadı; hiçbir şey değişmedi.' };
    } finally {
      busy = false;
      app.classList.remove('dp-busy');
      document.querySelectorAll('.dp-win').forEach((w) => w.classList.remove('dp-busy'));
    }
    if (j && j.yayin) Y = j.yayin;
    if (j && j.data) setData(j.data);
    else Y_WINS.forEach((n) => { if (stack.includes(n)) render(n, true); });
    if (!j || !j.success) {
      toast((j && j.error) || 'İşlem yapılamadı.', j && j.needs_confirm ? 'info' : 'error');
      if (j && j.field) markField(j.field);
      return j || null;
    }
    toast(j.message || 'Kaydedildi.', 'success');
    return j;
  }

  const statusTag = (v) => `<span class="dp-yy-status dp-yy-st-${esc(v.status)}">${esc(v.status_label)}</span>`;
  const verName = (v) => `#${v.no}${v.name ? ' · ' + esc(v.name) : ''}`;

  // ── Kaydet ve yayınla ─────────────────────────────────────────
  function renderYayinla(b) {
    const u = ui.yayinla;
    const closeBtn = '<button type="button" class="btn btn-secondary" data-dp-close>Vazgeç</button>';
    if (!yReady()) { b.innerHTML = `<div class="modal-body">${setupNote()}</div>${footer('', closeBtn)}`; return; }
    if (!Y) { b.innerHTML = `<div class="modal-body">${loadingNote()}</div>${footer('', closeBtn)}`; return; }
    const c = Y.check || { errors: [], warnings: [] };
    const can = !!Y.can_publish;
    if (!u.date || u.date < Y.today) u.date = Y.today;
    const pub = Y.published;
    const pend = Y.pending;
    b.innerHTML = `
      <form class="dp-form-shell" data-form>
        <div class="modal-body dp-yy">
          ${can ? '' : '<div class="dp-ro-note">Programı yayınlama yetkiniz yok; yetki rollerden verilir (Ders programı › Yayınla).</div>'}
          <dl class="dp-info dp-yy-now">
            <div><dt>Yayındaki</dt><dd>${pub ? `${verName(pub)} <span class="dp-muted">(${esc(pub.applies)} tarihinden beri)</span>` : '<span class="dp-muted">Henüz yayınlanmış program yok.</span>'}</dd></div>
            ${pend ? `<div><dt>Bekleyen</dt><dd>${verName(pend)} <span class="dp-muted">· ${esc(pend.applies)} sabahı yürürlüğe girecek</span>${can ? ` <button type="button" class="btn btn-secondary btn-sm" data-a="cancel" data-id="${pend.id}">Bekleyeni iptal et</button>` : ''}</dd></div>` : ''}
          </dl>
          <dl class="dp-pg-sum dp-yy-sum">
            <div><dt>Sınıf</dt><dd>${c.classes || 0}</dd></div>
            <div><dt>Öğretmen</dt><dd>${c.teachers || 0}</dd></div>
            <div><dt>Yerleşen</dt><dd>${c.placed || 0} / ${c.hours || 0} saat</dd></div>
          </dl>
          ${c.errors.length ? `<div class="dp-yy-list dp-yy-err" role="alert"><strong>Yayınlanamaz:</strong><ul>${c.errors.map((x) => `<li>${esc(x)}</li>`).join('')}</ul></div>` : ''}
          ${c.warnings.length ? `<div class="dp-yy-list dp-yy-warn"><strong>Uyarılar:</strong><ul>${c.warnings.map((x) => `<li>${esc(x)}</li>`).join('')}</ul></div>` : ''}
          <div class="dp-fields dp-fields-2">
            ${field('Sürüm adı', `<input class="form-control" type="text" name="ad" maxlength="120" value="${esc(u.name)}" data-autofocus${can ? '' : ' disabled'}>`, 'Boş bırakırsanız tarih ve saat yazılır.', true)}
            ${field('Uygulama tarihi', `<input class="form-control" type="date" name="tarih" min="${esc(Y.today)}" value="${esc(u.date)}"${can ? '' : ' disabled'}>`, 'Bugün seçilirse hemen, ileri bir tarih seçilirse o sabah yürürlüğe girer.')}
          </div>
          <label class="dp-check dp-yy-opt"><input type="checkbox" name="bildirim" value="1"${u.notify ? ' checked' : ''}${can ? '' : ' disabled'}> Bildirim gönder <span class="dp-muted">(yalnız programı değişen öğretmen, öğrenci ve velilere panel bildirimi)</span></label>
          ${c.warnings.length ? `<label class="dp-check dp-yy-opt" data-field="onay"><input type="checkbox" name="onay" value="1"${u.confirm ? ' checked' : ''}${can ? '' : ' disabled'}> Uyarıları gördüm, yine de yayınla</label>` : ''}
          <p class="dp-yy-lead">Yayınlanan program öğretmen, öğrenci ve veli ekranlarındaki haftalık programın yerini alır ve yoklama bu programla alınır. Yayından sonra yaptığınız değişiklikler yeniden yayınlayana kadar kimseye görünmez.</p>
        </div>
        ${footer('', `${closeBtn}${can ? `<button type="submit" class="btn btn-primary"${c.errors.length ? ' disabled' : ''}>${icon('<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/>')} Yayınla</button>` : ''}`)}
      </form>`;
    const form = b.querySelector('form');
    form.addEventListener('input', () => {
      u.name = form.ad.value;
      u.date = form.tarih.value;
      u.notify = form.bildirim.checked;
      u.confirm = !!form.onay?.checked;
    });
    form.addEventListener('change', () => form.dispatchEvent(new Event('input')));
    form.addEventListener('submit', (e) => { e.preventDefault(); publish(); });
    b.querySelector('[data-a="cancel"]')?.addEventListener('click', (e) => cancelPending(+e.currentTarget.dataset.id));
  }

  async function publish() {
    const u = ui.yayinla;
    if (!Y || !Y.can_publish || (Y.check && Y.check.errors.length)) return;
    if (!u.date) { markField('tarih'); return; }
    const j = await surumPost('yayinla', { ad: u.name, tarih: u.date, bildirim: u.notify ? '1' : '0', onay: u.confirm ? '1' : '0' });
    if (j && j.success) {
      if (CK && CK.invalidatePano) CK.invalidatePano();
      u.name = ''; u.confirm = false; u.date = '';
      closeWin('yayinla', true);
    }
  }

  async function cancelPending(id) {
    if (!window.confirm('Bekleyen yayın iptal edilsin mi? Yayındaki program değişmez.')) return;
    const j = await surumPost('iptal', { id });
    if (j && j.success && CK && CK.invalidatePano) CK.invalidatePano();
  }

  // ── Yedekleme ─────────────────────────────────────────────────
  function renderYedekleme(b) {
    const u = ui.yedekleme;
    const closeBtn = '<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>';
    if (!yReady()) { b.innerHTML = `<div class="modal-body">${setupNote()}</div>${footer('', closeBtn)}`; return; }
    if (!Y) { b.innerHTML = `<div class="modal-body">${loadingNote()}</div>${footer('', closeBtn)}`; return; }
    const list = Y.versions || [];
    if (u.sel !== null && !list.some((v) => v.id === u.sel)) u.sel = null;
    const cur = list.find((v) => v.id === u.sel) || null;
    const canDel = cur && Y.can_delete && cur.status !== 'yayinda' && cur.status !== 'bekliyor';
    b.innerHTML = `
      <div class="modal-body dp-yy dp-yy-backup">
        ${readOnlyNote()}
        ${CAN ? `
        <div class="dp-yy-bar">
          <label class="dp-field dp-yy-name"><span class="dp-field-label">Yedek adı</span><input class="form-control" type="text" name="ad" maxlength="120" value="${esc(u.name)}" data-autofocus></label>
          <button type="button" class="btn btn-primary" data-a="backup">${icon(I.save)} Yedek al</button>
          <button type="button" class="btn btn-secondary" data-a="upload">${icon('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>')} Dosyadan yükle</button>
          <input type="file" name="dosya" accept=".json,application/json" hidden>
        </div>` : ''}
        <div class="dp-list-scroll dp-yy-scroll">
          <table class="dp-table" data-no-scroll-wrap>
            <thead><tr><th class="dp-c-no">No</th><th>Ad</th><th>Durum</th><th>Tarih</th><th>Kaydeden</th><th>Özet</th></tr></thead>
            <tbody>
              ${list.map((v) => `
                <tr class="dp-row${v.id === u.sel ? ' is-sel' : ''}" data-id="${v.id}" tabindex="0">
                  <td class="dp-c-no">${v.no}</td>
                  <td>${esc(v.name || '—')}${v.source_label && v.source !== 'yayin' ? `<div class="dp-muted dp-yy-src">${esc(v.source_label)}</div>` : ''}</td>
                  <td>${statusTag(v)}${v.applies && (v.status === 'bekliyor' || v.status === 'yayinda' || v.status === 'eski') ? `<div class="dp-muted dp-yy-src">Uygulama ${esc(v.applies)}</div>` : ''}</td>
                  <td class="dp-nowrap">${esc(v.at)}</td>
                  <td>${esc(v.user || '—')}</td>
                  <td class="dp-yy-summary">${esc(v.summary)}</td>
                </tr>`).join('') || '<tr><td colspan="6" class="dp-empty-row">Henüz yedek ya da yayın yok. «Yedek al» ile programın bu halini saklayın.</td></tr>'}
            </tbody>
          </table>
        </div>
        <p class="dp-yy-lead">Geri yükleme çalışma kopyasını değiştirir; yayındaki program değişmez, istediğinizde yeniden yayınlarsınız. Geri yüklemeden önce programın o anki hali otomatik yedeklenir ve Geri al ile dönülür.</p>
      </div>
      ${footer(
        cur ? `${CAN ? `<button type="button" class="btn btn-primary" data-a="restore">${icon(I.back)} Geri yükle</button>` : ''}
               <a class="btn btn-secondary" href="${esc(BASE)}/panel/ders-programi/surum/${cur.id}/indir" download>${icon('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>')} Dosya olarak indir</a>
               ${cur.status === 'bekliyor' && Y.can_publish ? '<button type="button" class="btn btn-secondary" data-a="cancel">Bekleyeni iptal et</button>' : ''}
               ${canDel ? `<button type="button" class="btn btn-danger" data-a="delete">${icon(I.out)} Sil</button>` : ''}`
          : '<span class="dp-muted">İşlem için listeden bir sürüm seçin.</span>',
        closeBtn)}`;
    bindList(b, 'yedekleme', (id, open) => {
      u.sel = id;
      render('yedekleme', false);
      selectRowFocus(body('yedekleme'));
      if (open && CAN) restoreVersion();
    });
    const nameEl = b.querySelector('[name="ad"]');
    nameEl?.addEventListener('input', () => { u.name = nameEl.value; });
    b.querySelector('[data-a="backup"]')?.addEventListener('click', async () => {
      const j = await surumPost('yedek_al', { ad: u.name });
      if (j && j.success) { u.name = ''; render('yedekleme', false); }
    });
    const fileEl = b.querySelector('[name="dosya"]');
    b.querySelector('[data-a="upload"]')?.addEventListener('click', () => fileEl?.click());
    fileEl?.addEventListener('change', async () => {
      const f = fileEl.files && fileEl.files[0];
      if (!f) return;
      if (f.size > 5 * 1024 * 1024) { fileEl.value = ''; toast('Dosya en çok 5 MB olabilir.', 'error'); return; }
      try {
        await surumPost('dosya_yukle', { ad: u.name }, f);
      } finally {
        fileEl.value = '';
      }
    });
    b.querySelector('[data-a="restore"]')?.addEventListener('click', restoreVersion);
    b.querySelector('[data-a="cancel"]')?.addEventListener('click', () => cur && cancelPending(cur.id));
    b.querySelector('[data-a="delete"]')?.addEventListener('click', async () => {
      if (!cur || !window.confirm(`#${cur.no} sürümü kalıcı olarak silinsin mi?`)) return;
      const j = await surumPost('sil', { id: cur.id });
      if (j && j.success) u.sel = null;
    });
  }

  async function restoreVersion() {
    const u = ui.yedekleme;
    const cur = (Y && Y.versions || []).find((v) => v.id === u.sel);
    if (!cur || !CAN) return;
    if (!window.confirm(`#${cur.no} ${cur.name || ''} çalışma kopyasına geri yüklensin mi? Programın şu anki hali önce otomatik yedeklenir; Geri al ile de dönebilirsiniz.`)) return;
    const j = await post('surum_geri_yukle', { id: cur.id });
    if (j) await loadYayin();
  }

  // ── Ayarlar › Ders öncesi öğretmen bildirimi ───────────────────
  function fillRemind(box) {
    if (!box) return;
    ['input', 'change'].forEach((ev) => box.addEventListener(ev, (e) => e.stopPropagation()));
    const head = '<div class="dp-remind-title">Ders öncesi öğretmen bildirimi</div>';
    if (!yReady()) { box.innerHTML = head + setupNote(); return; }
    if (!Y) { box.innerHTML = head + loadingNote(); return; }
    const r = Y.remind || {};
    const st = r.settings || { on: true, minutes: 5 };
    const can = !!Y.can_publish;
    const off = can ? '' : ' disabled';
    box.innerHTML = `${head}
      <p class="dp-field-hint">Yayındaki programa göre öğretmene ders başlamadan önce panel bildirimi gider. Örnek: «09:00'da 12-A sınıfıyla MATEMATİK dersiniz var». Arka arkaya aynı sınıfla aynı ders varsa yalnız ilk saatten önce gider.</p>
      <div class="dp-remind-row">
        <label class="dp-check"><input type="checkbox" name="remind_on" value="1"${st.on ? ' checked' : ''}${off}> Bildirim açık</label>
        <label class="dp-check">Dersten <select class="form-control form-control-sm dp-w-dur" name="remind_min"${off}>${options(1, 60, st.minutes)}</select> dakika önce</label>
        ${can ? `<button type="button" class="btn btn-secondary btn-sm" data-a="remind-save">${icon(I.save)} Bildirim ayarını kaydet</button>` : ''}
      </div>
      <div class="dp-remind-cron ${r.cron_ok ? 'is-ok' : 'is-off'}">
        <strong>${r.cron_ok ? 'Zamanlayıcı çalışıyor.' : (r.cron_seen ? 'Zamanlayıcı bir süredir çalışmıyor.' : 'Zamanlayıcı henüz kurulmadı.')}</strong>
        ${r.cron_seen ? `<span class="dp-muted">Son çalışma: ${esc(r.cron_seen)}</span>` : ''}
        ${r.cron_ok ? '' : '<span>Bildirimlerin zamanında gitmesi için hosting panelinde (cPanel › Cron Jobs) «her dakika» çalışan bir görev ekleyin.</span>'}
        ${cronBoxHtml(r.cron)}
      </div>`;
    box.querySelector('[data-a="remind-save"]')?.addEventListener('click', async () => {
      await surumPost('hatirlatma', {
        acik: box.querySelector('[name="remind_on"]').checked ? '1' : '0',
        dakika: box.querySelector('[name="remind_min"]').value,
      });
    });
  }

  /* cPanel › Cron Jobs kutusu (v99): partials/_cron_box.php ile AYNI görünüm; kopyalama panel.js [data-cron-copy]. */
  function cronBoxHtml(c) {
    if (!c || !c.command) return '';
    const fields = Object.keys(c.fields || {}).map((k) => {
      const lbl = (c.field_labels && c.field_labels[k]) || [k, k];
      const v = c.fields[k];
      return `<div class="cron-field"><span class="cron-field-label">${esc(lbl[0])} <small>${esc(lbl[1])}</small></span><code class="cron-field-val">${esc(v)}</code><button type="button" class="btn btn-secondary btn-xs" data-cron-copy="${esc(v)}" aria-label="${esc(lbl[1])} değerini kopyala">Kopyala</button></div>`;
    }).join('');
    return `<div class="cron-box" data-cron-box="${esc(c.every || '')}">
        <div class="cron-box-step"><span class="cron-box-num">1</span><div><strong>Zaman (${esc(c.label || '')})</strong><span class="cron-box-text">cPanel › Cron Jobs › <em>Add New Cron Job</em> bölümünde <em>Common Settings</em> listesinden <strong class="cron-box-preset">${esc(c.preset || '')}</strong> seçin. Alttaki kutular kendiliğinden böyle dolar; listede yoksa kutulara elle yazın.</span></div></div>
        <div class="cron-box-fields">${fields}</div>
        <div class="cron-box-step"><span class="cron-box-num">2</span><div><strong>Komut</strong><span class="cron-box-text"><em>Command</em> kutusuna yalnız şunu yapıştırın. Başına yıldız (<code>*</code>) eklemeyin, sonra <em>Add New Cron Job</em> düğmesine basın.</span></div></div>
        <div class="cron-box-cmd"><code>${esc(c.command)}</code><button type="button" class="btn btn-secondary btn-sm" data-cron-copy="${esc(c.command)}">Kopyala</button></div>
      </div>`;
  }

  refreshTools();
  heartbeat();
  setInterval(heartbeat, 60000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) heartbeat(); });
})();
