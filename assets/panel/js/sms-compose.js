/** SMS / WhatsApp gönderim ekranı (v97): alıcı seçimi, hazır listeler, gönderim öncesi özet penceresi. */
(function () {
  'use strict';
  const form = document.getElementById('smsForm');
  if (!form) return;
  const base = form.dataset.base || '';
  const $ = id => document.getElementById(id);
  const el = (tag, text, cls) => {
    const n = document.createElement(tag);
    if (text != null) n.textContent = text;
    if (cls) n.className = cls;
    return n;
  };
  const getJson = (url, opt) => fetch(base + url, Object.assign({ headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' }, opt))
    .then(r => r.json().catch(() => ({ success: false, error: 'Sunucudan yanıt alınamadı. Sayfayı yenileyip tekrar deneyin.' })));

  /* ── Alıcı türü ─────────────────────────────────────────── */
  const who = () => (form.querySelector('input[name="who"]:checked') || {}).value || '';
  const roles = Array.from(form.querySelectorAll('input[name="roles[]"]'));
  const classes = Array.from(form.querySelectorAll('input[name="classes[]"]'));
  const all = $('smsAllClasses');
  const paint = () => {
    const w = who();
    form.querySelectorAll('[data-who]').forEach(n => { n.hidden = n.dataset.who.split(' ').indexOf(w) === -1; });
    $('smsPrimary').hidden = !roles.some(r => r.value === 'veli' && r.checked);
    if (all) {
      const n = classes.filter(c => c.checked).length;
      all.checked = n > 0 && n === classes.length;
      all.indeterminate = n > 0 && n < classes.length;
    }
  };
  if (all) all.addEventListener('change', () => classes.forEach(c => { c.checked = all.checked; }));
  form.addEventListener('change', paint);

  /* ── Tek tek öğrenci ────────────────────────────────────── */
  const picked = new Map();
  const list = $('smsPicked');
  const paintPicked = () => {
    list.textContent = '';
    picked.forEach(s => {
      const li = el('li');
      const box = el('span');
      box.append(el('b', s.name), el('small', s.info || ''));
      const x = el('button', '×');
      x.type = 'button';
      x.setAttribute('aria-label', s.name + ' çıkar');
      x.addEventListener('click', () => { picked.delete(s.id); paintPicked(); });
      li.append(box, x);
      list.append(li);
    });
    $('smsPickedCount').textContent = picked.size ? picked.size + ' öğrenci seçili' : 'Henüz öğrenci seçilmedi.';
    $('smsClear').hidden = !picked.size;
    form.elements.students.value = Array.from(picked.keys()).join(',');
  };
  const add = s => { if (!picked.has(s.id)) picked.set(s.id, s); };
  JSON.parse(list.dataset.students || '[]').forEach(add);
  $('smsClear').addEventListener('click', () => { picked.clear(); paintPicked(); });

  form.querySelectorAll('[data-list]').forEach(b => b.addEventListener('click', () => {
    b.disabled = true;
    getJson('/panel/sms/gonder/liste?liste=' + encodeURIComponent(b.dataset.list))
      .then(d => {
        if (!d.success) return fail(d.error);
        fail(d.students.length ? '' : 'Bu listede şu an öğrenci yok.');
        d.students.forEach(add);
        paintPicked();
      })
      .catch(() => fail('Bağlantı kurulamadı.'))
      .finally(() => { b.disabled = false; });
  }));

  const find = $('smsFind');
  const found = $('smsFound');
  let timer = 0;
  let turn = 0;
  const hideFound = () => { found.hidden = true; found.textContent = ''; };
  const pick = b => { add({ id: Number(b.dataset.id), name: b.dataset.name, info: b.dataset.info }); paintPicked(); find.value = ''; hideFound(); find.focus(); };
  find.addEventListener('input', () => {
    clearTimeout(timer);
    const q = find.value.trim();
    const mine = ++turn;
    if (q.length < 2) return hideFound();
    timer = setTimeout(() => getJson('/panel/ogrenciler/hizli-ara?q=' + encodeURIComponent(q)).then(d => {
      if (mine !== turn) return;
      found.textContent = '';
      (d.results || []).forEach(r => {
        const b = el('button');
        b.type = 'button';
        b.dataset.id = r.id;
        b.dataset.name = r.name;
        b.dataset.info = [r.meta, r.passive ? 'Pasif' : ''].filter(Boolean).join(' · ');
        b.append(el('b', r.name), el('small', b.dataset.info));
        b.addEventListener('click', () => pick(b));
        found.append(b);
      });
      if (!found.children.length) found.append(el('p', d.error || 'Öğrenci bulunamadı.'));
      found.hidden = false;
    }).catch(hideFound), 250);
  });
  find.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault(); // formu göndermesin; ilk sonucu ekler
      const first = found.querySelector('button');
      if (first) pick(first);
    } else if (e.key === 'Escape') hideFound();
  });
  document.addEventListener('click', e => { if (!e.target.closest('.sms-find')) hideFound(); });

  /* ── Şablon ─────────────────────────────────────────────── */
  const tpl = $('templateSelect');
  const area = $('messageArea');
  if (tpl) tpl.addEventListener('change', () => {
    if (!tpl.value) return;
    area.value = tpl.value;
    form.elements.template_label.value = tpl.selectedOptions[0].textContent.trim();
    area.dispatchEvent(new Event('input', { bubbles: true }));
  });

  /* ── Özet penceresi ─────────────────────────────────────── */
  const error = $('smsError');
  function fail(text) { error.textContent = text || ''; error.hidden = !text; }
  const names = (label, list) => {
    if (!list.length) return null;
    const d = el('details', null, 'sms-skip');
    d.append(el('summary', label), el('p', list.slice(0, 60).join(', ') + (list.length > 60 ? ' … ve ' + (list.length - 60) + ' kişi daha' : '')));
    return d;
  };
  const row = (label, value) => {
    const d = el('div');
    d.append(el('span', label), el('b', value));
    return d;
  };
  let confirmed = false;
  const confirmBtn = $('smsConfirm');

  const show = d => {
    const body = $('smsModalBody');
    const sms = d.channel === 'sms';
    body.textContent = '';
    if (d.closed) body.append(el('p', d.closed, 'sms-error'));
    body.append(el('p', d.audience, 'text-sm text-muted sms-aud'));
    const sum = el('div', null, 'sms-check');
    sum.append(row('Mesaj gidecek numara', d.count));
    if (sms) sum.append(row('Tahmini SMS adedi (kredi)', d.parts));
    const bal = row('Kalan bakiye', 'Soruluyor…');
    sum.append(bal);
    body.append(sum);
    const warn = el('p', '', 'sms-error');
    warn.hidden = true;
    body.append(warn);
    if (d.long > 1) body.append(el('p', 'Metin uzun olduğu için bir kişiye ' + d.long + ' SMS\'e kadar kredi düşer.', 'text-sm text-muted'));
    [names(d.no_phone.length + ' kişinin cep telefonu yok ya da hatalı, atlanacak', d.no_phone),
      names(d.skipped.length + ' kişi atlanacak: «' + d.blank.join('», «') + '» bilgisi boş', d.skipped)].forEach(n => { if (n) body.append(n); });
    if (d.skipped.length && d.blank.indexOf('Veli adı') !== -1) body.append(el('p', 'Öğrenciye ve öğretmene de gidecekse «Veli adı» yerine «Alıcının adı» düğmesini kullanın.', 'text-sm text-muted'));
    body.append(el('p', 'Gidecek mesajlardan örnekler', 'ann-set-title'));
    d.samples.forEach(s => {
      const box = el('div', null, 'sms-sample');
      box.append(el('small', s.to), el('p', s.message));
      body.append(box);
    });
    confirmBtn.disabled = !!d.closed;
    confirmBtn.textContent = d.count + ' numaraya gönder';
    window.btModal.open('smsModal');
    getJson('/panel/sms/bakiye').then(b => {
      const known = sms ? (b.sms_credit_known !== false) : (b.wp_credit_known === true);
      const credit = b.success && known ? Number(sms ? b.sms_credit : b.wp_credit) : NaN;
      bal.lastChild.textContent = Number.isFinite(credit) ? String(credit) : (b.success && !known ? 'Bilgi yok' : 'Öğrenilemedi');
      if (Number.isFinite(credit) && credit < d.parts) {
        warn.textContent = 'Bakiye bu gönderim için yetmeyebilir.';
        warn.hidden = false;
      }
    }).catch(() => { bal.lastChild.textContent = 'Öğrenilemedi'; });
  };

  const btn = $('smsPreviewBtn');
  form.addEventListener('submit', e => {
    if (confirmed) return;
    e.preventDefault();
    fail('');
    btn.disabled = true;
    getJson('/panel/sms/gonder/onizle', { method: 'POST', body: new FormData(form) }).then(d => {
      if (!d.success) return fail(d.error || d.message || 'Özet hazırlanamadı.');
      form.elements.preview_key.value = d.key;
      show(d);
    }).catch(() => fail('Bağlantı kurulamadı.')).finally(() => { btn.disabled = false; });
  });
  confirmBtn.addEventListener('click', () => {
    confirmed = true;
    confirmBtn.disabled = true;
    confirmBtn.textContent = 'Gönderiliyor…';
    form.requestSubmit();
  });
  // Geri tuşuyla dönülürse yeniden gönderilebilsin
  window.addEventListener('pageshow', e => { if (e.persisted) { confirmed = false; window.btModal.close('smsModal'); } });

  paint();
  paintPicked();
})();
