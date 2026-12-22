/**
 * Ders Programı — Günler ve Saatler hesabı (saf; DOM'a dokunmaz).
 *
 * Zil saatleri ders süresi + teneffüse göre yazılır. Hesap istenen satırdan başlar: imleç
 * başlangıç kutusundaysa o başlangıç, bitiş kutusundaysa o bitiş korunur ve sonrası yazılır;
 * önceki saatlere dokunulmaz (yalnız yeni başlangıcı geçen bir önceki bitiş kısaltılır).
 * Tarayıcıda `window.dpSaat`, Node testinde `require()` ile kullanılır.
 */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.dpSaat = api;
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  const DAY_END = 23 * 60 + 59;
  const min = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };
  const hhmm = (v) => String(Math.floor(v / 60)).padStart(2, '0') + ':' + String(v % 60).padStart(2, '0');

  /** Saatler arasında en sık görülen teneffüs (dk); hesaplanamıyorsa def. */
  function commonGap(rows, def) {
    const count = new Map();
    for (let i = 0; i + 1 < rows.length; i++) {
      if (!rows[i].end || !rows[i + 1].start) continue;
      const g = min(rows[i + 1].start) - min(rows[i].end);
      if (g >= 0 && g <= 60) count.set(g, (count.get(g) || 0) + 1);
    }
    let best = null;
    count.forEach((n, g) => { if (best === null || n > count.get(best)) best = g; });
    return best === null ? def : best;
  }

  /**
   * @param {{no:number,start:?string,end:?string}[]} rows sıralı saatler ('HH:MM', '' ya da okunamayan için null)
   * @param {{from:number,kind:'start'|'end',dur:number,gap:number,last:number}} o
   *        from = hesabın başladığı saat, last = Ayarlar'daki günlük ders saati sayısı
   * @returns {{rows?:object[],trimmed?:number,error?:string,no?:number}} hata varsa hiçbir satır değişmez
   */
  function fill(rows, o) {
    const out = rows.map((r) => ({ no: r.no, start: r.start, end: r.end }));
    const i = out.findIndex((r) => r.no === o.from);
    if (i < 0) return { error: 'Önce bir saat kutusuna tıklayın.' };
    const cur = out[i];
    const prev = i > 0 ? out[i - 1] : null;
    let trimmed = 0;

    if (cur.start === null || (o.kind === 'end' && cur.end === null)) {
      return { error: `${cur.no}. saat okunamadı; saati 09:00 biçiminde yazın.`, no: cur.no };
    }
    if (!cur.start) {
      // Boş satırdan başlanırsa bir önceki dersin bitişine teneffüs eklenir
      const before = prev && prev.start ? (prev.end ? min(prev.end) : min(prev.start) + o.dur) : null;
      if (before === null) return { error: `${cur.no}. saatin başlangıcını yazın.`, no: cur.no };
      if (before + o.gap > DAY_END) return { error: `${cur.no}. saat gece yarısını geçiyor.`, no: cur.no };
      cur.start = hhmm(before + o.gap);
      cur.end = '';
    }
    const s = min(cur.start);
    if (prev && prev.start && min(prev.start) >= s) {
      return { error: `${cur.no}. saatin başlangıcı ${prev.no}. saatten sonra olmalı.`, no: cur.no };
    }
    if (prev && prev.start && prev.end && min(prev.end) > s) { prev.end = cur.start; trimmed = prev.no; }

    let t;
    if (o.kind === 'end' && cur.end) {
      t = min(cur.end);
      if (t <= s) return { error: `${cur.no}. saatin bitişi başlangıcından sonra olmalı.`, no: cur.no };
    } else {
      t = s + o.dur;
      if (t > DAY_END) return { error: `${cur.no}. saat gece yarısını geçiyor; ders süresini ya da teneffüsü kısaltın.`, no: cur.no };
      cur.end = hhmm(t);
    }
    for (let k = i + 1; k < out.length; k++) {
      const r = out[k];
      const used = r.no <= o.last;
      if (!used && !r.start && !r.end) continue; // kullanılmayan boş satır boş kalır
      const a = t + o.gap;
      const z = a + o.dur;
      if (z > DAY_END) {
        if (used) return { error: `${r.no}. saat gece yarısını geçiyor; ders süresini ya da teneffüsü kısaltın.`, no: r.no };
        r.start = ''; r.end = '';
        continue;
      }
      r.start = hhmm(a);
      r.end = hhmm(z);
      t = z;
    }
    return { rows: out, trimmed };
  }

  return { fill, commonGap };
});
