/**
 * Bilge Tercih PWA Kurulum Yöneticisi
 * Chrome / Android / Edge beforeinstallprompt + iOS Safari yönlendirme modalı
 */
(function () {
  'use strict';

  const DISMISS_KEY = 'bt_pwa_dismissed_at';
  const DISMISS_TTL_MS = 7 * 24 * 60 * 60 * 1000; // 7 gün
  const BANNER_ID = 'btPwaBanner';
  const IOS_MODAL_ID = 'btPwaIosModal';
  const STYLE_ID = 'bt-pwa-install-styles';

  let deferredPrompt = null;
  let domReady = document.readyState !== 'loading';

  function detectBasePath() {
    try {
      const current = document.currentScript;
      const scriptEl =
        current ||
        document.querySelector('script[src*="/assets/panel/js/pwa-install.js"]');
      if (scriptEl && scriptEl.src) {
        const u = new URL(scriptEl.src, window.location.href);
        const marker = '/assets/panel/js/pwa-install.js';
        const idx = u.pathname.indexOf(marker);
        if (idx >= 0) return u.pathname.slice(0, idx);
      }
      const manifestEl = document.querySelector('link[rel="manifest"]');
      if (manifestEl) {
        const mu = new URL(manifestEl.getAttribute('href') || '/manifest.json', window.location.href);
        return mu.pathname.replace(/\/manifest\.json$/, '');
      }
    } catch (e) {}
    return '';
  }

  const BASE_PATH = detectBasePath();

  function isStandalone() {
    return Boolean(
      (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
      window.navigator.standalone === true
    );
  }

  function isIos() {
    const ua = window.navigator.userAgent || '';
    const isAppleMobile = /iPhone|iPad|iPod/i.test(ua);
    const isIpadOs = navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
    return isAppleMobile || isIpadOs;
  }

  function isIosSafari() {
    if (!isIos()) return false;
    const ua = window.navigator.userAgent || '';
    return /Safari/i.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS|DuckDuckGo/i.test(ua);
  }

  function isDismissedRecently() {
    try {
      const raw = localStorage.getItem(DISMISS_KEY);
      if (!raw) return false;
      const ts = Number(raw);
      return Number.isFinite(ts) && Date.now() - ts < DISMISS_TTL_MS;
    } catch (e) {
      return false;
    }
  }

  function markDismissed() {
    try {
      localStorage.setItem(DISMISS_KEY, String(Date.now()));
    } catch (e) {}
  }

  function ensureStyles() {
    if (document.getElementById(STYLE_ID)) return;
    const style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = `
      #${BANNER_ID} {
        position: fixed;
        left: 0.75rem;
        right: 0.75rem;
        bottom: calc(0.875rem + env(safe-area-inset-bottom, 0px));
        z-index: 2500;
        background: #0f172a;
        color: #f8fafc;
        border: 1px solid rgba(59, 130, 246, 0.35);
        border-radius: 14px;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.35);
        padding: 0.75rem 0.875rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        animation: btPwaSlideUp 0.25s ease;
      }
      #${BANNER_ID}.bt-pwa-has-bnav {
        bottom: calc(64px + env(safe-area-inset-bottom, 0px) + 0.75rem);
      }
      @media (min-width: 1024px) {
        #${BANNER_ID},
        #${BANNER_ID}.bt-pwa-has-bnav {
          left: auto;
          right: 1.25rem;
          bottom: 1.25rem;
          width: 400px;
          max-width: calc(100vw - 2rem);
        }
      }
      .bt-pwa-banner-icon {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: var(--card-bg);
        padding: 4px;
        flex-shrink: 0;
        object-fit: contain;
      }
      .bt-pwa-banner-body {
        flex: 1;
        min-width: 0;
      }
      .bt-pwa-banner-title {
        font-size: 0.85rem;
        font-weight: 700;
        color: #ffffff;
        line-height: 1.25;
      }
      .bt-pwa-banner-sub {
        font-size: 0.74rem;
        color: #94a3b8;
        margin-top: 2px;
        line-height: 1.3;
      }
      .bt-pwa-banner-actions {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        flex-shrink: 0;
      }
      .bt-pwa-banner-btn {
        background: #2563eb;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 0.5rem 0.85rem;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        white-space: nowrap;
        font-family: inherit;
      }
      .bt-pwa-banner-btn:hover { background: #1d4ed8; }
      .bt-pwa-banner-close {
        background: rgba(255, 255, 255, 0.08);
        color: #cbd5e1;
        border: none;
        border-radius: 8px;
        width: 30px;
        height: 30px;
        font-size: 1.1rem;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
      }
      .bt-pwa-banner-close:hover {
        background: rgba(255, 255, 255, 0.16);
        color: #ffffff;
      }
      #${IOS_MODAL_ID} {
        position: fixed;
        inset: 0;
        z-index: 4000;
        background: rgba(15, 23, 42, 0.65);
        backdrop-filter: blur(4px);
        display: none;
        align-items: flex-end;
        justify-content: center;
        padding: 1rem;
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      }
      #${IOS_MODAL_ID}.open {
        display: flex;
      }
      @media (min-width: 640px) {
        #${IOS_MODAL_ID} { align-items: center; }
      }
      .bt-pwa-ios-dialog {
        width: 100%;
        max-width: 400px;
        background: var(--card-bg);
        color: var(--t-blue-fg);
        border-radius: 18px;
        padding: 1.35rem 1.25rem;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.3);
        animation: btPwaSlideUp 0.2s ease;
      }
      .bt-pwa-ios-head {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1rem;
      }
      .bt-pwa-ios-head img {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        border: 1px solid var(--border);
        padding: 3px;
        background: var(--card-bg);
      }
      .bt-pwa-ios-title {
        font-size: 1rem;
        font-weight: 700;
        color: var(--t-blue-fg);
      }
      .bt-pwa-ios-sub {
        font-size: 0.8rem;
        color: #64748b;
        margin-top: 2px;
      }
      .bt-pwa-ios-steps {
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
        margin-bottom: 1.15rem;
      }
      .bt-pwa-ios-step {
        display: flex;
        align-items: center;
        gap: 0.7rem;
        padding: 0.75rem;
        border-radius: 12px;
        background: var(--surface-2);
        border: 1px solid var(--border);
        font-size: 0.86rem;
        color: var(--t-blue-fg);
        line-height: 1.4;
      }
      .bt-pwa-ios-step-ico {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        background: var(--t-blue-bg);
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
      }
      .bt-pwa-ios-ok {
        width: 100%;
        padding: 0.78rem 1rem;
        background: #0f172a;
        color: #ffffff;
        border: none;
        border-radius: 10px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        font-family: inherit;
      }
      .bt-pwa-ios-ok:hover { background: #1e293b; }
      .bt-pwa-fallback-toast {
        position: fixed;
        left: 50%;
        bottom: calc(1.25rem + env(safe-area-inset-bottom, 0px));
        transform: translateX(-50%);
        z-index: 4100;
        background: #0f172a;
        color: #f8fafc;
        border: 1px solid rgba(148, 163, 184, 0.3);
        border-radius: 12px;
        padding: 0.8rem 1.1rem;
        font-size: 0.86rem;
        line-height: 1.45;
        max-width: min(380px, calc(100vw - 2rem));
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        animation: btPwaSlideUp 0.2s ease;
      }
      .bt-pwa-fallback-toast.success { border-left: 4px solid #22c55e; }
      .bt-pwa-fallback-toast.info { border-left: 4px solid #3b82f6; }
      @keyframes btPwaSlideUp {
        from { opacity: 0; transform: translateY(10px); }
        to   { opacity: 1; transform: translateY(0); }
      }
      @media (min-width: 1024px) {
        .bt-pwa-fallback-toast {
          left: auto;
          right: 1.25rem;
          transform: none;
        }
      }
    `;
    (document.head || document.documentElement).appendChild(style);
  }

  function notify(message, type) {
    const kind = type || 'info';
    if (typeof window.showToast === 'function') {
      window.showToast(message, kind, 5500);
      return;
    }
    ensureStyles();
    const existing = document.getElementById('btPwaFallbackToast');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.id = 'btPwaFallbackToast';
    toast.className = 'bt-pwa-fallback-toast ' + kind;
    toast.setAttribute('role', 'status');
    toast.textContent = message;
    document.body.appendChild(toast);

    setTimeout(() => {
      toast.style.transition = 'opacity 0.25s ease';
      toast.style.opacity = '0';
      setTimeout(() => toast.remove(), 260);
    }, 5500);
  }

  function hideInstallButtons() {
    document.querySelectorAll('[data-pwa-install], [data-pwa-install-container]').forEach((el) => {
      el.style.display = 'none';
      el.setAttribute('hidden', 'hidden');
    });
  }

  function hideBanner() {
    const el = document.getElementById(BANNER_ID);
    if (el) el.remove();
  }

  function maybeShowBanner() {
    if (!domReady || !document.body) return;
    if (isStandalone() || isDismissedRecently()) return;
    if (!deferredPrompt && !isIosSafari()) return;
    if (document.getElementById(BANNER_ID)) return;

    ensureStyles();

    const banner = document.createElement('div');
    banner.id = BANNER_ID;
    banner.setAttribute('role', 'region');
    banner.setAttribute('aria-label', 'Mobil uygulama kurulumu');
    if (document.querySelector('.bottom-nav')) {
      banner.classList.add('bt-pwa-has-bnav');
    }

    const icon = document.createElement('img');
    icon.className = 'bt-pwa-banner-icon';
    icon.src = BASE_PATH + '/assets/icons/icon-192.png';
    icon.alt = 'Bilge Tercih';
    icon.width = 42;
    icon.height = 42;

    const body = document.createElement('div');
    body.className = 'bt-pwa-banner-body';

    const title = document.createElement('div');
    title.className = 'bt-pwa-banner-title';
    title.textContent = 'Bilge Tercih Mobil Uygulamasını İndir';

    const sub = document.createElement('div');
    sub.className = 'bt-pwa-banner-sub';
    sub.textContent = isIosSafari()
      ? 'Ana ekrana ekleyerek uygulama gibi kullanın'
      : 'Tek dokunuşla telefonunuza veya bilgisayarınıza kurun';

    body.appendChild(title);
    body.appendChild(sub);

    const actions = document.createElement('div');
    actions.className = 'bt-pwa-banner-actions';

    const installBtn = document.createElement('button');
    installBtn.type = 'button';
    installBtn.className = 'bt-pwa-banner-btn';
    installBtn.textContent = 'İndir';
    installBtn.addEventListener('click', () => {
      window.btPwaInstall();
    });

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'bt-pwa-banner-close';
    closeBtn.setAttribute('aria-label', 'Kapat');
    closeBtn.textContent = '×';
    closeBtn.addEventListener('click', () => {
      markDismissed();
      hideBanner();
    });

    actions.appendChild(installBtn);
    actions.appendChild(closeBtn);

    banner.appendChild(icon);
    banner.appendChild(body);
    banner.appendChild(actions);

    document.body.appendChild(banner);
  }

  function openIosModal() {
    if (!document.body) return;
    ensureStyles();

    let modal = document.getElementById(IOS_MODAL_ID);
    if (!modal) {
      modal = document.createElement('div');
      modal.id = IOS_MODAL_ID;
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-modal', 'true');
      modal.setAttribute('aria-labelledby', 'btPwaIosTitle');

      modal.innerHTML = `
        <div class="bt-pwa-ios-dialog">
          <div class="bt-pwa-ios-head">
            <img src="${BASE_PATH}/assets/icons/icon-192.png" alt="Bilge Tercih">
            <div>
              <div class="bt-pwa-ios-title" id="btPwaIosTitle">Bilge Tercih'i Ana Ekrana Ekle</div>
              <div class="bt-pwa-ios-sub">iOS Safari kurulum adımları</div>
            </div>
          </div>
          <div class="bt-pwa-ios-steps">
            <div class="bt-pwa-ios-step">
              <span class="bt-pwa-ios-step-ico" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/>
                  <polyline points="16 6 12 2 8 6"/>
                  <line x1="12" y1="2" x2="12" y2="15"/>
                </svg>
              </span>
              <span><strong>1)</strong> Alt çubuktan <strong>Paylaş</strong> simgesine dokunun</span>
            </div>
            <div class="bt-pwa-ios-step">
              <span class="bt-pwa-ios-step-ico" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="3" y="3" width="18" height="18" rx="4"/>
                  <line x1="12" y1="8" x2="12" y2="16"/>
                  <line x1="8" y1="12" x2="16" y2="12"/>
                </svg>
              </span>
              <span><strong>2)</strong> <strong>'Ana Ekrana Ekle'</strong> seçeneğine dokunun</span>
            </div>
          </div>
          <button type="button" class="bt-pwa-ios-ok" id="btPwaIosClose">Anladım</button>
        </div>
      `;

      modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.classList.remove('open');
      });
      modal.querySelector('#btPwaIosClose').addEventListener('click', () => {
        modal.classList.remove('open');
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') modal.classList.remove('open');
      });

      document.body.appendChild(modal);
    }

    modal.classList.add('open');
  }

  window.btPwaInstall = async function btPwaInstall() {
    if (isStandalone()) {
      hideBanner();
      hideInstallButtons();
      notify('Bilge Tercih uygulaması cihazınızda zaten kurulu.', 'info');
      return false;
    }

    if (deferredPrompt) {
      const promptEvent = deferredPrompt;
      deferredPrompt = null;
      try {
        await promptEvent.prompt();
        const choice = await promptEvent.userChoice;
        if (choice && choice.outcome === 'accepted') {
          hideBanner();
          hideInstallButtons();
          notify('Bilge Tercih uygulaması kuruldu. Teşekkürler!', 'success');
          return true;
        }
        hideBanner();
      } catch (e) {
        notify("Chrome menüsünden ⋮ → 'Uygulamayı yükle / Ana ekrana ekle' seçebilirsiniz", 'info');
      }
      return false;
    }

    if (isIos() && !isStandalone()) {
      openIosModal();
      return false;
    }

    notify("Chrome menüsünden ⋮ → 'Uygulamayı yükle / Ana ekrana ekle' seçebilirsiniz", 'info');
    return false;
  };

  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    maybeShowBanner();
  });

  window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    hideBanner();
    hideInstallButtons();
    notify('Bilge Tercih uygulaması cihazınıza kuruldu. Teşekkürler!', 'success');
  });

  if (window.matchMedia) {
    const standaloneMq = window.matchMedia('(display-mode: standalone)');
    if (typeof standaloneMq.addEventListener === 'function') {
      standaloneMq.addEventListener('change', (ev) => {
        if (ev.matches) {
          hideBanner();
          hideInstallButtons();
        }
      });
    }
  }

  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-pwa-install]');
    if (!trigger) return;
    e.preventDefault();
    const openMenu = trigger.closest('.dropdown-menu.open');
    if (openMenu) openMenu.classList.remove('open');
    window.btPwaInstall();
  });

  function init() {
    domReady = true;
    if (isStandalone()) {
      hideBanner();
      hideInstallButtons();
      return;
    }
    maybeShowBanner();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
