/**
 * Günlük yedek indirme penceresi (v67)
 * - Bugünkü şifreli ana yedeği sunucudan ister (yoksa sunucu şimdi alır; başka yedek sürüyorsa 5 sn'de bir sorar)
 * - «Klasöre kaydet»: Chrome/Edge File System Access ile bir kez seçilen klasöre (D:\BilgeTercihYedek) ay klasörü
 *   (YYYY-AA) içine yazar; klasör tutamacı IndexedDB'de saklanır, izin her tıklamada yeniden istenir.
 * - «Bilgisayara indir»: normal indirme (İndirilenler klasörü).
 * - İnen dosyanın SHA-256 özeti sunucuya gönderilir; tutarsa «indirildi» kaydı düşer ve pencere kalkar.
 * Yedek şifresi bu betikte hiç yoktur.
 */
(function () {
    'use strict';
    var ov = document.getElementById('dbbOverlay');
    if (!ov) return;
    var base = ov.getAttribute('data-base') || '';
    var html = document.documentElement;

    function q(sel) { return ov.querySelector(sel); }
    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.content : '';
    }
    function show() { ov.hidden = false; html.classList.add('dbb-open'); }
    function hide() { ov.hidden = true; html.classList.remove('dbb-open'); }

    // Kurulum hatırlatması (yalnız Süper Admin): engellemez, oturumda bir kez
    if (ov.getAttribute('data-setup') === '1') {
        try { if (sessionStorage.getItem('bt_dbb_setup_later') === '1') return; } catch (e) {}
        show();
        var later = q('[data-dbb-later]');
        if (later) later.addEventListener('click', function () {
            try { sessionStorage.setItem('bt_dbb_setup_later', '1'); } catch (e) {}
            hide();
        });
        return;
    }

    var btnSave = q('[data-dbb-save]');
    var btnDown = q('[data-dbb-download]');
    var btnRetry = q('[data-dbb-retry]');
    var btnClose = q('[data-dbb-close]');
    var btnPost = q('[data-dbb-postpone]');
    var btnChange = q('[data-dbb-change]');
    var msg = q('[data-dbb-msg]');
    var fileBox = q('[data-dbb-file]');
    var fileText = q('[data-dbb-file-text]');
    var folderBox = q('[data-dbb-folder]');
    var folderName = q('[data-dbb-folder-name]');
    var folderSub = q('[data-dbb-folder-sub]');
    var firstNote = q('[data-dbb-first]');
    var left = parseInt(ov.getAttribute('data-left') || '0', 10) || 0;
    var fsa = typeof window.showDirectoryPicker === 'function' && window.isSecureContext;
    var info = null;
    var busy = false;
    var dirHandle = null;

    if (ov.getAttribute('data-failed') === '1') q('[data-dbb-failed]').hidden = false;
    if (!fsa) { btnSave.hidden = true; btnDown.classList.replace('btn-secondary', 'btn-primary'); }

    function say(text, kind) {
        msg.textContent = text || '';
        msg.className = 'dbb-msg' + (kind ? ' dbb-msg-' + kind : '');
    }
    function setBusy(on) {
        busy = on;
        btnSave.disabled = on || !info;
        btnDown.disabled = on || !info;
        btnPost.disabled = on;
    }
    function renderPostpone() {
        if (left > 0) {
            btnPost.hidden = false;
            btnPost.textContent = '30 dakika ertele (' + left + ' hakkınız var)';
        } else {
            btnPost.hidden = true;
        }
    }
    renderPostpone();

    function post(url, data) {
        var fd = new FormData();
        fd.append('_csrf_token', csrf());
        if (data) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(base + url, {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        });
    }
    function readJson(r) {
        return r.json().catch(function () { return {}; }).then(function (j) { j._status = r.status; return j; });
    }

    // ── IndexedDB: seçilen klasörün tutamacı ──────────────────────
    function idb() {
        return new Promise(function (res, rej) {
            if (!window.indexedDB) { rej(new Error('idb')); return; }
            var r = indexedDB.open('bt-yedek', 1);
            r.onupgradeneeded = function () { r.result.createObjectStore('h'); };
            r.onsuccess = function () { res(r.result); };
            r.onerror = function () { rej(r.error); };
        });
    }
    function idbGet(key) {
        return idb().then(function (db) {
            return new Promise(function (res) {
                var t = db.transaction('h', 'readonly').objectStore('h').get(key);
                t.onsuccess = function () { res(t.result || null); };
                t.onerror = function () { res(null); };
            });
        }).catch(function () { return null; });
    }
    function idbSet(key, val) {
        return idb().then(function (db) {
            return new Promise(function (res) {
                var tx = db.transaction('h', 'readwrite');
                tx.objectStore('h').put(val, key);
                tx.oncomplete = function () { res(true); };
                tx.onerror = function () { res(false); };
            });
        }).catch(function () { return false; });
    }

    function showFolder() {
        if (!fsa) return;
        if (dirHandle) {
            folderBox.hidden = false;
            firstNote.hidden = true;
            folderName.textContent = dirHandle.name;
            folderSub.textContent = info ? ' › ' + info.month : '';
            btnSave.textContent = 'Klasöre kaydet';
        } else {
            folderBox.hidden = true;
            firstNote.hidden = false;
            btnSave.textContent = 'Klasör seç ve kaydet';
        }
    }

    if (fsa) {
        idbGet('dir').then(function (h) { dirHandle = h; showFolder(); });
    }

    // ── SHA-256 (crypto.subtle yoksa küçük yedek uygulama) ─────────
    function hex(buf) {
        var a = new Uint8Array(buf), s = '';
        for (var i = 0; i < a.length; i++) s += (a[i] < 16 ? '0' : '') + a[i].toString(16);
        return s;
    }
    function sha256Fallback(bytes) {
        var K = [0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
            0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
            0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
            0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
            0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
            0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
            0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
            0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2];
        var H = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19];
        var len = bytes.length, total = ((len + 9 + 63) >> 6) << 6;
        var m = new Uint8Array(total);
        m.set(bytes); m[len] = 0x80;
        var bits = len * 8, dv = new DataView(m.buffer);
        dv.setUint32(total - 4, bits >>> 0); dv.setUint32(total - 8, Math.floor(bits / 4294967296));
        var w = new Uint32Array(64);
        for (var off = 0; off < total; off += 64) {
            for (var i = 0; i < 16; i++) w[i] = dv.getUint32(off + i * 4);
            for (i = 16; i < 64; i++) {
                var x = w[i - 15], y = w[i - 2];
                var s0 = ((x >>> 7) | (x << 25)) ^ ((x >>> 18) | (x << 14)) ^ (x >>> 3);
                var s1 = ((y >>> 17) | (y << 15)) ^ ((y >>> 19) | (y << 13)) ^ (y >>> 10);
                w[i] = (w[i - 16] + s0 + w[i - 7] + s1) | 0;
            }
            var a = H[0], b = H[1], c = H[2], d = H[3], e = H[4], f = H[5], g = H[6], h = H[7];
            for (i = 0; i < 64; i++) {
                var S1 = ((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7));
                var t1 = (h + S1 + ((e & f) ^ (~e & g)) + K[i] + w[i]) | 0;
                var S0 = ((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10));
                var t2 = (S0 + ((a & b) ^ (a & c) ^ (b & c))) | 0;
                h = g; g = f; f = e; e = (d + t1) | 0; d = c; c = b; b = a; a = (t1 + t2) | 0;
            }
            H[0] = (H[0] + a) | 0; H[1] = (H[1] + b) | 0; H[2] = (H[2] + c) | 0; H[3] = (H[3] + d) | 0;
            H[4] = (H[4] + e) | 0; H[5] = (H[5] + f) | 0; H[6] = (H[6] + g) | 0; H[7] = (H[7] + h) | 0;
        }
        var out = new Uint8Array(32), odv = new DataView(out.buffer);
        for (i = 0; i < 8; i++) odv.setUint32(i * 4, H[i] >>> 0);
        return hex(out.buffer);
    }
    function sha256(buf) {
        if (window.crypto && crypto.subtle && crypto.subtle.digest) {
            return crypto.subtle.digest('SHA-256', buf).then(hex);
        }
        return Promise.resolve(sha256Fallback(new Uint8Array(buf)));
    }

    // ── 1. Yedeği hazırla ─────────────────────────────────────────
    var tries = 0;
    function prepare() {
        btnRetry.hidden = true;
        fileBox.classList.add('is-loading');
        fileText.textContent = 'Yedek hazırlanıyor…';
        say('');
        post('/panel/yedek/pencere/hazirla').then(readJson).then(function (j) {
            if (j._status === 202 && j.busy && tries < 120) {
                tries++;
                fileText.textContent = 'Yedek alınıyor, birkaç saniye sürebilir…';
                setTimeout(prepare, 5000);
                return;
            }
            if (j._status === 423) { setTimeout(prepare, 10000); return; } // PIN kilidi açılınca devam
            if (!j.success || !j.file) {
                fileBox.classList.remove('is-loading');
                fileText.textContent = 'Yedek hazırlanamadı.';
                say(j.error || 'Sunucuya ulaşılamadı.', 'err');
                btnRetry.hidden = false;
                return;
            }
            info = j.file;
            fileBox.classList.remove('is-loading');
            fileText.textContent = info.name + ' · ' + info.size + ' · ' + info.created;
            showFolder();
            setBusy(false);
        }).catch(function () {
            fileBox.classList.remove('is-loading');
            fileText.textContent = 'Yedek hazırlanamadı.';
            say('Bağlantı kesildi. İnternet bağlantınızı denetleyip tekrar deneyin.', 'err');
            btnRetry.hidden = false;
        });
    }
    btnRetry.addEventListener('click', function () { tries = 0; prepare(); });

    // ── 2. Dosyayı al, doğrula, kaydet ────────────────────────────
    function fetchFile() {
        return post('/panel/yedek/pencere/' + info.id + '/dosya').then(function (r) {
            if (!r.ok) {
                return readJson(r).then(function (j) { throw new Error(j.error || 'Dosya alınamadı.'); });
            }
            return r.arrayBuffer();
        }).then(function (buf) {
            if (buf.byteLength !== info.bytes) throw new Error('Dosya yarım indi. Tekrar deneyin.');
            return sha256(buf).then(function (h) {
                if (h !== info.sha256) throw new Error('İnen dosya sunucudakiyle aynı değil. Tekrar deneyin.');
                return { buf: buf, sha: h };
            });
        });
    }
    function confirmDone(sha, method, where) {
        return post('/panel/yedek/pencere/' + info.id + '/tamam', { sha256: sha, method: method })
            .then(readJson).then(function (j) {
                if (!j.success) throw new Error(j.error || 'Kayıt doğrulanamadı.');
                btnSave.hidden = true; btnDown.hidden = true; btnPost.hidden = true; btnRetry.hidden = true;
                if (btnChange) btnChange.hidden = true;
                firstNote.hidden = true;
                btnClose.hidden = false;
                say('Yedek kaydedildi: ' + where, 'ok');
                btnClose.focus();
            });
    }

    function writeToDir(dir, buf) {
        return dir.getDirectoryHandle(info.month, { create: true }).then(function (sub) {
            return sub.getFileHandle(info.name, { create: true });
        }).then(function (fh) {
            return fh.createWritable().then(function (wr) {
                return wr.write(new Blob([buf], { type: 'application/zip' })).then(function () { return wr.close(); });
            });
        });
    }
    function ensurePermission(dir) {
        var opt = { mode: 'readwrite' };
        if (!dir.queryPermission) return Promise.resolve(true);
        return dir.queryPermission(opt).then(function (p) {
            if (p === 'granted') return true;
            return dir.requestPermission(opt).then(function (p2) { return p2 === 'granted'; });
        });
    }
    function pickDir() {
        return window.showDirectoryPicker({ id: 'bilgetercih-yedek', mode: 'readwrite', startIn: 'documents' })
            .then(function (h) { dirHandle = h; return idbSet('dir', h).then(function () { showFolder(); return h; }); });
    }

    btnSave.addEventListener('click', function () {
        if (busy || !info) return;
        setBusy(true);
        say('Klasör izni bekleniyor…');
        // İzin/seçim penceresi kullanıcı tıklamasıyla hemen açılmalı: önce klasör, sonra indirme
        var dirP = dirHandle
            ? ensurePermission(dirHandle).then(function (ok) { if (!ok) throw new Error('perm'); return dirHandle; })
            : pickDir();
        dirP.then(function (dir) {
            if (dir.name !== ov.getAttribute('data-folder')) {
                say('Seçilen klasör: ' + dir.name + '. Yedek dosyası indiriliyor…');
            } else {
                say('Yedek dosyası indiriliyor…');
            }
            return fetchFile().then(function (f) {
                say('Klasöre yazılıyor…');
                return writeToDir(dir, f.buf).then(function () {
                    return confirmDone(f.sha, 'klasor', dir.name + ' › ' + info.month + ' › ' + info.name);
                });
            });
        }).catch(function (err) {
            setBusy(false);
            if (err && (err.name === 'AbortError' || err.message === 'perm')) {
                say('Klasör seçilmedi ya da izin verilmedi. «Bilgisayara indir» ile de alabilirsiniz.', 'err');
            } else if (err && (err.name === 'NotFoundError' || err.name === 'NotAllowedError' || err.name === 'SecurityError')) {
                say('Kayıtlı klasöre ulaşılamadı (taşınmış ya da silinmiş olabilir). «Klasörü değiştir» ile yeniden seçin.', 'err');
            } else {
                say((err && err.message) || 'Kaydedilemedi.', 'err');
            }
        });
    });

    btnDown.addEventListener('click', function () {
        if (busy || !info) return;
        setBusy(true);
        say('Yedek dosyası indiriliyor…');
        fetchFile().then(function (f) {
            var url = URL.createObjectURL(new Blob([f.buf], { type: 'application/zip' }));
            var a = document.createElement('a');
            a.href = url; a.download = info.name;
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
            return confirmDone(f.sha, 'indir', 'İndirilenler › ' + info.name);
        }).catch(function (err) {
            setBusy(false);
            say((err && err.message) || 'İndirilemedi.', 'err');
        });
    });

    if (btnChange) btnChange.addEventListener('click', function () {
        if (busy) return;
        pickDir().then(function () { say(''); }).catch(function () {});
    });

    btnPost.addEventListener('click', function () {
        if (busy) return;
        setBusy(true);
        post('/panel/yedek/pencere/ertele').then(readJson).then(function (j) {
            if (!j.success) { setBusy(false); say(j.error || 'Ertelenemedi.', 'err'); if (j._status === 409) { left = 0; renderPostpone(); } return; }
            hide();
        }).catch(function () { setBusy(false); say('Bağlantı kesildi.', 'err'); });
    });

    btnClose.addEventListener('click', hide);

    // Pencere açıkken Esc ve arka plan tıklaması bir şey yapmaz; odak pencerede kalır
    document.addEventListener('keydown', function (e) {
        if (ov.hidden || e.key !== 'Tab') return;
        var f = Array.prototype.filter.call(ov.querySelectorAll('button, a[href]'), function (el) {
            return !el.hidden && !el.disabled && el.offsetParent !== null;
        });
        if (!f.length) return;
        var i = f.indexOf(document.activeElement);
        if (e.shiftKey && (i <= 0)) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && (i === -1 || i === f.length - 1)) { e.preventDefault(); f[0].focus(); }
    }, true);

    show();
    setBusy(true);
    prepare();
})();
