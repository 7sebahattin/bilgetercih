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

/* ── ÇİFT GÖNDERİM KORUMASI (v65) ──────────────────────────────────
 * Her POST formu tek kullanımlık `_submit_id` taşır (sunucu CSRF::field() ile basar, yoksa burada
 * eklenir); kayıt uçları aynı jetonu ikinci kez görürse işlemi yapmaz (core/SubmitGuard.php).
 * Normal (sayfa değiştiren) gönderimde form kilitlenir: ikinci tıklama/Enter gönderilmez.
 * Düğme `disabled` YAPILMAZ (basılan düğmenin name/value'su gönderimden düşmesin).
 * AJAX ile gönderilen (preventDefault edilen) formlara dokunulmaz. İstisna: data-tekrar-gonder. */
(function () {
  const FIELD = '_submit_id';
  const newId = () => {
    const a = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.from(a, b => b.toString(16).padStart(2, '0')).join('');
  };
  const isPost = f => f instanceof HTMLFormElement && (f.getAttribute('method') || '').toLowerCase() === 'post';
  const ensure = (f, fresh) => {
    if (!isPost(f) || f.hasAttribute('data-tekrar-gonder')) return;
    let inp = f.querySelector('input[name="' + FIELD + '"]');
    if (!inp) {
      inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = FIELD;
      f.appendChild(inp);
      fresh = true;
    }
    if (fresh || !inp.value) inp.value = newId();
  };
  const unlock = f => {
    delete f.dataset.btSending;
    f.classList.remove('is-submitting');
    f.querySelectorAll('.is-submitting-btn').forEach(b => { b.classList.remove('is-submitting-btn'); b.removeAttribute('aria-disabled'); });
  };
  document.querySelectorAll('form').forEach(f => ensure(f, false));
  new MutationObserver(list => list.forEach(m => m.addedNodes.forEach(n => {
    if (n.nodeType !== 1) return;
    if (n.tagName === 'FORM') ensure(n, false);
    n.querySelectorAll && n.querySelectorAll('form').forEach(f => ensure(f, false));
  }))).observe(document.documentElement, { childList: true, subtree: true });

  // Yakalama evresi: kilitli forma ikinci gönderim (onay penceresi dahil) hiç çalışmasın
  document.addEventListener('submit', e => {
    const f = e.target;
    if (isPost(f) && f.dataset.btSending === '1' && !f.hasAttribute('data-tekrar-gonder')) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }
  }, true);
  // Kabarcık evresi: sayfa betikleri (onay, AJAX) çalıştıktan sonra; gerçekten gönderiliyorsa kilitle
  document.addEventListener('submit', e => {
    const f = e.target;
    if (!isPost(f) || e.defaultPrevented || f.hasAttribute('data-tekrar-gonder')) return;
    ensure(f, false);
    f.dataset.btSending = '1';
    f.classList.add('is-submitting');
    const btn = e.submitter || f.querySelector('[type="submit"]');
    if (btn) { btn.classList.add('is-submitting-btn'); btn.setAttribute('aria-disabled', 'true'); }
    // İndirme (Excel) gibi sayfa değişmeyen yanıtlarda form sonsuza dek kilitli kalmasın
    // (jeton aynı kalır: sunucuya ulaşmış gönderim tekrar edilirse yine engellenir)
    setTimeout(() => unlock(f), 10000);
  });
  // Geri tuşuyla önbellekten dönülen sayfada formlar açılır ve yeni jeton alır
  window.addEventListener('pageshow', e => {
    if (!e.persisted) return;
    document.querySelectorAll('form').forEach(f => { unlock(f); ensure(f, true); });
  });
})();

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
    // Profil resmi baloncuğu (sol menü altı; v42'de Bildirimler düğmesinin yerini aldı)
    document.querySelectorAll('#sbUserTrigger .sb-avatar-wrap').forEach(wrap => {
      if (!wrap.querySelector('.notif-count')) {
        const b = document.createElement('span');
        b.className = 'sb-avatar-badge notif-count';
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
  const notifLink = document.querySelector('a.tb-btn[href$="/panel/bildirimler"], a.nav-item[href$="/panel/bildirimler"], a.sb-popover-item[href$="/panel/bildirimler"]');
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

  /* v52: sayfa açılır açılmaz istek atılmaz — sayı zaten sayfayla birlikte gelir. Açılıştaki bu
     istek oturum kilidini tutup hemen ardından tıklanan sekmeyi bekletiyordu. 60 sn'de bir yoklanır;
     sekme arkadan öne gelince son yoklamadan 60 sn geçtiyse hemen yoklanır. Gizli sekmede yoklanmaz. */
  let last = Date.now();
  function tick(force) {
    if (document.visibilityState === 'hidden') return;
    if (!force && Date.now() - last < 55_000) return;
    last = Date.now();
    fetch_notifs();
  }
  setInterval(() => tick(false), 60_000);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && Date.now() - last >= 60_000) tick(true);
  });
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

