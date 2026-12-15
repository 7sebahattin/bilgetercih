#!/usr/bin/env node
/**
 * Ders Programı Otomat motoru testi (DB gerektirmez): node scripts/dp_otomat_test.js
 * Progmatic örnek verisi (adları gizlenmiş, scripts/fixtures/dp_otomat_progmatic.json),
 * yapay zor durum ve küçük durumlar (kilit, kapalı saat, ortak ders, 1+1, günlük sınır,
 * öğretmen düğmesi, belirlenimcilik). Çıkış kodu 0 = geçti.
 */
'use strict';
const path = require('path');
const O = require(path.join(__dirname, '..', 'assets', 'panel', 'js', 'dp-otomat.js'));
const progmatic = require(path.join(__dirname, 'fixtures', 'dp_otomat_progmatic.json'));

let fails = 0;
const ok = (cond, msg) => { if (!cond) { fails++; console.log('  ✗ ' + msg); } };
const clone = (x) => JSON.parse(JSON.stringify(x));

/** Kesin kuralların hepsini sonuç satırları üzerinde denetler; hata listesi döner. */
function check(S, rows, auto) {
  const errs = [];
  const D = S.settings.day_count; const P = S.settings.period_count;
  const L = new Map(S.lessons.map((l) => [l.id, l]));
  const unit = (l) => (l.group ? 'g' + l.group : 'l' + l.id);
  const tCell = new Map(); const cCell = new Map(); const seen = new Set();
  const closedT = new Set(); const closedC = new Set();
  Object.entries(S.closed.ogretmen || {}).forEach(([id, a]) => a.forEach(([d, p]) => closedT.add(`${id}:${d}:${p}`)));
  Object.entries(S.closed.sinif || {}).forEach(([id, a]) => a.forEach(([d, p]) => closedC.add(`${id}:${d}:${p}`)));
  const open = (cid, d, p) => { const r = (S.class_days[cid] || {})[d]; return !r || (r[0] >= 1 && p >= r[0] && p <= r[1]); };
  const blocks = new Map(); const hours = new Map(); const tDay = new Map();
  rows.forEach((r) => {
    const l = L.get(r.lesson);
    if (!l) { errs.push('bilinmeyen ders ' + r.lesson); return; }
    const k = `${r.lesson}:${r.day}:${r.period}`;
    if (seen.has(k)) errs.push('çift satır ' + k); seen.add(k);
    if (r.day < 1 || r.day > D || r.period < 1 || r.period > P) errs.push('aralık dışı ' + k);
    const ck = `${l.class}:${r.day}:${r.period}`;
    if (cCell.has(ck) && cCell.get(ck) !== r.lesson) errs.push('sınıf çakışması ' + ck); cCell.set(ck, r.lesson);
    if (l.teacher) {
      const tk = `${l.teacher}:${r.day}:${r.period}`;
      if (tCell.has(tk) && tCell.get(tk) !== unit(l)) errs.push('öğretmen çakışması ' + tk);
      if (!tCell.has(tk)) { tCell.set(tk, unit(l)); const dk = `${l.teacher}:${r.day}`; tDay.set(dk, (tDay.get(dk) || 0) + 1); }
      if (closedT.has(tk)) errs.push('öğretmen kapalı ' + tk);
    }
    if (closedC.has(ck) || !open(l.class, r.day, r.period)) errs.push('sınıf kapalı ' + ck);
    const bk = `${r.lesson}#${r.block}`;
    if (!blocks.has(bk)) blocks.set(bk, { lesson: r.lesson, day: r.day, ps: [] });
    const b = blocks.get(bk); if (b.day !== r.day) errs.push('blok iki günde ' + bk); b.ps.push(r.period);
    hours.set(r.lesson, (hours.get(r.lesson) || 0) + 1);
  });
  hours.forEach((h, id) => { if (h > L.get(id).hours) errs.push('fazla saat ' + id); });
  const lessonDays = new Map();
  blocks.forEach((b, k) => {
    b.ps.sort((x, y) => x - y);
    if (!b.ps.every((p, i) => !i || p === b.ps[i - 1] + 1)) errs.push('blok art arda değil ' + k);
    const s = lessonDays.get(b.lesson) || new Set();
    if (s.has(b.day)) errs.push('aynı gün iki parça ' + b.lesson); s.add(b.day); lessonDays.set(b.lesson, s);
  });
  // ortak ders: tüm üyeler aynı kutular
  const groups = new Map();
  S.lessons.filter((l) => l.group).forEach((l) => { if (!groups.has(l.group)) groups.set(l.group, []); groups.get(l.group).push(l.id); });
  groups.forEach((ids) => {
    const sig = (id) => rows.filter((r) => r.lesson === id).map((r) => `${r.block}:${r.day}:${r.period}`).sort().join(',');
    if (ids.some((id) => sig(id) !== sig(ids[0]))) errs.push('ortak ders farklı ' + ids.join(','));
  });
  // günlük sınır
  const max = (auto && auto.gunluk_max) | 0;
  S.teachers.forEach((t) => {
    const m = (t.settings && t.settings.gunluk_max) || max;
    if (!m) return;
    for (let d = 1; d <= D; d++) if ((tDay.get(`${t.id}:${d}`) || 0) > m) errs.push(`günlük sınır ${t.id}:${d}`);
  });
  // kilitli satırlar yerinde
  const out = new Set(rows.map((r) => `${r.lesson}:${r.day}:${r.period}:${r.block}`));
  S.placements.filter((p) => p.locked).forEach((p) => { if (!out.has(`${p.lesson}:${p.day}:${p.period}:${p.block}`)) errs.push('kilitli oynadı ' + p.lesson); });
  return errs;
}
function gaps(S, rows) {
  const L = new Map(S.lessons.map((l) => [l.id, l]));
  const occ = new Map();
  rows.forEach((r) => { const l = L.get(r.lesson); if (!l.teacher) return; const k = `${l.teacher}:${r.day}`; if (!occ.has(k)) occ.set(k, new Set()); occ.get(k).add(r.period); });
  let g = 0;
  occ.forEach((s) => { const a = [...s]; const lo = Math.min(...a); const hi = Math.max(...a); g += hi - lo + 1 - s.size; });
  return g;
}
function run(S, auto, opts) {
  const m = O.fromData(S, auto);
  const e = O.create(m, opts);
  const t0 = Date.now();
  e.step();
  const r = e.result();
  r.ms = Date.now() - t0;
  return r;
}

