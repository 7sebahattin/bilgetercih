/**
 * Bilgi Panosu sayfası (v114): dp-cikti.js içindeki panoyu pencere yerine sayfaya çizer.
 * Program 5 dakikada bir okunur, «Şimdi» görünümü 30 saniyede bir yenilenir.
 */
(() => {
  'use strict';
  const host = document.getElementById('dpPano');
  if (!host || typeof window.dpCikti !== 'function') return;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const ui = {
    baski: {}, excel: {},
    'bilgi-panosu': { mode: 'now', day: 1, period: 1, timer: null, data: null, source: null, err: '', at: 0, loading: false },
  };
  const ctx = {
    page: true, esc, ui, I: {}, BASE: host.dataset.base || '',
    toast: (m, t) => window.showToast && window.showToast(m, t),
    icon: (p, size = 16) => `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${p}</svg>`,
    kbd: esc,
    field: () => '',
    footer: (l, r) => `<div class="dpc-page-foot">${l || ''}${r || ''}</div>`,
    S: () => null,
    isOpen: () => true,
    render: () => draw(),
  };
  const pano = window.dpCikti(ctx);
  function draw() {
    const tops = Array.from(host.querySelectorAll('.dp-list-scroll')).map((x) => x.scrollTop);
    pano.render['bilgi-panosu'](host);
    host.querySelectorAll('.dp-list-scroll').forEach((x, i) => { x.scrollTop = tops[i] || 0; });
  }
  draw();
  // Arka plandaki sekmenin zamanlayıcısı yavaşlar; sekmeye dönünce saat hemen güncellenir
  document.addEventListener('visibilitychange', () => { if (!document.hidden) draw(); });
})();
