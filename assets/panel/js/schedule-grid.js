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
  var EVENING = '15:00'; // PHP ScheduleGrid::EVENING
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
      cls: trim(r.class_name),
      teacher: trim(r.teacher_name),
      short: trim(r.teacher_short),
      room: trim(r.classroom),
      color: hex(r.color_hex)
    };
  }

  // Hafta sonu saatleri hafta içinden farklıysa kendi saat başlığıyla ayrı blok (PHP ScheduleGrid::blocks)
  function blocks(days) {
    var out = [{ days: [], slots: {} }];
    for (var d = 1; d <= 7; d++) {
      var slots = {}, b = out[out.length - 1];
      days[d].forEach(function (r) { slots[r.start + '–' + r.end] = [r.start, r.end]; });
      var isNew = Object.keys(slots).some(function (k) { return !b.slots[k]; });
      if (d >= 6 && isNew && Object.keys(b.slots).length) { b = { days: [], slots: {} }; out.push(b); }
      b.days.push(d);
      Object.keys(slots).forEach(function (k) { b.slots[k] = slots[k]; });
    }
    return out.map(function (b) { return { days: b.days, slots: Object.keys(b.slots).sort().map(function (k) { return b.slots[k]; }) }; });
  }

  function html(byDay, opt) {
    opt = opt || {};
    var teacher = opt.mode === 'teacher';
    var today = parseInt(opt.today, 10) || 0;
    var days = {}, d;
    for (d = 1; d <= 7; d++) days[d] = (byDay[d] || []).map(norm);
    var list = blocks(days);
    var cols = Math.max.apply(null, list.map(function (b) { return b.slots.length; }));
    if (!cols) return '';
    var eve = {};
    for (d = 1; teacher && d <= 5; d++) days[d].forEach(function (r) { if (r.start >= EVENING) eve[r.start + '–' + r.end] = true; });
    function hours(slots, first) {
      return '<th class="sg-corner">Gün</th>' + slots.map(function (h) {
        return '<th class="sg-hour' + (first && eve[h[0] + '–' + h[1]] ? ' sg-eve' : '') + '" data-start="' + esc(h[0]) + '" data-end="' + esc(h[1]) + '">' + esc(h[0]) + '<small>' + esc(h[1]) + '</small></th>';
      }).join('') + '<th class="sg-none"></th>'.repeat(cols - slots.length);
    }

    var out = '<div class="sch-desktop-grid"><div class="card sg-card"><table class="sg-table" data-no-scroll-wrap data-sch-grid' +
      ' data-title="' + esc(opt.title) + '" data-sub="' + esc(opt.sub) + '" data-inst="' + esc(opt.inst) + '"' +
      ' style="min-width:' + (92 + cols * 84) + 'px"><thead><tr>' + hours(list[0].slots, true) + '</tr></thead><tbody>';
    list.forEach(function (b, bi) {
      if (bi > 0) out += '<tr class="sg-hours sg-split">' + hours(b.slots) + '</tr>';
      b.days.forEach(function (d, di) { out += dayRow(d, b.slots, d === 6 && di > 0); });
    });
    return out + '</tbody></table></div></div>';

    function dayRow(d, slots, split) {
      var cls = ((d === today ? 'is-today' : '') + (split ? ' sg-split' : '')).trim();
      var out = '<tr' + (cls ? ' class="' + cls + '"' : '') + ' data-day="' + DAYS[d] + '"><th class="sg-day" scope="row">' +
        DAYS[d] + (d === today ? '<small>Bugün</small>' : '') + '</th>';
      for (var i = 0; i < slots.length; i++) {
        var slot = slots[i];
        out += '<td>';
        days[d].forEach(function (r) {
          if (r.start !== slot[0] || r.end !== slot[1]) return;
          var top = teacher ? (r.cls || '—') : r.course;
          var bottom = teacher ? r.course : (r.short || r.teacher);
          var full = teacher ? r.course : r.teacher;
          out += '<div class="schedule-cell" data-top="' + esc(top) + '" data-bottom="' + esc(bottom) + '" data-room="' + esc(r.room) + '" data-color="' + esc(r.color) + '"' +
            ' title="' + esc(full ? top + ' · ' + full : top) + '" style="--sg-c:' + esc(r.color) + '">' +
            '<div class="sg-top sch-course-title">' + esc(top) + '</div>' +
            (bottom ? '<div class="sg-bottom">' + esc(bottom) + '</div>' : '') +
            (r.room ? '<div class="sg-room">🚪 ' + esc(r.room) + '</div>' : '') +
            (opt.del ? opt.del(r.id) : '') +
            '</div>';
        });
        out += '</td>';
      }
      return out + '<td class="sg-none"></td>'.repeat(cols - slots.length) + '</tr>';
    }
  }

  var api = { html: html };
  if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }
  root.btScheduleGrid = api;

  /* ── Paylaş ─────────────────────────────────────────────────── */
  var isMobile = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '') ||
    (navigator.maxTouchPoints > 1 && /Macintosh/i.test(navigator.userAgent || ''));
  var current = null;
  var modal = null;

  function toast(msg, type) { if (typeof root.showToast === 'function') root.showToast(msg, type || 'info', 6000); }

  function readGrid(table) {
    return {
      title: table.dataset.title || 'Ders Programı',
      sub: table.dataset.sub || '',
      inst: table.dataset.inst || '',
      blocks: blocksOf(table)
    };
  }
  function blocksOf(table) {
    var out = [];
    table.querySelectorAll('tr').forEach(function (tr) {
      var hrs = tr.querySelectorAll('.sg-hour');
      if (hrs.length) {
        out.push({ days: [], hours: Array.from(hrs).map(function (th) { return [th.dataset.start, th.dataset.end, th.classList.contains('sg-eve')]; }) });
        return;
      }
      out[out.length - 1].days.push({
        name: tr.dataset.day,
        split: tr.classList.contains('sg-split'),
        cells: Array.from(tr.querySelectorAll('td:not(.sg-none)')).map(function (td) {
          return Array.from(td.querySelectorAll('.schedule-cell')).map(function (c) {
            return { top: c.dataset.top, bottom: c.dataset.bottom, room: c.dataset.room, color: c.dataset.color };
          });
        })
      });
    });
    return out;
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
  function draw(g) {
    var S = 2, PAD = 28, DAY_W = 128, COL_W = 132, HEAD = 104, HOUR_H = 50, GAP = 5;
    var FONT = '"Inter","Segoe UI",Roboto,Arial,sans-serif';
    var F_TOP = '700 16px ' + FONT, F_BOTTOM = '500 13px ' + FONT, F_ROOM = '500 12px ' + FONT;
    var canvas = document.createElement('canvas');
    var ctx = canvas.getContext('2d');
    var innerW = COL_W - GAP * 2 - 18;

    var allDays = [], cols = 0;
    g.blocks.forEach(function (b) { allDays = allDays.concat(b.days); cols = Math.max(cols, b.hours.length); });
    allDays.forEach(function (day) {
      var h = 64;
      day.cells.forEach(function (list) {
        var ch = GAP;
        list.forEach(function (c) {
          ctx.font = F_TOP; c.topLines = wrap(ctx, c.top, innerW, 3);
          ctx.font = F_BOTTOM; c.bottomLines = wrap(ctx, c.bottom, innerW, 3);
          c.h = 14 + c.topLines.length * 19 + c.bottomLines.length * 16 + (c.room ? 16 : 0);
          ch += c.h + GAP;
        });
        h = Math.max(h, ch);
      });
      day.h = h;
    });

    var W = PAD * 2 + DAY_W + COL_W * cols;
    W = Math.max(W, 720);
    var colW = (W - PAD * 2 - DAY_W) / cols;
    var gridH = HOUR_H * g.blocks.length + allDays.reduce(function (t, d) { return t + d.h; }, 0);
    var H = HEAD + gridH + 24 + PAD;
    canvas.width = W * S; canvas.height = H * S;
    ctx.scale(S, S);
    ctx.textBaseline = 'alphabetic';

    ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = '#1e3a5f'; ctx.fillRect(0, 0, W, 8);
    ctx.fillStyle = '#0f172a'; ctx.textAlign = 'left'; ctx.font = '700 27px ' + FONT;
    var instW = 0;
    if (g.inst) { ctx.font = '600 14px ' + FONT; instW = ctx.measureText(g.inst).width + 24; }
    ctx.font = '700 27px ' + FONT;
    ctx.fillText(wrap(ctx, g.title, W - PAD * 2 - instW, 1)[0] || '', PAD, 52);
    ctx.fillStyle = '#475569'; ctx.font = '500 15px ' + FONT;
    ctx.fillText(['Haftalık Ders Programı', g.sub].filter(Boolean).join(' · '), PAD, 78);
    if (g.inst) {
      ctx.textAlign = 'right'; ctx.font = '600 14px ' + FONT; ctx.fillStyle = '#1e3a5f';
      ctx.fillText(g.inst, W - PAD, 50);
    }

    var x0 = PAD, y0 = HEAD;
    var y = y0, lines = [], vlines = [], thick = [];
    g.blocks.forEach(function (b, bi) {
      ctx.fillStyle = '#eef2f7'; ctx.fillRect(x0, y, W - PAD * 2, HOUR_H);
      if (bi) thick.push(y);
      ctx.textAlign = 'center';
      b.hours.forEach(function (hr, i) {
        var cx = x0 + DAY_W + colW * i + colW / 2;
        if (hr[2]) { ctx.fillStyle = '#dbe5f6'; ctx.fillRect(x0 + DAY_W + colW * i, y, colW, HOUR_H); }
        ctx.fillStyle = '#0f172a'; ctx.font = '700 15px ' + FONT; ctx.fillText(hr[0], cx, y + 22);
        ctx.fillStyle = '#64748b'; ctx.font = '500 12px ' + FONT; ctx.fillText(hr[1], cx, y + 39);
      });
      var top = y;
      y += HOUR_H;
      b.days.forEach(function (day, di) { if (day.split) thick.push(y); lines.push(y); drawDay(day, di); });
      for (var i = 0; i <= (b.hours.length < cols ? b.hours.length : cols - 1); i++) vlines.push([Math.round(x0 + DAY_W + colW * i) + .5, top, y]);
    });

    function drawDay(day, di) {
      if (di % 2) { ctx.fillStyle = '#f8fafc'; ctx.fillRect(x0, y, W - PAD * 2, day.h); }
      ctx.textAlign = 'left'; ctx.fillStyle = '#0f172a'; ctx.font = '700 16px ' + FONT;
      ctx.fillText(day.name, x0 + 12, y + day.h / 2 + 5);
      day.cells.forEach(function (list, i) {
        var cy = y + GAP, cx = x0 + DAY_W + colW * i + GAP, cw = colW - GAP * 2;
        if (list.length === 1) list[0].h = day.h - GAP * 2;
        list.forEach(function (c) {
          ctx.fillStyle = '#ffffff'; ctx.fillRect(cx, cy, cw, c.h);
          ctx.globalAlpha = .13; ctx.fillStyle = c.color; ctx.fillRect(cx, cy, cw, c.h); ctx.globalAlpha = 1;
          ctx.fillStyle = c.color; ctx.fillRect(cx, cy, 4, c.h);
          var ty = cy + 21;
          ctx.fillStyle = '#0f172a'; ctx.font = F_TOP;
          c.topLines.forEach(function (l) { ctx.fillText(l, cx + 12, ty); ty += 19; });
          ty -= 2; ctx.fillStyle = '#334155'; ctx.font = F_BOTTOM;
          c.bottomLines.forEach(function (l) { ctx.fillText(l, cx + 12, ty); ty += 16; });
          if (c.room) { ctx.fillStyle = '#64748b'; ctx.font = F_ROOM; ctx.fillText(wrap(ctx, 'Derslik ' + c.room, innerW, 1)[0], cx + 12, ty); }
          cy += c.h + GAP;
        });
      });
      y += day.h;
    }

    ctx.strokeStyle = '#d5dce6'; ctx.lineWidth = 1;
    ctx.strokeRect(x0 + .5, y0 + .5, W - PAD * 2 - 1, gridH - 1);
    ctx.beginPath();
    lines.forEach(function (ly) { ctx.moveTo(x0, ly + .5); ctx.lineTo(W - PAD, ly + .5); });
    vlines.forEach(function (v) { ctx.moveTo(v[0], v[1]); ctx.lineTo(v[0], v[2]); });
    ctx.stroke();
    ctx.fillStyle = '#64748b';
    thick.forEach(function (ty) { ctx.fillRect(x0, ty - 1, W - PAD * 2, 3); });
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