/** Yapay zor durum: sınıflar neredeyse dolu, öğretmenlerin kapalı saatleri var. */
function synthetic(seed) {
  let a = seed;
  const rnd = () => { a = (a * 1103515245 + 12345) % 2147483648; return a / 2147483648; };
  const D = 5; const P = 8;
  const S = { settings: { day_count: D, period_count: P }, days: [], classes: [], teachers: [], courses: [], class_days: {}, closed: { ogretmen: {}, sinif: {} }, lessons: [], placements: [] };
  for (let i = 1; i <= 12; i++) S.classes.push({ id: i, name: 'S' + i, removed: false });
  for (let i = 1; i <= 16; i++) S.teachers.push({ id: 100 + i, first: 'T', last: String(i), short: 'T' + i, removed: false, settings: {} });
  for (let i = 1; i <= 10; i++) S.courses.push({ id: 200 + i, name: 'C' + i, code: 'C' + i, group: '', removed: false });
  S.teachers.forEach((t) => {
    const cl = []; for (let d = 1; d <= D; d++) for (let p = 1; p <= P; p++) if (rnd() < 0.12) cl.push([d, p]);
    if (cl.length) S.closed.ogretmen[t.id] = cl;
  });
  let id = 1; const load = new Map();
  S.classes.forEach((c) => {
    let h = 0;
    const plan = [[2, '2'], [2, '2'], [2, '2'], [4, '2+2'], [4, '2+2'], [3, '2+1'], [3, '2+1'], [2, '1+1'], [4, '2+1+1'], [2, '2'], [4, '2+2'], [2, '2']];
    plan.forEach(([hours, pattern], k) => {
      if (h + hours > 34) return;
      let tid = 0; let tries = 0;
      do { tid = 101 + Math.floor(rnd() * 16); tries++; } while ((load.get(tid) || 0) + hours > 30 && tries < 50);
      load.set(tid, (load.get(tid) || 0) + hours);
      S.lessons.push({ id: id++, class: c.id, course: 201 + (k % 10), hours, pattern, teacher: tid, group: 0 });
      h += hours;
    });
  });
  return S;
}