/* ── AÇIK / KOYU TEMA (v22) ────────────────────────────────────── */
(function () {
  const root   = document.documentElement;
  const btn    = document.getElementById('themeToggle');
  const metaTC = document.querySelector('meta[name="theme-color"]');
  const mq     = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

  function saved() {
    try {
      const t = localStorage.getItem('bt_theme');
      return (t === 'light' || t === 'dark') ? t : null;
    } catch (e) { return null; }
  }
  function apply(theme) {
    root.setAttribute('data-theme', theme);
    if (metaTC) metaTC.setAttribute('content', theme === 'dark' ? '#0b1220' : '#0f172a'); // sabit: tarayıcı çubuğu rengi
    if (btn) {
      const label = theme === 'dark' ? 'Açık temaya geç' : 'Koyu temaya geç';
      btn.setAttribute('aria-label', label);
      btn.setAttribute('title', label);
    }
  }
  apply(saved() || (mq && mq.matches ? 'dark' : 'light'));

  btn?.addEventListener('click', () => {
    const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('bt_theme', next); } catch (e) {}
    apply(next);
  });
  // Kullanıcı seçim yapmadıysa cihaz teması değişince uy
  mq?.addEventListener?.('change', e => { if (!saved()) apply(e.matches ? 'dark' : 'light'); });
  // Diğer sekmede değişirse eşitle
  window.addEventListener('storage', e => { if (e.key === 'bt_theme' && (e.newValue === 'light' || e.newValue === 'dark')) apply(e.newValue); });
})();

