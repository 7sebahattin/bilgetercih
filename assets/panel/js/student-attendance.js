/**
 * Öğrenci kartı › Devamsızlık (v111): Yoklama Kayıtları tablosu (ders + durum süzgeci) ve
 * özet kartları / ders kutuları tıklanınca açılan döküm penceresi. Veri tek yerden: #attData
 * (StudentController::fetchAttendance), bu yüzden tablo ile pencereler aynı kayıtları gösterir.
 */
(function (root) {
  'use strict';

  var DAYS = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
  var STATUS = {
    present: ['Katıldı', 'green'], late: ['Geç Geldi', 'blue'],
    absent: ['Gelmedi', 'red'], excused: ['Mazeretli', 'amber']
  };
  var STEP = 60;

  function esc(s) {
    return String(s === null || s === undefined ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }
  function dateTr(iso) { return iso.slice(8, 10) + '.' + iso.slice(5, 7) + '.' + iso.slice(0, 4); }
  function dayName(iso) { return DAYS[new Date(+iso.slice(0, 4), +iso.slice(5, 7) - 1, +iso.slice(8, 10)).getDay()]; }
  function hours(r) { return r.start ? r.start + '–' + r.end : '—'; }

  /** Kayıtları sayar; geç gelen derste sayılır (attendance_rate ile aynı kural). */
  function count(rows) {
    var c = { total: rows.length, present: 0, late: 0, absent: 0, excused: 0, days: 0, rate: null }, days = {};
    rows.forEach(function (r) {
      if (c[r.status] !== undefined) c[r.status]++;
      if (r.status === 'absent') days[r.date] = 1;
    });
    c.days = Object.keys(days).length;
    if (c.total) c.rate = Math.round((c.present + c.late) / c.total * 100);
    return c;
  }
  function filter(rows, course, status) {
    return rows.filter(function (r) { return (!course || String(r.course) === String(course)) && (!status || r.status === status); });
  }
  function groupBy(rows, key) {
    var map = {}, out = [];
    rows.forEach(function (r) {
      var k = r[key];
      if (!map[k]) { map[k] = { key: k, rows: [] }; out.push(map[k]); }
      map[k].rows.push(r);
    });
    return out;
  }

  var api = { count: count, filter: filter, groupBy: groupBy, dayName: dayName, dateTr: dateTr };
  if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }

  var src = document.getElementById('attData');
  if (!src) return;
  var data = JSON.parse(src.textContent);
  var rows = data.rows, courses = data.courses, uid = 0;

  function courseName(id) { return (courses[id] && courses[id].name) || 'Ders belirtilmemiş'; }
  function badge(r) {
    var s = STATUS[r.status] || ['—', 'gray'];
    return '<span class="badge badge-' + s[1] + ' no-dot">' + s[0] + (r.status === 'late' && r.late ? ' (' + r.late + ' dk)' : '') + '</span>';
  }

  /** cols: date, course, cls, hours, status, sms */
  function table(list, cols) {
    var HEAD = { date: 'Tarih', course: 'Ders', cls: 'Sınıf', hours: 'Saat', status: 'Durum', sms: 'Veliye giden SMS' };
    return '<div class="table-wrap"><table class="table"><thead><tr>' + cols.map(function (c) { return '<th>' + HEAD[c] + '</th>'; }).join('') + '</tr></thead><tbody>' +
      list.map(function (r) { return row(r, cols); }).join('') + '</tbody></table></div>';
  }
  function row(r, cols) {
    var id = 'attSms' + (++uid), sms = r.sms || [];
    var cell = {
      date: function () { return '<td class="nowrap">' + dateTr(r.date) + ' <span class="text-xs text-muted">' + dayName(r.date) + '</span></td>'; },
      course: function () { return '<td>' + esc(courseName(r.course)) + '</td>'; },
      cls: function () { return '<td>' + esc(r.cls || '—') + '</td>'; },
      hours: function () { return '<td class="nowrap text-sm text-muted">' + hours(r) + '</td>'; },
      status: function () { return '<td>' + badge(r) + '</td>'; },
      sms: function () {
        var h = '';
        if (sms.length) {
          h = '<button type="button" class="att-sms-btn" aria-expanded="false" aria-controls="' + id + '" data-att-sms>' +
            '<span class="badge badge-' + sms[0].color + ' no-dot">' + esc(sms[0].label) + '</span><span class="nowrap">' + esc(sms[0].at) + '</span>' +
            '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg></button>';
        } else if (r.status === 'absent' || r.status === 'late') {
          h = '<span class="text-muted">SMS gitmedi</span>';
        }
        return '<td class="text-sm">' + h + (r.note ? '<div class="text-xs text-muted">Not: ' + esc(r.note) + '</div>' : '') + '</td>';
      }
    };
    return '<tr>' + cols.map(function (c) { return cell[c](); }).join('') + '</tr>' +
      (sms.length && cols.indexOf('sms') >= 0
        ? '<tr class="att-sms-row" id="' + id + '" hidden><td colspan="' + cols.length + '">' + sms.map(function (m) {
          return '<p><span class="text-xs text-muted">' + esc(m.at) + ' · ' + esc(m.label) + '</span><br>' + esc(m.text) + '</p>';
        }).join('') + '</td></tr>'
        : '');
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-att-sms]');
    if (!b) return;
    var tr = document.getElementById(b.getAttribute('aria-controls'));
    tr.hidden = !tr.hidden;
    b.setAttribute('aria-expanded', tr.hidden ? 'false' : 'true');
  });

  /* ── Yoklama Kayıtları: süzgeç ──────────────────────────────── */
  var listEl = document.getElementById('attList'), selCourse = document.getElementById('attCourse'), selStatus = document.getElementById('attStatus');
  var countEl = document.getElementById('attCount'), shown = STEP;
  function draw() {
    var list = filter(rows, selCourse.value, selStatus.value);
    countEl.textContent = list.length + ' kayıt';
    listEl.innerHTML = !list.length
      ? '<div class="empty-state"><p>' + (rows.length ? 'Bu seçime uyan kayıt yok.' : 'Henüz yoklama kaydı yok.') + '</p></div>'
      : table(list.slice(0, shown), ['date', 'course', 'cls', 'hours', 'status', 'sms']) +
        (list.length > shown ? '<div class="att-more"><button type="button" class="btn btn-secondary btn-sm" data-att-more>Daha eski kayıtları göster (' + (list.length - shown) + ')</button></div>' : '');
  }
  [selCourse, selStatus].forEach(function (s) { s.addEventListener('change', function () { shown = STEP; draw(); }); });
  listEl.addEventListener('click', function (e) { if (e.target.closest('[data-att-more]')) { shown += STEP * 2; draw(); } });
  draw();

  /* ── Döküm penceresi ────────────────────────────────────────── */
  var title = document.getElementById('attDetailTitle'), body = document.getElementById('attDetailBody');
  function chips(items) {
    return '<div class="att-chips">' + items.map(function (i) { return '<div class="att-chip ' + (i[2] || '') + '"><span>' + i[0] + '</span><strong>' + i[1] + '</strong></div>'; }).join('') + '</div>';
  }
  function rate(c) { return c.rate === null ? '—' : '%' + c.rate; }
  function empty(t) { return '<div class="empty-state"><p>' + t + '</p></div>'; }
  function h4(t) { return '<h4 class="att-sub">' + t + '</h4>'; }

  function byCourse(rowsAll, sortKey) {
    var list = groupBy(rowsAll, 'course').map(function (g) { return { id: g.key, c: count(g.rows) }; });
    list.sort(function (a, b) { return b.c[sortKey] - a.c[sortKey] || courseName(a.id).localeCompare(courseName(b.id), 'tr'); });
    return '<div class="table-wrap"><table class="table"><thead><tr><th>Ders</th><th>Yoklama</th><th>Katıldı</th><th>Geç</th><th>Gelmedi</th><th>Devam</th></tr></thead><tbody>' +
      list.map(function (x) {
        return '<tr><td><button type="button" class="att-link" data-att-open="course" data-course="' + esc(x.id) + '">' + esc(courseName(x.id)) + '</button></td><td>' + x.c.total + '</td><td>' + x.c.present +
          '</td><td>' + x.c.late + '</td><td>' + (x.c.absent ? '<strong class="att-bad">' + x.c.absent + '</strong>' : '0') + '</td><td>' + rate(x.c) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
  }

  var VIEW = {
    present: function () {
      var c = count(rows);
      return ['Katıldığı dersler', chips([['Alınan yoklama', c.total], ['Katıldı', c.present, 'green'], ['Geç geldi', c.late, 'blue'], ['Gelmedi', c.absent, 'red'], ['Devam oranı', rate(c)]]) +
        (rows.length ? h4('Derslere göre') + byCourse(rows, 'present') + '<p class="text-xs text-muted att-tip">Geç geldiği dersler devam oranında katıldı sayılır.</p>' : empty('Henüz yoklama kaydı yok.'))];
    },
    absent: function () {
      var list = filter(rows, '', 'absent'), c = count(rows);
      return ['Gelmediği dersler', chips([['Gelmediği ders', c.absent, 'red'], ['Gelmediği gün', c.days, 'amber'], ['Alınan yoklama', c.total], ['Devam oranı', rate(c)]]) +
        (list.length ? h4('Döküm') + table(list, ['date', 'hours', 'course', 'sms']) : empty('Devamsızlığı yok.'))];
    },
    days: function () {
      var per = groupBy(rows, 'date').map(function (g) { return { date: g.key, all: g.rows.length, abs: filter(g.rows, '', 'absent').reverse() }; })
        .filter(function (d) { return d.abs.length; });
      var full = per.filter(function (d) { return d.abs.length === d.all; }).length;
      return ['Devamsızlık yaptığı günler', chips([['Gelmediği gün', per.length, 'amber'], ['Alınan yoklamaların hepsine gelmedi', full, 'red'], ['Bir kısmına gelmedi', per.length - full]]) +
        (per.length ? h4('Gün gün') + '<div class="table-wrap"><table class="table"><thead><tr><th>Tarih</th><th>Gelmediği ders</th><th>Dersler</th></tr></thead><tbody>' + per.map(function (d) {
          return '<tr><td class="nowrap">' + dateTr(d.date) + ' <span class="text-xs text-muted">' + dayName(d.date) + '</span></td><td class="nowrap"><strong class="att-bad">' + d.abs.length + '</strong> / ' + d.all +
            '</td><td>' + d.abs.map(function (r) { return '<span class="att-tag">' + (r.start ? r.start + ' ' : '') + esc(courseName(r.course)) + '</span>'; }).join('') + '</td></tr>';
        }).join('') + '</tbody></table></div>' : empty('Devamsızlığı yok.'))];
    },
    late: function () {
      var list = filter(rows, '', 'late'), g = groupBy(list, 'course').sort(function (a, b) { return b.rows.length - a.rows.length; });
      return ['Geç geldiği dersler', chips([['Geç geldiği ders', list.length, 'blue'], ['Geç geldiği gün', groupBy(list, 'date').length]].concat(g.length ? [['En çok geç kaldığı', esc(courseName(g[0].key)) + ' (' + g[0].rows.length + ')']] : [])) +
        (list.length ? h4('Döküm') + table(list, ['date', 'hours', 'course', 'sms']) : empty('Geç geldiği ders yok.'))];
    },
    course: function (id) {
      var all = filter(rows, id, ''), c = count(all), info = courses[id] || {};
      var list = all.filter(function (r) { return r.status !== 'present'; });
      var line = function (k, v) { return '<div><dt>' + k + '</dt><dd>' + v + '</dd></div>'; };
      var t = (info.teachers || []).map(function (x) {
        return esc(x.name) + (x.short ? ' <span class="text-muted">(' + esc(x.short) + ')</span>' : '') + (x.phone ? ' · <a class="nowrap" href="tel:' + esc(x.tel) + '">' + esc(x.phone) + '</a>' : '');
      });
      var w = (info.times || []).map(function (d) { return '<span class="att-time"><strong>' + esc(d.day) + '</strong> ' + d.hours.map(function (x) { return '<span class="nowrap">' + esc(x) + '</span>'; }).join(' · ') + '</span>'; });
      return [courseName(id), '<dl class="att-info">' + line('Öğretmen', t.length ? t.join('<br>') : '—') + line('Günü ve saati', w.length ? w.join('') : 'Güncel programda bu ders yok.') +
        (data.cls && w.length ? line('Sınıf', esc(data.cls)) : '') + '</dl>' +
        chips([['Alınan yoklama', c.total], ['Katıldı', c.present, 'green'], ['Geç geldi', c.late, 'blue'], ['Gelmedi', c.absent, 'red'], ['Devam oranı', rate(c)]]) +
        h4('Devamsızlık dökümü') + (list.length ? table(list, ['date', 'hours', 'status', 'sms']) : empty(c.total ? 'Bu derste devamsızlığı yok.' : 'Bu dersten henüz yoklama alınmadı.'))];
    }
  };

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-att-open]');
    if (!b) return;
    var v = VIEW[b.dataset.attOpen](b.dataset.course);
    title.textContent = v[0];
    body.innerHTML = v[1];
    body.scrollTop = 0;
    if (!b.closest('#attDetailModal')) root.btModal.open('attDetailModal');
  });
})(typeof window !== 'undefined' ? window : globalThis);