// ── 1. Progmatic verisi ──────────────────────────────────────
console.log('1. Progmatic verisi (boştan)');
['H', 'E'].forEach((b) => {
  const auto = { bosluk: b };
  const r = run(progmatic, auto, {});
  const errs = check(progmatic, r.placements, auto);
  ok(!errs.length, 'kesin kural bozuldu: ' + errs.slice(0, 3).join('; '));
  ok(r.progress.rest === 0, `Kalan 0 bekleniyordu, ${r.progress.rest}`);
  ok(r.ms < 60000, 'süre 1 dakikayı aştı');
  if (b === 'H') ok(gaps(progmatic, r.placements) === 0, 'boşluk H iken öğretmen boşluğu kaldı: ' + gaps(progmatic, r.placements));
  console.log(`  boşluk ${b}: ${r.progress.placed}/${r.progress.total} saat, boşluk ${gaps(progmatic, r.placements)}, ${r.ms} ms`);
});
// Progmatic'in kendi yerleşimiyle karşılaştırma için: kendi sonucumuz boşluksuz
// Belirlenimcilik
{
  const a = run(progmatic, {}, {}).placements; const b = run(progmatic, {}, {}).placements;
  ok(JSON.stringify(a) === JSON.stringify(b), 'aynı veriyle iki çalıştırma farklı sonuç verdi');
}

// ── 2. Yapay zor durum ──────────────────────────────────────
console.log('2. Yapay zor durum');
[7, 11, 23].forEach((seed) => {
  const S = synthetic(seed);
  const r = run(S, { bosluk: 'H' }, {});
  const errs = check(S, r.placements, {});
  ok(!errs.length, `tohum ${seed}: kesin kural bozuldu: ` + errs.slice(0, 3).join('; '));
  ok(r.ms < 60000, `tohum ${seed}: süre 1 dakikayı aştı`);
  ok(r.report.rows.every((x) => x.reason), `tohum ${seed}: nedeni olmayan rapor satırı`);
  ok(r.progress.rest === r.report.rows.reduce((a, x) => a + x.rest, 0), `tohum ${seed}: rapor kalanı ilerleme kalanını tutmuyor`);
  console.log(`  tohum ${seed}: ${r.progress.placed}/${r.progress.total} saat, kalan ${r.progress.rest}, boşluk ${gaps(S, r.placements)}, bölünen ${r.splits}, ${r.ms} ms`);
});

