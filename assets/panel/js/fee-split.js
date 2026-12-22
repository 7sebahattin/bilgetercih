/**
 * Ücret kalemleri (v116): Yaz Kursu + Kış Kursu + Yayın Ücreti = Toplam.
 *   - Toplam yazılırsa fark Kış Kursu'na yansır (Yaz ve Yayın sabit).
 *   - Toplam henüz yazılmadıysa kalemler yazıldıkça Toplam = kalemlerin toplamı.
 *   - Kış Kursu elle yazılırsa Toplam yeniden hesaplanır.
 * Sunucu aynı kuralı GradeFees::split ile denetler. Kullanım: form[data-fee-split] içinde input[data-fee].
 */
(function (root) {
    'use strict';

    /**
     * @param v       {yaz, kis, yayin, total} sayılar (boş = null)
     * @param changed değişen alan
     * @param fixed   toplam elle yazıldı / kayıtlı
     * @return {yaz, kis, yayin, total, fixed, error}
     */
    function calc(v, changed, fixed) {
        var out = { yaz: v.yaz, kis: v.kis, yayin: v.yayin, total: v.total, fixed: fixed, error: false };
        if (changed === 'total') out.fixed = v.total !== null;
        if (changed === 'kis') out.fixed = false;
        if (out.fixed) {
            if (out.total === null) { out.kis = null; return out; }
            var rest = out.total - (v.yaz || 0) - (v.yayin || 0);
            out.error = rest < 0;
            out.kis = rest < 0 ? null : rest;
        } else {
            out.total = (v.yaz === null && v.kis === null && v.yayin === null)
                ? null : (v.yaz || 0) + (v.kis || 0) + (v.yayin || 0);
        }
        return out;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { calc: calc };
        return;
    }

    function init(form) {
        var f = {};
        ['yaz', 'kis', 'yayin', 'total'].forEach(function (k) { f[k] = form.querySelector('[data-fee="' + k + '"]'); });
        if (!f.total || !f.yaz || !f.kis || !f.yayin) return;
        var warn = form.querySelector('[data-fee-warn]');
        var submit = form.querySelector('button[type="submit"]');
        var reason = form.querySelector('[data-fee-reason]');
        var oldTotal = form.getAttribute('data-old-total');
        var fixed = form.getAttribute('data-fixed') === '1';

        function read(el) {
            return String(el.value).trim() === '' ? null : Math.round(root.btMoney.parse(el.value));
        }
        function apply(changed) {
            var v = { yaz: read(f.yaz), kis: read(f.kis), yayin: read(f.yayin), total: read(f.total) };
            var r = calc(v, changed, fixed);
            fixed = r.fixed;
            ['kis', 'total'].forEach(function (k) {
                if (k !== changed) f[k].value = r[k] === null ? '' : root.btMoney.format(r[k]);
            });
            if (warn) warn.hidden = !r.error;
            if (submit) submit.disabled = r.error;
            if (reason && oldTotal !== null) reason.required = read(f.total) !== Number(oldTotal);
        }
        form.addEventListener('input', function (e) {
            var k = e.target.getAttribute && e.target.getAttribute('data-fee');
            if (k && root.btMoney) apply(k);
        });
    }

    function start() { document.querySelectorAll('form[data-fee-split]').forEach(init); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})(typeof window !== 'undefined' ? window : this);
