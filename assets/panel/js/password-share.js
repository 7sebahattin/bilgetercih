/**
 * Şifre paylaş (v23) — tek seferlik geçici şifre üretir, WhatsApp'a hazır mesaj gösterir.
 * Manuel gönderim: wa.me (telefon) veya WhatsApp Web bağlantısı; API kullanılmaz.
 * Şifre yalnızca açık pencerede durur; kapatınca DOM'dan silinir.
 */
(function () {
  'use strict';
  const modal = document.getElementById('pwShareModal');
  if (!modal || modal.dataset.bound === '1') return;
  modal.dataset.bound = '1';

  const q = sel => modal.querySelector(sel);
  const steps = ['confirm', 'loading', 'result', 'error'];
  const btnGenerate = q('[data-pw-generate]');
  const btnCopy = q('[data-pw-copy]');
  const linkWa = q('[data-pw-wa]');
  // v95: tek «Paylaş» düğmesi — telefonda WhatsApp uygulaması, bilgisayarda WhatsApp Web açılır
  const isPhone = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent) ||
    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let currentId = null;
  let busy = false;

  function show(step) {
    steps.forEach(s => {
      const el = q('[data-pw-step="' + s + '"]');
      if (el) el.hidden = s !== step;
    });
    btnGenerate.hidden = step !== 'confirm';
    const isResult = step === 'result';
    btnCopy.hidden = !isResult;
    if (!isResult) linkWa.hidden = true;
  }

  function wipe() {
    q('[data-pw-username]').textContent = '';
    q('[data-pw-password]').textContent = '';
    q('[data-pw-message]').value = '';
    q('[data-pw-expires]').textContent = '';
    q('[data-pw-phone-line]').textContent = '';
    q('[data-pw-error]').textContent = '';
    linkWa.removeAttribute('href');
    currentId = null;
  }

  function open(id, name) {
    wipe();
    currentId = id;
    q('[data-pw-name]').textContent = name || 'Bu kullanıcı';
    show('confirm');
    if (window.btModal) window.btModal.open(modal);
    else modal.classList.add('open');
  }

  function close() {
    wipe();
    show('confirm');
    if (window.btModal) window.btModal.close(modal);
    else modal.classList.remove('open');
  }

  function csrfToken() {
    const m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  async function generate() {
    if (!currentId || busy) return;
    busy = true;
    show('loading');
    const body = new FormData();
    body.append('_csrf_token', csrfToken());
    try {
      const res = await fetch(modal.dataset.endpoint + encodeURIComponent(currentId) + '/sifre-paylas', {
        method: 'POST',
        body,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
      });
      let data = null;
      try { data = await res.json(); } catch (e) { data = null; }
      if (!res.ok || !data || !data.success) {
        let msg = (data && (data.error || data.message)) || '';
        if (!msg) {
          msg = res.status === 419 ? 'Oturum doğrulaması yenilenmeli. Sayfayı yenileyip tekrar deneyin.'
            : res.status === 423 ? 'Ekran kilitli. PIN ile kilidi açıp tekrar deneyin.'
            : 'Şifre oluşturulamadı. Lütfen tekrar deneyin.';
        }
        q('[data-pw-error]').textContent = msg;
        show('error');
        return;
      }
      q('[data-pw-username]').textContent = data.username || '';
      q('[data-pw-password]').textContent = data.password || '';
      q('[data-pw-message]').value = data.message || '';
      const expRow = q('[data-pw-expires-row]');
      if (data.expires) {
        q('[data-pw-expires]').textContent = data.expires;
        expRow.hidden = false;
      } else {
        expRow.hidden = true;
      }
      show('result');
      const noPhone = q('[data-pw-nophone]');
      if (data.wa_url && data.phone) {
        linkWa.href = isPhone ? data.wa_url : (data.wa_web_url || data.wa_url);
        linkWa.hidden = false;
        noPhone.hidden = true;
        q('[data-pw-phone-line]').textContent = 'Gönderilecek numara: ' + data.phone +
          '. «Paylaş» WhatsApp\'ı mesaj yazılı olarak açar; göndermek için WhatsApp\'ta gönder düğmesine basın.';
      } else {
        noPhone.hidden = false;
        q('[data-pw-phone-line]').textContent = '';
      }
    } catch (e) {
      q('[data-pw-error]').textContent = 'Bağlantı kurulamadı. İnternetinizi kontrol edip tekrar deneyin.';
      show('error');
    } finally {
      busy = false;
    }
  }

  async function copyMessage() {
    const ta = q('[data-pw-message]');
    const text = ta.value;
    let ok = false;
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        ok = true;
      }
    } catch (e) { ok = false; }
    if (!ok) {
      ta.select();
      try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    }
    if (typeof window.showToast === 'function') {
      window.showToast(ok ? 'Mesaj kopyalandı.' : 'Kopyalanamadı; metni seçip kopyalayın.', ok ? 'success' : 'warning');
    } else {
      btnCopy.textContent = ok ? 'Kopyalandı' : 'Kopyalanamadı';
      setTimeout(() => { btnCopy.textContent = 'Mesajı kopyala'; }, 2000);
    }
  }

  document.addEventListener('click', e => {
    const trigger = e.target.closest('[data-share-user]');
    if (trigger) {
      e.preventDefault();
      open(trigger.dataset.shareUser, trigger.dataset.shareName);
      return;
    }
    if (!modal.contains(e.target)) return;
    if (e.target.closest('[data-pw-share-close]')) { e.preventDefault(); close(); return; }
    if (e.target.closest('[data-pw-generate]')) { e.preventDefault(); generate(); return; }
    if (e.target.closest('[data-pw-copy]')) { e.preventDefault(); copyMessage(); }
  });

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && modal.classList.contains('open')) close();
  });
})();