// ── 3. Küçük durumlar ───────────────────────────────────────
console.log('3. Küçük durumlar');
const tiny = () => ({
  settings: { day_count: 3, period_count: 4 }, days: [], class_days: {}, closed: { ogretmen: {}, sinif: {} },
  classes: [{ id: 1, name: 'A' }, { id: 2, name: 'B' }],
  teachers: [{ id: 10, first: 'X', last: 'Y', short: 'XY', settings: {} }, { id: 11, first: 'Z', last: 'W', short: 'ZW', settings: {} }],
  courses: [{ id: 5, name: 'MAT', code: 'MAT', group: '' }, { id: 6, name: 'FİZ', code: 'FİZ', group: '' }],
  lessons: [], placements: [],
});
{ // kilitli ders yerinde kalır, kilitsiz kayabilir
  const S = tiny();
  S.lessons = [{ id: 1, class: 1, course: 5, hours: 2, pattern: '2', teacher: 10, group: 0 }, { id: 2, class: 1, course: 6, hours: 2, pattern: '2', teacher: 11, group: 0 }];
  S.placements = [{ lesson: 1, day: 1, period: 1, block: 1, locked: true }, { lesson: 1, day: 1, period: 2, block: 1, locked: true }];
  const r = run(S, {}, {});
  ok(!check(S, r.placements, {}).length, 'kilit: kural bozuldu');
  ok(r.progress.rest === 0, 'kilit: ders yerleşmedi');
}
{ // kapalı saat
  const S = tiny();
  S.closed.ogretmen[10] = [[1, 1], [1, 2], [1, 3], [1, 4], [2, 1], [2, 2], [2, 3], [2, 4]];
  S.lessons = [{ id: 1, class: 1, course: 5, hours: 2, pattern: '2', teacher: 10, group: 0 }];
  const r = run(S, {}, {});
  ok(r.placements.every((p) => p.day === 3), 'kapalı: kapalı güne yerleşti');
}
{ // ortak ders: iki sınıf aynı kutular
  const S = tiny();
  S.lessons = [{ id: 1, class: 1, course: 5, hours: 2, pattern: '2', teacher: 10, group: 7 }, { id: 2, class: 2, course: 5, hours: 2, pattern: '2', teacher: 10, group: 7 },
    { id: 3, class: 2, course: 6, hours: 4, pattern: '2+2', teacher: 11, group: 0 }];
  const r = run(S, {}, {});
  ok(!check(S, r.placements, {}).length, 'ortak: kural bozuldu');
  ok(r.placements.filter((p) => p.lesson === 1).length === 2 && r.progress.rest === 0, 'ortak: yerleşmedi');
}
{ // 1+1 bölme: art arda iki boş saat yok
  const S = tiny();
  S.closed.sinif[1] = [[1, 2], [1, 4], [2, 2], [2, 4], [3, 2], [3, 4]];
  S.lessons = [{ id: 1, class: 1, course: 5, hours: 2, pattern: '2', teacher: 10, group: 0 }];
  let r = run(S, { bol: 'E' }, {});
  ok(r.progress.rest === 0 && !check(S, r.placements, {}).length, '1+1: bölünmedi');
  r = run(S, { bol: 'H' }, {});
  ok(r.progress.rest === 2 && r.report.rows.length === 1, '1+1 kapalıyken bölünmemeliydi');
}
{ // günlük sınır
  const S = tiny();
  S.lessons = [{ id: 1, class: 1, course: 5, hours: 2, pattern: '2', teacher: 10, group: 0 }, { id: 2, class: 2, course: 5, hours: 2, pattern: '2', teacher: 10, group: 0 },
    { id: 3, class: 1, course: 6, hours: 2, pattern: '2', teacher: 10, group: 0 }];
  const r = run(S, { gunluk_max: 2 }, {});
  ok(!check(S, r.placements, { gunluk_max: 2 }).length, 'günlük sınır aşıldı');
  ok(r.progress.rest === 0, 'günlük sınır: yerleşmedi');
}
{ // öğretmen düğmesi: yalnız seçili öğretmen, başkasının kilitsiz dersi kayabilir
  const S = tiny();
  S.settings.day_count = 1;
  S.lessons = [{ id: 1, class: 1, course: 5, hours: 2, pattern: '2', teacher: 10, group: 0 }, { id: 2, class: 1, course: 6, hours: 2, pattern: '2', teacher: 11, group: 0 },
    { id: 3, class: 2, course: 6, hours: 2, pattern: '2', teacher: 11, group: 0 }];
  S.closed.ogretmen[10] = [[1, 3], [1, 4]];
  S.placements = [{ lesson: 2, day: 1, period: 1, block: 1, locked: false }, { lesson: 2, day: 1, period: 2, block: 1, locked: false }];
  const r = run(S, {}, { mode: 'ogretmen', teacher: 10 });
  ok(!check(S, r.placements, {}).length, 'öğretmen: kural bozuldu');
  ok(r.placements.filter((p) => p.lesson === 1).length === 2, 'öğretmen: seçili öğretmenin dersi yerleşmedi');
  ok(r.placements.filter((p) => p.lesson === 2).length === 2 && r.moved.length === 1, 'öğretmen: kayan ders listelenmedi');
  ok(!r.placements.some((p) => p.lesson === 3), 'öğretmen: başka öğretmenin yerleşmemiş dersi yerleşti');
}
{ // yerleşemeyen ders raporda nedeniyle
  const S = tiny();
  S.lessons = [{ id: 1, class: 1, course: 5, hours: 2, pattern: '2', teacher: 0, group: 0 }];
  const rep = O.analyze(O.fromData(S, {}));
  ok(rep.rows.length === 1 && /Öğretmen atanmamış/.test(rep.rows[0].reason), 'rapor: öğretmensiz ders nedeni');
}

console.log(fails ? `\n${fails} hata` : '\nTüm Otomat testleri geçti.');
process.exit(fails ? 1 : 0);
