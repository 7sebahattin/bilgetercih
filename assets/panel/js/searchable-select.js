/**
 * Yazarak aranan seçim kutusu (v84)
 *
 * <select data-aranabilir> yerine yazılabilir bir kutu + süzülen liste gösterir.
 * Asıl <select> sayfada gizli kalır: form değeri ve `change` olayı aynen çalışır.
 * Yalnız listedeki bir satır seçilebilir; serbest yazılan metin gönderilmez.
 * Arama Türkçe harf duyarsızdır («seyma» = «ŞEYMA») ve her kelime ayrı aranır.
 */
(function () {
    'use strict';
    if (window.btSearchSelect) return;

    var MAP = { 'ı': 'i', 'î': 'i', 'ş': 's', 'ğ': 'g', 'ü': 'u', 'û': 'u', 'ö': 'o', 'ç': 'c', 'â': 'a' };

    function fold(s) {
        return String(s || '').replace(/İ/g, 'i').replace(/I/g, 'ı').toLocaleLowerCase('tr-TR')
            .replace(/[ıîşğüûöçâ]/g, function (c) { return MAP[c]; })
            .replace(/[^a-z0-9]+/g, ' ').trim();
    }

    function attach(select, no) {
        if (select._btAra) return;
        select._btAra = true;

        var items = [];
        Array.prototype.forEach.call(select.options, function (o) {
            var text = o.textContent.replace(/\s+/g, ' ').trim();
            if (o.value !== '') items.push({ value: o.value, text: text, key: fold(text) });
        });
        var placeholder = select.options.length && select.options[0].value === ''
            ? select.options[0].textContent.trim() : '';

        var wrap = document.createElement('div');
        wrap.className = 'bt-ara-sec';
        var input = document.createElement('input');
        input.type = 'text';
        input.className = select.className;
        input.id = (select.id || 'btAraSec' + no) + 'Ara';
        input.placeholder = placeholder;
        input.required = select.required;
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('data-buyuk-harf', 'hayir');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        var list = document.createElement('div');
        list.className = 'bt-ara-sec-list';
        list.id = input.id + 'Liste';
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        input.setAttribute('aria-controls', list.id);

        // Gizli zorunlu <select> form gönderimini sessizce engeller; zorunluluk yazı kutusuna geçer
        select.required = false;
        select.hidden = true;
        select.tabIndex = -1;
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(input);
        wrap.appendChild(list);
        wrap.appendChild(select);
        if (select.id) {
            var label = document.querySelector('label[for="' + select.id + '"]');
            if (label) label.htmlFor = input.id;
        }

        var shown = [];
        var active = -1;

        function selected() {
            for (var i = 0; i < items.length; i++) {
                if (items[i].value === select.value) return items[i];
            }
            return null;
        }

        function validate() {
            input.setCustomValidity(input.required && !selected() ? 'Listeden bir seçim yapın.' : '');
        }

        function sync() {
            var it = selected();
            input.value = it ? it.text : '';
            validate();
        }

        function setActive(i) {
            if (!shown.length) return;
            active = (i + shown.length) % shown.length;
            Array.prototype.forEach.call(list.children, function (el, idx) {
                el.classList.toggle('active', idx === active);
            });
            input.setAttribute('aria-activedescendant', list.children[active].id);
            list.children[active].scrollIntoView({ block: 'nearest' });
        }

        function render(query) {
            var tokens = fold(query).split(' ').filter(Boolean);
            shown = items.filter(function (it) {
                return tokens.every(function (t) { return it.key.indexOf(t) !== -1; });
            });
            list.textContent = '';
            shown.forEach(function (it, idx) {
                var row = document.createElement('div');
                row.className = 'bt-ara-sec-row' + (it.value === select.value ? ' selected' : '');
                row.id = list.id + idx;
                row.setAttribute('role', 'option');
                row.setAttribute('data-idx', idx);
                row.textContent = it.text;
                list.appendChild(row);
            });
            if (!shown.length) {
                var empty = document.createElement('div');
                empty.className = 'bt-ara-sec-empty';
                empty.textContent = 'Eşleşen kayıt yok';
                list.appendChild(empty);
            }
            active = -1;
            input.removeAttribute('aria-activedescendant');
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            if (shown.length) {
                var cur = shown.indexOf(selected());
                setActive(tokens.length || cur < 0 ? 0 : cur);
            }
        }

        function close() {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }

        function setValue(value) {
            var changed = select.value !== value;
            select.value = value;
            sync();
            if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function choose(idx) {
            if (!shown[idx]) return;
            setValue(shown[idx].value);
            close();
        }

        input.addEventListener('focus', function () { input.select(); render(''); });
        input.addEventListener('click', function () { if (list.hidden) render(''); });
        input.addEventListener('input', function () {
            // Yazı değiştiyse eski seçim geçersizdir: yanlış öğrenciye kayıt açılmasın
            if (select.value !== '') {
                select.value = '';
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            validate();
            render(input.value);
        });
        input.addEventListener('blur', function () { close(); sync(); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (list.hidden) render('');
                else setActive(active + (e.key === 'ArrowDown' ? 1 : -1));
            } else if (e.key === 'Enter' && !list.hidden) {
                e.preventDefault();
                choose(active);
            } else if (e.key === 'Escape' && !list.hidden) {
                e.preventDefault();
                close();
                sync();
            }
        });
        // Listeye tıklarken / kaydırırken kutu odağı kaybetmesin
        list.addEventListener('mousedown', function (e) { e.preventDefault(); });
        list.addEventListener('click', function (e) {
            var row = e.target.closest('.bt-ara-sec-row');
            if (row) choose(parseInt(row.getAttribute('data-idx'), 10));
        });
        if (select.form) select.form.addEventListener('reset', function () { setTimeout(sync, 0); });

        sync();
    }

    function scan(root) {
        (root || document).querySelectorAll('select[data-aranabilir]').forEach(attach);
    }

    window.btSearchSelect = { fold: fold, scan: scan };
    scan();
})();
