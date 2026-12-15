/**
 * Öğrenci kartı → Finans → Ödemeler (Finans v2, Aşama 5b)
 * - Ödeme al: otomatik (en eski vadeden) veya elle dağıtım önizlemesi, fazlası avans
 * - İptal penceresi, çift gönderim koruması (Kaydı kapat: finance-close.js, öğrenci Düzenle formu)
 * - Makbuzu resim olarak hazırlayıp WhatsApp'ta elle gönderme. Telefonda «Paylaş» paylaş menüsünü açar
 *   (resim + mesaj); bilgisayarda resmi panoya kopyalar ve WhatsApp Web'i mesajla açar (Ctrl+V ile eklenir).
 *   Resim tarayıcıda çizilir; sunucuya gönderilmez ve saklanmaz.
 */
(function () {
  'use strict';

  const dataEl = document.getElementById('finPayData');
  if (!dataEl) return;
  let D;
  try { D = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }

  // Serbest metin alanları Türkçe BÜYÜK HARF (i→İ); imleç yeri korunur.
  document.addEventListener('input', (ev) => {
    const el = ev.target;
    if (!el || !el.matches || !el.matches('input[data-upper], textarea[data-upper]')) return;
    const up = el.value.toLocaleUpperCase('tr-TR');
    if (up === el.value) return;
    const pos = el.selectionStart;
    el.value = up;
    if (pos != null) { try { el.setSelectionRange(pos, pos); } catch (e) { /* yoksay */ } }
  });

  const fmt = (n) => Number(n || 0).toLocaleString('tr-TR', { maximumFractionDigits: 0 }) + ' ₺';
  const parseLira = (v) => {
    // Tutar kutuları «10.000,00» biçimindedir (money-input.js); tam liraya yuvarlanır.
    const n = window.btMoney ? window.btMoney.parse(v) : parseFloat(String(v || '').replace(/\./g, '').replace(',', '.'));
    return Number.isFinite(n) ? Math.round(n) : 0;
  };
  const moneyIn = (n) => (n ? (window.btMoney ? window.btMoney.format(n) : n.toLocaleString('tr-TR')) : '');
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const csrfToken = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  // ── Yöntem seçilince varsayılan hesabı getir ─────────────────────
  // v43: yöntem düğmelerle (radyo) seçilir; kredi kartı / havalede e-Arşiv aç-kapa görünür.
  document.querySelectorAll('[data-fin-method]').forEach((group) => {
    const target = document.getElementById(group.dataset.finMethod);
    const form = group.closest('form');
    const eaBox = form ? form.querySelector('[data-fin-earsiv-box]') : null;
    const apply = () => {
      const picked = group.matches('select')
        ? group.selectedOptions[0]
        : group.querySelector('input[type="radio"]:checked');
      const acc = picked && picked.dataset.account;
      if (target && acc && acc !== '0' && target.querySelector('option[value="' + acc + '"]')) target.value = acc;
      if (eaBox) {
        const code = (picked && picked.dataset.code) || '';
        eaBox.hidden = !(code === 'kart' || code === 'havale');
      }
    };
    group.addEventListener('change', apply);
    apply();
  });

  // e-Arşiv düğmesi (ödeme penceresi): başlıktaki düğmeyle aynı kayıt; sayfa yenilenmez.
  document.querySelectorAll('input[data-fin-earsiv]').forEach((box) => {
    const msg = box.closest('[data-fin-earsiv-box]') ? box.closest('[data-fin-earsiv-box]').querySelector('[data-fin-earsiv-msg]') : null;
    const hero = document.getElementById('spEarsiv');
    if (hero) hero.addEventListener('change', () => { box.checked = hero.checked; });
    box.addEventListener('change', () => {
      const want = box.checked;
      const label = box.closest('.bt-switch');
      if (label) label.classList.add('is-busy');
      const body = new FormData();
      body.append('_csrf_token', csrfToken());
      body.append('enabled', want ? '1' : '0');
      fetch(box.dataset.url, {
        method: 'POST', body, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
      }).then((r) => r.json().catch(() => null))
        .then((j) => {
          if (!j || !j.success) throw new Error((j && (j.error || j.message)) || 'e-Arşiv kaydedilemedi.');
          box.checked = !!j.enabled;
          if (hero) hero.checked = box.checked;
          if (msg) msg.textContent = box.checked ? 'Açık' : 'Kapalı';
        })
        .catch((e) => {
          box.checked = !want;
          if (msg) msg.textContent = e.message || 'e-Arşiv kaydedilemedi.';
        })
        .then(() => { if (label) label.classList.remove('is-busy'); });
    });
  });

  // ── Onay + çift gönderim koruması ────────────────────────────────
  document.querySelectorAll('#odemeler ~ .modal-backdrop form, #finPayForm').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (form.dataset.finConfirm && !window.confirm(form.dataset.finConfirm)) { e.preventDefault(); return; }
      if (form.dataset.sending === '1') { e.preventDefault(); return; }
      form.dataset.sending = '1';
      form.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = true; });
    });
  });

  // ── Ödeme al: dağıtım önizlemesi ────────────────────────────────
  const payForm = document.getElementById('finPayForm');
  if (payForm) {
    const amountEl = document.getElementById('finPayAmount');
    const body = document.getElementById('finAllocRows');
    const info = document.getElementById('finAllocInfo');
    const submit = document.getElementById('finPaySubmit');
    const open = D.open || [];

    const auto = (amount) => {
      const out = {};
      let left = amount;
      open.forEach((r) => {
        if (left <= 0) return;
        const take = Math.min(left, r.rem);
        if (take > 0) { out[r.id] = take; left -= take; }
      });
      return out;
    };
    const mode = () => (payForm.querySelector('input[name="dagitim"]:checked') || {}).value || 'oto';

    const renderRows = () => {
      if (!body) return;
      const amount = parseLira(amountEl.value);
      const a = auto(amount);
      const manual = mode() === 'elle';
      body.innerHTML = open.map((r) => {
        const v = a[r.id] || 0;
        return '<tr><td class="fw-600">' + esc(r.label) + '</td><td class="nowrap">' + esc(r.due) + '</td>'
          + '<td class="text-right nowrap">' + fmt(r.rem) + '</td>'
          + '<td class="text-right"><input type="text" inputmode="decimal" data-money="lira" class="form-control fin-alloc-in" data-id="' + r.id + '" data-rem="' + r.rem + '"'
          + (manual ? ' name="alloc[' + r.id + ']"' : ' readonly tabindex="-1"')
          + ' value="' + moneyIn(v) + '" aria-label="' + esc(r.label) + ' için tutar"></td></tr>';
      }).join('');
      update();
    };

    const update = () => {
      const amount = parseLira(amountEl.value);
      let sum = 0;
      let bad = '';
      payForm.querySelectorAll('.fin-alloc-in').forEach((inp) => {
        const v = parseLira(inp.value);
        if (v < 0) bad = 'Tutarlar eksi olamaz.';
        if (v > Number(inp.dataset.rem)) bad = 'Bir satıra kalan tutarından fazla dağıtılamaz.';
        sum += v;
      });
      if (!bad && sum > amount) bad = 'Dağıtılan toplam ödeme tutarını aşıyor.';
      info.classList.remove('ok', 'bad');
      if (amount <= 0) {
        info.textContent = 'Tutarı yazın.';
        submit.disabled = true;
        return;
      }
      if (bad) {
        info.textContent = bad;
        info.classList.add('bad');
        submit.disabled = true;
        return;
      }
      const credit = amount - sum;
      let txt = fmt(amount) + ' ödeme';
      if (open.length) txt += ' · taksitlere ' + fmt(sum);
      if (credit > 0) txt += ' · avans ' + fmt(credit) + (D.isFinal ? ' (sonraki taksitlere düşülür)' : ' (plan kesinleşince taksitlere düşülür)');
      info.textContent = txt;
      info.classList.add('ok');
      submit.disabled = false;
    };

    amountEl.addEventListener('input', () => { if (mode() === 'oto') renderRows(); else update(); });
    payForm.querySelectorAll('input[name="dagitim"]').forEach((r) => r.addEventListener('change', renderRows));
    if (body) body.addEventListener('input', update);
    renderRows();
  }

  // ── v50: «Ödeme al» penceresinin sol altındaki Geri ödeme düğmesi ──
  document.addEventListener('click', (e) => {
    if (!e.target.closest('[data-fin-refund-open]')) return;
    window.btModal.close('finPayModal');
    window.btModal.open('finRefundModal');
  });

  // ── İptal penceresi ──────────────────────────────────────────────
  const voidForm = document.getElementById('finVoidForm');
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-fin-void]');
    if (!b || !voidForm) return;
    voidForm.action = b.dataset.finVoid;
    voidForm.dataset.sending = '';
    voidForm.querySelectorAll('button[type="submit"]').forEach((x) => { x.disabled = false; });
    document.getElementById('finVoidLabel').textContent = b.dataset.label || '';
    document.getElementById('finVoidReason').value = '';
    window.btModal.open('finVoidModal');
  });

  // ── Makbuz resmi + WhatsApp ──────────────────────────────────────
  const shareModal = document.getElementById('finShareModal');
  if (!shareModal) return;
  const q = (sel) => shareModal.querySelector(sel);
  let current = null; // {kind, id, blob, data, file}

  const logo = new Image();
  logo.src = D.logo;

  const waPhone = (raw) => {
    let d = String(raw || '').replace(/\D+/g, '');
    if (d.length === 10 && d[0] === '5') d = '90' + d;
    else if (d.length === 11 && d.startsWith('05')) d = '9' + d;
    else if (d.length === 13 && d.startsWith('0090')) d = d.slice(2);
    return /^905\d{9}$/.test(d) ? d : '';
  };

  const wrap = (ctx, text, maxW) => {
    const words = String(text || '').split(/\s+/);
    const lines = [];
    let line = '';
    words.forEach((w) => {
      const t = line ? line + ' ' + w : w;
      if (ctx.measureText(t).width > maxW && line) { lines.push(line); line = w; } else { line = t; }
    });
    if (line) lines.push(line);
    return lines;
  };

  // v43: «Toplam borç göster» tikli mi (resim, mesaj ve yazdırma birlikte)
  const debtBox = q('[data-share-debt]');
  const showDebt = (r) => !!(debtBox && debtBox.checked && r && r.total_debt !== null && r.total_debt !== undefined);

  // tema-sabit-basla: makbuz resmi kâğıt gibi her zaman açık zeminli çizilir
  function draw(r) {
    const W = 720;
    const pad = 44;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    const isRefund = r.kind === 'iade';
    const accent = isRefund ? '#7c2d12' : '#0f2d5c';

    // Satırlar (yüksekliği önceden hesaplamak için)
    // v43: Makbuz no en üstte; Karşılığı ve kasa/banka adı resimde yok; borç yalnız tikliyse.
    const rows = [
      r.number ? ['Makbuz no', r.number] : null,
      ['Öğrenci', r.student],
      r.class ? ['Şube', r.class] : null,
      r.term ? ['Dönem', r.term] : null,
      [isRefund ? 'İade tarihi' : 'Ödeme tarihi', r.stamp || (r.date + (r.time ? ' ' + r.time : ''))],
      r.method ? ['Yöntem', r.method] : null,
      r.avans > 0 ? ['Avans', fmt(r.avans)] : null,
      r.reason ? ['Gerekçe', r.reason] : null,
      showDebt(r) ? ['Toplam borç', fmt(r.total_debt)] : null,
    ].filter(Boolean);

    ctx.font = '22px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
    let rowsH = 0;
    const wrapped = rows.map(([k, v]) => {
      const lines = wrap(ctx, v, W - pad * 2 - 170);
      rowsH += Math.max(1, lines.length) * 30 + 14;
      return [k, lines];
    });
    const H = 150 + 170 + rowsH + 120 + (r.void ? 60 : 0);
    const scale = 2;
    canvas.width = W * scale;
    canvas.height = H * scale;
    ctx.scale(scale, scale);

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = accent;
    ctx.fillRect(0, 0, W, 10);

    // Başlık
    let y = 40;
    if (logo.complete && logo.naturalWidth) {
      const lh = 64;
      const lw = Math.min(200, logo.naturalWidth * lh / logo.naturalHeight);
      ctx.drawImage(logo, pad, y, lw, lh);
    }
    ctx.textAlign = 'right';
    ctx.fillStyle = '#0f172a';
    ctx.font = '700 24px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
    ctx.fillText(r.institution.name || '', W - pad, y + 24);
    ctx.font = '18px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
    ctx.fillStyle = '#64748b';
    ctx.fillText([r.institution.phone, r.institution.web].filter(Boolean).join(' · '), W - pad, y + 52);
    y = 150;

    // Tutar kutusu (v43: yazılar ortalı; makbuz no aşağıda kendi satırında)
    ctx.fillStyle = '#f1f5f9';
    ctx.fillRect(pad, y - 20, W - pad * 2, 150);
    ctx.textAlign = 'center';
    ctx.fillStyle = accent;
    ctx.font = '700 20px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
    ctx.fillText(r.title, W / 2, y + 14);
    ctx.fillStyle = '#0f172a';
    ctx.font = '800 54px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
    ctx.fillText((isRefund ? '−' : '') + r.amount_text, W / 2, y + 78, W - pad * 2 - 44);
    ctx.fillStyle = '#475569';
    ctx.font = 'italic 17px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
    ctx.fillText(r.words, W / 2, y + 112, W - pad * 2 - 44);
    ctx.textAlign = 'left';
    y += 170;

    // Satırlar
    wrapped.forEach(([k, lines]) => {
      ctx.fillStyle = '#64748b';
      ctx.font = '20px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
      ctx.fillText(k, pad, y + 22);
      ctx.fillStyle = '#0f172a';
      ctx.font = '600 22px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
      lines.forEach((ln, i) => ctx.fillText(ln, pad + 170, y + 22 + i * 30));
      y += Math.max(1, lines.length) * 30 + 14;
      ctx.strokeStyle = '#e2e8f0';
      ctx.beginPath(); ctx.moveTo(pad, y - 6); ctx.lineTo(W - pad, y - 6); ctx.stroke();
    });

    if (r.void) {
      ctx.fillStyle = '#b91c1c';
      ctx.font = '800 30px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
      ctx.fillText('İPTAL EDİLDİ' + (r.void_at ? ' · ' + r.void_at : ''), pad, y + 40);
      y += 60;
    }

    // Alt bilgi
    ctx.fillStyle = '#94a3b8';
    ctx.font = '16px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';
    ctx.fillText('Bu belge ' + (r.collector ? r.collector + ' tarafından ' : '') + 'düzenlenmiştir.', pad, H - 60);
    ctx.fillText('Teşekkür ederiz.', pad, H - 34);
    return canvas;
  }
  // tema-sabit-bitir

  const message = (r) => {
    const name = r.student;
    if (r.kind === 'iade') {
      return name + ' için ' + r.amount_text + ' geri ödeme makbuzu (' + r.number + ') ektedir.'
        + (showDebt(r) ? ' Toplam borç: ' + fmt(r.total_debt) + '.' : '') + ' ' + (r.institution.name || '');
    }
    let t = name + ' için ' + r.date + ' tarihli ' + r.amount_text + ' ödemeniz alınmıştır. Makbuz no: ' + r.number + '.';
    if (showDebt(r)) t += ' Toplam borç: ' + fmt(r.total_debt) + '.';
    return t + ' Teşekkür ederiz. ' + (r.institution.name || '');
  };

  const log = (channel) => {
    if (!current) return;
    const body = new FormData();
    body.append('_csrf_token', csrfToken());
    body.append('kind', current.kind);
    body.append('ref_id', String(current.id));
    body.append('channel', channel);
    body.append('phone', q('[data-share-phone]').value || '');
    fetch(D.base + '/paylas-kayit', {
      method: 'POST', body, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
    }).catch(() => {});
  };

  // Telefon/tablet: paylaş menüsü (resim + mesaj birlikte). Bilgisayar: pano + WhatsApp Web.
  const isMobile = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '')
    || (navigator.maxTouchPoints > 1 && /Macintosh/i.test(navigator.userAgent || ''));
  const canCopy = () => !!(navigator.clipboard && navigator.clipboard.write && window.ClipboardItem);
  const toast = (msg, type) => { if (typeof window.showToast === 'function') window.showToast(msg, type || 'info', 6000); };

  const setStep = (step, err) => {
    q('[data-share-loading]').hidden = step !== 'loading';
    q('[data-share-error]').hidden = step !== 'error';
    q('[data-share-ready]').hidden = step !== 'ready';
    if (err) q('[data-share-error]').textContent = err;
    q('[data-share-send]').hidden = step !== 'ready' || voided;
    q('[data-share-copy]').hidden = step !== 'ready' || voided || !canCopy();
  };

  // Pencerenin altındaki «Ödemeyi iptal et» (iadede «İadeyi iptal et», en solda) ve «Makbuz yazdır» düğmeleri, açılan satırın bilgisinden kurulur.
  const printBtn = q('[data-share-print]');
  const voidBtn = q('[data-share-void]');
  const voidedNote = q('[data-share-voided]');
  let voided = false;
  let printBase = '';
  // Makbuz yazdır: tikliyse yazdırma sayfası da toplam borcu gösterir (…&borc=1)
  const setPrintHref = () => {
    if (!printBtn || !printBase) return;
    const debt = debtBox && debtBox.checked;
    printBtn.href = printBase + (debt ? (printBase.indexOf('?') >= 0 ? '&' : '?') + 'borc=1' : '');
  };
  // Bilgisayarda «Paylaş»tan sonra pencerede kalan hatırlatma (WhatsApp sekmesinde toast görünmez)
  const nextNote = q('[data-share-next]');
  const setRowActions = (src) => {
    const ds = (src && src.dataset) || {};
    voided = ds.voided === '1';
    printBase = ds.receiptUrl || '';
    if (printBtn) {
      printBtn.hidden = !printBase;
      setPrintHref();
    }
    if (voidBtn) {
      const canVoid = !!ds.voidUrl && !voided;
      voidBtn.hidden = !canVoid;
      if (canVoid) {
        voidBtn.setAttribute('data-fin-void', ds.voidUrl);
        voidBtn.dataset.label = ds.voidLabel || '';
        const sp = voidBtn.querySelector('span');
        if (sp) sp.textContent = ds.finShare === 'iade' ? 'İadeyi iptal et' : 'Ödemeyi iptal et';
      } else {
        voidBtn.removeAttribute('data-fin-void');
      }
    }
    if (voidedNote) {
      voidedNote.hidden = !voided;
      voidedNote.textContent = voided ? 'Bu kayıt iptal edildi' + (ds.voidedNote ? ': ' + ds.voidedNote : '.') : '';
    }
  };
  // İptal: önce makbuz penceresi kapanır, ardından gerekçe penceresi (yukarıdaki [data-fin-void] dinleyicisi) açılır.
  if (voidBtn) voidBtn.addEventListener('click', () => { window.btModal.close('finShareModal'); });

  // Resmi (yeniden) çizer: açılışta ve «Toplam borç göster» değişince
  async function render(kind, id, r) {
    const canvas = draw(r);
    const blob = await new Promise((ok) => canvas.toBlob(ok, 'image/png'));
    if (!blob) throw new Error('Resim oluşturulamadı.');
    current = { kind, id, blob, data: r, file: new File([blob], (r.number || 'makbuz') + '.png', { type: 'image/png' }) };
    // Önizleme data: adresiyle (sayfa güvenlik kuralı blob: resimlere izin vermiyor)
    q('[data-share-img]').src = canvas.toDataURL('image/png');
  }
  if (debtBox) {
    debtBox.addEventListener('change', async () => {
      setPrintHref();
      if (!current) return;
      try { await render(current.kind, current.id, current.data); } catch (e) { setStep('error', e.message || 'Makbuz hazırlanamadı.'); }
    });
  }

  async function openShare(kind, id, src) {
    current = null;
    setRowActions(src);
    setStep('loading');
    window.btModal.open('finShareModal');
    try {
      const path = kind === 'iade' ? '/iade-makbuz/' : '/makbuz/';
      const res = await fetch(D.base + path + encodeURIComponent(id) + '/veri', {
        credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
      });
      const json = await res.json().catch(() => null);
      if (!res.ok || !json || !json.success) throw new Error((json && json.error) || 'Makbuz okunamadı.');
      const r = json.receipt;
      if (!logo.complete) await new Promise((ok) => { logo.onload = ok; logo.onerror = ok; setTimeout(ok, 1500); });
      if (debtBox) {
        const lbl = debtBox.closest('label');
        if (lbl) lbl.hidden = r.total_debt === null || r.total_debt === undefined;
      }
      await render(kind, id, r);
      const ph = r.phone || D.phone || '';
      q('[data-share-phone]').value = window.btPhone ? window.btPhone.format(ph) : ph;
      const nativeOk = isMobile && navigator.canShare && navigator.canShare({ files: [current.file] });
      q('[data-share-steps-mobile]').hidden = !nativeOk;
      q('[data-share-steps-desktop]').hidden = !!nativeOk;
      if (nextNote) nextNote.hidden = true;
      setStep('ready');
    } catch (err) {
      setStep('error', err.message || 'Makbuz hazırlanamadı.');
    }
  }

  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-fin-share]');
    if (!b) return;
    // Satır içindeki bir bağlantıya / düğmeye basıldıysa satırı açma
    if (b.tagName === 'TR' && e.target.closest('a, button, input, select, textarea, label')) return;
    openShare(b.dataset.finShare, b.dataset.id, b);
  });
  // Klavye: satır odaktayken Enter / Boşluk makbuzu açar
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar') return;
    const row = e.target.closest && e.target.closest('tr[data-fin-share]');
    if (!row || e.target !== row) return;
    e.preventDefault();
    openShare(row.dataset.finShare, row.dataset.id, row);
  });

  const copyImage = async () => {
    if (!canCopy()) return false;
    try {
      await navigator.clipboard.write([new ClipboardItem({ 'image/png': current.blob })]);
      return true;
    } catch (e) {
      return false;
    }
  };
  const downloadImage = () => {
    const url = URL.createObjectURL(current.blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = current.file.name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 4000);
  };
  const openWhatsApp = () => {
    const phone = waPhone(q('[data-share-phone]').value);
    const text = encodeURIComponent(message(current.data));
    const url = isMobile
      ? 'https://wa.me/' + phone + '?text=' + text
      : 'https://web.whatsapp.com/send?' + (phone ? 'phone=' + phone + '&' : '') + 'text=' + text;
    // Aynı WhatsApp Web sekmesi tekrar kullanılır
    const w = window.open(url, isMobile ? '_blank' : 'btWhatsApp');
    if (w) { try { w.opener = null; } catch (e) { /* yoksay */ } }
    return !!w;
  };

  q('[data-share-send]').addEventListener('click', async () => {
    if (!current) return;
    // Telefon/tablet: paylaş menüsü
    if (isMobile && navigator.canShare && navigator.canShare({ files: [current.file] })) {
      try {
        await navigator.share({ files: [current.file], text: message(current.data) });
        log('paylas');
      } catch (e) { /* kullanıcı vazgeçti */ }
      return;
    }
    // Bilgisayar: WhatsApp Web bir sitenin dosya eklemesine izin vermez. Resim panoya alınır, sohbet mesaj
    // kutuda yazılı açılır; Ctrl+V resmi ekler ve WhatsApp kutudaki mesajı resmin açıklaması yapar (tek mesaj).
    const copied = await copyImage();
    if (!copied) downloadImage();
    const opened = openWhatsApp();
    log(isMobile ? 'whatsapp' : 'whatsapp_web');
    if (nextNote) nextNote.hidden = !(opened && copied);
    if (!opened) {
      toast('Tarayıcı yeni sekmeyi engelledi. Bu site için açılır pencerelere izin verip tekrar deneyin.', 'error');
    } else if (copied) {
      toast('Makbuz resmi kopyalandı. WhatsApp sohbetinde Enter\'a basmadan Ctrl+V ile yapıştırın; mesaj resmin altına geçer.', 'success');
    } else {
      toast('Makbuz resmi indirildi. İndirilenlerden WhatsApp sohbetine sürükleyip gönderin.', 'info');
    }
  });

  q('[data-share-copy]').addEventListener('click', async () => {
    if (!current) return;
    if (await copyImage()) {
      toast('Resim kopyalandı. WhatsApp sohbetine yapıştırın.', 'success');
      log('kopyala');
    } else {
      downloadImage();
      toast('Tarayıcı resmi kopyalamaya izin vermedi; resim indirildi.', 'error');
      log('indir');
    }
  });
})();
