/* v110: «Kurum Şubesi» kutusunda yalnız formda seçili dönemin şubeleri kalır.
   <select data-sube-donem="term_id" data-varsayilan-donem="3"> → seçenekler data-donem taşır (0 = her dönemde görünür).
   data-sube-donem boşsa dönem kutusu aranmaz, varsayılan dönem kullanılır. Betik çalışmazsa bütün şubeler
   dönem adıyla listelenir; sunucu dönemi tutmayan şubeyi yine reddeder. */
(function () {
    'use strict';
    function init(sel) {
        if (sel.dataset.subeHazir) return;
        sel.dataset.subeHazir = '1';
        var all  = Array.prototype.slice.call(sel.options);
        var own  = sel.value; // kayıtlı şube: dönemi farklı olsa da (dönem adıyla) görünür
        var term = sel.dataset.subeDonem && sel.form ? sel.form.elements[sel.dataset.subeDonem] : null;
        function paint() {
            var t = (term && term.value !== '0' && term.value) || sel.dataset.varsayilanDonem || '0';
            var keep = sel.value;
            sel.textContent = '';
            all.forEach(function (o) {
                var d = o.dataset.donem || '0';
                var same = d === '0' || t === '0' || d === t;
                if (!same && o.value !== own) return;
                if (o.dataset.ad) o.textContent = o.dataset.ad + (same ? '' : ' (' + o.dataset.donemAdi + ')');
                sel.appendChild(o);
            });
            sel.value = keep;
            if (sel.selectedIndex < 0) sel.value = '0';
        }
        if (term) term.addEventListener('change', paint);
        paint();
    }
    document.querySelectorAll('select[data-sube-donem]').forEach(init);
})();
