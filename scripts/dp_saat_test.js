#!/usr/bin/env node
/*
 * Ders Programı «Günler ve Saatler» hesabı (dp-saat.js) testi; DB ve tarayıcı gerekmez.
 *   node scripts/dp_saat_test.js → çıkış kodu 0/1 (test_all.php 86. bölüm çalıştırır)
 */
'use strict';
const path = require('path');
const T = require(path.join(__dirname, '..', 'assets', 'panel', 'js', 'dp-saat.js'));

const errors = [];
const eq = (got, want, msg) => { if (JSON.stringify(got) !== JSON.stringify(want)) errors.push(`${msg}: beklenen ${JSON.stringify(want)}, gelen ${JSON.stringify(got)}`); };
const rows = (list, size = 8) => Array.from({ length: size }, (_, i) => { const [start, end] = (list[i] || '-').split('-'); return { no: i + 1, start, end }; });
const show = (r) => (r.rows ? r.rows.filter((x) => x.start || x.end).map((x) => `${x.start}-${x.end}`) : r.error);
const base = ['09:00-09:40', '09:45-10:25', '10:30-11:10', '11:15-11:55', '12:00-12:40', '12:45-13:25'];
const opt = (o) => Object.assign({ from: 1, kind: 'start', dur: 40, gap: 5, last: 6 }, o);

eq(show(T.fill(rows(['09:00-']), opt({}))), base, 'Baştan hesap (yalnız 1. başlangıç dolu)');
const noon = base.slice(); noon[4] = '13:00-12:40';
eq(show(T.fill(rows(noon), opt({ from: 5, gap: 10 }))), [...base.slice(0, 4), '13:00-13:40', '13:50-14:30'], '5. başlangıçtan itibaren: önceki saatler değişmez');
const longer = base.slice(); longer[3] = '11:15-12:15';
eq(show(T.fill(rows(longer), opt({ from: 4, kind: 'end' }))), [...base.slice(0, 3), '11:15-12:15', '12:20-13:00', '13:05-13:45'], 'Bitiş kutusundan: yazılan bitiş korunur');
const early = base.slice(); early[4] = '11:50-12:40';
const cut = T.fill(rows(early), opt({ from: 5 }));
eq([show(cut)[3], cut.trimmed], ['11:15-11:50', 4], 'Yeni başlangıcı geçen önceki bitiş kısaltılır');
eq(show(T.fill(rows(base.slice(0, 3)), opt({ from: 4 })))[3], '11:15-11:55', 'Boş satır önceki bitiş + teneffüsle başlar');
eq(T.fill(rows([]), opt({})).no, 1, 'Başlangıcı olmayan ilk satır hata verir');
eq(T.fill(rows(['09:00-09:40', '08:00-']), opt({ from: 2 })).no, 2, 'Önceki saatten erken başlangıç hata verir');
eq(T.fill(rows(['09:00-08:00']), opt({ kind: 'end' })).no, 1, 'Başlangıçtan önceki bitiş hata verir');
eq(!!T.fill([{ no: 1, start: null, end: '' }], opt({})).error, true, 'Okunamayan saat hata verir');
eq(T.fill(rows(['20:00-']), opt({})).rows, undefined, 'Gece yarısını geçen hesap hiçbir satırı değiştirmez');
eq(T.fill(rows([...base, '13:00-13:40']), opt({ gap: 10 })).rows[6], { no: 7, start: '14:00', end: '14:40' }, 'Kullanılmayan ama dolu satır sırayı bozmaz');
eq(T.fill(rows(base), opt({})).rows[6], { no: 7, start: '', end: '' }, 'Kullanılmayan boş satır boş kalır');
eq([T.commonGap(rows(base), 10), T.commonGap(rows([]), 10)], [5, 10], 'Teneffüs önerisi en sık aralıktır, veri yoksa varsayılan');

if (errors.length) { console.log(errors.join('\n')); process.exit(1); }
console.log('dp-saat: tüm denetimler geçti');
