/**
 * Masaüstü PIN kilidi (v20)
 * - Klavye/fare etkinliği tüm sekmelerde ortak izlenir (localStorage).
 * - 5 dk etkinlik yoksa panel kilitlenir; sayfadaki form verileri kaybolmaz,
 *   üstte kilit katmanı açılır ve PIN ile kapanır.
 * - Etkinken dakikada bir sunucuya "nabız" gider; sunucu 6 dk'da kendisi de kilitler.
 */
(function () {
  'use strict';

  var script = document.currentScript;
  var overlay = document.getElementById('pinOverlay');
  if (!script || !overlay) return;

  var BASE = script.dataset.base || '';
  var IDLE_MS = (parseInt(script.dataset.idle, 10) || 300) * 1000;
  var KEY_ACT = 'bt_pin_activity';
  var KEY_LOCK = 'bt_pin_lock_event';
  var form = document.getElementById('pinOverlayForm');
  var input = document.getElementById('pinOverlayInput');
  var errorBox = document.getElementById('pinOverlayError');

  var locked = false;
  var lastLocal = Date.now();
  var lastSent = 0;
  var lastBeat = Date.now();

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.content : '';
  }

  function post(path, data) {
    var fd = new FormData();
    fd.append('_csrf_token', csrf());
    if (data) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(BASE + path, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf() }
    });
  }

  function readShared() {
    try { return parseInt(localStorage.getItem(KEY_ACT), 10) || 0; } catch (e) { return 0; }
  }

  function writeShared(ts) {
    try { localStorage.setItem(KEY_ACT, String(ts)); } catch (e) { /* gizli mod */ }
  }

  function broadcast(state) {
    try { localStorage.setItem(KEY_LOCK, state + ':' + Date.now()); } catch (e) { /* yok say */ }
  }

  function lastActivity() {
    return Math.max(lastLocal, readShared());
  }

  function onActivity() {
    if (locked) return;
    var now = Date.now();
    lastLocal = now;
    if (now - lastSent > 5000) { // en fazla 5 sn'de bir yaz
      lastSent = now;
      writeShared(now);
    }
  }

  function showOverlay(notifyServer) {
    if (locked) return;
    locked = true;
    overlay.hidden = false;
    document.documentElement.classList.add('pin-locked');
    errorBox.textContent = '';
    input.value = '';
    setTimeout(function () { input.focus(); }, 50);
    if (notifyServer) {
      post('/panel/kilit/kilitle').catch(function () {});
      broadcast('lock');
    }
  }

  function hideOverlay(notifyOthers) {
    locked = false;
    overlay.hidden = true;
    document.documentElement.classList.remove('pin-locked');
    lastLocal = Date.now();
    lastBeat = Date.now();
    writeShared(lastLocal);
    if (notifyOthers) broadcast('unlock');
  }

  ['mousemove', 'mousedown', 'keydown', 'wheel', 'touchstart', 'scroll'].forEach(function (ev) {
    window.addEventListener(ev, onActivity, { passive: true, capture: true });
  });

  // Diğer sekmelerden gelen kilit / açılış bilgisi
  window.addEventListener('storage', function (e) {
    if (e.key !== KEY_LOCK || !e.newValue) return;
    var state = e.newValue.split(':')[0];
    if (state === 'lock') showOverlay(false);
    if (state === 'unlock') hideOverlay(false);
  });

  // Periyodik kontrol: boşta süresi + nabız
  setInterval(function () {
    if (locked) return;
    var now = Date.now();
    var last = lastActivity();
    if (now - last >= IDLE_MS) {
      showOverlay(true);
      return;
    }
    if (last > lastBeat && now - lastBeat >= 60000) {
      lastBeat = now;
      post('/panel/kilit/nabiz').then(function (r) {
        if (r.status === 423) showOverlay(false);
        if (r.status === 401) window.location.href = BASE + '/panel/giris';
      }).catch(function () {});
    }
  }, 10000);

  // Sekme geri gelince hemen kontrol et (uyku / arka plan)
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && !locked && Date.now() - lastActivity() >= IDLE_MS) {
      showOverlay(true);
    }
  });

  input.addEventListener('input', function () {
    this.value = this.value.replace(/\D/g, '').slice(0, 6);
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var pin = input.value;
    if (!/^\d{4,6}$/.test(pin)) {
      errorBox.textContent = 'PIN 4-6 rakam olmalı.';
      return;
    }
    var btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    post('/panel/kilit/ac', { pin: pin }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (data) { return { status: r.status, data: data }; });
    }).then(function (res) {
      btn.disabled = false;
      if (res.status === 200 && res.data.success) {
        hideOverlay(true);
        return;
      }
      if (res.status === 401) {
        window.location.href = (res.data && res.data.redirect) || (BASE + '/panel/giris?pin=cok');
        return;
      }
      errorBox.textContent = (res.data && res.data.error) || 'PIN doğrulanamadı.';
      input.value = '';
      input.focus();
    }).catch(function () {
      btn.disabled = false;
      errorBox.textContent = 'Bağlantı hatası. Tekrar deneyin.';
    });
  });

  // Sunucu oturumu zaten kilitliyse (ör. cihaz uykudan döndü) hemen göster
  if (script.dataset.locked === '1') {
    showOverlay(false);
  } else {
    writeShared(Date.now());
  }
})();
