/**
 * İl → İlçe bağlı seçim (v44) — core/IlIlce.php
 *
 * <select data-il-sec data-ilce-hedef="ilceSelectId"> değişince hedef ilçe listesi
 * yeniden kurulur. Veri: <script type="application/json" id="btIlIlceData"> (IlIlce::jsonMap).
 * Liste sabittir; yeni il/ilçe eklenemez. Listede olmayan eski değer «(listede yok)»
 * seçeneği olarak yalnız il değişmedikçe korunur.
 */
(function () {
    'use strict';
    if (window.btIlIlce) return;
    var data = null;

    function getData() {
        if (data) return data;
        var el = document.getElementById('btIlIlceData');
        try { data = el ? JSON.parse(el.textContent || '{}') : {}; } catch (e) { data = {}; }
        return data;
    }

    function fill(ilSel) {
        var target = document.getElementById(ilSel.getAttribute('data-ilce-hedef') || '');
        if (!target) return;
        var list = getData()[ilSel.value] || [];
        var keep = target.value;
        target.innerHTML = '';
        var first = document.createElement('option');
        first.value = '';
        first.textContent = ilSel.value ? '— İlçe seçiniz —' : '— Önce il seçiniz —';
        target.appendChild(first);
        list.forEach(function (pair) {
            var o = document.createElement('option');
            o.value = pair[0];
            o.textContent = pair[1];
            if (pair[0] === keep) o.selected = true;
            target.appendChild(o);
        });
        target.disabled = !ilSel.value;
    }

    function init(root) {
        (root || document).querySelectorAll('select[data-il-sec]').forEach(function (sel) {
            if (sel._btIl) return;
            sel._btIl = true;
            sel.addEventListener('change', function () { fill(sel); });
        });
    }

    window.btIlIlce = { init: init, fill: fill };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { init(); });
    } else {
        init();
    }
})();
