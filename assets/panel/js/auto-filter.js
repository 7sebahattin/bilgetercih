/**
 * Anlık filtre (v94, kullanıcı kararı)
 *
 * <form method="get" data-anlik-filtre> olan filtre formlarında «Filtrele» /
 * «Temizle» düğmesi yoktur: seçim kutusu ya da işaret kutusu değişince hemen,
 * yazı kutusuna yazarken kısa bir beklemeden sonra sayfa aynı adresle (form
 * alanları sorgu dizgisinde) yeniden açılır. Böylece yer imi ve geri tuşu
 * eskisi gibi çalışır.
 *
 *  - Yazı/arama kutusu: 600 ms bekler; boşsa ya da en az 2 karakterse süzer,
 *    Türkçe/IME bileşimi sürerken beklemez. Enter hemen süzer.
 *  - Sayı kutusu: 600 ms bekler.
 *  - Tarih / ay kutusu: geçerli bir değer oluşunca 700 ms sonra süzer.
 *  - Seçim ve işaret kutusu: hemen süzer (geri tuşu bir önceki süzgece döner).
 *  - Yazarak süzülen sayfada imleç aynı kutuya, aynı yere döner; sayfa
 *    yüklenirken yazılan harfler kaybolmaz.
 *
 * Alan bazında istisna: data-anlik-filtre="hayir" olan alan süzgeci tetiklemez
 * (değeri yine gönderilir).
 */
