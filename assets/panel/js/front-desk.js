/** Önbüro Anasayfa (v95): kutuları 60 sn'de bir, yalnız sayfa görünürken yeniler. */
(function () {
  'use strict';
  const box = document.getElementById('fdBoxes');
  if (!box) return;
  const EVERY = 60000;
  let last = Date.now();
  let busy = false;

  async function refresh() {
    if (busy || document.hidden || Date.now() - last < EVERY - 1000) return;
    busy = true;
    try {
      const res = await fetch(box.dataset.url, {
        credentials: 'same-origin', cache: 'no-store',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      // Oturum kapandı / ekran kilitlendi: giriş sayfasını kutuya basma, eski bilgi kalsın
      if (!res.ok || res.redirected) return;
      const html = await res.text();
      if (html.indexOf('fd-stamp') === -1) return;
      const focused = document.activeElement && box.contains(document.activeElement)
        ? document.activeElement.getAttribute('href') : null;
      box.innerHTML = html;
      if (focused) {
        const again = Array.prototype.find.call(box.querySelectorAll('a'), a => a.getAttribute('href') === focused);
        if (again) again.focus({ preventScroll: true });
      }
    } catch (e) { /* bağlantı yok: sonraki turda yeniden denenir */ } finally {
      last = Date.now();
      busy = false;
    }
  }
  setInterval(refresh, EVERY);
  document.addEventListener('visibilitychange', refresh);
})();
