/**
 * Bilge Tercih Panel — JavaScript
 * Vanilla JS, sıfır harici bağımlılık
 */

/* ── SIDEBAR TOGGLE ────────────────────────────────────────────── */
const sidebar    = document.getElementById('sidebar');
const overlay    = document.getElementById('sbOverlay');
const hamburger  = document.getElementById('hamburgerBtn');
const bnMenuBtn  = document.getElementById('bnMenuBtn');
const DESKTOP_BREAKPOINT = 1024;

function syncMenuButtons(isOpen) {
  bnMenuBtn?.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  bnMenuBtn?.setAttribute('aria-label', isOpen ? 'Menüyü kapat' : 'Menüyü aç');
}

function isDesktop() {
  return window.innerWidth >= DESKTOP_BREAKPOINT;
}

function openSidebar() {
  sidebar?.classList.add('open');
  overlay?.classList.add('visible');
  document.body.style.overflow = 'hidden';
  syncMenuButtons(true);
}

function closeSidebar() {
  sidebar?.classList.remove('open');
  overlay?.classList.remove('visible');
  syncModalBodyOverflow();
  syncMenuButtons(false);
}

function toggleCollapse() {
  sidebar?.classList.toggle('collapsed');
  const isCollapsed = sidebar?.classList.contains('collapsed');
  localStorage.setItem('bt_sidebar_collapsed', isCollapsed ? '1' : '0');
}

// Kaydedilmiş durum
if (isDesktop() && localStorage.getItem('bt_sidebar_collapsed') === '1') {
  sidebar?.classList.add('collapsed');
}

hamburger?.addEventListener('click', () => {
  if (isDesktop()) {
    toggleCollapse();
  } else {
    sidebar?.classList.contains('open') ? closeSidebar() : openSidebar();
  }
});

// Mobil alt bar: soldaki "Menü" butonu sol menüyü açar/kapatır
bnMenuBtn?.addEventListener('click', e => {
  e.preventDefault();
  sidebar?.classList.contains('open') ? closeSidebar() : openSidebar();
});

overlay?.addEventListener('click', closeSidebar);

// Menüde bir bağlantıya dokununca (mobil) menüyü kapat
sidebar?.addEventListener('click', e => {
  if (!isDesktop() && e.target.closest('a.nav-item')) closeSidebar();
});

// Escape tuşu sidebar'ı kapat
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeSidebar();
});

// Ekran boyutu değişince düzelt
window.addEventListener('resize', () => {
  if (isDesktop()) {
    closeSidebar();
  }
});

/* ── DROPDOWN MENU & SIDEBAR USER BALON ────────────────────────── */
const sbUserTrigger = document.getElementById('sbUserTrigger');
const sbUserPopover = document.getElementById('sbUserPopover');

function closeSbUserPopover() {
  if (!sbUserPopover) return;
  sbUserPopover.classList.remove('open');
  sbUserPopover.setAttribute('aria-hidden', 'true');
  sbUserTrigger?.setAttribute('aria-expanded', 'false');
}

sbUserTrigger?.addEventListener('click', e => {
  e.stopPropagation();
  if (!sbUserPopover) return;
  const willOpen = !sbUserPopover.classList.contains('open');
  // Açık dönem dropdown varsa kapat
  document.getElementById('termDropdown')?.classList.remove('open');
  sbUserPopover.classList.toggle('open', willOpen);
  sbUserPopover.setAttribute('aria-hidden', willOpen ? 'false' : 'true');
  sbUserTrigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
});

document.addEventListener('click', e => {
  // Sidebar kullanıcı balonu dışına tıklayınca kapat
  if (sbUserPopover?.classList.contains('open') && !e.target.closest('#sbUserWrap')) {
    closeSbUserPopover();
  }

  // Dropdown toggle
  const trigger = e.target.closest('[data-dropdown]');
  if (trigger) {
    e.preventDefault();
    const menuId = trigger.dataset.dropdown;
    const menu   = document.getElementById(menuId);
    if (!menu) return;
    const isOpen = menu.classList.contains('open');
    // Tüm açık menüleri kapat
    document.querySelectorAll('.dropdown-menu.open').forEach(m => m.classList.remove('open'));
    if (!isOpen) menu.classList.add('open');
    return;
  }

  // Dışarı tıklayınca kapat
  if (!e.target.closest('.dropdown')) {
    document.querySelectorAll('.dropdown-menu.open').forEach(m => m.classList.remove('open'));
  }
});

/* ── MODAL ─────────────────────────────────────────────────────── */
function syncModalBodyOverflow() {
  const hasOpenModal   = Boolean(document.querySelector('.modal-backdrop.open'));
  const hasOpenSidebar = Boolean(sidebar?.classList.contains('open'));
  document.body.style.overflow = (hasOpenModal || hasOpenSidebar) ? 'hidden' : '';
}

