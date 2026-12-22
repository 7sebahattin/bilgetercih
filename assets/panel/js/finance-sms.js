/**
 * Finans v2 — 5d: SMS hatırlatma ekranı + elle / toplu veli SMS'i
 *
 * - textarea[data-sms-count]: karakter ve tahmini SMS adedi (Türkçe karakterde 155 / 149, değilse 160 / 153)
 * - [data-sms-var]: değişkeni son odaklanan metne ekler
 * - select[data-sms-trigger]: «Vade günü» seçilince gün kutusu gizlenir
 * - [data-copy]: hedef öğenin metnini panoya kopyalar
 * - [data-fin-sms-open]: elle SMS penceresi (#finSmsModal). data-contracts="1,2" ya da data-pick=".debt-pick"
 *   Önce sunucudan önizleme alınır (alıcı sayısı + örnek); «Gönder» yalnız önizlemeden sonra açılır.
 */
(function () {
    'use strict';

    var TR = /[çğıöşüÇĞİÖŞÜ]/;

    function smsParts(text) {
        var n = Array.from(text).length;
        var tr = TR.test(text);
        var single = tr ? 155 : 160, multi = tr ? 149 : 153;
        return { chars: n, parts: n === 0 ? 0 : (n <= single ? 1 : Math.ceil(n / multi)) };
    }

    // ── Karakter sayacı ─────────────────────────────────────────
    var lastText = null;
    function bindCounter(ta) {
        if (ta.dataset.smsBound) return;
        ta.dataset.smsBound = '1';
        var out = document.createElement('div');
        out.className = 'fin-sms-count';
        ta.insertAdjacentElement('afterend', out);
        function upd() {
            var p = smsParts(ta.value);
            out.textContent = p.chars + ' karakter · yaklaşık ' + p.parts + ' SMS (değişkenler dolunca uzayabilir)';
            out.classList.toggle('long', p.parts > 2);
        }
        ta.addEventListener('input', upd);
        ta.addEventListener('focus', function () { lastText = ta; });
        upd();
    }
    document.querySelectorAll('textarea[data-sms-count]').forEach(bindCounter);

    // ── Değişken ekle ───────────────────────────────────────────
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-sms-var]');
        if (!b) return;
        e.preventDefault();
        var ta = lastText && document.body.contains(lastText) ? lastText : document.getElementById('ruleTpl');
        if (!ta) return;
        var v = b.getAttribute('data-sms-var');
        var s = ta.selectionStart != null ? ta.selectionStart : ta.value.length;
        var en = ta.selectionEnd != null ? ta.selectionEnd : s;
        ta.value = ta.value.slice(0, s) + v + ta.value.slice(en);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = s + v.length;
        ta.dispatchEvent(new Event('input'));
    });

    // ── Tetik → gün kutusu ──────────────────────────────────────
    document.querySelectorAll('select[data-sms-trigger]').forEach(function (sel) {
        var wrap = sel.closest('.fin-sms-trigger');
        var days = wrap ? wrap.querySelector('[data-sms-days]') : null;
        if (!days) return;
        function upd() {
            var gun = sel.value === 'gun';
            days.hidden = gun;
            days.required = !gun;
            days.disabled = gun;
        }
        sel.addEventListener('change', upd);
        upd();
    });

    // ── Kopyala ─────────────────────────────────────────────────
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-copy]');
        if (!b) return;
        var t = document.querySelector(b.getAttribute('data-copy'));
        if (!t) return;
        var txt = t.textContent.trim();
        var done = function () { var o = b.textContent; b.textContent = 'Kopyalandı'; setTimeout(function () { b.textContent = o; }, 1500); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(txt).then(done, function () {});
        } else {
            var r = document.createRange(); r.selectNodeContents(t);
            var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r);
            try { document.execCommand('copy'); done(); } catch (err) { /* elle seçili kalır */ }
        }
    });

    // ── Borçlular: tümünü seç ───────────────────────────────────
    var all = document.getElementById('debtPickAll');
    function syncCount() {
        var n = document.querySelectorAll('.debt-pick:checked').length;
        var c = document.getElementById('debtPickCount');
        if (c) c.textContent = n;
        var btn = document.getElementById('debtSmsBtn');
        if (btn) btn.disabled = n === 0;
    }
    if (all) {
        all.addEventListener('change', function () {
            document.querySelectorAll('.debt-pick').forEach(function (c) { c.checked = all.checked; });
            syncCount();
        });
    }
    document.addEventListener('change', function (e) {
        if (e.target.classList && e.target.classList.contains('debt-pick')) syncCount();
    });
    syncCount();

    // ── Elle / toplu SMS penceresi ──────────────────────────────
    var modal = document.getElementById('finSmsModal');
    if (!modal) return;
    var base = modal.getAttribute('data-base') || '';
    var ta = modal.querySelector('#finSmsText');
    var info = modal.querySelector('#finSmsInfo');
    var sendBtn = modal.querySelector('#finSmsSend');
    var prevBtn = modal.querySelector('#finSmsPreview');
    var ids = [];
    var expected = -1;
    var busy = false;

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.content : '';
    }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function post(path, extra) {
        var fd = new FormData();
        fd.append('_csrf_token', csrf());
        ids.forEach(function (id) { fd.append('contract_ids[]', id); });
        fd.append('text', ta.value);
        Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
        return fetch(base + path, {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) {
            return r.json().catch(function () { return { success: false, error: 'Sunucu yanıtı okunamadı (' + r.status + ').' }; });
        });
    }
    function invalidate() {
        expected = -1;
        sendBtn.disabled = true;
    }
    function preview() {
        if (busy) return;
        busy = true;
        invalidate();
        info.innerHTML = '<p class="text-sm text-muted">Hazırlanıyor…</p>';
        post('/panel/finans/sms/hazirla').then(function (d) {
            busy = false;
            if (!d.success) { info.innerHTML = '<div class="alert alert-danger text-sm">' + esc(d.error || 'Hazırlanamadı.') + '</div>'; return; }
            var h = '<p class="text-sm" style="margin-top:0"><strong>' + d.recipients + '</strong> veliye yaklaşık <strong>' + d.sms_parts + '</strong> SMS gidecek.</p>';
            if (d.opted_out && d.opted_out.length) {
                h += '<p class="text-sm text-muted">Ödeme ikazı kapalı olduğu için gönderilmeyecek: ' + esc(d.opted_out.slice(0, 10).join(', ')) + (d.opted_out.length > 10 ? ' ve ' + (d.opted_out.length - 10) + ' öğrenci daha' : '') + '</p>';
            }
            if (d.no_phone && d.no_phone.length) {
                h += '<p class="text-sm text-muted">Öncelikli veli telefonu olmadığı için gönderilmeyecek: ' + esc(d.no_phone.slice(0, 10).join(', ')) + (d.no_phone.length > 10 ? ' ve ' + (d.no_phone.length - 10) + ' öğrenci daha' : '') + '</p>';
            }
            if (d.sample) {
                h += '<div class="text-sm text-muted" style="margin-bottom:.25rem">Örnek (' + esc(d.sample.to) + ' · ' + esc(d.sample.students.join(', ')) + '):</div>'
                   + '<div class="fin-sms-modal-sample">' + esc(d.sample.message) + '</div>';
            }
            if (!d.sms_ready) {
                h += '<div class="alert alert-warning text-sm" style="margin-top:.75rem">SMS servisi kapalı ya da API bilgileri eksik; gönderim yapılamaz.</div>';
            }
            info.innerHTML = h;
            expected = d.recipients;
            sendBtn.disabled = !(d.sms_ready && d.recipients > 0);
        }, function () {
            busy = false;
            info.innerHTML = '<div class="alert alert-danger text-sm">Bağlantı hatası.</div>';
        });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-fin-sms-open]');
        if (!b) return;
        e.preventDefault();
        var pick = b.getAttribute('data-pick');
        ids = pick
            ? Array.prototype.map.call(document.querySelectorAll(pick + ':checked'), function (c) { return c.value; })
            : (b.getAttribute('data-contracts') || '').split(',').filter(Boolean);
        if (!ids.length) return;
        var t = modal.querySelector('#finSmsTitle');
        if (t) t.textContent = ids.length === 1 && !pick ? 'Veliye SMS' : ids.length + ' öğrencinin velisine SMS';
        if (ta.dataset.default) ta.value = ta.dataset.default;
        ta.dispatchEvent(new Event('input'));
        window.btModal.open('finSmsModal');
        preview();
    });
    ta.addEventListener('input', invalidate);
    prevBtn.addEventListener('click', preview);
    sendBtn.addEventListener('click', function () {
        if (expected < 1 || busy) return;
        if (!window.confirm(expected + ' veliye SMS gönderilecek. Onaylıyor musunuz?')) return;
        busy = true;
        sendBtn.disabled = true;
        sendBtn.textContent = 'Gönderiliyor…';
        post('/panel/finans/sms/gonder', { expected: expected }).then(function (d) {
            busy = false;
            sendBtn.textContent = 'Gönder';
            if (!d.success) {
                info.insertAdjacentHTML('afterbegin', '<div class="alert alert-danger text-sm">' + esc(d.error || 'Gönderilemedi.') + '</div>');
                expected = -1;
                return;
            }
            info.innerHTML = '<div class="alert alert-success text-sm">' + esc(d.message) + (d.failed ? ' ' + d.failed + ' numaraya gönderilemedi.' : '') + '</div>';
            expected = -1;
        }, function () {
            busy = false;
            sendBtn.textContent = 'Gönder';
            info.insertAdjacentHTML('afterbegin', '<div class="alert alert-danger text-sm">Bağlantı hatası; SMS gidip gitmediğini SMS kayıtlarından kontrol edin.</div>');
        });
    });
})();
