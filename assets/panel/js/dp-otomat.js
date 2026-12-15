/**
 * Ders Programı — Otomat motoru (4. aşama).
 *
 * Saf hesap: DOM'a, sunucuya, zamana bağlı rastgeleliğe dokunmaz. Aynı veri ve aynı
 * ayarlarla her çalıştırma aynı sonucu verir (sabit tohumlu sayı üreteci, adım sınırı).
 * Tarayıcıda `window.dpOtomat`, Node testinde `require()` ile kullanılır.
 *
 * Kesin kurallar (hiç bozulmaz): öğretmen ve sınıf bir saatte tek ders; öğretmenin ya da
 * sınıfın kapalı saatine, sınıfın Günlük Ders Sayıları dışına ders konmaz; blok aynı günde
 * art arda saatlerdir; bir dersin parçaları farklı günlerdedir; ortak ders tüm sınıflarına
 * aynı kutularda yerleşir; kilitli ders yerinden oynamaz; öğretmenin günlük sınırı aşılmaz.
 * Yumuşak kurallar (ayarlar): boşluk, farklı günler, aynı gruptaki dersler, bir gün ara.
 */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.dpOtomat = api;
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /** Genel Otomat ayarlarının varsayılanı (sunucudaki DersProgrami::AUTO_DEFAULT ile aynı). */
  const DEFAULTS = Object.freeze({
    bosluk: 'H', // 1 · öğretmen programlarında boşluk verilsin mi
    hafta_bosluk: 0, // 2 · haftada en fazla boşluk (0 = sınır yok)
    ara_bosluk: 0, // 3 · iki ders arasında en fazla boşluk (0 = sınır yok)
    farkli_gun: 'E', // 4 · aynı sınıfın birden fazla dersi farklı günlere
    bol: 'E', // 5 · 2 saatlik ders yer yoksa 1+1 bölünebilir
    gunluk_max: 0, // 6 · öğretmene günde en fazla ders (0 = sınır yok)
    grup_farkli: 'H', // Ayrıntılar · aynı gruptaki dersler farklı günlere
    gun_ara: 'H', // Ayrıntılar · dersin parçaları arasında bir gün ara
  });

  const yn = (v, d) => (v === 'E' || v === 'H' ? v : d);
  const int = (v, lo, hi) => { const n = parseInt(v, 10); return Number.isFinite(n) ? Math.min(hi, Math.max(lo, n)) : lo; };

  function normSettings(s, periodCount) {
    const x = s && typeof s === 'object' ? s : {};
    const P = Math.max(1, periodCount || 18);
    return {
      bosluk: yn(x.bosluk, DEFAULTS.bosluk),
      hafta_bosluk: int(x.hafta_bosluk, 0, 99),
      ara_bosluk: int(x.ara_bosluk, 0, P),
      farkli_gun: yn(x.farkli_gun, DEFAULTS.farkli_gun),
      bol: yn(x.bol, DEFAULTS.bol),
      gunluk_max: int(x.gunluk_max, 0, P),
      grup_farkli: yn(x.grup_farkli, DEFAULTS.grup_farkli),
      gun_ara: yn(x.gun_ara, DEFAULTS.gun_ara),
    };
  }

  /** Yerleşim biçiminin blokları (DersProgrami::patternBlocks ile aynı). */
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
    const rest = patternBlocks(pattern, hours);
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

  /** Sabit tohumlu sayı üreteci (mulberry32). */
  function prng(seed) {
    let a = seed >>> 0;
    return function () {
      a = (a + 0x6D2B79F5) >>> 0;
      let t = a;
      t = Math.imul(t ^ (t >>> 15), t | 1);
      t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }

  /** Sunucunun /veri yanıtından (S) motorun modeli. */
  function fromData(S, auto) {
    const st = (S && S.settings) || {};
    const D = Math.max(1, st.day_count | 0);
    const P = Math.max(1, st.period_count | 0);
    const dayNames = [];
    for (let d = 1; d <= D; d++) {
      const x = (S.days || []).find((y) => y.no === d);
      dayNames[d] = (x && (x.long || x.short)) || `${d}. gün`;
    }
    return {
      D, P, dayNames,
      classes: S.classes || [],
      teachers: S.teachers || [],
      courses: S.courses || [],
      classDays: S.class_days || {},
      closed: S.closed || {},
      lessons: S.lessons || [],
      placements: S.placements || [],
      settings: normSettings(auto !== undefined ? auto : st.auto, P),
    };
  }

  const tTitle = (t) => (t ? (`${t.first || ''} ${t.last || ''}`.trim() || t.short || '') : '');

  /**
   * Motor. opts.mode: 'otomat' (tüm yerleşmemiş dersler) | 'ogretmen' (opts.teacher'ın dersleri).
   * opts.maxSteps: onarım adımı sınırı; opts.seed: tohum.
   */
  function create(model, opts) {
    const o = Object.assign({ mode: 'otomat', teacher: 0, maxSteps: 40000, patience: 6000, giveUp: 25, seed: 20261215 }, opts || {});
    const { D, P } = model;
    const N = D * P;
    const G = model.settings;
    const rng = prng(o.seed);
    const cell = (d, p) => (d - 1) * P + (p - 1);

    // ── Öğretmenler, sınıflar ─────────────────────────────────
    const tInfo = new Map((model.teachers || []).map((t) => [t.id, t]));
    const cInfo = new Map((model.classes || []).map((c) => [c.id, c]));
    const crsInfo = new Map((model.courses || []).map((c) => [c.id, c]));
    const tIdx = new Map();
    const T = []; // { id, closed:Uint8Array, occ:Int32Array, day:Int16Array, set }
    const C = []; // { id, open:Uint8Array, occ:Int32Array }
    function tOf(id) {
      if (tIdx.has(id)) return tIdx.get(id);
      const t = tInfo.get(id);
      const s = (t && t.settings) || {};
      const x = { id, name: tTitle(t) || `#${id}`, live: !!(t && !t.removed), closed: new Uint8Array(N), occ: new Int32Array(N), day: new Int16Array(D + 1) };
      x.bosluk = s.bosluk === 'E' || s.bosluk === 'H' ? s.bosluk : G.bosluk;
      x.farkli = s.farkli_gun === 'E' || s.farkli_gun === 'H' ? s.farkli_gun : G.farkli_gun;
      x.max = (s.gunluk_max | 0) > 0 ? (s.gunluk_max | 0) : G.gunluk_max;
      ((model.closed.ogretmen || {})[id] || []).forEach(([d, p]) => { if (d >= 1 && d <= D && p >= 1 && p <= P) x.closed[cell(d, p)] = 1; });
      tIdx.set(id, T.length);
      T.push(x);
      return T.length - 1;
    }
    const cIdx = new Map();
    function cOf(id) {
      if (cIdx.has(id)) return cIdx.get(id);
      const c = cInfo.get(id);
      const x = { id, name: (c && c.name) || `#${id}`, live: !!(c && !c.removed), open: new Uint8Array(N), occ: new Int32Array(N) };
      const rng2 = model.classDays[id] || {};
      for (let d = 1; d <= D; d++) {
        const r = rng2[d];
        for (let p = 1; p <= P; p++) x.open[cell(d, p)] = !r || (r[0] >= 1 && p >= r[0] && p <= r[1]) ? 1 : 0;
      }
      ((model.closed.sinif || {})[id] || []).forEach(([d, p]) => { if (d >= 1 && d <= D && p >= 1 && p <= P) x.open[cell(d, p)] = 0; });
      cIdx.set(id, C.length);
      C.push(x);
      return C.length - 1;
    }
    (model.classes || []).forEach((c) => cOf(c.id));
    (model.teachers || []).forEach((t) => tOf(t.id));

    // ── Birimler (ders ya da ortak ders) ──────────────────────
    const classOrder = new Map((model.classes || []).map((c, i) => [c.id, i]));
    const byKey = new Map();
    (model.lessons || []).forEach((l) => {
      const k = l.group ? `g${l.group}` : `l${l.id}`;
      if (!byKey.has(k)) byKey.set(k, []);
      byKey.get(k).push(l);
    });
    const U = [];
    const unitOfLesson = new Map();
    byKey.forEach((mem, key) => {
      mem.sort((a, b) => (classOrder.get(a.class) ?? 999) - (classOrder.get(b.class) ?? 999) || a.id - b.id);
      const rep = mem[0];
      const u = {
        idx: U.length, key, rep, mem, id: rep.id, course: rep.course,
        cgroup: ((crsInfo.get(rep.course) || {}).group || '').trim(),
        hours: rep.hours, pattern: rep.pattern, teacher: rep.teacher | 0,
        ti: rep.teacher ? tOf(rep.teacher) : -1,
        ci: Array.from(new Set(mem.map((m) => cOf(m.class)))),
        why: '', managed: true, blocks: [], dayCnt: new Int16Array(D + 2), fixedRows: [], maxNo: 0,
      };
      if (!u.teacher) u.why = 'Öğretmen atanmamış.';
      else if (!T[u.ti].live) u.why = 'Öğretmen programdan çıkarılmış.';
      else if (u.ci.some((ci) => !C[ci].live)) u.why = 'Sınıf programdan çıkarılmış.';
      else if (mem.some((m) => m.hours !== rep.hours || (m.teacher | 0) !== u.teacher)) u.why = 'Ortak dersin sınıflarında saat ya da öğretmen farklı.';
      mem.forEach((m) => unitOfLesson.set(m.id, u));
      U.push(u);
    });
    const scope = (u) => !u.why && u.managed && (o.mode !== 'ogretmen' || u.teacher === o.teacher);

    // ── Bloklar ve doluluk ────────────────────────────────────
    const B = [null]; // 1'den başlar; doluluk dizisinde 0 = boş, -1 = sabit (taşınamaz)
    function occupy(u, d, p, s, v) {
      for (let i = 0; i < s; i++) {
        const c = cell(d, p + i);
        if (u.ti >= 0) T[u.ti].occ[c] = v;
        u.ci.forEach((ci) => { C[ci].occ[c] = v; });
      }
    }
    function put(b, d, p) {
      const u = U[b.u];
      b.day = d; b.start = p; b.placed = true; b.at = step;
      occupy(u, d, p, b.size, b.id);
      if (u.ti >= 0) T[u.ti].day[d] += b.size;
      u.dayCnt[d]++;
    }
    function take(b) {
      const u = U[b.u];
      occupy(u, b.day, b.start, b.size, 0);
      if (u.ti >= 0) T[u.ti].day[b.day] -= b.size;
      u.dayCnt[b.day]--;
      b.placed = false;
    }
    function newBlock(u, size, extra) {
      const b = Object.assign({ id: B.length, u: u.idx, size, day: 0, start: 0, placed: false, locked: false, fixed: false, orig: null, no: 0, fails: 0, at: -1, dead: false, gone: false }, extra || {});
      B.push(b);
      u.blocks.push(b);
      return b;
    }
    let step = 0;

    // Mevcut yerleşimler
    const rowsByLesson = new Map();
    (model.placements || []).forEach((r) => {
      if (!unitOfLesson.has(r.lesson) || r.day < 1 || r.day > D || r.period < 1 || r.period > P) return;
      if (!rowsByLesson.has(r.lesson)) rowsByLesson.set(r.lesson, []);
      rowsByLesson.get(r.lesson).push(r);
    });
    const sig = (rows) => rows.map((r) => `${r.block}:${r.day}:${r.period}`).sort().join(',');
    U.forEach((u) => {
      const rowsOf = (m) => rowsByLesson.get(m.id) || [];
      u.mem.forEach((m) => rowsOf(m).forEach((r) => { u.maxNo = Math.max(u.maxNo, r.block | 0); }));
      const base = sig(rowsOf(u.rep));
      const same = u.mem.every((m) => sig(rowsOf(m)) === base);
      if (!same && !u.why) u.why = 'Ortak dersin sınıflarındaki yerleşimler birbirini tutmuyor; elle düzeltin.';
      if (!same || u.why) {
        // Dokunulmaz: satırlar olduğu gibi kalır, kutuları sabit dolu sayılır
        u.managed = false;
        u.mem.forEach((m) => rowsOf(m).forEach((r) => {
          u.fixedRows.push(r);
          const c = cell(r.day, r.period);
          const ci = cOf(m.class);
          if (!C[ci].occ[c]) C[ci].occ[c] = -1;
          if (m.teacher) { const ti = tOf(m.teacher); if (!T[ti].occ[c]) { T[ti].occ[c] = -1; T[ti].day[r.day]++; } }
        }));
        return;
      }
      const blocks = new Map();
      rowsOf(u.rep).forEach((r) => {
        if (!blocks.has(r.block)) blocks.set(r.block, { day: r.day, periods: [], locked: false, rowLocked: new Map() });
        const x = blocks.get(r.block);
        x.periods.push(r.period);
        x.locked = x.locked || !!r.locked;
        x.rowLocked.set(r.period, !!r.locked);
        if (x.day !== r.day) x.mixed = true;
      });
      Array.from(blocks.keys()).sort((a, b) => a - b).forEach((no) => {
        const x = blocks.get(no);
        x.periods.sort((a, b) => a - b);
        const consecutive = !x.mixed && x.periods.every((p, i) => i === 0 || p === x.periods[i - 1] + 1);
        const b = newBlock(u, x.periods.length, { no, locked: x.locked, fixed: x.locked || !consecutive, rowLocked: x.rowLocked });
        if (!consecutive) {
          // Bozuk blok: kutuları sabit; satırları olduğu gibi kalır
          b.placed = true; b.broken = true; b.day = x.day;
          u.dayCnt[x.day]++;
          u.mem.forEach((m) => rowsOf(m).filter((r) => r.block === no).forEach((r) => {
            u.fixedRows.push(r);
            const c = cell(r.day, r.period);
            u.ci.forEach((ci) => { C[ci].occ[c] = -1; });
            if (u.ti >= 0 && !T[u.ti].occ[c]) { T[u.ti].occ[c] = -1; T[u.ti].day[r.day]++; }
          }));
          return;
        }
        b.orig = { day: x.day, start: x.periods[0] };
        put(b, x.day, x.periods[0]);
      });
    });
    // Yerleşmemiş parçalar
    let scopeTotal = 0;
    U.forEach((u) => {
      if (!scope(u)) return;
      scopeTotal += u.hours;
      const sizes = u.blocks.map((b) => b.size);
      remainingBlocks(u.pattern, u.hours, sizes).forEach((s) => newBlock(u, s));
    });
    const tLoad = new Map();
    U.forEach((u) => { if (u.ti >= 0) tLoad.set(u.ti, (tLoad.get(u.ti) || 0) + u.hours); });

    // ── Kurallar ──────────────────────────────────────────────
    const movable = (bid) => bid > 0 && !B[bid].fixed && !B[bid].locked;
    function canPlace(u, d, p, s) {
      if (p + s - 1 > P || u.dayCnt[d] > 0) return false;
      const t = T[u.ti];
      if (t.max > 0 && t.day[d] + s > t.max) return false;
      for (let i = 0; i < s; i++) {
        const c = cell(d, p + i);
        if (t.closed[c] || t.occ[c]) return false;
        for (const ci of u.ci) if (!C[ci].open[c] || C[ci].occ[c]) return false;
      }
      return true;
    }
    /** Durağan uygunluk (doluluk hariç): kapalı / aralık dışı değil. */
    function staticOk(u, d, p, s) {
      if (p + s - 1 > P) return false;
      const t = T[u.ti];
      for (let i = 0; i < s; i++) {
        const c = cell(d, p + i);
        if (t.closed[c]) return false;
        for (const ci of u.ci) if (!C[ci].open[c]) return false;
      }
      return true;
    }

    // ── Yumuşak maliyet ───────────────────────────────────────
    /** Öğretmenin bir günündeki boşluk: [toplam boşluk, en uzun ara]; (xp, xs) varsayımsal ek. */
    function tGaps(t, d, xp, xs) {
      let first = 0; let last = 0;
      for (let p = 1; p <= P; p++) {
        const c = cell(d, p);
        const on = t.occ[c] !== 0 || (xs && p >= xp && p < xp + xs);
        if (on) { if (!first) first = p; last = p; }
      }
      if (!first) return [0, 0];
      let gaps = 0; let run = 0; let maxRun = 0;
      for (let p = first; p <= last; p++) {
        const c = cell(d, p);
        const on = t.occ[c] !== 0 || (xs && p >= xp && p < xp + xs);
        if (on || t.closed[c]) { maxRun = Math.max(maxRun, run); run = 0; continue; }
        gaps++; run++;
      }
      return [gaps, Math.max(maxRun, run)];
    }
    function cHoles(c, d, xp, xs) {
      let first = 0; let last = 0;
      for (let p = 1; p <= P; p++) {
        const on = c.occ[cell(d, p)] !== 0 || (xs && p >= xp && p < xp + xs);
        if (on) { if (!first) first = p; last = p; }
      }
      let h = 0;
      for (let p = first; first && p <= last; p++) {
        const k = cell(d, p);
        if (!(c.occ[k] !== 0 || (xs && p >= xp && p < xp + xs)) && c.open[k]) h++;
      }
      return h;
    }
    function weekGaps(t) { let g = 0; for (let d = 1; d <= D; d++) g += tGaps(t, d)[0]; return g; }
    function gapCost(t, gaps, run, week) {
      if (t.bosluk === 'H') return gaps * 40;
      let c = gaps * 2;
      if (G.hafta_bosluk > 0 && week > G.hafta_bosluk) c += 40 * (week - G.hafta_bosluk);
      if (G.ara_bosluk > 0 && run > G.ara_bosluk) c += 40 * (run - G.ara_bosluk);
      return c;
    }
    /** Bir gündeki öteki birimler (öğretmen ya da sınıf doluluğundan). */
    function unitsOnDay(occ, d) {
      const out = new Set();
      for (let p = 1; p <= P; p++) { const v = occ[cell(d, p)]; if (v > 0) out.add(B[v].u); }
      return out;
    }
    /** Bloğu (d, p)'ye koymanın maliyet farkı. Blok yerinde değil sayılır. */
    function cost(u, d, p, s) {
      const t = T[u.ti];
      let x = 0;
      const [g0, r0] = tGaps(t, d);
      const [g1, r1] = tGaps(t, d, p, s);
      if (t.bosluk === 'H') x += (g1 - g0) * 40;
      else {
        const w0 = weekGaps(t);
        const w1 = w0 - g0 + g1;
        x += gapCost(t, g1, r1, w1) - gapCost(t, g0, r0, w0);
      }
      u.ci.forEach((ci) => { x += (cHoles(C[ci], d, p, s) - cHoles(C[ci], d)) * 6; });
      return x + penalty(u, d) + p * 0.05 + d * 0.001;
    }
    /** Günle ilgili yumuşak cezalar (farklı gün, aynı grup, bir gün ara). */
    function penalty(u, d) {
      const t = T[u.ti];
      let x = 0;
      if (t.farkli === 'E') {
        unitsOnDay(t.occ, d).forEach((ui) => { if (ui !== u.idx && U[ui].ci.some((ci) => u.ci.includes(ci))) x += 15; });
      }
      if (G.grup_farkli === 'E' && u.cgroup) {
        const seen = new Set();
        u.ci.forEach((ci) => unitsOnDay(C[ci].occ, d).forEach((ui) => { if (ui !== u.idx && !seen.has(ui) && U[ui].cgroup === u.cgroup) { seen.add(ui); x += 15; } }));
      }
      if (G.gun_ara === 'E' && (u.dayCnt[d - 1] > 0 || (d < D && u.dayCnt[d + 1] > 0))) x += 10;
      return x;
    }
    /** Seçili öğretmen ve sınıfların boşluk maliyeti (yer değiştirme karşılaştırması). */
    function areaCost(tis, cis) {
      let x = 0;
      tis.forEach((ti) => {
        const t = T[ti]; let w = 0; let y = 0;
        for (let d = 1; d <= D; d++) { const [g, r] = tGaps(t, d); w += g; y += t.bosluk === 'H' ? g * 40 : g * 2 + (G.ara_bosluk > 0 && r > G.ara_bosluk ? 40 * (r - G.ara_bosluk) : 0); }
        if (t.bosluk === 'E' && G.hafta_bosluk > 0 && w > G.hafta_bosluk) y += 40 * (w - G.hafta_bosluk);
        x += y;
      });
      cis.forEach((ci) => { for (let d = 1; d <= D; d++) x += cHoles(C[ci], d) * 6; });
      return x;
    }
    /** Aynı sınıfın eşit boy iki parçasının yerini değiştirerek boşluğu azaltır. */
    function improveSwaps() {
      let swaps = 0;
      const free = (b) => b.placed && !b.dead && !b.fixed && !b.locked && !b.broken && !(b.orig && b.orig.day === b.day && b.orig.start === b.start);
      const movableB = (b) => b.placed && !b.dead && !b.fixed && !b.locked && !b.broken;
      for (let pass = 0; pass < 6; pass++) {
        let changed = false;
        for (let ci = 0; ci < C.length; ci++) {
          const list = [];
          for (let i = 1; i < B.length; i++) { const b = B[i]; if (!b.gone && movableB(b) && U[b.u].ci.includes(ci)) list.push(b); }
          for (let i = 0; i < list.length; i++) {
            for (let j = i + 1; j < list.length; j++) {
              const b1 = list[i]; const b2 = list[j];
              if (b1.u === b2.u || b1.size !== b2.size || !(free(b1) || free(b2))) continue;
              if (b1.day === b2.day && b1.start === b2.start) continue;
              if ((b1.orig && !free(b1)) || (b2.orig && !free(b2))) continue; // yerinde duran eski ders oynamaz
              const u1 = U[b1.u]; const u2 = U[b2.u];
              const tis = Array.from(new Set([u1.ti, u2.ti]));
              const cis = Array.from(new Set(u1.ci.concat(u2.ci)));
              const before = areaCost(tis, cis) + penalty(u1, b1.day) + penalty(u2, b2.day);
              const [d1, p1, d2, p2] = [b1.day, b1.start, b2.day, b2.start];
              take(b1); take(b2);
              let ok = canPlace(u1, d2, p2, b1.size);
              if (ok) { put(b1, d2, p2); ok = canPlace(u2, d1, p1, b2.size); if (ok) put(b2, d1, p1); else take(b1); }
              if (ok) {
                const after = areaCost(tis, cis) + penalty(u1, d2) + penalty(u2, d1);
                if (after < before - 0.5) { swaps++; changed = true; continue; }
                take(b1); take(b2);
              }
              put(b1, d1, p1); put(b2, d2, p2);
            }
          }
        }
        if (!changed) break;
      }
      return swaps;
    }
    /** Programın toplam yumuşak maliyeti (en iyi durum karşılaştırması için). */
    function totalCost() {
      let x = 0;
      T.forEach((t) => {
        let w = 0; const g = [];
        for (let d = 1; d <= D; d++) { g[d] = tGaps(t, d); w += g[d][0]; }
        for (let d = 1; d <= D; d++) x += t.bosluk === 'H' ? g[d][0] * 40 : g[d][0] * 2 + (G.ara_bosluk > 0 && g[d][1] > G.ara_bosluk ? 40 * (g[d][1] - G.ara_bosluk) : 0);
        if (t.bosluk === 'E' && G.hafta_bosluk > 0 && w > G.hafta_bosluk) x += 40 * (w - G.hafta_bosluk);
      });
      C.forEach((c) => { for (let d = 1; d <= D; d++) x += cHoles(c, d) * 6; });
      return x;
    }

    // ── Sıradaki parça ────────────────────────────────────────
    const pending = () => B.filter((b) => b && !b.placed && !b.dead && !b.gone && scopeOrMoved(b));
    function scopeOrMoved(b) { return scope(U[b.u]) || b.orig; }
    function feasible(b) {
      const u = U[b.u];
      const out = [];
      for (let d = 1; d <= D; d++) {
        if (u.dayCnt[d] > 0) continue;
        for (let p = 1; p + b.size - 1 <= P; p++) if (canPlace(u, d, p, b.size)) out.push([d, p]);
      }
      return out;
    }
    /** Uygun yer sayısı; limit aşılınca saymayı bırakır. */
    function countFeasible(b, limit) {
      const u = U[b.u];
      let n = 0;
      for (let d = 1; d <= D; d++) {
        if (u.dayCnt[d] > 0) continue;
        for (let p = 1; p + b.size - 1 <= P; p++) if (canPlace(u, d, p, b.size) && ++n > limit) return n;
      }
      return n;
    }
    function pickNext(list) {
      let best = null;
      for (const b of list) {
        const n = countFeasible(b, best ? best.n : Infinity);
        if (best && n > best.n) continue;
        const u = U[b.u];
        const key = [n, -b.size, -(tLoad.get(u.ti) || 0), u.id, b.id];
        if (!best || less(key, best.key)) best = { b, key, n };
      }
      return best;
    }
    function less(a, b) { for (let i = 0; i < a.length; i++) { if (a[i] !== b[i]) return a[i] < b[i]; } return false; }
    function bestPos(b, list) {
      const u = U[b.u];
      let best = null;
      for (const [d, p] of list) {
        const c = cost(u, d, p, b.size);
        if (!best || c < best.c - 1e-9) best = { d, p, c };
      }
      return best;
    }

    /** Onarım: dolu ama kilitsiz kutulardaki parçaları kaldırıp yer açar. */
    function repair(b) {
      const u = U[b.u];
      const t = T[u.ti];
      let best = null;
      for (let d = 1; d <= D; d++) {
        for (let p = 1; p + b.size - 1 <= P; p++) {
          if (!staticOk(u, d, p, b.size)) continue;
          const kill = new Set();
          let ok = true;
          for (let i = 0; i < b.size && ok; i++) {
            const c = cell(d, p + i);
            const occs = [t.occ[c]].concat(u.ci.map((ci) => C[ci].occ[c]));
            for (const v of occs) {
              if (v === 0) continue;
              if (!movable(v)) { ok = false; break; }
              kill.add(v);
            }
          }
          if (!ok) continue;
          // Aynı dersin o gündeki parçası da kalkar
          if (u.dayCnt[d] > 0) {
            for (const x of u.blocks) if (x.placed && x.day === d && x !== b) { if (!movable(x.id)) { ok = false; break; } kill.add(x.id); }
            if (!ok) continue;
          }
          // Günlük sınır
          if (t.max > 0) {
            let load = t.day[d] + b.size;
            kill.forEach((v) => { if (B[v].day === d && U[B[v].u].ti === u.ti) load -= B[v].size; });
            if (load > t.max) {
              const extra = Array.from(unitsOnDay(t.occ, d)).flatMap((ui) => U[ui].blocks.filter((x) => x.placed && x.day === d && !kill.has(x.id) && movable(x.id)))
                .sort((x, y) => x.size - y.size || x.id - y.id);
              for (const x of extra) { if (load <= t.max) break; kill.add(x.id); load -= x.size; }
              if (load > t.max) continue;
            }
          }
          let hours = 0; let recent = 0;
          kill.forEach((v) => { hours += B[v].size; if (step - B[v].at < 12) recent++; });
          const score = hours * 10 + kill.size * 3 + recent * 40 + rng() * 6 + cost(u, d, p, b.size) / 20;
          if (!best || score < best.score) best = { d, p, kill, score };
        }
      }
      return best;
    }
    function split(b) {
      const u = U[b.u];
      b.gone = true;
      u.blocks.splice(u.blocks.indexOf(b), 1);
      newBlock(u, 1, { splitFrom: true });
      newBlock(u, 1, { splitFrom: true });
      splits++;
    }
    let splits = 0;

    // ── En iyi durum ──────────────────────────────────────────
    let bestSnap = null;
    let bestKey = null;
    let sinceBest = 0;
    function metric() {
      let origOut = 0; let newOut = 0;
      for (let i = 1; i < B.length; i++) {
        const b = B[i];
        if (b.gone || b.placed) continue;
        if (b.orig) origOut += b.size; else if (scope(U[b.u])) newOut += b.size;
      }
      return [origOut, newOut];
    }
    function snapshot(withCost) {
      const m = metric();
      const key = withCost ? m.concat([Math.round(totalCost() * 100) / 100]) : m.concat([Infinity]);
      if (!bestKey || less(key, bestKey) || (withCost && key[0] === bestKey[0] && key[1] === bestKey[1] && bestKey[2] === Infinity)) {
        bestKey = key;
        bestSnap = U.map((u) => u.blocks.map((b) => ({ b, placed: b.placed, day: b.day, start: b.start, dead: b.dead })));
        sinceBest = 0;
        return true;
      }
      return false;
    }

    // ── İyileştirme (boşlukları azaltma) ──────────────────────
    function improve() {
      let moved = 0;
      for (let pass = 0; pass < 4; pass++) {
        let changed = false;
        for (let i = 1; i < B.length; i++) {
          const b = B[i];
          if (!b.placed || b.dead || b.fixed || b.locked || b.broken) continue;
          const u = U[b.u];
          if (b.orig && b.orig.day === b.day && b.orig.start === b.start) continue;
          const d0 = b.day; const p0 = b.start;
          take(b);
          const here = cost(u, d0, p0, b.size);
          const pos = bestPos(b, feasible(b));
          if (pos && pos.c < here - 0.5) { put(b, pos.d, pos.p); changed = true; moved++; } else put(b, d0, p0);
        }
        if (!changed) break;
      }
      return moved;
    }

    /** Son süpürme: geçici tıkanma yüzünden dead olmuş bloklardan sonradan boşalan yerlere sığanları yerleştirir. */
    function sweepDead() {
      let placedAny = 0;
      let again = true;
      while (again) {
        again = false;
        for (let i = 1; i < B.length; i++) {
          const b = B[i];
          if (!b || b.gone || b.placed || !scopeOrMoved(b)) continue;
          const list = feasible(b);
          if (!list.length) continue;
          b.dead = false;
          const pos = bestPos(b, list);
          put(b, pos.d, pos.p);
          placedAny += b.size;
          again = true;
        }
      }
      return placedAny;
    }

    // ── Çalıştırma ────────────────────────────────────────────
    let done = false;
    let stopped = false;
    let phase = 'yerlestir';
    snapshot(true);
    const startOut = metric();

    function iterate() {
      const list = pending();
      if (!list.length) {
        if (phase === 'yerlestir') {
          sweepDead();
          phase = 'iyilestir';
          improve(); improveSwaps(); improve();
        }
        snapshot(true);
        done = true;
        return;
      }
      step++;
      sinceBest++;
      if (step > o.maxSteps || sinceBest > o.patience) { done = true; return; }
      const nx = pickNext(list);
      const b = nx.b;
      const u = U[b.u];
      if (nx.n > 0) {
        const pos = bestPos(b, feasible(b));
        put(b, pos.d, pos.p);
        snapshot(false);
        return;
      }
      b.fails++;
      if (b.fails > o.giveUp && !b.orig) { b.dead = true; return; } // dönüp duruyor: raporda nedeniyle görünür
      const canSplit = G.bol === 'E' && b.size === 2 && !b.orig && !b.splitFrom && (u.blocks.length + 1 <= D);
      if (canSplit && b.fails >= 8) { split(b); return; }
      const r = repair(b);
      if (!r) {
        if (canSplit) { split(b); return; }
        b.dead = true; // hiçbir yere sığmıyor: raporda nedeniyle görünür
        return;
      }
      r.kill.forEach((v) => take(B[v]));
      put(b, r.d, r.p);
      snapshot(false);
    }

    function progress() {
      let placed = 0;
      U.forEach((u) => { if (scope(u)) u.blocks.forEach((b) => { if (b.placed && !b.dead) placed += b.size; }); });
      const m = metric();
      return { total: scopeTotal, placed, rest: Math.max(0, scopeTotal - placed), moving: m[0], done, stopped, steps: step };
    }

    function stepFor(budgetMs) {
      const end = Date.now() + (budgetMs == null ? 1e12 : budgetMs);
      while (!done && Date.now() < end) {
        for (let k = 0; k < 20 && !done; k++) iterate();
      }
      return progress();
    }

    // ── Sonuç ─────────────────────────────────────────────────
    function applyBest() {
      // Canlı durumu en iyi anlık görüntüye çevir (doluluk dahil)
      for (let i = 1; i < B.length; i++) { const b = B[i]; if (b.placed && !b.broken) take(b); }
      U.forEach((u, ui) => {
        u.blocks = bestSnap[ui].map((x) => x.b);
        bestSnap[ui].forEach((x) => {
          x.b.gone = false; x.b.dead = x.dead;
          if (x.b.broken) x.b.placed = true;
          else if (x.placed) put(x.b, x.day, x.start);
        });
      });
      for (let i = 1; i < B.length; i++) if (!U[B[i].u].blocks.includes(B[i])) B[i].gone = true;
    }
    let finished = null;
    function result() {
      if (finished) return finished;
      applyBest();
      if (sweepDead() > 0) snapshot(false);
      if (phase !== 'iyilestir') {
        phase = 'iyilestir';
        improve(); improveSwaps(); improve();
        snapshot(true);
        applyBest();
      }
      const placements = [];
      const moved = [];
      U.forEach((u) => {
        if (!u.managed) { u.fixedRows.forEach((r) => placements.push({ lesson: r.lesson, day: r.day, period: r.period, block: r.block, locked: !!r.locked })); return; }
        let no = u.maxNo;
        u.blocks.forEach((b) => {
          if (b.broken) { u.fixedRows.filter((r) => r.block === b.no).forEach((r) => placements.push({ lesson: r.lesson, day: r.day, period: r.period, block: r.block, locked: !!r.locked })); return; }
          if (!b.placed) return;
          if (!b.no) b.no = ++no;
          const keepRowLock = !!(b.orig && b.orig.day === b.day && b.orig.start === b.start && b.rowLocked);
          u.mem.forEach((m) => {
            for (let i = 0; i < b.size; i++) {
              const lk = keepRowLock ? !!b.rowLocked.get(b.start + i) : !!b.locked;
              placements.push({ lesson: m.id, day: b.day, period: b.start + i, block: b.no, locked: lk });
            }
          });
          if (b.orig && (b.orig.day !== b.day || b.orig.start !== b.start)) moved.push({ lesson: u.id, teacher: u.teacher, size: b.size, from: [b.orig.day, b.orig.start], to: [b.day, b.start] });
        });
      });
      const p = progress();
      const before = scopeTotal - startOut[1];
      finished = { placements, moved, placedNow: Math.max(0, p.placed - before), splits: Math.floor(U.reduce((a, u) => a + u.blocks.filter((b) => b.splitFrom).length, 0) / 2), progress: p, report: report() };
      return finished;
    }

    /** Yerleşmeyen dersler + nedenleri, ayar uyarıları. */
    function report() {
      const rows = [];
      const area = (ti) => { let n = 0; for (let c = 0; c < N; c++) if (!T[ti].closed[c]) n++; return n; };
      const cArea = (ci) => { let n = 0; for (let c = 0; c < N; c++) if (C[ci].open[c]) n++; return n; };
      const tTotal = new Map(); const cTotal = new Map();
      U.forEach((u) => {
        if (u.ti >= 0) tTotal.set(u.ti, (tTotal.get(u.ti) || 0) + u.hours);
        u.ci.forEach((ci) => cTotal.set(ci, (cTotal.get(ci) || 0) + u.hours));
      });
      const names = (days) => days.map((d) => model.dayNames[d]).join(', ');
      U.forEach((u) => {
        if (u.ci.every((ci) => !C[ci].live)) return;
        const placed = u.managed ? u.blocks.filter((b) => b.placed && !b.dead).reduce((a, b) => a + b.size, 0) : u.fixedRows.filter((r) => r.lesson === u.rep.id).length;
        const rest = Math.max(0, u.hours - placed);
        if (!rest) return;
        let why = u.why;
        if (!why && T[u.ti] && (tTotal.get(u.ti) || 0) > area(u.ti)) why = `Öğretmenin toplam dersi (${tTotal.get(u.ti)} saat) uygun saatlerinden (${area(u.ti)}) fazla.`;
        if (!why) { const ci = u.ci.find((x) => (cTotal.get(x) || 0) > cArea(x)); if (ci != null) why = `${C[ci].name} sınıfının toplam dersi (${cTotal.get(ci)} saat) açık saatlerinden (${cArea(ci)}) fazla.`; }
        if (!why) {
          const restB = u.blocks.filter((b) => !b.placed).map((b) => b.size);
          const sizes = restB.length ? restB : remainingBlocks(u.pattern, u.hours, u.blocks.filter((b) => b.placed).map((b) => b.size));
          const s = sizes.length ? Math.max.apply(null, sizes) : 1;
          const parts = u.blocks.filter((b) => b.placed && !b.dead).length + sizes.length;
          const sDays = [];
          for (let d = 1; d <= D; d++) for (let p = 1; p + s - 1 <= P; p++) if (staticOk(u, d, p, s)) { sDays.push(d); break; }
          const freeDays = sDays.filter((d) => !u.dayCnt[d]);
          const t = T[u.ti];
          if (parts > D) why = `Dersin parça sayısı (${parts}) gün sayısından fazla; yerleşim biçimini değiştirin.`;
          else if (!sDays.length) why = `${s} saatlik parça için öğretmenle sınıfın birlikte açık olduğu art arda saat yok.`;
          else if (!freeDays.length) why = `Uygun günlerin hepsinde (${names(sDays)}) bu dersin başka parçası var.`;
          else if (t.max > 0 && freeDays.every((d) => t.day[d] + s > t.max)) why = `Öğretmenin günlük ders sınırı (${t.max}) dolu: ${names(freeDays)}.`;
          else {
            let cOnly = false; let both = false;
            freeDays.forEach((d) => {
              if (t.max > 0 && t.day[d] + s > t.max) return;
              for (let p = 1; p + s - 1 <= P; p++) {
                if (!staticOk(u, d, p, s)) continue;
                let cFree = true; let tFree = true;
                for (let i = 0; i < s; i++) {
                  for (const ci of u.ci) if (C[ci].occ[cell(d, p + i)]) cFree = false;
                  if (t.occ[cell(d, p + i)]) tFree = false;
                }
                if (cFree && tFree) both = true; else if (cFree) cOnly = true;
              }
            });
            if (both) why = 'Henüz yerleştirilmedi; boş uygun yer var (Otomat ya da elle yerleştirilebilir).';
            else why = cOnly ? `Sınıfın boş olduğu saatlerde öğretmenin başka dersi var (${names(freeDays)}).` : `Uygun saatlerin hepsi dolu (${names(freeDays)}).`;
          }
        }
        rows.push({ lesson: u.id, unit: u.key, classes: u.ci.map((ci) => C[ci].name), course: u.course, teacher: u.teacher, hours: u.hours, rest, reason: why });
      });
      const order = new Map((model.classes || []).map((c, i) => [c.name, i]));
      rows.sort((a, b) => (order.get(a.classes[0]) ?? 999) - (order.get(b.classes[0]) ?? 999) || a.lesson - b.lesson);
      const warnings = [];
      T.forEach((t) => {
        if (!t.live || !(tLoad.get(tIdx.get(t.id)) > 0)) return;
        let w = 0; let run = 0; const over = [];
        for (let d = 1; d <= D; d++) {
          const [g, r] = tGaps(t, d); w += g; run = Math.max(run, r);
          if (t.max > 0 && t.day[d] > t.max) over.push(model.dayNames[d]);
        }
        if (t.bosluk === 'H' && w > 0) warnings.push({ teacher: t.id, text: `${t.name}: haftada ${w} saat boşluk kaldı (boşluk istenmiyor).` });
        else if (t.bosluk === 'E' && G.hafta_bosluk > 0 && w > G.hafta_bosluk) warnings.push({ teacher: t.id, text: `${t.name}: haftada ${w} saat boşluk (sınır ${G.hafta_bosluk}).` });
        if (t.bosluk === 'E' && G.ara_bosluk > 0 && run > G.ara_bosluk) warnings.push({ teacher: t.id, text: `${t.name}: iki ders arasında ${run} saat boşluk (sınır ${G.ara_bosluk}).` });
        if (over.length) warnings.push({ teacher: t.id, text: `${t.name}: günlük ders sınırı (${t.max}) aşılmış: ${over.join(', ')}.` });
      });
      let total = 0; let placedAll = 0;
      U.forEach((u) => {
        if (u.ci.every((ci) => !C[ci].live)) return;
        total += u.hours;
        placedAll += u.managed ? u.blocks.filter((b) => b.placed && !b.dead).reduce((a, b) => a + b.size, 0) : u.fixedRows.filter((r) => r.lesson === u.rep.id).length;
      });
      return { rows, warnings, total, placed: Math.min(total, placedAll), rest: Math.max(0, total - placedAll) };
    }

    return {
      step: stepFor,
      stop() { stopped = true; done = true; },
      progress,
      result,
      report,
    };
  }

  /** Mevcut programın raporu (Otomat çalıştırmadan). */
  function analyze(model) {
    return create(model, { mode: 'ogretmen', teacher: -1, maxSteps: 0 }).report();
  }

  return { DEFAULTS, normSettings, patternBlocks, remainingBlocks, fromData, create, analyze };
});
