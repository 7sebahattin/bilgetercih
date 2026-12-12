/**
 * Tutar kutuları (v35): yazarken Türk para biçimi «10.000,00».
 *
 *   <input type="text" inputmode="decimal" data-money>          → 2 kuruş hanesi
 *   <input … data-money="lira">                                → tam lira; çıkışta yuvarlanır, «,00» gösterilir
 *   <input … data-money data-money-neg>                         → eksi değer serbest
 *
 * Yazarken binlik nokta eklenir, imleç yerinde kalır; «.» tuşu (sayısal tuş takımı)
 * kuruş virgülü sayılır. Kutudan çıkınca «10.000,00» olarak tamamlanır.
 * Sunucu her biçimi okur (FinanceV2::parseLira, money_in): 10.000,00 · 10000 · 10000,5.
 * Diğer betikler: btMoney.parse(değer) → sayı, btMoney.format(sayı) → «10.000,00».
 */
(function () {
    'use strict';
    if (window.btMoney) return;

    function parse(v) {
        if (typeof v === 'number') return isFinite(v) ? v : 0;
        var s = String(v == null ? '' : v).replace(/[₺\s]|TL/gi, '');
        if (s === '') return 0;
        var neg = /^-/.test(s);
        s = s.replace(/^-/, '');
        if (/^\d{1,3}(\.\d{3})+(,\d*)?$/.test(s)) {            // 10.000 / 10.000,50
            s = s.replace(/\./g, '').replace(',', '.');
        } else if (/^\d+,\d*$/.test(s)) {                        // 10000,5
            s = s.replace(',', '.');
        } else if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) {      // 10,000.50
            s = s.replace(/,/g, '');
        } else {
            s = s.replace(/[^\d.]/g, '');
        }
        var n = parseFloat(s);
        if (!isFinite(n)) return 0;
        return neg ? -n : n;
    }

    function group(intDigits) {
        return intDigits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function format(n, decimals) {
        n = Number(n);
        if (!isFinite(n)) n = 0;
        var d = decimals === undefined ? 2 : decimals;
        var neg = n < 0;
        var fixed = Math.abs(n).toFixed(d);
        var parts = fixed.split('.');
        return (neg ? '-' : '') + group(parts[0]) + (d > 0 ? ',' + parts[1] : '');
    }

    function isMoney(el) {
        return el && el.nodeType === 1 && el.tagName === 'INPUT' && el.hasAttribute('data-money');
    }

    // Yazarken: rakam + ilk virgül + (izinliyse) baştaki eksi; binlik noktalar yeniden dizilir.
    function reformat(el, typedDot) {
        var v = el.value;
        var caret = el.selectionStart == null ? v.length : el.selectionStart;
        if (typedDot && v.indexOf(',') === -1 && caret > 0 && v.charAt(caret - 1) === '.') {
            v = v.slice(0, caret - 1) + ',' + v.slice(caret);
        }
        var allowNeg = el.hasAttribute('data-money-neg');
        var sig = 0;                                   // imleçten önceki anlamlı karakter sayısı
        var seenComma = false;
        var out = '';
        var neg = false;
        for (var i = 0; i < v.length; i++) {
            var c = v.charAt(i);
            var keep = false;
            if (c >= '0' && c <= '9') keep = true;
            else if (c === ',' && !seenComma) { seenComma = true; keep = true; }
            else if (c === '-' && allowNeg && out === '' && !neg) { neg = true; if (i < caret) sig++; continue; }
            if (keep) { out += c; if (i < caret) sig++; }
        }
        var no = neg ? 1 : 0;                          // eksi işaretinin kapladığı yer
        var ci = out.indexOf(',');
        var intPart = ci === -1 ? out : out.slice(0, ci);
        var decPart = ci === -1 ? '' : out.slice(ci + 1);
        var stripped = intPart.replace(/^0+(?=\d)/, '');
        var z = intPart.length - stripped.length;      // baştaki gereksiz sıfırlar
        sig -= Math.min(z, Math.max(0, sig - no));
        intPart = stripped;
        if (ci !== -1 && intPart === '') { intPart = '0'; if (sig > no) sig++; }
        if (decPart.length > 2) decPart = decPart.slice(0, 2);
        var formatted = (neg ? '-' : '') + group(intPart) + (ci !== -1 ? ',' + decPart : '');
        if (formatted === v && !typedDot) return;
        el.value = formatted;
        var pos = 0, count = 0;
        while (pos < formatted.length && count < sig) {
            var ch = formatted.charAt(pos);
            if (ch !== '.') count++;
            pos++;
        }
        try { el.setSelectionRange(pos, pos); } catch (e) { /* bazı tarayıcılar */ }
    }

    // Çıkışta / ilk açılışta: «10.000,00».
    function finish(el) {
        var raw = String(el.value || '').trim();
        if (raw === '' || raw === '-') { if (raw === '-') el.value = ''; return; }
        var n = parse(raw);
        if (!el.hasAttribute('data-money-neg') && n < 0) n = -n;
        if (el.getAttribute('data-money') === 'lira') n = Math.round(n);
        var f = format(n, 2);
        if (f !== el.value) el.value = f;
    }

    var lastKeyDot = false;
    document.addEventListener('keydown', function (e) {
        if (!isMoney(e.target)) return;
        lastKeyDot = (e.key === '.' || e.key === 'Decimal' || e.code === 'NumpadDecimal');
    }, true);

    document.addEventListener('input', function (e) {
        if (!isMoney(e.target)) return;
        var typedDot = lastKeyDot || (e.data === '.');
        lastKeyDot = false;
        reformat(e.target, typedDot);
    }, true);

    document.addEventListener('blur', function (e) {
        if (isMoney(e.target)) finish(e.target);
    }, true);

    function initAll(root) {
        var list = (root || document).querySelectorAll ? (root || document).querySelectorAll('input[data-money]') : [];
        for (var i = 0; i < list.length; i++) {
            if (document.activeElement !== list[i]) finish(list[i]);
        }
    }

    window.btMoney = { parse: parse, format: format, finish: finish, init: initAll };

    function start() {
        initAll(document);
        if (!window.MutationObserver) return;
        new MutationObserver(function (muts) {
            for (var i = 0; i < muts.length; i++) {
                var added = muts[i].addedNodes;
                for (var j = 0; j < added.length; j++) {
                    var n = added[j];
                    if (n.nodeType !== 1) continue;
                    if (isMoney(n)) { if (document.activeElement !== n) finish(n); }
                    else if (n.querySelector && n.querySelector('input[data-money]')) initAll(n);
                }
            }
        }).observe(document.documentElement, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
