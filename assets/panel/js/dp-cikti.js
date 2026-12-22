/* ================================================================
   Ders Programı — 6. aşama: çıktılar
   · Baskı önizleme (öğretmen / sınıf el programları, A4, PDF / Yazdır)
   · Excel'e aktar (sunucu: GET /panel/ders-programi/excel → .xlsx)
   · Bilgi Panosu (şu an derste olan / öğretmen odasındaki öğretmenler)
   Kutu metinleri sunucudaki DpExcel::model ile birebir aynıdır
   (öğretmen kutusu: sınıflar + ders kısa adı; sınıf kutusu: ders kısa adı +
   öğretmen kısa adı). ders-programi.js bu dosyayı window.dpCikti(ctx) ile kullanır.
   ================================================================ */
(function (root) {
  'use strict';

  const unitKey = (l) => (l.group ? `g${l.group}` : `l${l.id}`);
  const uniq = (arr) => Array.from(new Set(arr));

  /** Çıktı modeli (DpExcel::model ile aynı kurallar). */
  function model(S) {
    const set = S.settings || {};
    const D = Math.max(1, +set.day_count || 6);
    const P = Math.max(1, +set.period_count || 8);
    const days = {};
    (S.days || []).forEach((d) => { days[+d.no] = String(d.long || ''); });
    const periods = {};
    (S.periods || []).forEach((p) => { periods[+p.no] = { start: String(p.start || ''), end: String(p.end || '') }; });
    for (let i = 1; i <= D; i++) if (days[i] === undefined) days[i] = String(i);
    for (let i = 1; i <= P; i++) if (!periods[i]) periods[i] = { start: '', end: '' };

    const classOrder = new Map();
    const className = new Map();
    const activeClass = new Set();
    (S.classes || []).forEach((c, i) => {
      classOrder.set(+c.id, i);
      className.set(+c.id, String(c.name));
      if (!c.removed) activeClass.add(+c.id);
    });
    const activeCourse = new Set();
    const course = new Map();
    (S.courses || []).forEach((c) => {
      course.set(+c.id, { name: String(c.name), code: String(c.code || '') });
      if (!c.removed) activeCourse.add(+c.id);
    });
    const teacher = new Map((S.teachers || []).map((t) => [+t.id, { name: `${t.first} ${t.last}`.trim(), short: String(t.short || '') }]));
    const lessons = new Map();
    (S.lessons || []).forEach((l) => {
      const cid = +l.class;
      const crid = +l.course;
      if (!activeClass.has(cid) || !activeCourse.has(crid)) return;
      lessons.set(+l.id, {
        id: +l.id, class: cid, course: crid, hours: +l.hours, teacher: +(l.teacher || 0), group: +(l.group || 0),
      });
    });
    const byClassOrder = (a, b) => ((classOrder.has(a.class) ? classOrder.get(a.class) : 999) - (classOrder.has(b.class) ? classOrder.get(b.class) : 999)) || (a.id - b.id);
    const members = new Map();
    lessons.forEach((l) => { const k = unitKey(l); if (!members.has(k)) members.set(k, []); members.get(k).push(l); });
    members.forEach((m) => m.sort(byClassOrder));
    const unitClasses = (l) => members.get(unitKey(l)).map((x) => (className.has(x.class) ? className.get(x.class) : '?'));

    const tCells = new Map();
    const cCells = new Map();
    const put = (map, owner, d, h, k, v) => {
      if (!map.has(owner)) map.set(owner, {});
      const o = map.get(owner);
      o[d] = o[d] || {};
      o[d][h] = o[d][h] || new Map();
      o[d][h].set(k, v);
    };
    (S.placements || []).forEach((p) => {
      const l = lessons.get(+p.lesson);
      const d = +p.day;
      const h = +p.period;
      if (!l || d < 1 || d > D || h < 1 || h > P) return;
      const code = course.has(l.course) ? course.get(l.course).code : '';
      if (l.teacher && teacher.has(l.teacher)) put(tCells, l.teacher, d, h, unitKey(l), { a: unitClasses(l).join(', '), b: code });
      put(cCells, l.class, d, h, l.id, { a: code, b: l.teacher ? (teacher.get(l.teacher)?.short || '') : '' });
    });
    const flatten = (cells) => {
      const out = {};
      let n = 0;
      for (let d = 1; d <= D; d++) {
        for (let h = 1; h <= P; h++) {
          const m = cells && cells[d] && cells[d][h];
          if (!m || !m.size) continue;
          const list = Array.from(m.values());
          n++;
          out[d] = out[d] || {};
          out[d][h] = { a: uniq(list.map((x) => x.a)).join(' / '), b: uniq(list.map((x) => x.b)).join(' / ') };
        }
      }
      return [out, n];
    };

    const teachers = [];
    (S.teachers || []).forEach((t) => {
      const tid = +t.id;
      if (t.removed) return;
      const mine = Array.from(lessons.values()).filter((l) => l.teacher === tid).sort(byClassOrder);
      if (!mine.length) return;
      const seen = new Set();
      const list = [];
      let total = 0;
      mine.forEach((l) => {
        const k = unitKey(l);
        if (seen.has(k)) return;
        seen.add(k);
        total += l.hours;
        list.push({ classes: unitClasses(l).join(', '), course: course.get(l.course)?.name || '', hours: l.hours });
      });
      const [cells, placed] = flatten(tCells.get(tid));
      teachers.push({ id: tid, name: teacher.get(tid).name, short: teacher.get(tid).short, total, placed, cells, list });
    });

    const classes = [];
    (S.classes || []).forEach((c) => {
      if (c.removed) return;
      const cid = +c.id;
      const list = [];
      let total = 0;
      Array.from(lessons.values()).filter((l) => l.class === cid).forEach((l) => {
        total += l.hours;
        list.push({ course: course.get(l.course)?.name || '', hours: l.hours, teacher: l.teacher ? (teacher.get(l.teacher)?.name || '') : '' });
      });
      const [cells, placed] = flatten(cCells.get(cid));
      classes.push({ id: cid, name: String(c.name), total, placed, cells, list });
    });
    return { D, P, days, periods, teachers, classes };
  }

  /** «HH:MM» → dakika (okunamazsa null). */
  function minutes(s) {
    const m = /^(\d{1,2})[:.](\d{2})/.exec(String(s || ''));
    return m ? (+m[1]) * 60 + (+m[2]) : null;
  }

  /**
   * Bilgi Panosu sınıflandırması. pos: ders saati sırası (derste 3 → 3,
   * 2. ile 3. ders arası teneffüs → 2.5, ilk dersten önce 0.5).
   */
  function board(m, day, pos) {
    const out = { inLesson: [], room: [], notStarted: [], finished: [], none: [] };
    m.teachers.forEach((t) => {
      const row = (t.cells && t.cells[day]) || {};
      const hs = Object.keys(row).map(Number).sort((a, b) => a - b);
      if (!hs.length) { out.none.push({ t }); return; }
      const first = hs[0];
      const last = hs[hs.length - 1];
      if (Number.isInteger(pos) && row[pos]) out.inLesson.push({ t, cell: row[pos], p: pos });
      else if (first > pos) out.notStarted.push({ t, p: first });
      else if (last < pos) out.finished.push({ t, p: last });
      else out.room.push({ t, p: hs.find((h) => h > pos) || null });
    });
    return out;
  }

  /** Şu anki gün (Pazartesi 1 … Pazar 7) ve ders saati konumu. */
  function nowPos(m, date) {
    const d = date || new Date();
    const day = d.getDay() === 0 ? 7 : d.getDay();
    const t = d.getHours() * 60 + d.getMinutes();
    let pos = null;
    let state = 'bilinmiyor';
    let known = 0;
    for (let p = 1; p <= m.P; p++) {
      const s = minutes(m.periods[p].start);
      let e = minutes(m.periods[p].end);
      if (s === null) continue;
      known++;
      if (e === null || e <= s) e = s + 40;
      if (t < s) { pos = p - 0.5; state = p === 1 || pos < 1 ? 'once' : 'teneffus'; break; }
      if (t < e) { pos = p; state = 'derste'; break; }
    }
    if (pos === null && known) { pos = m.P + 0.5; state = 'sonra'; }
    if (pos !== null && pos < 1) { pos = 0.5; state = 'once'; }
    return { day, pos, state };
  }

  root.dpCiktiModel = model;
  root.dpCiktiBoard = board;
  root.dpCiktiNowPos = nowPos;
  if (typeof module !== 'undefined' && module.exports) module.exports = { model, board, nowPos, minutes };
  if (typeof document === 'undefined') return;

  // ════════════════════════════════════════════════════════════════
  // Pencereler (ders-programi.js tarafından kurulur)
  // ════════════════════════════════════════════════════════════════
  root.dpCikti = function (ctx) {
    const { esc, toast, icon, I, kbd, footer, field, BASE } = ctx;
    const ui = ctx.ui;
    const S = () => ctx.S();
    const PREF = 'bt_dp_cikti';
    const prefs = (() => { try { return JSON.parse(localStorage.getItem(PREF) || '{}') || {}; } catch (e) { return {}; } })();
    const savePrefs = () => { try { localStorage.setItem(PREF, JSON.stringify(prefs)); } catch (e) { /* yoksay */ } };
    const clamp = (v, a, b, d) => { const n = parseInt(v, 10); return Number.isFinite(n) ? Math.min(b, Math.max(a, n)) : d; };

    const IC = {
      sheet: '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="9" x2="9" y2="21"/><path d="M13 13l4 4m0-4l-4 4"/>',
      pdf: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15h6M12 12v6"/>',
      refresh: '<polyline points="23 4 23 10 17 10"/><path d="M20.5 15a9 9 0 1 1-2.1-9.4L23 10"/>',
      clock: '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',
    };
    const p2 = (n) => String(n).padStart(2, '0');
    const stampNow = () => { const d = new Date(); return `${p2(d.getDate())}.${p2(d.getMonth() + 1)}.${d.getFullYear()} ${p2(d.getHours())}:${p2(d.getMinutes())}`; };
    const hhmm = (s) => String(s || '').replace(':', '.');

    // ── BASKI ÖNİZLEME ─────────────────────────────────────────────
    const B = ui.baski;
    B.orient = prefs.orient === 'yatay' ? 'yatay' : 'dikey';
    B.font = clamp(prefs.font, 7, 14, 9);
    B.scale = clamp(prefs.scale, 60, 160, 100);
    B.margin = clamp(prefs.margin, 5, 25, 10);
    B.list = prefs.list !== false;

    function owners(m) { return B.kind === 'sinif' ? m.classes : m.teachers; }
    function chosen(m) {
      const all = owners(m);
      if (!B.sel) return all;
      return all.filter((o) => B.sel.has(o.id));
    }

    /** Yazdırma/önizleme belgesi (A4 sayfalar; her öğretmen / sınıf bir sayfa). */
    function docHtml(m, list, forScreen) {
      const s = S();
      const isT = B.kind !== 'sinif';
      const land = B.orient === 'yatay';
      const W = land ? 297 : 210;
      const H = land ? 210 : 297;
      const rowH = ((land ? 10 : 14) * B.scale / 100).toFixed(1);
      const term = (s.term && s.term.name) || '';
      const inst = s.institution || '';
      const stamp = stampNow();
      const head = Array.from({ length: m.P }, (_, i) => i + 1).map((p) => {
        const st = m.periods[p].start;
        return `<th>${p}${st ? `<small>${esc(hhmm(st))}</small>` : ''}</th>`;
      }).join('');
      const pages = list.map((o) => {
        const rows = [];
        for (let d = 1; d <= m.D; d++) {
          const cells = [];
          for (let p = 1; p <= m.P; p++) {
            const c = o.cells[d] && o.cells[d][p];
            cells.push(c ? `<td><b>${esc(c.a)}</b>${c.b ? `<span>${esc(c.b)}</span>` : ''}</td>` : '<td></td>');
          }
          rows.push(`<tr><th class="d">${esc(m.days[d])}</th>${cells.join('')}</tr>`);
        }
        const listRows = o.list.map((r) => (isT
          ? `<tr><td>${esc(r.classes)}</td><td>${esc(r.course)}</td><td class="n">${r.hours}</td></tr>`
          : `<tr><td>${esc(r.course)}</td><td class="n">${r.hours}</td><td>${esc(r.teacher)}</td></tr>`)).join('');
        const listHead = isT ? '<tr><th>Sınıf</th><th>Dersin Adı</th><th class="n">HDS</th></tr>' : '<tr><th>Dersin Adı</th><th class="n">HDS</th><th>Öğretmen</th></tr>';
        return `<section class="pg" id="o${o.id}">
          <div class="ph"><div><div class="pk">${isT ? 'Öğretmen Ders Programı' : 'Sınıf Ders Programı'}</div><div class="pn">${esc(o.name)}</div></div>
          <div class="pm">${esc(inst)}${term ? `<br>${esc(term)} Dönemi` : ''}</div></div>
          <table class="g"><thead><tr><th class="d"></th>${head}</tr></thead><tbody>${rows.join('')}</tbody></table>
          <div class="tot">Toplam Ders Saati: ${o.total}${o.placed !== o.total ? ` <span class="w">(programda ${o.placed})</span>` : ''}</div>
          ${B.list && o.list.length ? `<table class="ls"><thead>${listHead}</thead><tbody>${listRows}</tbody></table>` : ''}
          <div class="st">Yazdırma: ${esc(stamp)}</div>
        </section>`;
      }).join('');
      // tema-sabit-basla: kâğıt (önizleme ve yazdırma) her zaman beyazdır
      const css = [
        `@page{size:A4 ${land ? 'landscape' : 'portrait'};margin:${B.margin}mm}`,
        '*{box-sizing:border-box}',
        `body{margin:0;font-family:Arial,"Segoe UI",sans-serif;color:#111;font-size:${B.font}pt;-webkit-print-color-adjust:exact;print-color-adjust:exact}`,
        '.pg{break-after:page;page-break-after:always}',
        '.pg:last-child{break-after:auto;page-break-after:auto}',
        '.ph{display:flex;justify-content:space-between;align-items:flex-end;gap:4mm;border-bottom:1.5pt solid #111;padding-bottom:2mm;margin-bottom:3mm}',
        '.pk{font-size:.8em;color:#444;text-transform:none}',
        '.pn{font-size:1.7em;font-weight:800;line-height:1.15}',
        '.pm{font-size:.85em;color:#333;text-align:right}',
        'table{width:100%;border-collapse:collapse;table-layout:fixed}',
        '.g th,.g td{border:.75pt solid #444;text-align:center;vertical-align:middle;padding:.5mm;overflow:hidden;word-wrap:break-word}',
        '.g thead th{background:#e5e7eb;font-size:.9em;line-height:1.15}',
        '.g thead th small{display:block;font-weight:400;font-size:.8em}',
        '.g th.d{width:21mm;text-align:left;padding-left:2mm;background:#f3f4f6;font-size:.9em}',
        `.g td{height:${rowH}mm;line-height:1.15}`,
        '.g td b{display:block}',
        '.g td span{display:block;font-size:.85em;color:#333}',
        '.tot{margin:2.5mm 0;font-weight:700}',
        '.tot .w{font-weight:400;color:#92400e}',
        '.ls th,.ls td{border:.75pt solid #777;padding:.8mm 1.5mm;text-align:left}',
        '.ls th{background:#e5e7eb}',
        '.ls .n{text-align:right;width:14mm}',
        '.st{margin-top:2mm;font-size:.75em;color:#555;text-align:right}',
        forScreen ? `@media screen{html{background:#cbd2da}body{padding:6mm 0}.pg{width:${W}mm;min-height:${H}mm;margin:0 auto 6mm;padding:${B.margin}mm;background:#fff;box-shadow:0 2px 10px rgba(0,0,0,.25)}}` : '@media screen{body{padding:8mm}}',
      ].join('\n');
      // tema-sabit-bitir
      const empty = '<p style="font:14px Arial;padding:20px">Seçili öğretmen / sınıf yok.</p>'; // sabit
      return `<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>${esc(isT ? 'Öğretmen Ders Programları' : 'Sınıf Ders Programları')}</title><style>${css}</style></head><body>${pages || empty}</body></html>`;
    }

    function fitPreview(frame) {
      try {
        const doc = frame.contentDocument;
        if (!doc || !doc.documentElement) return;
        const W = (B.orient === 'yatay' ? 297 : 210) * 3.7795;
        const z = Math.min(1, Math.max(0.3, (frame.clientWidth - 24) / W));
        doc.documentElement.style.zoom = String(z);
      } catch (e) { /* yoksay */ }
    }

    function renderBaski(b) {
      const m = model(S());
      const all = owners(m);
      const isT = B.kind !== 'sinif';
      const picked = B.sel ? all.filter((o) => B.sel.has(o.id)).length : all.length;
      const rows = all.map((o) => {
        const on = !B.sel || B.sel.has(o.id);
        const warn = o.placed !== o.total;
        return `<label class="dpc-own${on ? ' is-on' : ''}" data-own="${o.id}"><input type="checkbox" data-own-chk="${o.id}"${on ? ' checked' : ''}>
          <span class="dpc-own-name">${esc(o.name)}</span><span class="dpc-own-num${warn ? ' is-warn' : ''}" title="Programda / toplam ders saati">${o.placed}/${o.total}</span></label>`;
      }).join('');
      const seg = (name, val, label, cur) => `<button type="button" class="dp-seg${cur === val ? ' is-on' : ''}" data-${name}="${val}" aria-pressed="${cur === val}">${label}</button>`;
      b.innerHTML = `
        <div class="modal-body dpc-baski">
          <aside class="dpc-side">
            <div class="dp-mode">${seg('kind', 'ogretmen', `${icon(I.user)} Öğretmenler`, isT ? 'ogretmen' : 'sinif')}${seg('kind', 'sinif', `${icon(I.grid)} Sınıflar`, isT ? 'ogretmen' : 'sinif')}</div>
            <div class="dpc-own-head"><span>${picked} / ${all.length} seçili</span>
              <span><button type="button" class="btn btn-sm btn-secondary" data-all="1">Tümü</button> <button type="button" class="btn btn-sm btn-secondary" data-all="0">Hiçbiri</button></span></div>
            <div class="dpc-own-list" role="list">${rows || `<p class="dp-field-hint">${isT ? 'Dersi olan öğretmen yok.' : 'Sınıf yok.'}</p>`}</div>
            <div class="dpc-opts">
              <div class="dp-field"><span class="dp-field-label">Kâğıt</span><div class="dp-mode">${seg('orient', 'dikey', 'Dikey', B.orient)}${seg('orient', 'yatay', 'Yatay', B.orient)}</div></div>
              ${field('Yazı boyutu (punto)', `<input class="form-control" type="number" name="font" min="7" max="14" value="${B.font}">`)}
              ${field('Satır yüksekliği (%)', `<input class="form-control" type="number" name="scale" min="60" max="160" step="5" value="${B.scale}">`)}
              ${field('Kenar payı (mm)', `<input class="form-control" type="number" name="margin" min="5" max="25" value="${B.margin}">`)}
              <label class="dp-check"><input type="checkbox" name="list"${B.list ? ' checked' : ''}> Ders listesini ekle</label>
            </div>
          </aside>
          <div class="dpc-prev"><iframe class="dpc-frame" title="Baskı önizleme" data-frame></iframe></div>
        </div>
        ${footer(
          `<button type="button" class="btn btn-secondary" data-a="excel">${icon(IC.sheet)} Excel'e aktar</button>`,
          `<button type="button" class="btn btn-secondary" data-a="pdf" title="Yazdırma penceresinde hedef olarak «PDF olarak kaydet»i seçin">${icon(IC.pdf)} PDF</button><button type="button" class="btn btn-primary" data-a="print">${icon(I.print)} Yazdır ${kbd('F2')}</button><button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>`
        )}`;

      const frame = b.querySelector('[data-frame]');
      frame.addEventListener('load', () => fitPreview(frame));
      frame.srcdoc = docHtml(m, chosen(m), true);

      const re = () => ctx.render('baski');
      b.querySelectorAll('[data-kind]').forEach((x) => x.addEventListener('click', () => { if (B.kind !== x.dataset.kind) { B.kind = x.dataset.kind; B.sel = null; re(); } }));
      b.querySelectorAll('[data-orient]').forEach((x) => x.addEventListener('click', () => { B.orient = x.dataset.orient; prefs.orient = B.orient; savePrefs(); re(); }));
      b.querySelectorAll('[data-all]').forEach((x) => x.addEventListener('click', () => { B.sel = x.dataset.all === '1' ? null : new Set(); re(); }));
      b.querySelectorAll('[data-own-chk]').forEach((x) => x.addEventListener('change', () => {
        const id = +x.dataset.ownChk;
        if (!B.sel) B.sel = new Set(all.map((o) => o.id));
        if (x.checked) B.sel.add(id); else B.sel.delete(id);
        if (B.sel.size === all.length) B.sel = null;
        re();
      }));
      b.querySelectorAll('.dpc-own-name').forEach((x) => x.addEventListener('click', (e) => {
        e.preventDefault();
        const id = x.closest('[data-own]').dataset.own;
        try { frame.contentDocument.getElementById(`o${id}`)?.scrollIntoView({ block: 'start' }); } catch (er) { /* yoksay */ }
      }));
      const num = (name, a, z) => b.querySelector(`[name="${name}"]`).addEventListener('change', (e) => {
        B[name] = clamp(e.target.value, a, z, B[name]);
        prefs[name] = B[name]; savePrefs(); re();
      });
      num('font', 7, 14); num('scale', 60, 160); num('margin', 5, 25);
      b.querySelector('[name="list"]').addEventListener('change', (e) => { B.list = e.target.checked; prefs.list = B.list; savePrefs(); re(); });
      b.querySelector('[data-a="print"]').addEventListener('click', () => printNow(false));
      b.querySelector('[data-a="pdf"]').addEventListener('click', () => printNow(true));
      b.querySelector('[data-a="excel"]').addEventListener('click', () => ctx.openWin('excel'));
    }

    function printNow(pdf) {
      const m = model(S());
      const list = chosen(m);
      if (!list.length) { toast('Yazdırılacak öğretmen / sınıf seçin.', 'info'); return; }
      const w = window.open('', '_blank', 'width=1000,height=900');
      if (!w) { toast('Yazdırma penceresi engellendi. Bu site için açılır pencerelere izin verin.', 'error'); return; }
      w.document.open();
      w.document.write(docHtml(m, list, false));
      w.document.close();
      w.focus();
      if (pdf) toast('Yazdırma penceresinde hedef olarak «PDF olarak kaydet»i seçin.', 'info');
      setTimeout(() => { try { w.print(); } catch (e) { /* yoksay */ } }, 300);
    }

    /** Program penceresinden: seçili öğretmen / sınıfla önizlemeyi aç. */
    function openBaski(kind, id) {
      B.kind = kind === 'sinif' ? 'sinif' : 'ogretmen';
      B.sel = id ? new Set([+id]) : null;
      ctx.openWin('baski');
    }

    // ── EXCEL'E AKTAR ──────────────────────────────────────────────
    const X = Object.assign({ carsaf: true, ogretmen: true, sinif: true, yon: 'yatay', satir: 25, sutun: 6, font: 8 }, prefs.excel || {});
    function renderExcel(b) {
      const chk = (n, label, hint) => `<label class="dp-check dpc-xl-chk"><input type="checkbox" name="${n}"${X[n] ? ' checked' : ''}> <span><strong>${label}</strong><small>${hint}</small></span></label>`;
      const seg = (val, label) => `<button type="button" class="dp-seg${X.yon === val ? ' is-on' : ''}" data-yon="${val}" aria-pressed="${X.yon === val}">${label}</button>`;
      b.innerHTML = `
        <form class="modal-body dpc-xl" data-form novalidate>
          <p class="dp-lead">Seçtiğiniz listeler tek Excel dosyasında ayrı sayfalar olarak iner.</p>
          <div class="dpc-xl-list">
            ${chk('carsaf', 'Çarşaf listeler', 'Tüm öğretmenler ve tüm sınıflar tek tabloda')}
            ${chk('ogretmen', 'Öğretmen programları', 'Her öğretmen için ayrı el programı')}
            ${chk('sinif', 'Sınıf programları', 'Her sınıf için ayrı el programı')}
          </div>
          <div class="dp-field"><span class="dp-field-label">Çarşaf listede günler</span><div class="dp-mode">${seg('yatay', 'Yatay')}${seg('dikey', 'Düşey')}</div></div>
          <div class="dpc-xl-nums">
            ${field('Satır yüksekliği', `<input class="form-control" type="number" name="satir" min="12" max="80" value="${X.satir}">`)}
            ${field('Sütun genişliği', `<input class="form-control" type="number" name="sutun" min="3" max="30" value="${X.sutun}">`)}
            ${field('Yazı boyutu', `<input class="form-control" type="number" name="font" min="6" max="14" value="${X.font}">`)}
          </div>
        </form>
        ${footer('', `<button type="button" class="btn btn-primary" data-a="go">${icon(IC.sheet)} Excel'e aktar ${kbd('F4')}</button><button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>`)}`;
      const form = b.querySelector('[data-form]');
      b.querySelectorAll('[data-yon]').forEach((x) => x.addEventListener('click', () => {
        X.yon = x.dataset.yon;
        b.querySelectorAll('[data-yon]').forEach((y) => { const on = y === x; y.classList.toggle('is-on', on); y.setAttribute('aria-pressed', String(on)); });
      }));
      form.addEventListener('submit', (e) => { e.preventDefault(); downloadExcel(); });
      b.querySelector('[data-a="go"]').addEventListener('click', () => downloadExcel());
    }

    let xlBusy = false;
    async function downloadExcel() {
      const b = ctx.body('excel');
      if (!b || xlBusy) return;
      const v = (n) => b.querySelector(`[name="${n}"]`);
      X.carsaf = v('carsaf').checked; X.ogretmen = v('ogretmen').checked; X.sinif = v('sinif').checked;
      X.satir = clamp(v('satir').value, 12, 80, 25); X.sutun = clamp(v('sutun').value, 3, 30, 6); X.font = clamp(v('font').value, 6, 14, 8);
      if (!X.carsaf && !X.ogretmen && !X.sinif) { toast('En az bir liste seçin.', 'error'); return; }
      prefs.excel = X; savePrefs();
      const q = new URLSearchParams({
        carsaf: X.carsaf ? '1' : '0', ogretmen: X.ogretmen ? '1' : '0', sinif: X.sinif ? '1' : '0',
        yon: X.yon, satir: String(X.satir), sutun: String(X.sutun), font: String(X.font),
      });
      const btn = b.querySelector('[data-a="go"]');
      xlBusy = true;
      btn.disabled = true;
      try {
        const res = await fetch(`${BASE}/panel/ders-programi/excel?${q}`, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const type = res.headers.get('content-type') || '';
        if (!res.ok || type.includes('json')) {
          let msg = 'Excel dosyası oluşturulamadı.';
          try { const j = await res.json(); if (j && (j.error || j.message)) msg = j.error || j.message; } catch (e) { /* yoksay */ }
          toast(msg, 'error');
          return;
        }
        const blob = await res.blob();
        const cd = res.headers.get('content-disposition') || '';
        const fm = /filename="?([^";]+)"?/.exec(cd);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = fm ? fm[1] : 'ders-programi.xlsx';
        document.body.appendChild(a);
        a.click();
        setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
        toast('Excel dosyası indirildi.', 'success');
      } catch (e) {
        toast('Bağlantı hatası; Excel dosyası indirilemedi.', 'error');
      } finally {
        xlBusy = false;
        btn.disabled = false;
      }
    }

    // ── BİLGİ PANOSU ───────────────────────────────────────────────
    const PB = ui['bilgi-panosu'];
    const PANO_TTL = 5 * 60 * 1000;
    /** Yayındaki sürümü (yoksa çalışma kopyasını) sunucudan okur. */
    async function loadPano() {
      if (PB.loading) return;
      PB.loading = true;
      try {
        const r = await fetch(`${BASE}/panel/ders-programi/pano`, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' });
        const j = await r.json().catch(() => null);
        if (!r.ok || !j || !j.success) throw new Error((j && (j.error || j.message)) || 'Bilgi panosu okunamadı.');
        PB.data = j.data; PB.source = j.source; PB.err = '';
      } catch (e) {
        PB.data = null; PB.source = null; PB.err = e.message || 'Bilgi panosu okunamadı.';
      } finally {
        PB.at = Date.now(); PB.loading = false;
      }
      if (ctx.isOpen('bilgi-panosu')) ctx.render('bilgi-panosu', true);
    }
    function sourceNote() {
      const src = PB.source;
      if (PB.err) return `Yayındaki program okunamadı (${esc(PB.err)}); çalışma kopyası gösteriliyor.`;
      if (src && src.kind === 'yayin') return `Yayındaki program gösteriliyor (sürüm ${src.no}${src.applies ? `, ${esc(src.applies)} tarihinden beri` : ''}).`;
      return 'Henüz yayınlanmış program yok; çalışma kopyası gösteriliyor.';
    }
    function renderPano(b) {
      if (!PB.at || (!PB.loading && Date.now() - PB.at > PANO_TTL)) loadPano();
      const close = ctx.page ? '' : '<button type="button" class="btn btn-secondary" data-dp-close>Kapat</button>';
      const refresh = `<button type="button" class="btn btn-secondary" data-a="refresh">${icon(IC.refresh)} Yenile</button>`;
      if (!PB.at) {
        b.innerHTML = `<div class="modal-body dpc-pano"><p class="dpc-empty">Program okunuyor…</p></div>${footer('', close)}`;
        return;
      }
      if (ctx.page && !PB.data) { // sayfada çalışma kopyası yoktur
        b.innerHTML = `<div class="dpc-pano"><p class="dpc-empty" role="alert">${esc(PB.err)}</p></div>${footer('', refresh)}`;
        b.querySelector('[data-a="refresh"]').addEventListener('click', () => loadPano());
        return;
      }
      const m = model(PB.data || S());
      let day;
      let pos;
      let state;
      if (PB.mode === 'now') {
        const n = nowPos(m);
        day = n.day; pos = n.pos; state = n.state;
      } else {
        day = clamp(PB.day, 1, m.D, 1); pos = clamp(PB.period, 1, m.P, 1); state = 'derste';
      }
      const offDay = day > m.D;
      const per = (p) => m.periods[p] || { start: '', end: '' };
      const when = (p) => (p && per(p).start ? `${p}. ders · ${hhmm(per(p).start)}` : (p ? `${p}. ders` : ''));
      let status;
      if (offDay) status = `Bugün (${esc(['', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'][day])}) ders günü değil.`;
      else if (pos === null) status = `${esc(m.days[day])} · Zil saatleri girilmediği için şu anki ders bulunamadı; gün ve ders saatini seçin.`;
      else if (state === 'derste') status = `${esc(m.days[day])} · <strong>${pos}. ders</strong>${per(pos).start ? ` (${esc(per(pos).start)}–${esc(per(pos).end)})` : ''}`;
      else if (state === 'teneffus') status = `${esc(m.days[day])} · Teneffüs, sıradaki ${esc(when(Math.ceil(pos)))}`;
      else if (state === 'once') status = `${esc(m.days[day])} · Dersler başlamadı, ilk ders ${esc(per(1).start || '')}`;
      else status = `${esc(m.days[day])} · Günün dersleri bitti`;

      const g = offDay || pos === null ? { inLesson: [], room: [], notStarted: [], finished: [], none: m.teachers.map((t) => ({ t })) } : board(m, day, pos);
      const pane = (title, tone, items, cols, row) => `
        <section class="dp-pane dpc-pane dpc-tone-${tone}">
          <h3 class="dp-pane-title">${title}<span class="dp-pane-sub">${items.length}</span></h3>
          <div class="dp-list-scroll">${items.length
            ? `<table class="dp-table dp-table-compact"><thead><tr><th class="dp-c-num">No</th>${cols.map((c) => `<th>${c}</th>`).join('')}</tr></thead><tbody>${items.map((it, i) => `<tr><td class="dp-c-num">${i + 1}</td>${row(it)}</tr>`).join('')}</tbody></table>`
            : '<p class="dpc-empty">Kimse yok.</p>'}</div>
        </section>`;
      const dayOpts = Array.from({ length: m.D }, (_, i) => i + 1).map((d) => `<option value="${d}"${d === PB.day ? ' selected' : ''}>${esc(m.days[d])}</option>`).join('');
      const perOpts = Array.from({ length: m.P }, (_, i) => i + 1).map((p) => `<option value="${p}"${p === PB.period ? ' selected' : ''}>${p}. ders${per(p).start ? ` (${esc(per(p).start)})` : ''}</option>`).join('');
      b.innerHTML = `
        <div class="modal-body dpc-pano">
          <div class="dpc-pano-top">
            <div class="dp-mode">
              <button type="button" class="dp-seg${PB.mode === 'now' ? ' is-on' : ''}" data-mode="now" aria-pressed="${PB.mode === 'now'}">${icon(IC.clock)} Şimdi</button>
              <button type="button" class="dp-seg${PB.mode === 'pick' ? ' is-on' : ''}" data-mode="pick" aria-pressed="${PB.mode === 'pick'}">Gün ve saat seç</button>
            </div>
            ${PB.mode === 'pick' ? `<select class="form-control dpc-sel" name="day" aria-label="Gün">${dayOpts}</select><select class="form-control dpc-sel" name="period" aria-label="Ders saati">${perOpts}</select>` : ''}
            <div class="dpc-status" role="status">${status}</div>
          </div>
          <div class="dpc-pano-grid">
            ${pane('Dersteki Öğretmenler', 'green', g.inLesson, ['Adı Soyadı', 'Sınıf', 'Ders'], (x) => `<td>${esc(x.t.name)}</td><td>${esc(x.cell.a)}</td><td>${esc(x.cell.b)}</td>`)}
            ${pane('Öğretmen Odası', 'blue', g.room, ['Adı Soyadı', 'Sonraki ders'], (x) => `<td>${esc(x.t.name)}</td><td>${esc(when(x.p))}</td>`)}
            ${pane('Dersi Başlamayanlar', 'amber', g.notStarted, ['Adı Soyadı', 'İlk ders'], (x) => `<td>${esc(x.t.name)}</td><td>${esc(when(x.p))}</td>`)}
            ${pane('Dersi Bitenler', 'purple', g.finished, ['Adı Soyadı', 'Son ders'], (x) => `<td>${esc(x.t.name)}</td><td>${esc(when(x.p))}</td>`)}
            ${pane(offDay ? 'Bugün Dersi Olmayanlar' : `${esc(m.days[day])} Dersi Olmayanlar`, 'gray', g.none, ['Adı Soyadı'], (x) => `<td>${esc(x.t.name)}</td>`)}
          </div>
        </div>
        ${footer(`<span class="dp-field-hint">${sourceNote()}${PB.mode === 'now' ? ' Her 30 saniyede kendini yeniler.' : ''}</span>`,
          refresh + close)}`;
      b.querySelectorAll('[data-mode]').forEach((x) => x.addEventListener('click', () => {
        PB.mode = x.dataset.mode;
        if (PB.mode === 'pick') {
          const n = nowPos(m);
          PB.day = n.day <= m.D ? n.day : 1;
          PB.period = n.pos ? clamp(Math.ceil(n.pos), 1, m.P, 1) : 1;
        }
        ctx.render('bilgi-panosu');
      }));
      b.querySelector('[name="day"]')?.addEventListener('change', (e) => { PB.day = +e.target.value; ctx.render('bilgi-panosu'); });
      b.querySelector('[name="period"]')?.addEventListener('change', (e) => { PB.period = +e.target.value; ctx.render('bilgi-panosu'); });
      b.querySelector('[data-a="refresh"]').addEventListener('click', () => loadPano());
      clearTimeout(PB.timer);
      if (PB.mode === 'now') {
        PB.timer = setTimeout(() => { if (ctx.isOpen('bilgi-panosu')) ctx.render('bilgi-panosu', true); }, 30000);
      }
    }

    /** Kısayollar; işlenirse true döner. */
    function keys(name, e) {
      if (name === 'baski') {
        if (e.key === 'F2') { e.preventDefault(); printNow(false); return true; }
        if (['F4', 'F6', 'F7', 'F8'].includes(e.key)) { e.preventDefault(); return true; }
      }
      if (name === 'excel') {
        if (e.key === 'F4') { e.preventDefault(); downloadExcel(); return true; }
        if (['F2', 'F6', 'F7', 'F8'].includes(e.key)) { e.preventDefault(); return true; }
      }
      if (name === 'bilgi-panosu' && ['F2', 'F4', 'F6', 'F7', 'F8'].includes(e.key)) { e.preventDefault(); return true; }
      return false;
    }

    return {
      render: { baski: renderBaski, excel: renderExcel, 'bilgi-panosu': renderPano },
      openBaski,
      invalidatePano: () => { PB.at = 0; PB.data = null; PB.source = null; },
      keys,
      docHtml: (kind) => { B.kind = kind; const m = model(S()); return docHtml(m, chosen(m), false); },
    };
  };
})(typeof window !== 'undefined' ? window : globalThis);