(function () {
    'use strict';

    var KEY = 'bt_anlik_filtre';
    var TEXT_DELAY = 600;
    var DATE_DELAY = 700;

    function forms() {
        return Array.prototype.slice.call(document.querySelectorAll('form[data-anlik-filtre]'));
    }

    function kindOf(el) {
        if (!el || !el.name || el.disabled) return '';
        if (el.getAttribute('data-anlik-filtre') === 'hayir') return '';
        var tag = el.tagName.toLowerCase();
        if (tag === 'select') return 'select';
        if (tag === 'textarea') return 'text';
        if (tag !== 'input') return '';
        var t = (el.getAttribute('type') || 'text').toLowerCase();
        if (t === 'checkbox' || t === 'radio') return 'select';
        if (t === 'date' || t === 'month' || t === 'week' || t === 'datetime-local' || t === 'time') return 'date';
        if (t === 'number' || t === 'range') return 'number';
        if (t === 'text' || t === 'search' || t === 'tel' || t === 'email') return 'text';
        return '';
    }

    function targetUrl(form) {
        var action = form.getAttribute('action') || window.location.pathname;
        var url = new URL(action, window.location.href);
        // new FormData(form) «formdata» olayını tetikler: tr-upper.js metni
        // normal gönderimdeki gibi büyütür.
        var data = new FormData(form);
        var params = new URLSearchParams();
        data.forEach(function (value, name) {
            if (typeof value !== 'string') return;
            if (name === '_submit_id' || name === 'csrf_token') return;
            params.append(name, value);
        });
        url.search = params.toString();
        return url;
    }

    function saveCaret(el) {
        if (!el || kindOf(el) !== 'text') {
            try { sessionStorage.removeItem(KEY); } catch (e) { /* yok */ }
            return;
        }
        var state = { path: window.location.pathname, name: el.name, value: el.value, start: null, end: null, at: Date.now() };
        try {
            state.start = el.selectionStart;
            state.end = el.selectionEnd;
        } catch (e) { /* bazı türlerde seçim yok */ }
        try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* yok */ }
    }

    var navigating = false;

    function go(form, el, replace) {
        var url = targetUrl(form);
        if (url.href === window.location.href) return;
        navigating = true;
        saveCaret(el);
        form.setAttribute('aria-busy', 'true');
        form.classList.add('is-filtering');
        if (replace) window.location.replace(url.href);
        else window.location.assign(url.href);
    }

    function validDate(el) {
        var v = el.value;
        if (v === '') return true;
        var m = /^(\d{4})/.exec(v);
        if (!m) return false;
        var y = parseInt(m[1], 10);
        return y >= 1900 && y <= 2999;
    }

    function bind(form) {
        if (form.__btAnlik) return;
        form.__btAnlik = true;
        var timer = null;
        var composing = false;

        function schedule(el, delay, replace) {
            clearTimeout(timer);
            timer = setTimeout(function () { go(form, el, replace); }, delay);
        }

        form.addEventListener('compositionstart', function () { composing = true; });
        form.addEventListener('compositionend', function (e) {
            composing = false;
            handleInput(e.target);
        });

        function handleInput(el) {
            var kind = kindOf(el);
            if (!kind || composing) return;
            if (kind === 'text') {
                var len = el.value.trim().length;
                if (len !== 0 && len < 2) { clearTimeout(timer); return; }
                schedule(el, TEXT_DELAY, true);
            } else if (kind === 'number') {
                schedule(el, TEXT_DELAY, true);
            } else if (kind === 'date') {
                if (!validDate(el)) { clearTimeout(timer); return; }
                schedule(el, DATE_DELAY, false);
            }
        }

        form.addEventListener('input', function (e) { handleInput(e.target); });

        form.addEventListener('change', function (e) {
            var el = e.target;
            var kind = kindOf(el);
            if (kind === 'select') {
                clearTimeout(timer);
                go(form, el, false);
            } else if (kind === 'date') {
                if (!validDate(el)) return;
                schedule(el, DATE_DELAY, false);
            }
        });

        form.addEventListener('submit', function (e) {
            // Enter: beklemeden süz (formun kendi gönderimi yerine aynı yol).
            e.preventDefault();
            clearTimeout(timer);
            var el = document.activeElement && form.contains(document.activeElement) ? document.activeElement : null;
            go(form, el, false);
        });
    }

    function restore() {
        var raw;
        try { raw = sessionStorage.getItem(KEY); } catch (e) { return; }
        if (!raw) return;
        try { sessionStorage.removeItem(KEY); } catch (e) { /* yok */ }
        var st;
        try { st = JSON.parse(raw); } catch (e) { return; }
        if (!st || st.path !== window.location.pathname || !st.name) return;
        if (Date.now() - (st.at || 0) > 30000) return;
        var el = null;
        forms().some(function (f) {
            var c = f.elements.namedItem(st.name);
            if (c && c.tagName) { el = c; return true; }
            return false;
        });
        if (!el || kindOf(el) !== 'text') return;
        var typedMore = typeof st.value === 'string' && st.value !== el.value;
        if (typedMore) el.value = st.value;
        try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
        try {
            var end = el.value.length;
            var s = typedMore ? end : (st.start == null ? end : Math.min(st.start, end));
            var t = typedMore ? end : (st.end == null ? end : Math.min(st.end, end));
            el.setSelectionRange(s, t);
        } catch (e) { /* yok */ }
        if (typedMore) {
            // Sayfa yüklenirken yazılan harflerle süzgeci tamamla.
            el.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    // Yükleme sırasında yazılanları kaybetmemek için ayrılırken son değeri yaz.
    window.addEventListener('pagehide', function () {
        if (!navigating) return;
        var el = document.activeElement;
        if (!el || kindOf(el) !== 'text') return;
        var raw;
        try { raw = sessionStorage.getItem(KEY); } catch (e) { return; }
        if (!raw) return;
        try {
            var st = JSON.parse(raw);
            if (st && st.name === el.name) {
                st.value = el.value;
                try { st.start = el.selectionStart; st.end = el.selectionEnd; } catch (e) { /* yok */ }
                sessionStorage.setItem(KEY, JSON.stringify(st));
            }
        } catch (e) { /* yok */ }
    });

    // Geri tuşuyla önbellekten dönülen sayfada meşgul görünümünü kaldır.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        navigating = false;
        forms().forEach(function (f) { f.removeAttribute('aria-busy'); f.classList.remove('is-filtering'); });
    });

    function init() {
        forms().forEach(bind);
        restore();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    window.btAnlikFiltre = { bind: bind, url: targetUrl };
})();
