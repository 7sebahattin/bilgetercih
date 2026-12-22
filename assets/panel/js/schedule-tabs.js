(function () {
    'use strict';

    var dataEl = document.getElementById('schAdminData');
    if (!dataEl) return;

    var data;
    try {
        data = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        return;
    }

    var STORAGE_KEY = 'bt_schedule_admin_sel';
    var DEFAULT_HEX = '#0d6efd'; /*sabit*/

    var tabsBar       = document.getElementById('schTabsBar');
    var sidebarSearch = document.getElementById('schSidebarSearch');
    var sidebarList   = document.getElementById('schSidebarList');
    var pickerWrap    = document.getElementById('schMobilePicker');
    var pickerTrigger = document.getElementById('schPickerTrigger');
    var pickerLabel   = document.getElementById('schPickerLabel');
    var pickerCount   = document.getElementById('schPickerCount');
    var pickerMenu    = document.getElementById('schPickerMenu');
    var pickerSearch  = document.getElementById('schPickerSearch');
    var pickerList    = document.getElementById('schPickerList');
    var contentEl     = document.getElementById('schContent');
    var subtitleEl    = document.getElementById('schSubtitle');
    var addBtnEl      = document.getElementById('schAddBtn');
    var addFormClass  = document.querySelector('#addForm input[name="class_id"]');

    var classes  = Array.isArray(data.classes)  ? data.classes  : [];
    var teachers = Array.isArray(data.teachers) ? data.teachers : [];
    var allRows  = Array.isArray(data.rows)     ? data.rows     : [];
    var dayNames = data.dayNames  || { 1: 'Pazartesi', 2: 'Salı', 3: 'Çarşamba', 4: 'Perşembe', 5: 'Cuma', 6: 'Cumartesi', 7: 'Pazar' };
    var shortDays = data.shortDays || { 1: 'Pzt', 2: 'Sal', 3: 'Çar', 4: 'Per', 5: 'Cum', 6: 'Cmt', 7: 'Paz' };

    var state = {
        tab: data.activeTab === 'teacher' ? 'teacher' : 'class',
        id: parseInt(data.selectedId, 10) || 0,
        day: parseInt(data.todayDay, 10) || 1,
        query: ''
    };

    var lastByTab = {
        class: state.tab === 'class' ? state.id : (classes[0] ? classes[0].id : 0),
        teacher: state.tab === 'teacher' ? state.id : (teachers[0] ? teachers[0].id : 0)
    };

    function trNorm(str) {
        var s = String(str || '');
        if (typeof window.btTrUpper === 'function') {
            return window.btTrUpper(s);
        }
        return s.replace(/i/g, 'İ').replace(/ı/g, 'I').toLocaleUpperCase('tr-TR');
    }

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function safeHex(hex) {
        var raw = String(hex || '').trim();
        if (/^#[0-9a-fA-F]{6}$/.test(raw)) return raw.toLowerCase();
        var m = raw.match(/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/);
        if (m) return ('#' + m[1] + m[1] + m[2] + m[2] + m[3] + m[3]).toLowerCase();
        return DEFAULT_HEX;
    }

    function listForTab(tab) {
        return tab === 'teacher' ? teachers : classes;
    }

    function findItem(tab, id) {
        var list = listForTab(tab);
        for (var i = 0; i < list.length; i++) {
            if (list[i].id === id) return list[i];
        }
        return null;
    }

    function saveSelection(tab, id) {
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify({
                tab: tab,
                id: id,
                term: data.termKey || ''
            }));
        } catch (e) {}
    }

    function readSelection() {
        try {
            var raw = window.localStorage.getItem(STORAGE_KEY);
            if (!raw) return null;
            var obj = JSON.parse(raw);
            if (!obj || (obj.tab !== 'class' && obj.tab !== 'teacher')) return null;
            var id = parseInt(obj.id, 10) || 0;
            if (!id || !findItem(obj.tab, id)) return null;
            return { tab: obj.tab, id: id };
        } catch (e) {
            return null;
        }
    }

    function buildUrl(tab, id) {
        var base = (data.base || '') + '/panel/program';
        if (!id) return base;
        return base + '?' + (tab === 'teacher' ? 'ogretmen=' : 'sinif=') + encodeURIComponent(String(id));
    }

    function syncUrl(tab, id, mode) {
        if (!window.history || !mode || mode === 'none') return;
        var nextUrl = buildUrl(tab, id);
        var current = window.location.pathname + window.location.search;
        if (current === nextUrl) return;
        try {
            if (mode === 'push') {
                window.history.pushState({ tab: tab, id: id }, '', nextUrl);
            } else {
                window.history.replaceState({ tab: tab, id: id }, '', nextUrl);
            }
        } catch (e) {}
    }

    function renderListInto(container, tab, query) {
        if (!container) return;
        var list = listForTab(tab);
        var q = trNorm(query).trim();
        var filtered = [];
        for (var i = 0; i < list.length; i++) {
            var item = list[i];
            if (!q || trNorm(item.name).indexOf(q) !== -1) {
                filtered.push(item);
            }
        }

        if (!filtered.length) {
            container.innerHTML = '<div class="sch-list-empty">' +
                (list.length ? 'Aramanızla eşleşen kayıt bulunamadı.' : (tab === 'teacher' ? 'Aktif öğretmen bulunmuyor.' : 'Bu dönemde aktif şube bulunmuyor.')) +
                '</div>';
            return;
        }

        var html = [];
        for (var j = 0; j < filtered.length; j++) {
            var it = filtered[j];
            var isActive = (state.tab === tab && state.id === it.id);
            var isEmpty  = !it.has_schedule;
            var cls = 'sch-list-item' + (isActive ? ' active' : '') + (isEmpty ? ' is-empty' : '');
            html.push(
                '<button type="button" class="' + cls + '" data-sch-id="' + it.id + '" aria-pressed="' + (isActive ? 'true' : 'false') + '">' +
                    '<span class="sch-item-name">' + esc(it.name) + '</span>' +
                    '<span class="sch-item-count" title="' + (isEmpty ? 'Yayında program yok' : (it.lesson_count + ' ders')) + '">' + it.lesson_count + '</span>' +
                '</button>'
            );
        }
        container.innerHTML = html.join('');
    }

    function renderControls() {
        if (tabsBar) {
            tabsBar.querySelectorAll('[data-sch-tab]').forEach(function (btn) {
                var active = btn.getAttribute('data-sch-tab') === state.tab;
                btn.classList.toggle('active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        }

        var ph = state.tab === 'teacher' ? 'Öğretmen ara...' : 'Şube ara...';
        if (sidebarSearch) sidebarSearch.placeholder = ph;
        if (pickerSearch)  pickerSearch.placeholder  = ph;

        renderListInto(sidebarList, state.tab, state.query);
        renderListInto(pickerList, state.tab, pickerSearch ? pickerSearch.value : '');

        var activeItem = findItem(state.tab, state.id);
        if (pickerLabel) {
            pickerLabel.textContent = activeItem
                ? activeItem.name
                : (state.tab === 'teacher' ? 'Öğretmen seçin' : 'Şube seçin');
        }
        if (pickerCount) {
            if (activeItem) {
                pickerCount.textContent = String(activeItem.lesson_count);
                pickerCount.hidden = false;
            } else {
                pickerCount.hidden = true;
            }
        }

        if (subtitleEl) {
            if (activeItem) {
                var sub = activeItem.name + ' · ' + (data.academicYear || '');
                if (activeItem.lesson_count > 0) {
                    sub += ' · Haftada ' + activeItem.lesson_count + ' ders';
                }
                subtitleEl.textContent = sub;
            } else {
                subtitleEl.textContent = data.academicYear || '';
            }
        }

        if (addBtnEl) {
            var showAdd = Boolean(data.canCreate && state.tab === 'class' && state.id > 0);
            addBtnEl.hidden = !showAdd;
        }
        if (addFormClass && state.tab === 'class' && state.id > 0) {
            addFormClass.value = String(state.id);
        }
    }

    function buildDeleteForm(lessonId, mobile) {
        if (!data.canDelete) return '';
        var action = esc((data.base || '') + '/panel/program/' + lessonId + '/sil');
        var token  = esc(data.csrfToken || '');
        if (mobile === 'mobile') {
            return '<form method="POST" action="' + action + '" class="sch-mobile-delete-form" onsubmit="return confirm(\'Bu dersi programdan çıkarmak istediğinize emin misiniz?\')">' +
                '<input type="hidden" name="_csrf_token" value="' + token + '">' +
                '<button type="submit" class="btn btn-secondary btn-sm sch-mobile-delete-btn" title="Dersi kaldır" aria-label="Dersi kaldır">✕</button>' +
            '</form>';
        }
        if (mobile === 'cell') {
            return '<form method="POST" action="' + action + '" style="display:inline;position:absolute;top:2px;right:2px" onsubmit="return confirm(\'Bu dersi programdan çıkarmak istediğinize emin misiniz?\')">' +
                '<input type="hidden" name="_csrf_token" value="' + token + '">' +
                '<button type="submit" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:.7rem;padding:2px;line-height:1" title="Dersi kaldır">✕</button>' +
            '</form>';
        }
        return '<form method="POST" action="' + action + '" onsubmit="return confirm(\'Bu dersi programdan çıkarmak istiyor musunuz?\')">' +
            '<input type="hidden" name="_csrf_token" value="' + token + '">' +
            '<button type="submit" class="btn btn-secondary btn-sm sch-delete-btn">Kaldır</button>' +
        '</form>';
    }

    function renderSchedule() {
        if (!contentEl) return;
        var activeItem = findItem(state.tab, state.id);
        var isTeacher  = state.tab === 'teacher';

        if (!activeItem) {
            contentEl.innerHTML =
                '<div class="card"><div class="empty-state">' +
                    '<h3>' + (isTeacher ? 'Aktif öğretmen bulunamadı' : 'Aktif şube bulunamadı') + '</h3>' +
                    '<p>' + (isTeacher ? 'Sistemde aktif öğretmen kaydı bulunmuyor.' : 'Seçili çalışma döneminde aktif şube bulunmuyor.') + '</p>' +
                '</div></div>';
            return;
        }

        var byDay = { 1: [], 2: [], 3: [], 4: [], 5: [], 6: [], 7: [] };
        var slotsMap = {};
        var total = 0;

        for (var i = 0; i < allRows.length; i++) {
            var r = allRows[i];
            var match = isTeacher ? (r.teacher_id === state.id) : (r.class_id === state.id);
            if (!match) continue;
            var d = r.day_of_week;
            if (d < 1 || d > 7) continue;
            byDay[d].push(r);
            total++;
            var key = r.time_start + '–' + r.time_end;
            if (!slotsMap[key]) slotsMap[key] = [r.time_start, r.time_end];
        }

        if (total === 0) {
            contentEl.innerHTML =
                '<div class="card"><div class="empty-state">' +
                    '<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">' +
                        '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>' +
                        '<line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>' +
                        '<line x1="3" y1="10" x2="21" y2="10"/>' +
                    '</svg>' +
                    '<h3>' + (isTeacher ? 'Bu öğretmenin yayında programı yok' : 'Bu şubenin yayında programı yok') + '</h3>' +
                    '<p><strong>' + esc(activeItem.name) + '</strong> için ' + esc(data.academicYear || '') + ' döneminde yayında ders bulunmuyor.</p>' +
                '</div></div>';
            return;
        }

        var slotKeys = Object.keys(slotsMap).sort();
        var todayDay = parseInt(data.todayDay, 10) || 1;
        var activeDay = (state.day >= 1 && state.day <= 7) ? state.day : todayDay;

        // 1) Mobil gün sekmeleri
        var tabsHtml = ['<div class="sch-day-tabs" id="schDayTabs" role="tablist" aria-label="Haftanın Günleri">'];
        for (var d1 = 1; d1 <= 7; d1++) {
            var cnt = byDay[d1].length;
            var isAct = (d1 === activeDay);
            tabsHtml.push(
                '<button type="button" class="sch-day-tab' + (isAct ? ' active' : '') + '" data-day="' + d1 + '" role="tab" aria-selected="' + (isAct ? 'true' : 'false') + '" aria-controls="schDayPanel' + d1 + '">' +
                    '<span class="sch-day-tab-label">' + esc(shortDays[d1] || dayNames[d1]) + '</span>' +
                    (cnt > 0 ? '<span class="sch-day-tab-count">' + cnt + '</span>' : '') +
                '</button>'
            );
        }
        tabsHtml.push('</div>');

        // 2) Mobil günlük kartlar
        var mobHtml = ['<div class="sch-mobile-list" id="schMobileList">'];
        for (var d2 = 1; d2 <= 7; d2++) {
            var lessons = byDay[d2];
            var isAct2 = (d2 === activeDay);
            mobHtml.push('<div id="schDayPanel' + d2 + '" class="sch-day-panel' + (isAct2 ? ' active' : '') + '" data-day-panel="' + d2 + '" role="tabpanel"' + (isAct2 ? '' : ' hidden') + '>');
            if (!lessons.length) {
                mobHtml.push('<div class="card"><div class="empty-state" style="padding:2rem 1rem"><p class="mb-0">' + esc(dayNames[d2]) + ' günü için ders bulunmuyor.</p></div></div>');
            } else {
                for (var k = 0; k < lessons.length; k++) {
                    var s = lessons[k];
                    var bg = safeHex(s.color_hex);
                    var courseLabel = s.course_name || 'Ders belirtilmemiş';
                    var meta = isTeacher ? (s.class_name || '') : (s.teacher_name || '');
                    mobHtml.push(
                        '<div class="card sch-mobile-card mb-2" style="border-left:4px solid ' + esc(bg) + '">' +
                            '<div class="sch-mobile-card-inner">' +
                                '<div class="sch-mobile-card-main">' +
                                    '<div class="sch-mobile-time">' +
                                        '<span class="badge no-dot sch-time-badge" style="background:' + esc(bg) + '18;color:' + esc(bg) + '">' + esc(s.time_start) + ' – ' + esc(s.time_end) + '</span>' +
                                        (s.classroom ? '<span class="text-xs text-muted">🚪 ' + esc(s.classroom) + '</span>' : '') +
                                    '</div>' +
                                    '<div class="sch-mobile-course sch-course-title" style="color:' + esc(bg) + '">' + esc(courseLabel) + '</div>' +
                                    (meta ? '<div class="text-xs text-muted">' + esc(meta) + '</div>' : '') +
                                '</div>' +
                                buildDeleteForm(s.id, 'mobile') +
                            '</div>' +
                        '</div>'
                    );
                }
            }
            mobHtml.push('</div>');
        }
        mobHtml.push('</div>');

        // 3) Masaüstü haftalık tablo
        var deskHtml = [
            '<div class="sch-desktop-grid"><div class="card" style="overflow-x:auto"><table class="schedule-table" style="width:100%;border-collapse:collapse;min-width:780px"><thead><tr>' +
            '<th style="width:90px;padding:.625rem .75rem;background:var(--surface-2);border-bottom:2px solid var(--border);font-size:.75rem;text-align:left;color:var(--text-muted)">Saat</th>'
        ];
        for (var d3 = 1; d3 <= 7; d3++) {
            var isToday = (d3 === todayDay);
            deskHtml.push(
                '<th style="padding:.625rem .75rem;background:var(--surface-2);border-bottom:2px solid var(--border);font-size:.8125rem;font-weight:600;text-align:center;' + (isToday ? 'color:var(--primary)' : '') + '">' +
                    esc(dayNames[d3]) +
                    (isToday ? '<div style="font-size:.65rem;color:var(--primary);font-weight:400">Bugün</div>' : '') +
                '</th>'
            );
        }
        deskHtml.push('</tr></thead><tbody>');

        for (var si = 0; si < slotKeys.length; si++) {
            var pair = slotsMap[slotKeys[si]];
            var tStart = pair[0], tEnd = pair[1];
            deskHtml.push(
                '<tr style="border-bottom:1px solid var(--border)">' +
                '<td style="padding:.5rem .75rem;font-size:.75rem;font-weight:600;color:var(--text-muted);white-space:nowrap;vertical-align:top">' +
                    esc(tStart) + '<div style="font-size:.65rem">' + esc(tEnd) + '</div>' +
                '</td>'
            );
            for (var d4 = 1; d4 <= 7; d4++) {
                deskHtml.push('<td style="padding:.375rem .5rem;vertical-align:top;border-left:1px solid var(--border)">');
                var dayList = byDay[d4];
                var found = false;
                for (var li = 0; li < dayList.length; li++) {
                    var ls = dayList[li];
                    if (ls.time_start === tStart && ls.time_end === tEnd) {
                        found = true;
                        var cBg = safeHex(ls.color_hex);
                        var cLabel = ls.course_name || 'Ders belirtilmemiş';
                        deskHtml.push(
                            '<div class="schedule-cell" style="background:' + esc(cBg) + '18;border-left:3px solid ' + esc(cBg) + ';border-radius:.375rem;padding:.375rem .5rem;font-size:.75rem;position:relative">' +
                                '<div class="sch-course-title" style="font-weight:700;color:' + esc(cBg) + '">' + esc(cLabel) + '</div>' +
                                (isTeacher && ls.class_name ? '<div style="color:var(--text-muted);font-size:.65rem">' + esc(ls.class_name) + '</div>' : '') +
                                (!isTeacher && ls.teacher_name ? '<div style="color:var(--text-muted);font-size:.65rem">' + esc(ls.teacher_name) + '</div>' : '') +
                                (ls.classroom ? '<div style="color:var(--text-muted);font-size:.65rem">🚪 ' + esc(ls.classroom) + '</div>' : '') +
                                buildDeleteForm(ls.id, 'cell') +
                            '</div>'
                        );
                    }
                }
                if (!found) {
                    deskHtml.push('<div style="min-height:52px"></div>');
                }
                deskHtml.push('</td>');
            }
            deskHtml.push('</tr>');
        }
        deskHtml.push('</tbody></table></div></div>');

        // 4) Masaüstü Ders Listesi tablosu
        var listHtml = [
            '<div class="card mt-4 sch-desktop-list">' +
                '<div class="card-header"><h3 class="card-title">Ders Listesi</h3></div>' +
                '<div class="table-wrap"><table class="table bt-responsive-table"><thead><tr>' +
                    '<th>Gün</th><th>Saat</th><th>Ders</th>' +
                    (isTeacher ? '<th>Sınıf</th>' : '<th>Öğretmen</th>') +
                    '<th>Derslik</th>' +
                    (data.canDelete ? '<th></th>' : '') +
                '</tr></thead><tbody>'
        ];
        for (var d5 = 1; d5 <= 7; d5++) {
            var dRows = byDay[d5];
            for (var ri = 0; ri < dRows.length; ri++) {
                var row = dRows[ri];
                var rBg = safeHex(row.color_hex);
                var rLabel = row.course_name || 'Ders belirtilmemiş';
                listHtml.push(
                    '<tr>' +
                        '<td data-label="Gün" style="font-weight:600">' + esc(dayNames[d5]) + '</td>' +
                        '<td data-label="Saat" class="text-sm nowrap">' + esc(row.time_start) + ' – ' + esc(row.time_end) + '</td>' +
                        '<td data-label="Ders"><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' + esc(rBg) + ';margin-right:.375rem;vertical-align:middle"></span>' + esc(rLabel) + '</td>' +
                        (isTeacher
                            ? '<td data-label="Sınıf" class="text-sm text-muted">' + esc(row.class_name || '—') + '</td>'
                            : '<td data-label="Öğretmen" class="text-sm text-muted">' + esc(row.teacher_name || '—') + '</td>') +
                        '<td data-label="Derslik" class="text-sm text-muted">' + esc(row.classroom || '—') + '</td>' +
                        (data.canDelete ? '<td data-label="">' + buildDeleteForm(row.id, 'table') + '</td>' : '') +
                    '</tr>'
                );
            }
        }
        listHtml.push('</tbody></table></div></div>');

        contentEl.innerHTML = tabsHtml.join('') + mobHtml.join('') + deskHtml.join('') + listHtml.join('');

        // Aktif gün sekmesini telefonda ortala
        var tabsEl = document.getElementById('schDayTabs');
        if (tabsEl) {
            var curTab = tabsEl.querySelector('.sch-day-tab.active');
            if (curTab) {
                tabsEl.scrollLeft = curTab.offsetLeft - tabsEl.offsetLeft - (tabsEl.clientWidth - curTab.offsetWidth) / 2;
            }
        }
    }

    function selectItem(tab, id, opts) {
        opts = opts || {};
        tab = tab === 'teacher' ? 'teacher' : 'class';
        var item = findItem(tab, id);
        if (!item) {
            var list = listForTab(tab);
            item = list.length ? list[0] : null;
        }
        var nextId = item ? item.id : 0;
        state.tab = tab;
        state.id  = nextId;
        if (nextId > 0) {
            lastByTab[tab] = nextId;
        }

        if (opts.save !== false && nextId > 0) {
            saveSelection(tab, nextId);
        }
        if (opts.history) {
            syncUrl(tab, nextId, opts.history);
        }

        renderControls();
        renderSchedule();
    }

    function closePicker() {
        if (!pickerMenu || !pickerTrigger) return;
        pickerMenu.hidden = true;
        pickerTrigger.setAttribute('aria-expanded', 'false');
    }

    function openPicker() {
        if (!pickerMenu || !pickerTrigger) return;
        pickerMenu.hidden = false;
        pickerTrigger.setAttribute('aria-expanded', 'true');
        if (pickerSearch) {
            pickerSearch.value = '';
            renderListInto(pickerList, state.tab, '');
            pickerSearch.focus();
        }
    }

    // Olay dinleyicileri
    if (tabsBar) {
        tabsBar.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-sch-tab]');
            if (!btn) return;
            var nextTab = btn.getAttribute('data-sch-tab');
            if (nextTab === state.tab) return;
            state.query = '';
            if (sidebarSearch) sidebarSearch.value = '';
            closePicker();
            var targetId = lastByTab[nextTab] || 0;
            selectItem(nextTab, targetId, { history: 'push', save: true });
        });
    }

    if (sidebarSearch) {
        sidebarSearch.addEventListener('input', function () {
            state.query = sidebarSearch.value || '';
            renderListInto(sidebarList, state.tab, state.query);
        });
    }

    if (sidebarList) {
        sidebarList.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-sch-id]');
            if (!btn) return;
            var id = parseInt(btn.getAttribute('data-sch-id'), 10) || 0;
            if (!id) return;
            selectItem(state.tab, id, { history: 'push', save: true });
        });
    }

    if (pickerTrigger) {
        pickerTrigger.addEventListener('click', function () {
            if (pickerMenu && !pickerMenu.hidden) {
                closePicker();
            } else {
                openPicker();
            }
        });
    }

    if (pickerSearch) {
        pickerSearch.addEventListener('input', function () {
            renderListInto(pickerList, state.tab, pickerSearch.value || '');
        });
    }

    if (pickerList) {
        pickerList.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-sch-id]');
            if (!btn) return;
            var id = parseInt(btn.getAttribute('data-sch-id'), 10) || 0;
            if (!id) return;
            closePicker();
            selectItem(state.tab, id, { history: 'push', save: true });
        });
    }

    document.addEventListener('click', function (e) {
        if (pickerWrap && pickerMenu && !pickerMenu.hidden && !pickerWrap.contains(e.target)) {
            closePicker();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && pickerMenu && !pickerMenu.hidden) {
            closePicker();
            if (pickerTrigger) pickerTrigger.focus();
        }
    });

    // Mobil gün sekmeleri (event delegation — şube/öğretmen değişince de çalışır)
    if (contentEl) {
        contentEl.addEventListener('click', function (e) {
            var btn = e.target.closest('.sch-day-tab');
            if (!btn) return;
            var day = parseInt(btn.getAttribute('data-day'), 10) || 1;
            state.day = day;
            var tabsWrap = document.getElementById('schDayTabs');
            var listWrap = document.getElementById('schMobileList');
            if (!tabsWrap || !listWrap) return;
            tabsWrap.querySelectorAll('.sch-day-tab').forEach(function (tab) {
                var active = parseInt(tab.getAttribute('data-day'), 10) === day;
                tab.classList.toggle('active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            listWrap.querySelectorAll('[data-day-panel]').forEach(function (panel) {
                var active = parseInt(panel.getAttribute('data-day-panel'), 10) === day;
                panel.classList.toggle('active', active);
                if (active) panel.removeAttribute('hidden');
                else panel.setAttribute('hidden', '');
            });
        });
    }

    window.addEventListener('popstate', function () {
        var sp = new URLSearchParams(window.location.search);
        var sinifId = parseInt(sp.get('sinif') || '0', 10) || 0;
        var ogrId   = parseInt(sp.get('ogretmen') || '0', 10) || 0;
        if (sinifId && findItem('class', sinifId)) {
            selectItem('class', sinifId, { history: 'none', save: true });
        } else if (ogrId && findItem('teacher', ogrId)) {
            selectItem('teacher', ogrId, { history: 'none', save: true });
        } else {
            var firstId = classes[0] ? classes[0].id : 0;
            selectItem('class', firstId, { history: 'none', save: false });
        }
    });

    // Başlangıç: açık URL parametresi yoksa tarayıcıdaki son seçimi geri yükle
    if (!data.hasExplicitQuery) {
        var saved = readSelection();
        if (saved && (saved.tab !== state.tab || saved.id !== state.id)) {
            selectItem(saved.tab, saved.id, { history: 'replace', save: false });
        } else {
            syncUrl(state.tab, state.id, 'replace');
            renderControls();
        }
    } else if (state.id > 0) {
        saveSelection(state.tab, state.id);
        renderControls();
    }
})();