/* ── ÜST BAR HIZLI ÖĞRENCİ ARAMA (v22) ─────────────────────────── */
(function () {
  const wrap  = document.getElementById('tbSearch');
  if (!wrap) return;
  const input   = document.getElementById('tbSearchInput');
  const list    = document.getElementById('tbSearchList');
  const box     = wrap.querySelector('.tb-search-box');
  const openBtn = document.getElementById('tbSearchOpen');
  const closeBtn= document.getElementById('tbSearchClose');
  const endpoint= wrap.dataset.endpoint;
  const listUrl = wrap.dataset.listUrl;
  let timer = null, ctrl = null, items = [], active = -1, lastQ = '';

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  function setOpen(isOpen) {
    list.hidden = !isOpen;
    box.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  }
  function openMobile() {
    wrap.classList.add('open');
    document.body.classList.add('tb-search-active');
    setTimeout(() => input.focus(), 30);
  }
  function closeAll() {
    setOpen(false);
    wrap.classList.remove('open');
    document.body.classList.remove('tb-search-active');
    active = -1;
  }
  function highlight(i) {
    const rows = list.querySelectorAll('.tb-sr-item');
    rows.forEach((r, k) => {
      r.classList.toggle('active', k === i);
      r.setAttribute('aria-selected', k === i ? 'true' : 'false');
    });
    active = i;
    if (rows[i]) {
      rows[i].scrollIntoView({ block: 'nearest' });
      input.setAttribute('aria-activedescendant', rows[i].id);
    } else {
      input.removeAttribute('aria-activedescendant');
    }
  }
  function render(q, results, state) {
    if (state) {
      list.innerHTML = '<div class="tb-sr-state">' + esc(state) + '</div>';
      setOpen(true);
      return;
    }
    items = results;
    let html = '';
    if (!results.length) {
      html = '<div class="tb-sr-state">“' + esc(q) + '” ile eşleşen öğrenci yok.</div>';
    } else {
      results.forEach((r, i) => {
        const av = r.photo
          ? '<img src="' + esc(r.photo) + '" alt="" loading="lazy">'
          : esc(r.initials || '?');
        html += '<a class="tb-sr-item" role="option" id="tbsr-' + i + '" href="' + esc(r.url) + '">'
              +   '<span class="tb-sr-avatar">' + av + '</span>'
              +   '<span class="tb-sr-text"><span class="tb-sr-name">' + esc(r.name)
              +     (r.passive ? ' <span class="tb-sr-tag">Pasif</span>' : '') + '</span>'
              +     (r.meta ? '<span class="tb-sr-meta">' + esc(r.meta) + '</span>' : '')
              +   '</span></a>';
      });
    }
    if (listUrl) html += '<a class="tb-sr-all" href="' + esc(listUrl) + '?durum=all&ara=' + encodeURIComponent(q) + '">Öğrenci listesinde ara →</a>';
    list.innerHTML = html;
    setOpen(true);
    highlight(results.length ? 0 : -1);
  }
  function search(q) {
    if (ctrl) ctrl.abort();
    ctrl = ('AbortController' in window) ? new AbortController() : null;
    fetch(endpoint + '?q=' + encodeURIComponent(q), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
      signal: ctrl ? ctrl.signal : undefined,
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .then(d => { if (q === lastQ) render(q, (d && d.results) || []); })
      .catch(err => { if (err && err.name === 'AbortError') return; if (q === lastQ) render(q, [], 'Arama şu an yapılamadı.'); });
  }

  input.addEventListener('input', () => {
    const q = input.value.trim().replace(/\s+/g, ' ');
    lastQ = q;
    clearTimeout(timer);
    if (q.length < 2) { setOpen(false); items = []; return; }
    timer = setTimeout(() => search(q), 220);
  });
  input.addEventListener('focus', () => { if (items.length && input.value.trim().length >= 2) setOpen(true); });
  input.addEventListener('keydown', e => {
    const rows = list.querySelectorAll('.tb-sr-item');
    if (e.key === 'ArrowDown' && rows.length) { e.preventDefault(); highlight((active + 1) % rows.length); }
    else if (e.key === 'ArrowUp' && rows.length) { e.preventDefault(); highlight((active - 1 + rows.length) % rows.length); }
    else if (e.key === 'Enter') {
      e.preventDefault();
      if (rows[active]) { window.location.href = rows[active].href; }
      else if (listUrl && input.value.trim().length >= 2) { window.location.href = listUrl + '?durum=all&ara=' + encodeURIComponent(input.value.trim()); }
    } else if (e.key === 'Escape') { e.stopPropagation(); input.blur(); closeAll(); }
  });
  openBtn?.addEventListener('click', openMobile);
  closeBtn?.addEventListener('click', () => { input.value = ''; items = []; closeAll(); });
  document.addEventListener('click', e => { if (!wrap.contains(e.target)) { setOpen(false); if (!input.value) closeAll(); } });
  // "/" ile odaklan (yazı alanındayken değil)
  document.addEventListener('keydown', e => {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    const t = e.target;
    if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
    if (document.querySelector('.modal-backdrop.open') || document.getElementById('pinOverlay')?.hidden === false) return;
    e.preventDefault();
    if (window.innerWidth < 768) openMobile(); else input.focus();
  });
})();

/* ── GENİŞ TABLO KAYDIRMA (v45) ────────────────────────────────────
   Kaydırma kabı olmayan her tablo .bt-scroll-x içine alınır: telefonda
   kart dışına taşmaz, yana kaydırılır. Sonradan eklenen tablolar da
   (AJAX sonuçları, pencereler) yakalanır. İstisna: data-no-scroll-wrap. */
(function () {
  const root = document.body;
  const SKIP = '.table-wrap, .table-responsive, .bt-scroll-x, [data-no-scroll-wrap], .sch-mobile-list';

  function scrollsX(el, stop) {
    for (let p = el.parentElement; p && p !== stop; p = p.parentElement) {
      const ox = getComputedStyle(p).overflowX;
      if (ox === 'auto' || ox === 'scroll') return true;
    }
    return false;
  }

  function wrapTables(scope) {
    const list = scope.tagName === 'TABLE' ? [scope] : scope.querySelectorAll('table');
    list.forEach(t => {
      if (t.dataset.btWrapped || t.closest(SKIP) || t.parentElement?.closest('table')) return;
      t.dataset.btWrapped = '1';
      if (scrollsX(t, null)) return;
      const w = document.createElement('div');
      w.className = 'bt-scroll-x';
      t.parentNode.insertBefore(w, t);
      w.appendChild(t);
    });
  }

  wrapTables(root);
  if (!('MutationObserver' in window)) return;
  let queued = false;
  new MutationObserver(muts => {
    if (queued) return;
    if (!muts.some(m => [...m.addedNodes].some(n => n.nodeType === 1 && (n.tagName === 'TABLE' || n.querySelector?.('table'))))) return;
    queued = true;
    requestAnimationFrame(() => { queued = false; wrapTables(root); });
  }).observe(root, { childList: true, subtree: true });
})();

/* =====================================================================
 * Cron kurulum kutusu (v99): [data-cron-copy] düğmesi kendi değerini panoya kopyalar.
 * Kutu PHP'de (partials/_cron_box.php) ya da JS ile (ders-programi.js) çizilir.
 * ===================================================================== */
(function () {
  if (window.__btCronCopy) return;
  window.__btCronCopy = true;
  function fallback(text) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    ta.remove();
    return ok;
  }
  function mark(btn, ok) {
    if (!btn.dataset.cronLabel) btn.dataset.cronLabel = btn.textContent;
    btn.textContent = ok ? 'Kopyalandı ✓' : 'Kopyalanamadı';
    btn.classList.toggle('is-copied', ok);
    clearTimeout(btn._cronT);
    btn._cronT = setTimeout(() => { btn.textContent = btn.dataset.cronLabel; btn.classList.remove('is-copied'); }, 1600);
  }
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-cron-copy]');
    if (!btn) return;
    e.preventDefault();
    const text = btn.getAttribute('data-cron-copy') || '';
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(() => mark(btn, true), () => mark(btn, fallback(text)));
    } else {
      mark(btn, fallback(text));
    }
  });
})();
