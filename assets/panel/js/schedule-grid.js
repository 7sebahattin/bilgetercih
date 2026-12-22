/**
 * Haftalık ders programı tablosu ve «Paylaş» (v110).
 *
 * html(): core/ScheduleGrid.php::html ile AYNI çıktıyı verir (yönetici ekranı tabloyu tarayıcıda yeniden çizer).
 * Paylaş: ekrandaki tabloyu ([data-sch-grid]) resim olarak çizer. Telefonda paylaş menüsü resmi doğrudan
 * WhatsApp'a verir; bilgisayarda WhatsApp Web siteye dosya ekletmediği için resim panoya kopyalanır ve
 * kullanıcı sohbette Ctrl+V ile yapıştırır. API kullanılmaz, resim sunucuya gitmez.
 */
(function (root) {
  'use strict';

  var DAYS = { 1: 'Pazartesi', 2: 'Salı', 3: 'Çarşamba', 4: 'Perşembe', 5: 'Cuma', 6: 'Cumartesi', 7: 'Pazar' };
  var SHORT_DAYS = { 1: 'Pzt', 2: 'Sal', 3: 'Çar', 4: 'Per', 5: 'Cum', 6: 'Cmt', 7: 'Paz' };
  var EVENING = '16:20'; // PHP ScheduleGrid::EVENING
  var DEFAULT_HEX = '#0d6efd'; /*sabit*/

  function esc(s) {
    return String(s === null || s === undefined ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }
  function trim(s) { return String(s === null || s === undefined ? '' : s).trim(); }
  function hex(v) {
    var raw = trim(v), m;
    if (/^#[0-9a-f]{6}$/i.test(raw)) return raw.toLowerCase();
    m = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/i.exec(raw);
    return m ? ('#' + m[1] + m[1] + m[2] + m[2] + m[3] + m[3]).toLowerCase() : DEFAULT_HEX;
  }
  function norm(r) {
    return {
      id: parseInt(r.id, 10) || 0,
      start: String(r.time_start || '').slice(0, 5),
      end: String(r.time_end || '').slice(0, 5),
      course: trim(r.course_name) || 'Ders belirtilmemiş',
      code: trim(r.course_short),
      cls: trim(r.class_name),
      teacher: trim(r.teacher_name),
      short: trim(r.teacher_short),
      room: trim(r.classroom),
      color: hex(r.color_hex)
    };
  }

  // Sabit ders saatleri + hiçbirine uymayan satırların kendi saati (PHP ScheduleGrid::columns)
  function columns(days, hours) {
    var cols = hours.map(function (h) { return [String(h[0]), h[1], h[2]]; });
    var known = {}, extra = {};
    cols.forEach(function (c) { known[c[1]] = true; });
    Object.keys(days).forEach(function (d) {
      days[d].forEach(function (r) { if (!known[r.start]) extra[r.start + '–' + r.end] = ['', r.start, r.end]; });
    });
    cols = cols.concat(Object.keys(extra).map(function (k) { return extra[k]; }));
    function cmp(a, b) { return a < b ? -1 : (a > b ? 1 : 0); }
    cols.sort(function (a, b) { return cmp(a[1], b[1]) || cmp(a[2], b[2]); });
    var at = {};
    cols.forEach(function (c, i) {
      if (!hours.length) c[0] = String(i + 1);
      at[c[1] + '–' + c[2]] = i;
      if (at[c[1]] === undefined) at[c[1]] = i;
    });
    return [cols, at];
  }
  function isDark(h) {
    return (parseInt(h.slice(1, 3), 16) * 299 + parseInt(h.slice(3, 5), 16) * 587 + parseInt(h.slice(5, 7), 16) * 114) / 1000 < 75;
  }

  function html(byDay, opt) {
    opt = opt || {};
    var teacher = opt.mode === 'teacher';
    var today = parseInt(opt.today, 10) || 0;
    var frame = opt.frame || {};
    var days = {}, last = 0, d;
    for (d = 1; d <= 7; d++) {
      days[d] = (byDay[d] || []).map(norm);
      if (days[d].length) last = d;
    }
    if (!last) return '';
    last = Math.max(last, parseInt(frame.days, 10) || 6, 5);
    var c = columns(days, frame.hours || []), cols = c[0], at = c[1], n = cols.length;

    var out = '<div class="sch-desktop-grid"><div class="sg-box"><table class="sg-table" data-no-scroll-wrap data-sch-grid' +
      ' data-title="' + esc(opt.title) + '" data-sub="' + esc(opt.sub) + '" data-inst="' + esc(opt.inst) + '"' +
      ' style="--sg-n:' + n + '"><thead><tr><th class="sg-corner">Gün</th>';
    cols.forEach(function (h) {
      out += '<th class="sg-hour' + (h[1] >= EVENING ? ' sg-eve' : '') + '" data-no="' + esc(h[0]) + '" data-start="' + esc(h[1]) + '" data-end="' + esc(h[2]) + '">' +
        '<div class="sg-h">' + (h[0] !== '' ? '<b>' + esc(h[0]) + '</b>' : '') + '<span>' + esc(h[1]) + '<small>' + esc(h[2]) + '</small></span></div></th>';
    });
    out += '</tr></thead><tbody>';
    for (d = 1; d <= last; d++) {
      if (d === 6) out += '<tr class="sg-split" aria-hidden="true"><td colspan="' + (n + 1) + '"></td></tr>';
      out += dayRow(d);
    }
    return out + '</tbody></table></div></div>';

    function dayRow(d) {
      var o = '<tr' + (d === today ? ' class="is-today"' : '') + ' data-day="' + DAYS[d] + '"><th class="sg-day" scope="row"><span>' + DAYS[d] + '</span><abbr>' + SHORT_DAYS[d] + '</abbr>' +
        (d === today ? '<small>Bugün</small>' : '') + '</th>';
      var cells = cols.map(function () { return []; });
      days[d].forEach(function (r) {
        var i = at[r.start + '–' + r.end];
        cells[i === undefined ? at[r.start] : i].push(r);
      });
      var sig = cells.map(function (list) { return list.map(function (r) { return [r.course, r.cls, r.teacher, r.room].join('|'); }).join('\n'); });
      var from = 0;
      for (var i = 0; i < n; i++) {
        if (!cells[i].length) { o += '<td></td>'; continue; }
        var joinL = i > 0 && sig[i - 1] === sig[i];
        var joinR = i + 1 < n && sig[i + 1] === sig[i];
        var to = i;
        if (!joinL) from = i;
        while (to + 1 < n && sig[to + 1] === sig[i]) to++;
        o += '<td class="sg-has">' + cells[i].map(function (r, k) {
          var top = teacher ? (r.cls || '—') : (r.code || r.course);
          var bottom = teacher ? (r.code || r.course) : (r.short || r.teacher);
          var tip = [
            r.course,
            teacher ? (r.cls ? 'Sınıf: ' + r.cls : '') : (r.teacher ? 'Öğretmen: ' + r.teacher : ''),
            DAYS[d] + ' ' + cells[from][k].start + '–' + cells[to][k].end + ' · ' + (to - from + 1) + ' saat',
            r.room ? 'Derslik: ' + r.room : ''
          ].filter(Boolean).join('\n');
          return '<div class="sg-slot" data-b="' + d + '-' + from + '-' + k + '" data-tip="' + esc(tip) + '">' +
            '<div class="schedule-cell' + (joinL ? ' sg-l' : '') + (joinR ? ' sg-r' : '') + (isDark(r.color) ? ' sg-dark' : '') + '" data-top="' + esc(top) + '" data-bottom="' + esc(bottom) + '" data-room="' + esc(r.room) + '" data-color="' + esc(r.color) + '" style="--sg-c:' + esc(r.color) + '">' +
            '<div class="sg-top">' + esc(top) + '</div>' +
            (bottom ? '<div class="sg-bottom">' + esc(bottom) + '</div>' : '') +
            (r.room ? '<div class="sg-room">🚪 ' + esc(r.room) + '</div>' : '') +
            (opt.del ? opt.del(r.id) : '') +
            '</div></div>';
        }).join('') + '</td>';
      }
      return o + '</tr>';
    }
  }

  var api = { html: html };
  if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }
  root.btScheduleGrid = api;

  /* ── Üzerine gelince yükselen ders kutusu ve bilgi balonu ───── */
  // Tablo ekrana sığmazsa (telefon) bugünün, yoksa haftanın ilk dersi görünür
  api.reveal = function (scope) {
    (scope || document).querySelectorAll('.sg-box').forEach(function (box) {
      if (box.scrollWidth <= box.clientWidth) return;
      var cells = Array.from(box.querySelectorAll('tr.is-today .sg-has'));
      if (!cells.length) cells = Array.from(box.querySelectorAll('.sg-has'));
      if (cells.length) box.scrollLeft = Math.min.apply(null, cells.map(function (c) { return c.offsetLeft; })) - box.querySelector('.sg-corner').offsetWidth - 11;
    });
  };
  var tip = null, lit = [];
  function group(slot) { return slot.closest('table').querySelectorAll('[data-b="' + slot.dataset.b + '"] > .schedule-cell'); }
  function clear() {
    lit.forEach(function (c) { c.classList.remove('is-up', 'is-down'); });
    lit = [];
    if (tip) tip.hidden = true;
  }
  document.addEventListener('pointerover', function (e) {
    var slot = e.target.closest && e.target.closest('.sg-slot');
    if (slot && lit.some(function (c) { return c.parentNode.dataset.b === slot.dataset.b && c.closest('table') === slot.closest('table'); })) return;
    clear();
    if (!slot) return;
    lit = Array.from(group(slot));
    lit.forEach(function (c) { c.classList.add('is-up'); });
    if (!tip) {
      tip = document.createElement('div');
      tip.className = 'sg-tip';
      tip.setAttribute('role', 'tooltip');
      document.body.appendChild(tip);
    }
    tip.textContent = '';
    (slot.dataset.tip || '').split('\n').forEach(function (t, i) {
      var line = document.createElement(i ? 'span' : 'b');
      line.textContent = t;
      tip.appendChild(line);
    });
    tip.hidden = false;
    // Panel bilgisayarda «zoom» ile küçük çizilir (--ui-zoom): fare/kutu ölçüsü ile CSS pikseli farklıdır.
    // Oran kutunun kendisinden ölçülür; böylece her tarayıcıda dersin hemen üstüne gelir.
    tip.style.left = tip.style.top = '100px';
    var t = tip.getBoundingClientRect(), k = t.left / 100 || 1;
    var a = lit[0].getBoundingClientRect(), z = lit[lit.length - 1].getBoundingClientRect();
    var x = (a.left + z.right - t.width) / 2, y = a.top - t.height - 10;
    if (y < 4) y = z.bottom + 12;
    tip.style.left = Math.max(6, Math.min(x, window.innerWidth - t.width - 6)) / k + 'px';
    tip.style.top = y / k + 'px';
  });
  document.addEventListener('pointerdown', function (e) {
    if (e.target.closest && e.target.closest('.sg-slot') && !e.target.closest('.sg-del')) lit.forEach(function (c) { c.classList.add('is-down'); });
  });
  ['pointerup', 'pointercancel'].forEach(function (ev) {
    document.addEventListener(ev, function () { lit.forEach(function (c) { c.classList.remove('is-down'); }); });
  });
  root.addEventListener('scroll', clear, true);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { api.reveal(); });
  else api.reveal();

  /* ── Paylaş ─────────────────────────────────────────────────── */
  var isMobile = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '') ||
    (navigator.maxTouchPoints > 1 && /Macintosh/i.test(navigator.userAgent || ''));
  var current = null;
  var modal = null;

  function toast(msg, type) { if (typeof root.showToast === 'function') root.showToast(msg, type || 'info', 6000); }

  function readGrid(table) {
    var split = false, days = [];
    table.querySelectorAll('tbody tr').forEach(function (tr) {
      if (tr.classList.contains('sg-split')) { split = true; return; }
      days.push({
        name: tr.dataset.day,
        split: split,
        cells: Array.from(tr.querySelectorAll('td')).map(function (td) {
          return Array.from(td.querySelectorAll('.schedule-cell')).map(function (c) {
            return { top: c.dataset.top, bottom: c.dataset.bottom, room: c.dataset.room, color: c.dataset.color,
              l: c.classList.contains('sg-l'), r: c.classList.contains('sg-r'), dark: c.classList.contains('sg-dark') };
          });
        })
      });
      split = false;
    });
    return {
      title: table.dataset.title || 'Ders Programı',
      sub: table.dataset.sub || '',
      inst: table.dataset.inst || '',
      hours: Array.from(table.querySelectorAll('.sg-hour')).map(function (th) { return [th.dataset.no, th.dataset.start, th.dataset.end, th.classList.contains('sg-eve')]; }),
      days: days
    };
  }

  function wrap(ctx, text, width, maxLines) {
    var lines = [], line = '';
    String(text || '').split(/\s+/).filter(Boolean).forEach(function (w) {
      var t = line ? line + ' ' + w : w;
      if (ctx.measureText(t).width <= width || !line) line = t; else { lines.push(line); line = w; }
    });
    if (line) lines.push(line);
    var cut = lines.length > maxLines;
    lines = lines.slice(0, maxLines);
    return lines.map(function (l, i) {
      var over = cut && i === maxLines - 1;
      if (!over && ctx.measureText(l).width <= width) return l;
      while (l.length > 1 && ctx.measureText(l + '…').width > width) l = l.slice(0, -1);
      return l + '…';
    });
  }

  /* tema-sabit-basla — paylaşılan resim temadan bağımsız, her zaman açık renklidir */
  function mix(hexColor, ratio, to) { // rengin `ratio` kadarı, kalanı beyaz (255) ya da siyah (0)
    return 'rgb(' + [1, 3, 5].map(function (i) { return Math.round(parseInt(hexColor.slice(i, i + 2), 16) * ratio + to * (1 - ratio)); }).join(',') + ')';
  }
  function draw(g) {
    var S = 2, PAD = 26, GAP = 5, DAY_W = 116, HEAD = 98, HOUR_H = 56, SPLIT = 12;
    var FONT = '"Inter","Segoe UI",Roboto,Arial,sans-serif';
    var F_TOP = '700 16px ' + FONT, F_BOTTOM = '600 13px ' + FONT, F_ROOM = '500 11px ' + FONT;
    var canvas = document.createElement('canvas');
    var ctx = canvas.getContext('2d');
    var n = g.hours.length;
    var W = Math.max(PAD * 2 + DAY_W + 92 * n, 760);
    var colW = (W - PAD * 2 - GAP - DAY_W) / n;
    var innerW = colW - GAP - 10;

    g.days.forEach(function (day) {
      day.h = 82;
      day.cells.forEach(function (list) {
        var sum = 0;
        list.forEach(function (c) {
          ctx.font = F_TOP; c.topLines = wrap(ctx, c.top, innerW, 2);
          ctx.font = F_BOTTOM; c.bottomLines = wrap(ctx, c.bottom, innerW, 2);
          c.text = c.topLines.length * 19 + c.bottomLines.length * 16 + (c.room ? 14 : 0);
          sum += c.text + 16 + GAP;
        });
        day.h = Math.max(day.h, sum);
      });
    });
    var gridH = GAP * 2 + HOUR_H + g.days.reduce(function (t, d) { return t + d.h + GAP + (d.split ? SPLIT : 0); }, 0) + 3;
    var H = HEAD + gridH + PAD;
    canvas.width = W * S; canvas.height = H * S;
    ctx.scale(S, S);
    ctx.textBaseline = 'alphabetic';

    function box(x, y, w, h, fill, stroke, rl, rr) {
      rl = rl === undefined ? 8 : rl; rr = rr === undefined ? 8 : rr;
      ctx.beginPath();
      ctx.moveTo(x + rl, y);
      ctx.arcTo(x + w, y, x + w, y + h, rr); ctx.arcTo(x + w, y + h, x, y + h, rr);
      ctx.arcTo(x, y + h, x, y, rl); ctx.arcTo(x, y, x + w, y, rl);
      ctx.closePath();
      ctx.fillStyle = fill; ctx.fill();
      if (stroke) { ctx.strokeStyle = stroke; ctx.lineWidth = 1; ctx.stroke(); }
    }

    ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = '#1e3a5f'; ctx.fillRect(0, 0, W, 8);
    var instW = 0;
    if (g.inst) { ctx.font = '600 14px ' + FONT; instW = ctx.measureText(g.inst).width + 24; }
    ctx.textAlign = 'left'; ctx.fillStyle = '#0f172a'; ctx.font = '700 27px ' + FONT;
    ctx.fillText(wrap(ctx, g.title, W - PAD * 2 - instW, 1)[0] || '', PAD, 50);
    ctx.fillStyle = '#475569'; ctx.font = '500 15px ' + FONT;
    ctx.fillText(['Haftalık Ders Programı', g.sub].filter(Boolean).join(' · '), PAD, 76);
    if (g.inst) {
      ctx.textAlign = 'right'; ctx.font = '600 14px ' + FONT; ctx.fillStyle = '#1e3a5f';
      ctx.fillText(g.inst, W - PAD, 48);
    }

    box(PAD, HEAD, W - PAD * 2, gridH, '#f8fafc', '#94a3b8', 12, 12);
    var x0 = PAD + GAP, y = HEAD + GAP, xOf = function (i) { return x0 + DAY_W + colW * i; };
    box(x0, y, DAY_W - GAP, HOUR_H, '#e2e8f0', '#cbd5e1');
    ctx.textAlign = 'center'; ctx.fillStyle = '#1e293b'; ctx.font = '700 14px ' + FONT;
    ctx.fillText('Gün', x0 + (DAY_W - GAP) / 2, y + 33);
    g.hours.forEach(function (hr, i) {
      var x = xOf(i), w = colW - GAP, mid = x + w / 2;
      box(x, y, w, HOUR_H, hr[3] ? '#cddbf5' : '#e2e8f0', '#cbd5e1');
      if (hr[0]) {
        ctx.fillStyle = '#0f172a'; ctx.font = '700 21px ' + FONT; ctx.fillText(hr[0], mid - 24, y + 35);
        ctx.fillStyle = '#94a3b8'; ctx.fillRect(mid - 7, y + 10, 1, HOUR_H - 20);
      }
      var tx = hr[0] ? mid + 17 : mid;
      ctx.fillStyle = '#0f172a'; ctx.font = '700 14px ' + FONT; ctx.fillText(hr[1], tx, y + 25);
      ctx.fillStyle = '#64748b'; ctx.font = '500 13px ' + FONT; ctx.fillText(hr[2], tx, y + 43);
    });
    y += HOUR_H + GAP;

    g.days.forEach(function (day) {
      if (day.split) { box(x0, y + 1, W - PAD * 2 - GAP * 2, 5, '#64748b', null, 2, 2); y += SPLIT; }
      box(x0, y, DAY_W - GAP, day.h, '#e2e8f0', '#cbd5e1');
      ctx.textAlign = 'left'; ctx.fillStyle = '#0f172a'; ctx.font = '700 15px ' + FONT;
      ctx.fillText(day.name, x0 + 10, y + day.h / 2 + 5);
      ctx.textAlign = 'center';
      day.cells.forEach(function (list, i) {
        var x = xOf(i), w = colW - GAP;
        if (!list.length) { box(x, y, w, day.h, '#f1f5f9', '#cbd5e1'); return; }
        var ch = (day.h - GAP * (list.length - 1)) / list.length, cy = y;
        list.forEach(function (c) {
          var bx = x - (c.l ? GAP / 2 : 0), bw = w + (c.l ? GAP / 2 : 0) + (c.r ? GAP / 2 : 0), rl = c.l ? 1 : 8, rr = c.r ? 1 : 8;
          box(bx, cy + 3, bw, ch, mix(c.color, .72, 0), null, rl, rr);
          var gr = ctx.createLinearGradient(0, cy, 0, cy + ch);
          gr.addColorStop(0, mix(c.color, c.dark ? .88 : .6, 255)); gr.addColorStop(1, mix(c.color, c.dark ? 1 : .8, 255));
          box(bx, cy, bw, ch, gr, c.color, rl, rr);
          var ink = c.dark ? '#ffffff' : '#0f172a', mid = x + w / 2, ty = cy + (ch - c.text) / 2 + 15;
          ctx.fillStyle = ink; ctx.font = F_TOP;
          c.topLines.forEach(function (l) { ctx.fillText(l, mid, ty); ty += 19; });
          ty -= 2; ctx.font = F_BOTTOM;
          c.bottomLines.forEach(function (l) { ctx.fillText(l, mid, ty); ty += 16; });
          if (c.room) { ctx.font = F_ROOM; ctx.fillText(wrap(ctx, 'Derslik ' + c.room, innerW, 1)[0], mid, ty); }
          cy += ch + GAP;
        });
      });
      y += day.h + GAP;
    });
    return canvas;
  }
  /* tema-sabit-bitir */

  function build() {
    modal = document.createElement('div');
    modal.id = 'schShareModal';
    modal.className = 'modal-backdrop';
    modal.innerHTML =
      '<div class="modal sg-share" role="dialog" aria-modal="true" aria-labelledby="schShareTitle">' +
        '<div class="modal-header"><h3 class="modal-title" id="schShareTitle">Programı paylaş</h3>' +
          '<button type="button" class="modal-close" data-modal-close aria-label="Kapat">✕</button></div>' +
        '<div class="modal-body">' +
          '<div class="sg-share-prev"><img alt="Ders programı resmi" data-sg-img></div>' +
          '<p class="text-sm text-muted sg-share-tip" data-sg-tip></p>' +
        '</div>' +
        '<div class="modal-footer">' +
          '<button type="button" class="btn btn-secondary" data-sg-download>Resmi indir</button>' +
          '<button type="button" class="btn btn-secondary" data-sg-copy>Resmi kopyala</button>' +
          '<button type="button" class="btn btn-success" data-sg-send>WhatsApp\'ta paylaş</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(modal);
    modal.querySelector('[data-sg-download]').addEventListener('click', download);
    modal.querySelector('[data-sg-copy]').addEventListener('click', function () {
      copy().then(function (ok) {
        if (ok) toast('Resim kopyalandı. WhatsApp sohbetine yapıştırın.', 'success');
        else { download(); toast('Tarayıcı kopyalamaya izin vermedi; resim indirildi.', 'info'); }
      });
    });
    modal.querySelector('[data-sg-send]').addEventListener('click', send);
  }

  function canCopy() { return !!(navigator.clipboard && navigator.clipboard.write && root.ClipboardItem); }
  function copy() {
    if (!current || !canCopy()) return Promise.resolve(false);
    return navigator.clipboard.write([new root.ClipboardItem({ 'image/png': current.blob })]).then(function () { return true; }, function () { return false; });
  }
  function download() {
    if (!current) return;
    var url = URL.createObjectURL(current.blob);
    var a = document.createElement('a');
    a.href = url; a.download = current.file.name;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
  }
  function nativeOk() { return isMobile && navigator.canShare && current && navigator.canShare({ files: [current.file] }); }

  function send() {
    if (!current) return;
    if (nativeOk()) {
      navigator.share({ files: [current.file], text: current.text }).catch(function () { /* kullanıcı vazgeçti */ });
      return;
    }
    copy().then(function (copied) {
      if (!copied) download();
      var t = encodeURIComponent(current.text);
      var w = root.open(isMobile ? 'https://wa.me/?text=' + t : 'https://web.whatsapp.com/send?text=' + t, isMobile ? '_blank' : 'btWhatsApp');
      if (!w) { toast('Tarayıcı yeni sekmeyi engelledi. Bu site için açılır pencerelere izin verip tekrar deneyin.', 'error'); return; }
      try { w.opener = null; } catch (e) { /* yoksay */ }
      toast(copied ? 'Resim kopyalandı. WhatsApp\'ta kişiyi seçip Ctrl+V ile yapıştırın.' : 'Resim indirildi. İndirilenlerden WhatsApp sohbetine ekleyin.', 'success');
    });
  }

  document.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('[data-sch-share]')) return;
    var table = document.querySelector('[data-sch-grid]');
    if (!table) { toast('Paylaşılacak program yok.', 'info'); return; }
    var g = readGrid(table);
    var canvas = draw(g);
    canvas.toBlob(function (blob) {
      if (!blob) { toast('Resim oluşturulamadı.', 'error'); return; }
      var name = ('ders-programi-' + g.title).replace(/[\\/:*?"<>|\s]+/g, '-') + '.png';
      current = { blob: blob, file: new File([blob], name, { type: 'image/png' }), text: g.title + ' — Haftalık ders programı' + (g.inst ? ' · ' + g.inst : '') };
      if (!modal) build();
      modal.querySelector('[data-sg-img]').src = canvas.toDataURL('image/png');
      modal.querySelector('[data-sg-copy]').hidden = !canCopy();
      modal.querySelector('[data-sg-tip]').textContent = nativeOk()
        ? 'Paylaş menüsünden WhatsApp\'ı ve kişiyi seçin; resim kendiliğinden eklenir.'
        : 'Resim kopyalanır ve WhatsApp açılır. Kişiyi seçip Ctrl+V ile resmi yapıştırın, sonra gönderin.';
      root.btModal.open('schShareModal');
    }, 'image/png');
  });
})(typeof window !== 'undefined' ? window : globalThis);