function resolveModalEl(target) {
  if (!target) return null;
  if (typeof target === 'string') return document.getElementById(target);
  return target instanceof Element ? target : null;
}

const btModal = {
  open(id) {
    const modal = resolveModalEl(id);
    if (!modal) return null;
    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
    return modal;
  },
  close(id) {
    const modal = resolveModalEl(id);
    if (modal) modal.classList.remove('open');
    syncModalBodyOverflow();
    return modal;
  },
  closeAll() {
    document.querySelectorAll('.modal-backdrop.open').forEach(m => {
      if (m.dataset.staticBackdrop !== '1') m.classList.remove('open');
    });
    syncModalBodyOverflow();
  },
};

window.btModal = btModal;

function openModal(id) {
  return btModal.open(id);
}

function closeModal(id) {
  return btModal.close(id);
}

// data-modal-open / data-modal-close attribute'u olan elementler
document.addEventListener('click', e => {
  const opener = e.target.closest('[data-modal-open]');
  if (opener) {
    if (opener.tagName === 'A') e.preventDefault();
    btModal.open(opener.dataset.modalOpen);
    return;
  }

  const closer = e.target.closest('[data-modal-close]');
  if (closer) {
    if (closer.tagName === 'A') e.preventDefault();
    const targetId = closer.dataset.modalClose;
    btModal.close(targetId ? targetId : closer.closest('.modal-backdrop'));
    return;
  }

  // Backdrop'a tıklayınca kapat (statik pencere modalları hariç)
  const backdrop = e.target.closest('.modal-backdrop');
  if (backdrop && e.target === backdrop && backdrop.dataset.staticBackdrop !== '1') {
    btModal.close(backdrop);
  }
});

// Escape ile modal & balon kapat (statik pencere modalları hariç)
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    closeSbUserPopover();
    btModal.closeAll();
  }
});

