/**
 * Anlık bildirim (Web Push) — cihaz aboneliği (v32)
 * Genel anahtar <meta name="bt-push-key"> ile gelir (Sistem Ayarları'nda bildirimler açıksa).
 * Kullanılan yerler: Bildirimler sayfası ve Sistem Ayarları › Anlık Bildirim kartı.
 *   [data-push-toggle]  → izin ver / kapat düğmesi
 *   [data-push-status]  → durum metni
 */
(function () {
    'use strict';
    var meta = document.querySelector('meta[name="bt-push-key"]');
    var base = (document.querySelector('meta[name="bt-base"]') || {}).content || '';

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.content : '';
    }
    function keyBytes(b64) {
        var pad = '='.repeat((4 - b64.length % 4) % 4);
        var raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
        var out = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
        return out;
    }
    function sameKey(sub, key) {
        try {
            var k = sub.options && sub.options.applicationServerKey;
            if (!k) return true;
            var a = new Uint8Array(k), b = keyBytes(key);
            if (a.length !== b.length) return false;
            for (var i = 0; i < a.length; i++) if (a[i] !== b[i]) return false;
            return true;
        } catch (e) { return true; }
    }
    function post(path, data) {
        return fetch(base + path, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf(), 'X-Requested-With': 'XMLHttpRequest'},
            body: JSON.stringify(data)
        }).then(function (r) { if (!r.ok) throw new Error('Sunucu aboneliği kaydedemedi.'); return r.json(); });
    }

    var api = {
        key: meta ? meta.content : '',
        supported: function () {
            return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
        },
        status: function () {
            if (!api.supported()) return Promise.resolve('unsupported');
            if (!api.key) return Promise.resolve('disabled');
            if (Notification.permission === 'denied') return Promise.resolve('denied');
            return navigator.serviceWorker.getRegistration().then(function (reg) {
                if (!reg) return 'off';
                return reg.pushManager.getSubscription().then(function (s) { return s && sameKey(s, api.key) ? 'on' : 'off'; });
            });
        },
        enable: function () {
            if (!api.supported()) return Promise.reject(new Error('Bu tarayıcı anlık bildirimi desteklemiyor.'));
            if (!api.key) return Promise.reject(new Error('Anlık bildirimler Sistem Ayarları\'nda kapalı.'));
            return Notification.requestPermission().then(function (perm) {
                if (perm !== 'granted') throw new Error('Bildirim izni verilmedi. Tarayıcı ayarlarından izin verebilirsiniz.');
                return navigator.serviceWorker.ready;
            }).then(function (reg) {
                return reg.pushManager.getSubscription().then(function (old) {
                    if (old && !sameKey(old, api.key)) return old.unsubscribe().then(function () { return null; });
                    return old;
                }).then(function (sub) {
                    return sub || reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: keyBytes(api.key)});
                });
            }).then(function (sub) { return post('/panel/push/abone', sub.toJSON()); });
        },
        disable: function () {
            if (!api.supported()) return Promise.resolve();
            return navigator.serviceWorker.getRegistration().then(function (reg) {
                if (!reg) return null;
                return reg.pushManager.getSubscription();
            }).then(function (sub) {
                if (!sub) return null;
                var ep = sub.endpoint;
                return sub.unsubscribe().then(function () { return post('/panel/push/iptal', {endpoint: ep}); });
            });
        }
    };
    window.btPush = api;

    var LABELS = {
        on: 'Bu cihazda bildirimler açık.',
        off: 'Bu cihazda bildirimler kapalı.',
        denied: 'Bu tarayıcıda bildirim izni reddedilmiş; tarayıcının site ayarlarından açabilirsiniz.',
        unsupported: 'Bu tarayıcı anlık bildirimi desteklemiyor (iPhone\'da önce «Ana Ekrana Ekle» ile uygulamayı kurun).',
        disabled: 'Anlık bildirimler kurum tarafından kapalı.'
    };
    function render() {
        var btns = document.querySelectorAll('[data-push-toggle]');
        var stats = document.querySelectorAll('[data-push-status]');
        if (!btns.length && !stats.length) return;
        api.status().then(function (st) {
            stats.forEach(function (el) { el.textContent = LABELS[st] || ''; });
            btns.forEach(function (b) {
                b.hidden = (st === 'unsupported' || st === 'disabled' || st === 'denied');
                b.dataset.state = st;
                b.textContent = st === 'on' ? 'Bu cihazda bildirimleri kapat' : 'Bu cihazda bildirimlere izin ver';
            });
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-push-toggle]');
        if (!b) return;
        e.preventDefault();
        b.disabled = true;
        var p = b.dataset.state === 'on' ? api.disable() : api.enable();
        p.then(render).catch(function (err) {
            if (typeof window.showToast === 'function') window.showToast(err.message || 'İşlem yapılamadı.', 'error'); else alert(err.message || 'İşlem yapılamadı.');
        }).then(function () { b.disabled = false; });
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render); else render();
})();
