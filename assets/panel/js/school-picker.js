/**
 * Okul Adı öneri listesi (v44) — core/SchoolList.php
 *
 * <input data-okul-sec> kutusuna yazdıkça okul listesinden öneri gösterir.
 * Listede olmayan ad için (yetki varsa) «+ … okul listesine ekle» satırı çıkar;
 * okul adı yine serbest yazılıp kaydedilebilir (kutu bir seçim zorunlu kılmaz).
 *
 * Liste kaynağı: sayfada <script type="application/json" id="btOkulListe"> varsa o
 * (halka açık sayfalar; ekleme yok), yoksa GET {bt-base}/panel/okullar/liste.
 * Ekleme: POST {bt-base}/panel/okullar/ekle (okul, il, ilce, _csrf_token).
 * İl / ilçe aynı formdaki select[name=city] / select[name=district]'ten alınır.
 */
(function () {
    'use strict';
    if (window.btSchoolPicker) return;

    var MIN_CHARS = 2;
    var MAX_ITEMS = 8;
    var cache = null;
    var loading = null;
    var box = null;
    var current = null;   // { input, rows: [{type, item?}], active }

    function meta(name) {
        var m = document.querySelector('meta[name="' + name + '"]');
        return m ? m.getAttribute('content') || '' : '';
    }

    /** Harf büyüklüğü ve Türkçe karakter farkını yok sayan anahtar (SchoolList::fold ile aynı). */
    function fold(s) {
        s = String(s || '').replace(/İ/g, 'i').replace(/I/g, 'ı').toLocaleLowerCase('tr-TR');
        s = s.replace(/[ıîİ]/g, 'i').replace(/ş/g, 's').replace(/ğ/g, 'g').replace(/ü|û/g, 'u')
             .replace(/ö/g, 'o').replace(/ç/g, 'c').replace(/â/g, 'a').replace(/̇/g, '');
        return s.replace(/[^a-z0-9]+/g, ' ').trim();
    }

    function prep(d) {
        var list = (d && Array.isArray(d.schools)) ? d.schools : [];
        return {
            canAdd: !!(d && d.can_add),
            items: list.map(function (x) { return { n: String(x.n || ''), i: String(x.i || ''), k: fold(x.n) }; })
        };
    }

    function load() {
        if (cache) return Promise.resolve(cache);
        if (loading) return loading;
        var inline = document.getElementById('btOkulListe');
        if (inline) {
            try { cache = prep(JSON.parse(inline.textContent || '{}')); } catch (e) { cache = prep({}); }
            return Promise.resolve(cache);
        }
        loading = fetch(meta('bt-base') + '/panel/okullar/liste', {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) { return r.ok ? r.json() : {}; })
          .catch(function () { return {}; })
          .then(function (d) { cache = prep(d); loading = null; return cache; });
        return loading;
    }

    function injectStyle() {
        if (document.getElementById('btOkulStyle')) return;
        var st = document.createElement('style');
        st.id = 'btOkulStyle';
        st.textContent =
            '.bt-okul-box{position:fixed;z-index:10060;background:var(--card-bg,#fff);color:var(--text-primary,#111827);' +
            'border:1px solid var(--border,#e5e7eb);border-radius:10px;box-shadow:0 12px 28px rgba(15,23,42,.18);' +
            'max-height:300px;overflow-y:auto;padding:4px;font-size:.9rem;display:none}' +
            '.bt-okul-box.open{display:block}' +
            '.bt-okul-row{display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.5rem .6rem;border-radius:7px;cursor:pointer;line-height:1.25}' +
            '.bt-okul-row small{color:var(--text-muted,#6b7280);font-size:.72rem;white-space:nowrap}' +
            '.bt-okul-row.active,.bt-okul-row:hover{background:var(--surface-3,#f3f4f6)}' +
            '.bt-okul-row.add{color:var(--primary,#2563eb);font-weight:600;border-top:1px dashed var(--border,#e5e7eb);margin-top:2px}' +
            '.bt-okul-row.add:first-child{border-top:0;margin-top:0}' +
            '.bt-okul-note{font-size:.75rem;margin-top:.3rem;color:var(--text-muted,#6b7280)}' +
            '.bt-okul-note.ok{color:#16a34a}.bt-okul-note.err{color:#dc2626}';
        document.head.appendChild(st);
    }

    function ensureBox() {
        if (box) return box;
        injectStyle();
        box = document.createElement('div');
        box.className = 'bt-okul-box';
        box.setAttribute('role', 'listbox');
        // Tıklamada kutu odağı kaybetmesin
        box.addEventListener('mousedown', function (e) { e.preventDefault(); });
        box.addEventListener('click', function (e) {
            var row = e.target.closest('.bt-okul-row');
            if (!row || !current) return;
            choose(parseInt(row.getAttribute('data-idx'), 10));
        });
        document.body.appendChild(box);
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);
        return box;
    }

    function place() {
        if (!box || !current || !box.classList.contains('open')) return;
        var r = current.input.getBoundingClientRect();
        if (r.width === 0 && r.height === 0) { close(); return; }
        var below = window.innerHeight - r.bottom;
        box.style.left = Math.max(4, r.left) + 'px';
        box.style.width = Math.max(220, r.width) + 'px';
        if (below < 200 && r.top > below) {
            box.style.top = '';
            box.style.bottom = (window.innerHeight - r.top + 4) + 'px';
        } else {
            box.style.bottom = '';
            box.style.top = (r.bottom + 4) + 'px';
        }
    }

    function close() {
        if (box) box.classList.remove('open');
        if (current) current.input.setAttribute('aria-expanded', 'false');
        current = null;
    }

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function matches(q, data) {
        var tokens = q.split(' ').filter(Boolean);
        var out = [];
        data.items.forEach(function (it, idx) {
            for (var t = 0; t < tokens.length; t++) {
                if (it.k.indexOf(tokens[t]) === -1) return;
            }
            var score = it.k.indexOf(q) === 0 ? 0 : ((' ' + it.k).indexOf(' ' + tokens[0]) !== -1 ? 1 : 2);
            out.push({ it: it, s: score, i: idx });
        });
        out.sort(function (a, b) { return a.s - b.s || a.i - b.i; });
        return out.slice(0, MAX_ITEMS).map(function (x) { return x.it; });
    }

    function render(input) {
        load().then(function (data) {
            if (document.activeElement !== input) return;
            var raw = input.value.trim();
            var q = fold(raw);
            if (q.length < MIN_CHARS || (!data.items.length && !data.canAdd)) { close(); return; }
            var found = matches(q, data);
            var exact = data.items.some(function (it) { return it.k === q; });
            var rows = found.map(function (it) { return { type: 'item', item: it }; });
            if (data.canAdd && !exact && raw.length >= 3) rows.push({ type: 'add', name: raw });
            if (!rows.length) { close(); return; }

            ensureBox();
            current = { input: input, rows: rows, active: -1 };
            box.innerHTML = rows.map(function (r, i) {
                if (r.type === 'add') {
                    return '<div class="bt-okul-row add" role="option" data-idx="' + i + '">+ «' + esc(r.name) + '» okul listesine ekle</div>';
                }
                return '<div class="bt-okul-row" role="option" data-idx="' + i + '"><span>' + esc(r.item.n) + '</span>' +
                       (r.item.i ? '<small>' + esc(r.item.i) + '</small>' : '') + '</div>';
            }).join('');
            box.classList.add('open');
            input.setAttribute('aria-expanded', 'true');
            place();
        });
    }

    function setActive(i) {
        if (!current || !box) return;
        var n = current.rows.length;
        current.active = (i + n) % n;
        Array.prototype.forEach.call(box.children, function (el, idx) {
            el.classList.toggle('active', idx === current.active);
            if (idx === current.active) el.scrollIntoView({ block: 'nearest' });
        });
    }

    function note(input, text, kind) {
        var el = input.parentNode.querySelector('.bt-okul-note');
        if (!el) {
            el = document.createElement('div');
            el.className = 'bt-okul-note';
            input.insertAdjacentElement('afterend', el);
        }
        el.className = 'bt-okul-note' + (kind ? ' ' + kind : '');
        el.textContent = text;
        clearTimeout(el._t);
        el._t = setTimeout(function () { el.textContent = ''; }, 4000);
    }

    function setValue(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function choose(idx) {
        if (!current || !current.rows[idx]) return;
        var input = current.input;
        var row = current.rows[idx];
        close();
        if (row.type === 'item') {
            setValue(input, row.item.n);
            return;
        }
        addSchool(input, row.name);
    }

    function addSchool(input, name) {
        var form = input.form;
        var fd = new FormData();
        fd.append('okul', name);
        var il = form ? form.querySelector('[name="city"]') : null;
        var ilce = form ? form.querySelector('[name="district"]') : null;
        fd.append('il', il ? il.value : '');
        fd.append('ilce', ilce ? ilce.value : '');
        fd.append('_csrf_token', meta('csrf-token'));
        fetch(meta('bt-base') + '/panel/okullar/ekle', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd
        }).then(function (r) { return r.json().catch(function () { return {}; }); })
          .then(function (d) {
              if (!d || !d.success) {
                  note(input, (d && d.error) || 'Okul eklenemedi; yazdığınız ad yine de kaydedilir.', 'err');
                  return;
              }
              setValue(input, d.name);
              if (cache && !cache.items.some(function (it) { return it.k === fold(d.name); })) {
                  var sel = ilce && ilce.selectedOptions && ilce.selectedOptions[0];
                  cache.items.push({ n: d.name, i: sel && ilce.value ? sel.textContent.trim() : '', k: fold(d.name) });
              }
              note(input, d.message || 'Okul listeye eklendi.', 'ok');
          })
          .catch(function () { note(input, 'Sunucuya bağlanılamadı; yazdığınız ad yine de kaydedilir.', 'err'); });
    }

    function attach(input) {
        if (input._btOkul) return;
        input._btOkul = true;
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.addEventListener('input', function () { render(input); });
        input.addEventListener('focus', function () { render(input); });
        input.addEventListener('blur', function () { setTimeout(function () { if (current && current.input === input) close(); }, 120); });
        input.addEventListener('keydown', function (e) {
            if (!current || current.input !== input || !box.classList.contains('open')) {
                if (e.key === 'ArrowDown') render(input);
                return;
            }
            if (e.key === 'ArrowDown') { e.preventDefault(); setActive(current.active + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(current.active - 1); }
            else if (e.key === 'Escape') { e.preventDefault(); close(); }
            else if (e.key === 'Enter' && current.active >= 0) { e.preventDefault(); choose(current.active); }
            else if (e.key === 'Tab') { close(); }
        });
        load();
    }

    function scan(root) {
        (root || document).querySelectorAll('input[data-okul-sec]').forEach(attach);
    }

    document.addEventListener('focusin', function (e) {
        var t = e.target;
        if (t && t.matches && t.matches('input[data-okul-sec]') && !t._btOkul) {
            attach(t);
            render(t);
        }
    });

    window.btSchoolPicker = { fold: fold, scan: scan };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { scan(); });
    } else {
        scan();
    }
})();
