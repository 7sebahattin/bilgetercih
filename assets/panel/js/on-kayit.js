/**
 * Ön Kayıt ekranı: satır tıklaması, onaylı formlar, görüşme durumu ve «Link Paylaş» penceresi.
 */
(function () {
    'use strict';

    var cfgEl = document.getElementById('okConfig');
    if (!cfgEl) return;
    var cfg = JSON.parse(cfgEl.textContent || '{}');
    var BASE = cfg.base || '';

    // ── Satır: tıkla / Enter / Boşluk ───────────────────────────
    Array.prototype.forEach.call(document.querySelectorAll('tr.ok-row[data-href]'), function (tr) {
        tr.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select, textarea, label')) return;
            var sel = window.getSelection && window.getSelection().toString();
            if (sel) return;
            window.location.href = tr.dataset.href;
        });
        tr.addEventListener('keydown', function (e) {
            if (e.target !== tr || (e.key !== 'Enter' && e.key !== ' ')) return;
            e.preventDefault();
            window.location.href = tr.dataset.href;
        });
    });

    // ── Onaylı POST formları (sil, link iptali) ─────────────────
    Array.prototype.forEach.call(document.querySelectorAll('form[data-onay]'), function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm(f.dataset.onay)) e.preventDefault();
        });
    });

    // ── Olumsuz nedeni yalnız «Olumsuz» iken ────────────────────
    var statusSel = document.getElementById('okFDurum');
    var lostWrap = document.getElementById('okLostWrap');
    if (statusSel && lostWrap) {
        var syncLost = function () { lostWrap.hidden = statusSel.value !== 'olumsuz'; };
        statusSel.addEventListener('change', syncLost);
        syncLost();
    }

    // ── Link Paylaş ─────────────────────────────────────────────
    var modal = document.getElementById('okShareModal');
    var opener = document.getElementById('okShareOpen');
    if (!modal || !opener) return;

    var q = function (s) { return modal.querySelector(s); };
    var linkIn = q('#okLink');
    var phoneIn = q('#okPhone');
    var msgIn = q('#okMsg');
    var sendBtn = q('[data-ok-send]');
    var copyBtn = q('[data-ok-copy]');
    var newBtn = q('[data-ok-new]');
    var retryBtn = q('[data-ok-retry]');
    var statusEl = q('[data-ok-status]');
    var expiresEl = q('[data-ok-expires]');
    var copyLabel = copyBtn.textContent;

    var state = null;      // { id, url, template, hours }
    var dirty = false;     // mesaj elle düzenlendi mi
    var shared = false;    // liste yenilensin mi
    var run = 0;           // pencere kapanınca eski yanıtlar yok sayılır
    var copyTimer = null;

    var isMobile = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '')
        || (navigator.maxTouchPoints > 1 && /Macintosh/i.test(navigator.userAgent || ''));

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.content : '';
    }

    function post(path, data, keepalive) {
        var body = new FormData();
        body.append('_csrf_token', csrf());
        Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
        return fetch(BASE + '/panel/on-kayit' + path, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            keepalive: !!keepalive,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (res) {
            return res.json().catch(function () { return null; }).then(function (json) {
                if (res.ok && json && json.success) return json;
                var msg = json && (json.error || (json.errors && (json.errors.general || json.errors[Object.keys(json.errors)[0]])));
                if (res.status === 419) msg = 'Oturum süresi doldu. Sayfayı yenileyip tekrar deneyin.';
                else if (res.status === 423) msg = 'Panel kilitli. PIN ile açıp tekrar deneyin.';
                throw new Error(msg || 'İşlem yapılamadı. Tekrar deneyin.');
            });
        }, function () {
            throw new Error('Sunucuya bağlanılamadı. İnternet bağlantınızı kontrol edin.');
        });
    }

    function hours() {
        var r = q('input[name="ok_saat"]:checked');
        return r ? r.value : '72';
    }

    function view(name, error) {
        q('[data-ok-loading]').hidden = name !== 'loading';
        q('[data-ok-ready]').hidden = name !== 'ready';
        var err = q('[data-ok-error]');
        err.hidden = !error;
        err.textContent = error || '';
        newBtn.hidden = name !== 'ready';
        retryBtn.hidden = name !== 'error';
        sendBtn.hidden = name === 'error';
        updateSend();
    }

    function phone() {
        var v = phoneIn.value;
        var n = window.btPhone ? window.btPhone.normalize(v) : v.replace(/\D/g, '').replace(/^(90|0)(?=5)/, '');
        return /^5\d{9}$/.test(n || '') ? n : '';
    }

    function updateSend() {
        sendBtn.disabled = !(state && phone() && !q('[data-ok-ready]').hidden);
    }

    function fill(template) {
        return String(template || '').split('{link}').join(state.url);
    }

    function setExpires(text) {
        expiresEl.textContent = text ? 'Son geçerlilik: ' + text : '';
    }

    function create() {
        var my = ++run;
        var oldUrl = state ? state.url : '';
        state = null;
        linkIn.value = '';
        statusEl.textContent = '';
        view('loading');
        post('/link', { saat: hours() }).then(function (j) {
            if (my !== run) return;
            state = { id: j.id, url: j.url, template: j.message, hours: hours() };
            linkIn.value = j.url;
            if (dirty && oldUrl) msgIn.value = msgIn.value.split(oldUrl).join(j.url);
            else msgIn.value = fill(j.message);
            setExpires(j.expires_text);
            view('ready');
            copyBtn.focus();
        }).catch(function (e) {
            if (my !== run) return;
            view('error', e.message);
        });
    }

    function open() {
        dirty = false;
        shared = false;
        state = null;
        phoneIn.value = '';
        msgIn.value = '';
        var def = q('input[name="ok_saat"][value="72"]');
        if (def) def.checked = true;
        window.btModal.open('okShareModal');
        create();
    }

    function close() {
        run++;
        window.btModal.close('okShareModal');
        state = null;
        linkIn.value = '';
        msgIn.value = '';
        phoneIn.value = '';
        setExpires('');
        if (shared) window.location.href = cfg.listUrl || window.location.href;
        else opener.focus();
    }

    function record(type, number) {
        var data = { tur: type };
        if (number) data.phone = number;
        shared = true;
        post('/link/' + encodeURIComponent(state.id) + '/paylasildi', data, true).catch(function () {
            statusEl.textContent = 'Link paylaşıldı ama kayda işlenemedi.';
        });
    }

    function legacyCopy() {
        linkIn.focus();
        linkIn.select();
        linkIn.setSelectionRange(0, linkIn.value.length);
        try { return document.execCommand('copy'); } catch (e) { return false; }
    }

    function copied(ok) {
        if (!ok) {
            statusEl.textContent = 'Kopyalanamadı. Linki seçip elle kopyalayın.';
            return;
        }
        copyBtn.textContent = 'Kopyalandı ✓';
        statusEl.textContent = 'Link panoya kopyalandı.';
        clearTimeout(copyTimer);
        copyTimer = setTimeout(function () { copyBtn.textContent = copyLabel; }, 2500);
        record('kopyala', phone());
    }

    opener.addEventListener('click', open);
    Array.prototype.forEach.call(modal.querySelectorAll('[data-ok-share-close]'), function (b) {
        b.addEventListener('click', close);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('open')) close();
    });
    retryBtn.addEventListener('click', create);
    newBtn.addEventListener('click', create);

    copyBtn.addEventListener('click', function () {
        if (!state) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(state.url).then(function () { copied(true); }, function () { copied(legacyCopy()); });
        } else {
            copied(legacyCopy());
        }
    });

    Array.prototype.forEach.call(modal.querySelectorAll('input[name="ok_saat"]'), function (r) {
        r.addEventListener('change', function () {
            if (!state) return;
            var my = run;
            var link = state;
            post('/link/' + encodeURIComponent(link.id) + '/sure', { saat: hours() }).then(function (j) {
                if (my !== run) return;
                link.hours = hours();
                if (j.message) link.template = j.message;
                setExpires(j.expires_text);
                if (!dirty) msgIn.value = fill(link.template);
                statusEl.textContent = dirty ? 'Süre güncellendi. Düzenlediğiniz mesaj değiştirilmedi.' : 'Süre güncellendi.';
            }).catch(function (e) {
                if (my !== run) return;
                var old = q('input[name="ok_saat"][value="' + link.hours + '"]');
                if (old) old.checked = true;
                statusEl.textContent = e.message;
            });
        });
    });

    phoneIn.addEventListener('input', updateSend);
    phoneIn.addEventListener('change', updateSend);
    phoneIn.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); if (!sendBtn.disabled) sendBtn.click(); }
    });
    msgIn.addEventListener('input', function () { dirty = true; });

    sendBtn.addEventListener('click', function () {
        var number = phone();
        if (!state || !number) return;
        var text = msgIn.value.trim();
        if (text.indexOf(state.url) === -1) text = (text ? text + '\n' : '') + state.url;
        var target = isMobile
            ? 'https://wa.me/90' + number + '?text=' + encodeURIComponent(text)
            : 'https://web.whatsapp.com/send?phone=90' + number + '&text=' + encodeURIComponent(text);
        // Tıklama anında açılır (açılır pencere engellenmesin); bilgisayarda aynı WhatsApp sekmesi
        var w = window.open(target, isMobile ? '_blank' : 'btWhatsApp');
        if (w) { try { w.opener = null; } catch (e) { /* yoksay */ } }
        else if (isMobile) { window.location.href = target; }
        else {
            statusEl.textContent = 'Tarayıcı yeni sekmeyi engelledi. Açılır pencereye izin verip tekrar deneyin.';
            return;
        }
        statusEl.textContent = 'WhatsApp açıldı; mesajı oradan gönderin.';
        record('whatsapp', number);
    });
})();
