#!/usr/bin/env node
/*
 * Ders Programı 6. aşama: dp-cikti.js saf işlevlerinin testi (DB gerekmez).
 *   node scripts/dp_cikti_test.js            → denetimler (çıkış kodu 0/1)
 *   node scripts/dp_cikti_test.js --model F  → F (JSON) için model() çıktısını yazar
 * test_all.php 43. bölüm bunu çalıştırır ve model çıktısını DpExcel::model ile karşılaştırır.
 */
'use strict';
const path = require('path');
const fs = require('fs');
const C = require(path.join(__dirname, '..', 'assets', 'panel', 'js', 'dp-cikti.js'));

if (process.argv[2] === '--model') {
  const data = JSON.parse(fs.readFileSync(process.argv[3], 'utf8'));
  process.stdout.write(JSON.stringify(C.model(data)));
  process.exit(0);
}

const errors = [];
const ok = (cond, msg) => { if (!cond) errors.push(msg); };
const data = require(path.join(__dirname, 'fixtures', 'dp_cikti_ornek.json'));
const m = C.model(data);

// Model: her öğretmen ve sınıf için yerleşen saat sayısı hücre sayısına eşit
let cellsT = 0;
m.teachers.forEach((t) => {
  let n = 0;
  Object.values(t.cells).forEach((row) => { n += Object.keys(row).length; });
  ok(n <= t.placed, `${t.name}: hücre sayısı (${n}) yerleşen saatten (${t.placed}) fazla olmamalı`);
  ok(t.placed <= t.total, `${t.name}: yerleşen saat toplamı aşmamalı`);
  cellsT += n;
});
ok(cellsT > 0, 'örnek veride öğretmen hücresi olmalı');
ok(m.D === 6 && m.P === 11, `gün/saat sayısı 6×11 olmalı (${m.D}×${m.P})`);

// minutes
ok(C.minutes('09:05') === 545 && C.minutes('9.05') === 545 && C.minutes('') === null, 'minutes() saat okumalı');

// nowPos: Pazartesi 09:10 → 1. ders; 09:45 → teneffüs 1.5; 08:00 → önce; 23:00 → sonra; Pazar → 7
const at = (y, mo, d, h, mi) => new Date(y, mo - 1, d, h, mi);
let n = C.nowPos(m, at(2026, 12, 14, 9, 10));
ok(n.day === 1 && n.pos === 1 && n.state === 'derste', `nowPos 09:10: ${JSON.stringify(n)}`);
n = C.nowPos(m, at(2026, 12, 14, 9, 45));
ok(n.pos === 1.5 && n.state === 'teneffus', `nowPos 09:45: ${JSON.stringify(n)}`);
n = C.nowPos(m, at(2026, 12, 14, 8, 0));
ok(n.pos === 0.5 && n.state === 'once', `nowPos 08:00: ${JSON.stringify(n)}`);
n = C.nowPos(m, at(2026, 12, 14, 23, 0));
ok(n.pos === m.P + 0.5 && n.state === 'sonra', `nowPos 23:00: ${JSON.stringify(n)}`);
n = C.nowPos(m, at(2026, 12, 20, 10, 0));
ok(n.day === 7, `nowPos Pazar günü 7 olmalı: ${JSON.stringify(n)}`);
const noBell = C.model(Object.assign({}, data, { periods: [] }));
n = C.nowPos(noBell, at(2026, 12, 14, 10, 0));
ok(n.pos === null && n.state === 'bilinmiyor', `zil saati yoksa konum bilinmemeli: ${JSON.stringify(n)}`);

// board: her öğretmen tam bir gruba düşer; derstekiler o saatte gerçekten dersli
for (let day = 1; day <= m.D; day++) {
  for (const pos of [0.5, 1, 2.5, 4, 6, m.P + 0.5]) {
    const g = C.board(m, day, pos);
    const all = [].concat(g.inLesson, g.room, g.notStarted, g.finished, g.none);
    ok(all.length === m.teachers.length, `board ${day}/${pos}: her öğretmen bir kez sayılmalı (${all.length}/${m.teachers.length})`);
    ok(new Set(all.map((x) => x.t.id)).size === m.teachers.length, `board ${day}/${pos}: öğretmen iki grupta olmamalı`);
    g.inLesson.forEach((x) => ok(!!(x.t.cells[day] && x.t.cells[day][pos]), `board: ${x.t.name} ${day}/${pos} derste görünüyor ama dersi yok`));
    g.notStarted.forEach((x) => ok(x.p > pos, 'board: başlamayanın ilk dersi sonra olmalı'));
    g.finished.forEach((x) => ok(x.p < pos, 'board: bitenin son dersi önce olmalı'));
    g.room.forEach((x) => ok(x.p === null || x.p > pos, 'board: odadakinin sonraki dersi sonra olmalı'));
    if (!Number.isInteger(pos)) ok(g.inLesson.length === 0, 'board: teneffüste kimse derste olmamalı');
  }
}

if (errors.length) {
  console.error(errors.slice(0, 10).join('\n'));
  process.exit(1);
}
console.log(`dp-cikti testi geçti (${m.teachers.length} öğretmen, ${m.classes.length} sınıf)`);