/* ── TOAST BİLDİRİMLERİ ────────────────────────────────────────── */
function showToast(message, type = 'info', duration = 3500) {
  let container = document.querySelector('.toast-container');
  if (!container) {
    container = document.createElement('div');
    container.className = 'toast-container';
    document.body.appendChild(container);
  }

  const icons = {
    success: `<svg width="18" height="18" fill="none" stroke="#16a34a" stroke-width="2" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>`,
    error:   `<svg width="18" height="18" fill="none" stroke="#dc2626" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>`,
    danger:  `<svg width="18" height="18" fill="none" stroke="#dc2626" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>`,
    warning: `<svg width="18" height="18" fill="none" stroke="#d97706" stroke-width="2" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>`,
    info:    `<svg width="18" height="18" fill="none" stroke="#2563eb" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>`,
  };

  const toast = document.createElement('div');
  toast.className = `toast ${type}`;
  toast.innerHTML = `${icons[type] || icons.info}<span class="toast-msg">${message}</span>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.style.transition = 'opacity .3s, transform .3s';
    toast.style.opacity    = '0';
    toast.style.transform  = 'translateY(4px)';
    setTimeout(() => toast.remove(), 300);
  }, duration);
}

/* ── CSRF AJAX HELPER ──────────────────────────────────────────── */
async function apiPost(url, data = {}) {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  try {
    const res = await fetch(url, {
      method:  'POST',
      headers: {
        'Content-Type':     'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token':     csrf,
      },
      body: JSON.stringify(data),
    });
    return await res.json();
  } catch (err) {
    console.error('API hatası:', err);
    return { error: 'Bağlantı hatası.' };
  }
}

/* ── FORM SUBMIT KORUMA (çift tıklama engeli) ──────────────────── */
document.querySelectorAll('form[data-submit-once]').forEach(form => {
  form.addEventListener('submit', function () {
    this.querySelectorAll('[type="submit"]').forEach(btn => {
      btn.disabled = true;
      const orig   = btn.textContent;
      btn.textContent = 'İşleniyor...';
      // Sayfa yenilenirse tekrar aktif ol
      setTimeout(() => { btn.disabled = false; btn.textContent = orig; }, 8000);
    });
  });
});

/* ── BİLDİRİM SAYISI GÜNCELLE ──────────────────────────────────── */
function updateNotifBadge(count) {
  if (count > 0) {
    document.querySelectorAll('a.tb-btn[href$="/panel/bildirimler"]').forEach(link => {
      if (!link.querySelector('.notif-count')) {
        const b = document.createElement('span');
        b.className = 'tb-badge notif-count';
        link.appendChild(b);
      }
    });
    document.querySelectorAll('a.sb-qa-btn[href$="/panel/bildirimler"] .sb-qa-icon-wrap').forEach(wrap => {
      if (!wrap.querySelector('.notif-count')) {
        const b = document.createElement('span');
        b.className = 'sb-qa-badge notif-count';
        wrap.appendChild(b);
      }
    });
    document.querySelectorAll('a.sb-popover-item[href$="/panel/bildirimler"]').forEach(link => {
      if (!link.querySelector('.notif-count')) {
        const b = document.createElement('span');
        b.className = 'badge badge-red no-dot ml-auto notif-count';
        link.appendChild(b);
      }
    });
    document.querySelectorAll('a.nav-item[href$="/panel/bildirimler"]').forEach(link => {
      if (!link.querySelector('.notif-count')) {
        const b = document.createElement('span');
        b.className = 'nav-badge notif-count';
        link.appendChild(b);
      }
    });
  }

  const badges = document.querySelectorAll('.notif-count');
  badges.forEach(b => {
    if (count > 0) {
      b.textContent = count > 99 ? '99+' : String(count);
      b.style.display = '';
    } else {
      b.style.display = 'none';
    }
  });

  document.querySelectorAll('a.bn-item[href$="/panel/bildirimler"]').forEach(link => {
    let dot = link.querySelector('.bn-dot');
    if (count > 0) {
      if (!dot) {
        dot = document.createElement('span');
        dot.className = 'bn-dot';
        link.appendChild(dot);
      }
      dot.style.display = '';
    } else if (dot) {
      dot.style.display = 'none';
    }
  });
}

/* ── OKUNMADI BİLDİRİMLERİ YÜKLE (60 saniyede bir) ────────────── */
(function pollNotifications() {
  const notifLink = document.querySelector('a.tb-btn[href$="/panel/bildirimler"], a.nav-item[href$="/panel/bildirimler"]');
  const badge = document.querySelector('.notif-count');
  if (!notifLink && !badge) return;

  const baseHref = notifLink ? notifLink.getAttribute('href').split('?')[0] : '/panel/bildirimler';
  const countUrl = baseHref + '?ajax=count';

  function fetch_notifs() {
    fetch(countUrl, {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => (r.ok ? r.json() : null))
    .then(d => { if (d && typeof d.count === 'number') updateNotifBadge(d.count); })
    .catch(() => {}); // sessiz hata
  }

  fetch_notifs();
  setInterval(fetch_notifs, 60_000);
})();

/* ── ACTIVE NAV ITEM ────────────────────────────────────────────── */
(function highlightActiveNav() {
  const path = window.location.pathname.replace(/\/+$/, '');

  // Tekil ↔ çoğul yol eşlemeleri (nav item URL → eşleşen path prefixler)
  const pathAliases = {
    'ogrenciler': ['ogrenci'],
    'ogretmenler': ['ogretmen'],
    'siniflar': ['sinif'],
    'sinavlar': ['sinav'],
    'odevler': ['odev'],
    'sozlesmeler': ['sozlesme'],
    'giderler': ['gider'],
  };

  function isActive(href) {
    if (!href) return false;
    const h = href.replace(/\/+$/, '');
    // Dashboard links: exact match only
    const isDashboard = /\/panel(\/[a-z0-9-]+)?$/.test(h) && !/\/panel\/[a-z0-9-]+\//.test(h);
    if (isDashboard) return path === h;
    if (path === h || path.startsWith(h + '/')) return true;

    // Alias kontrolü: nav URL'sindeki son segmenti bul, alias varsa kontrol et
    const lastSeg = h.split('/').pop();
    const aliases = pathAliases[lastSeg] || [];
    const base    = h.slice(0, h.lastIndexOf('/'));
    return aliases.some(alias => {
      const alt = base + '/' + alias;
      return path === alt || path.startsWith(alt + '/');
    });
  }

  document.querySelectorAll('.nav-item[href]').forEach(link => {
    if (isActive(link.getAttribute('href'))) link.classList.add('active');
  });
  document.querySelectorAll('.bn-item[href]').forEach(link => {
    if (isActive(link.getAttribute('href'))) link.classList.add('active');
  });
})();

/* ── TABLO ARAMA (client-side hızlı filtre) ────────────────────── */
document.querySelectorAll('[data-table-search]').forEach(input => {
  const tableId = input.dataset.tableSearch;
  const table   = document.getElementById(tableId);
  if (!table) return;

  input.addEventListener('input', function () {
    const q = this.value.toLowerCase().trim();
    table.querySelectorAll('tbody tr').forEach(row => {
      row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
  });
});

/* ── CONFIRM SİLME ─────────────────────────────────────────────── */
document.querySelectorAll('[data-confirm]').forEach(el => {
  el.addEventListener('click', function (e) {
    const msg = this.dataset.confirm || 'Bu işlemi onaylıyor musunuz?';
    if (!confirm(msg)) e.preventDefault();
  });
});
