/**
 * Halka açık «Ön Kayıt Formu» — adımlar, doğrulama, fotoğraf küçültme ve gönderim.
 * Görünüm: app/panel/views/on_kayit/form.php. Bu betik yüklenmezse form tek sayfa olarak normal POST ile çalışır.
 * Girilen bilgiler hiçbir tarayıcı deposuna (localStorage vb.) yazılmaz; yalnız açık sayfada durur.
 */
(function () {
  'use strict';

  const form = document.getElementById('okForm');
  if (!form) return;
  const root = document.documentElement;
  const $ = (s, el) => (el || document).querySelector(s);
  const $$ = (s, el) => Array.from((el || document).querySelectorAll(s));

  const LAST = 4;
  const MAX_VELI = 3;
  const PHOTO_MAX = 2 * 1024 * 1024;
  const PHOTO_SIDE = 1200;

  const steps = $$('.adim', form);
  const navBtns = $$('[data-adim-git]');
  const nextBtn = $('[data-devam]', form);
  const backBtn = $('[data-geri]', form);
  const sendBtn = $('[data-gonder]', form);
  const notice = $('#okBildirim');
  const live = $('[data-durum]', form);
  const veliler = $('[data-veliler]', form);
  const veliEkle = $('[data-veli-ekle]', form);
  const health = form.elements.health_notes;
  const healthBox = $('[data-saglik-onay]', form);
  const healthConsent = form.elements.saglik_onay;

  const refInput = form.elements.reference_detail;
  const refRules = JSON.parse(refInput.getAttribute('data-referans-ek'));
  let refLast = '';

  let step = 1;
  let reached = 1;        // ulaşılan en ileri adım
  let toSummary = false;  // özetten «Düzenle» ile gelindi: düğme doğrudan özete döner
  let dirty = false;
  let busy = false;
  let done = false;
  let photo = null;       // küçültülmüş fotoğraf (Blob)
  let photoWork = null;   // süren küçültme işi
  let veliSeq = veliler.children.length;
  const veliHata = $('#ok-guardians-hata');
  let veliSrv = veliHata.textContent.trim();  // sunucunun veli hatası; veli bölümünde bir şey değişince kalkar

  form.noValidate = true;

  /* ── Hata satırları ───────────────────────────────────── */

  const groupOf = (el) => el.closest('.form-group');

  function setError(el, msg) {
    const g = groupOf(el);
    if (!g) return;
    const p = $('.form-error', g);
    if (p) p.textContent = msg || '';
    $$('input:not([type=hidden]), select, textarea', g).forEach((c) => {
      if (msg) c.setAttribute('aria-invalid', 'true');
      else c.removeAttribute('aria-invalid');
    });
  }

  function setNotice(text, retry) {
    notice.hidden = !text;
    $('p', notice).textContent = text || '';
    const old = $('button', notice);
    if (old) old.remove();
    if (text && retry) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn btn-ikincil';
      b.textContent = 'Tekrar dene';
      b.addEventListener('click', () => send());
      notice.appendChild(b);
    }
  }

  /** Seçim düğmeleri (radyo grubu) form.elements'te liste olarak gelir. */
  const isChoice = (el) => el instanceof RadioNodeList;

  const label = (el) => {
    const g = groupOf(el);
    const l = g && $('.form-label', g);
    return l ? l.firstChild.textContent.trim() : '';
  };

  /** TC kimlik no sağlaması; tutmaması yalnız uyarıdır, gönderimi engellemez. */
  function tcOk(v) {
    if (!/^[1-9]\d{10}$/.test(v)) return false;
    const d = v.split('').map(Number);
    const odd = d[0] + d[2] + d[4] + d[6] + d[8];
    const even = d[1] + d[3] + d[5] + d[7];
    const sum10 = d.slice(0, 10).reduce((a, b) => a + b, 0);
    return (((odd * 7 - even) % 10) + 10) % 10 === d[9] && sum10 % 10 === d[10];
  }

  /** Kutunun hata mesajı; geçerliyse ''. */
  function problem(el) {
    // Sunucunun bulduğu hata, kutu değişene kadar geçerli kalır
    if (el._srv && el._srv.value === el.value) return el._srv.msg;
    const v = (el.value || '').trim();
    if (el.type === 'radio') return '';
    if (el.type === 'checkbox') {
      if (!el.required || el.checked) return '';
      return el.name === 'kvkk_onay'
        ? 'Formu göndermek için KVKK metnini onaylayın.'
        : 'Sağlık bilgisini kaydedebilmemiz için onay verin ya da yukarıdaki alanı boşaltın.';
    }
    if (el.name === 'birth_date') return birthProblem(el);
    if (v === '') {
      if (!el.required) return '';
      if (el.name === 'veli_relationship[]') return 'Yakınlığı seçin.';
      if (el.type === 'tel') return 'Cep telefonunu yazın.';
      if (el.hasAttribute('data-tc')) return 'TC kimlik numarasını yazın.';
      if (el === refInput) return 'Arkadaşınızın adını yazın.';
      return label(el) + ' alanını doldurun.';
    }
    if (el.type === 'tel' && !(window.btPhone ? window.btPhone.normalize(v) : /^0?5\d{9}$/.test(v.replace(/\D/g, '')))) {
      return 'Telefon 5 ile başlayan 10 rakam olmalı: 5xx xxx xx xx';
    }
    if (el.hasAttribute('data-tc') && !/^\d{11}$/.test(v)) return 'TC kimlik numarası 11 rakam olmalı.';
    if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return 'E-posta adresini kontrol edin. Örnek: ad@ornek.com';
    return '';
  }

  const controls = (box) => $$('input:not([type=hidden]):not([type=file]), select, textarea', box)
    .filter((el) => el.name && (el.name === 'birth_date' || !el.closest('[hidden]')));

  /** Adımı doğrular; ilk hatalı kutuyu döndürür. */
  function validate(n) {
    if (n === 3) dropEmptyGuardians();
    let first = null;
    controls(steps[n - 1]).forEach((el) => {
      const msg = problem(el);
      setError(el, msg);
      if (msg && !first) first = el;
    });
    if (n === 3 && veliSrv) {
      veliHata.textContent = veliSrv;
      if (!first) first = field(cards()[0], 'veli_relationship');
    }
    return first;
  }

  function focusOn(el) {
    if (!el) return;
    let t = el;
    if (el.name === 'birth_date') t = dob.parts.find((p) => !p.value) || dob.parts[0];
    if (el.type === 'file') t = el;
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    (groupOf(t) || t).scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' });
    t.focus({ preventScroll: true });
  }

  function reportErrors(first) {
    const n = $$('.form-error', steps[step - 1]).filter((p) => p.textContent !== '').length;
    live.textContent = n > 1 ? n + ' alanı kontrol edin.' : '';
    focusOn(first);
  }

  /* ── Adımlar ──────────────────────────────────────────── */

  function show(n, opt) {
    opt = opt || {};
    const back = n < step;
    const moved = n !== step;
    step = n;
    reached = Math.max(reached, n);
    if (n === LAST) { toSummary = false; buildSummary(); }
    steps.forEach((s, i) => {
      s.classList.toggle('is-aktif', i + 1 === n);
      s.classList.toggle('is-ileri', moved && !back && i + 1 === n);
      s.classList.toggle('is-geri', moved && back && i + 1 === n);
    });
    navBtns.forEach((b, i) => {
      const k = i + 1;
      b.disabled = k > reached;
      b.classList.toggle('is-tamam', k < n || (k !== n && k < reached));
      if (k === n) b.setAttribute('aria-current', 'step');
      else b.removeAttribute('aria-current');
    });
    root.classList.toggle('son-adim', n === LAST);
    root.classList.toggle('ileri-adim', n > 1);
    backBtn.hidden = n === 1;
    nextBtn.textContent = toSummary ? 'Kontrole dön' : 'Devam et';
    live.textContent = '';
    if (moved && !opt.keepScroll) {
      const h = $('h2', steps[n - 1]);
      window.scrollTo(0, 0);
      h.focus({ preventScroll: true });
    }
  }

  function go(n, opt) {
    if (n === step) return;
    show(n, opt);
    history.pushState({ okAdim: n }, '');
  }

  function next() {
    const first = validate(step);
    if (first) { reportErrors(first); return; }
    if (toSummary) {
      const bad = firstInvalidStep(LAST - 1);
      if (!bad) { go(LAST); return; }
      go(bad.step);
      reportErrors(bad.el);
      return;
    }
    go(Math.min(step + 1, LAST));
  }

  /** 1..limit arasında ilk hatalı adım. */
  function firstInvalidStep(limit) {
    for (let n = 1; n <= limit; n++) {
      const el = validate(n);
      if (el) return { step: n, el: el };
    }
    return null;
  }

  nextBtn.addEventListener('click', next);
  backBtn.addEventListener('click', () => { if (!busy) { toSummary = false; go(step - 1); } });
  navBtns.forEach((b) => b.addEventListener('click', () => {
    const n = Number(b.getAttribute('data-adim-git'));
    if (busy || n === step) return;
    if (n > step) {
      const bad = firstInvalidStep(n - 1);
      if (bad) { go(bad.step); reportErrors(bad.el); return; }
    }
    toSummary = false;
    go(n);
  }));
  // Telefonun geri tuşu bir önceki adıma döner, sayfadan çıkmaz
  window.addEventListener('popstate', (e) => {
    if (busy || done) return;
    toSummary = false;
    show(Math.min((e.state && e.state.okAdim) || 1, reached));
  });
  history.replaceState({ okAdim: 1 }, '');

  // Enter / klavyedeki «İleri»: sıradaki kutuya geçer, son kutuda adımı ilerletir
  form.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter' || e.defaultPrevented || e.isComposing) return;
    const t = e.target;
    if (t.tagName !== 'INPUT' || t.type === 'checkbox' || t.type === 'radio' || t.type === 'file') return;
    e.preventDefault();
    const list = controls(steps[step - 1]).concat(step === 1 ? dob.parts : [])
      .filter((el) => el.offsetParent !== null)
      .sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
    const following = list[list.indexOf(t) + 1];
    if (following) following.focus();
    else if (step < LAST) next();
  });

  /* ── Doğum tarihi: gün / ay / yıl ─────────────────────── */

  const dob = (function () {
    const el = form.elements.birth_date;
    const g = groupOf(el);
    const lab = $('.form-label', g);
    const box = document.createElement('div');
    const now = new Date().getFullYear();
    const months = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    const pad = (n) => (n < 10 ? '0' : '') + n;
    box.className = 'tarih';
    box.setAttribute('role', 'group');
    lab.id = 'ok-birth_date-etiket';
    box.setAttribute('aria-labelledby', lab.id);

    function make(name, first, items, ac) {
      const s = document.createElement('select');
      s.className = 'form-control';
      s.id = 'ok-birth-' + name;
      s.setAttribute('aria-label', first);
      s.setAttribute('aria-required', 'true');
      s.setAttribute('aria-describedby', 'ok-birth_date-hata');
      s.setAttribute('autocomplete', ac);
      s.add(new Option(first, ''));
      items.forEach((i) => s.add(new Option(i[1], i[0])));
      box.appendChild(s);
      return s;
    }
    const range = (a, b) => { const r = []; for (let i = a; a <= b ? i <= b : i >= b; i += a <= b ? 1 : -1) r.push(i); return r; };
    const d = make('gun', 'Gün', range(1, 31).map((i) => [String(i), String(i)]), 'bday-day');
    const m = make('ay', 'Ay', months.map((t, i) => [String(i + 1), t]), 'bday-month');
    const y = make('yil', 'Yıl', range(now - 7, now - 80).map((i) => [String(i), String(i)]), 'bday-year');

    if (/^\d{4}-\d{2}-\d{2}$/.test(el.value)) {
      const p = el.value.split('-').map(Number);
      y.value = String(p[0]); m.value = String(p[1]); d.value = String(p[2]);
    }
    el.hidden = true;
    el.insertAdjacentElement('afterend', box);
    lab.htmlFor = d.id;

    const real = () => {
      const t = new Date(Number(y.value), Number(m.value) - 1, Number(d.value));
      return t.getMonth() === Number(m.value) - 1;
    };
    const full = () => d.value && m.value && y.value;
    box.addEventListener('change', () => {
      el.value = full() && real() ? y.value + '-' + pad(m.value) + '-' + pad(d.value) : '';
      if (full()) setError(el, birthProblem(el));
    });
    return { parts: [d, m, y], full: full };
  })();

  function birthProblem(el) {
    if (el.value) return '';
    return dob.full() ? 'Bu ayda böyle bir gün yok, tarihi kontrol edin.' : 'Gün, ay ve yılı seçin.';
  }

  /* ── Yazarken / kutudan çıkınca ───────────────────────── */

  function warn(el, text) {
    const g = groupOf(el);
    const p = g && $('[data-uyari]', g);
    if (p && p.textContent !== text) p.textContent = text;
  }

  function softChecks(el) {
    if (el.hasAttribute('data-tc')) {
      const v = el.value.trim();
      warn(el, v.length === 11 && !tcOk(v) ? 'Bu numara TC kimlik numarası düzenine uymuyor. Kimlikteki numarayla karşılaştırın.' : '');
    }
    if (el.name === 'veli_phone[]' || el.name === 'phone') {
      const own = form.elements.phone.value;
      $$('[name="veli_phone[]"]', veliler).forEach((p) => warn(p, p.value.length === 13 && p.value === own
        ? 'Öğrencinin telefonuyla aynı. Velinin kendi numarası varsa onu yazın.' : ''));
    }
  }

  form.addEventListener('input', (e) => {
    const el = e.target;
    dirty = true;
    if (veliSrv && veliler.contains(el)) clearVeliSrv();
    if (el.hasAttribute('data-tc')) {
      const v = el.value.replace(/\D+/g, '').slice(0, 11);
      if (v !== el.value) el.value = v;
    }
    if (el === health) syncHealth();
    // Hatalı kutu düzelince uyarı hemen kalkar
    if (el.getAttribute('aria-invalid') === 'true' && el.name && problem(el) === '') setError(el, '');
    softChecks(el);
  });

  form.addEventListener('change', (e) => {
    const el = e.target;
    dirty = true;
    if (el.name === 'photo') { pickPhoto(el); return; }
    if (!el.name || el.name === 'birth_date') return;
    if (el.type === 'checkbox' || (el.value || '').trim() !== '') setError(el, problem(el));
    if (el.name === 'veli_relationship[]' && el.value !== '') prefillGuardian(el);
    softChecks(el);
  });

  // Seçim düğmeleri isteğe bağlıdır: seçili olana yeniden basmak seçimi kaldırır
  const radios = $$('.secim input', form);
  radios.forEach((r) => { r._on = r.checked; });
  form.addEventListener('click', (e) => {
    const r = e.target;
    if (r.type !== 'radio') return;
    if (r._on) { r.checked = false; dirty = true; setError(r, ''); }
    radios.forEach((o) => { if (o.name === r.name) o._on = o.checked; });
    if (r.name === 'reference_source') syncReference(r.checked);
  });

  /** «Arkadaş Tavsiyesi» → arkadaşın adı (zorunlu), «Diğer» → serbest yazı; ötekilerde kutu gizli. */
  function syncReference(focus) {
    const v = form.elements.reference_source.value;
    const rule = refRules[v];
    const g = groupOf(refInput);
    if (v !== refLast) { if (refLast) refInput.value = ''; setError(refInput, ''); }
    refLast = v;
    g.hidden = !rule;
    refInput.required = !!(rule && rule[1]);
    if (!rule) return;
    const l = $('.form-label', g);
    l.textContent = rule[0] + ' ';
    const s = document.createElement('span');
    s.className = rule[1] ? 'req' : 'opt';
    s.textContent = rule[1] ? '*' : '(isteğe bağlı)';
    if (rule[1]) s.setAttribute('aria-hidden', 'true');
    l.append(s);
    if (focus && window.matchMedia('(hover: hover)').matches && !radios.some((r) => r.matches(':focus-visible'))) refInput.focus();
  }

  function clearVeliSrv() {
    veliSrv = '';
    veliHata.textContent = '';
  }

  function syncHealth() {
    const on = health.value.trim() !== '';
    healthBox.hidden = !on;
    healthConsent.required = on;
    if (!on) { healthConsent.checked = false; setError(healthConsent, ''); }
  }

  /* ── Veliler ──────────────────────────────────────────── */

  const cards = () => $$('[data-veli]', veliler);
  const field = (card, name) => $('[name="' + name + '[]"]', card);

  function renumber() {
    const list = cards();
    list.forEach((c, i) => { $('[data-veli-no]', c).textContent = String(i + 1); });
    veliEkle.hidden = list.length >= MAX_VELI;
  }

  veliEkle.addEventListener('click', () => {
    if (cards().length >= MAX_VELI) return;
    const t = document.createElement('div');
    t.innerHTML = $('#veliSablon').innerHTML.replace(/__I__/g, String(++veliSeq)).replace(/__NO__/g, String(cards().length + 1));
    const card = t.firstElementChild;
    veliler.appendChild(card);
    renumber();
    field(card, 'veli_relationship').focus();
  });

  veliler.addEventListener('click', (e) => {
    if (!e.target.closest('[data-veli-kaldir]')) return;
    e.target.closest('[data-veli]').remove();
    clearVeliSrv();
    renumber();
    live.textContent = 'Veli kaldırıldı.';
    veliEkle.focus();
  });

  /** Eklenip hiç doldurulmamış 2. / 3. veli formu engellemez, kaldırılır. */
  function dropEmptyGuardians() {
    cards().slice(1).forEach((c) => {
      if (controls(c).every((el) => el.value.trim() === '')) c.remove();
    });
    renumber();
  }

  /** Anne / baba seçilince 1. adımda yazılan ad gelir; elle yazılan ad değişmez. */
  function prefillGuardian(sel) {
    const card = sel.closest('[data-veli]');
    const first = field(card, 'veli_first_name');
    const last = field(card, 'veli_last_name');
    const src = { anne: form.elements.anne_adi, baba: form.elements.baba_adi }[sel.value];
    const name = src ? src.value.trim() : '';
    const note = $('[data-dolduruldu]', card);
    if (first.value.trim() !== '' && first.value !== card._auto) return;
    first.value = name;
    card._auto = name;
    if (name !== '') setError(first, '');
    if (name !== '' && last.value.trim() === '') { last.value = form.elements.last_name.value.trim(); setError(last, ''); }
    note.textContent = name !== '' ? 'Ad ve soyadı öğrenci bilgilerinden doldurduk, farklıysa değiştirin.' : '';
  }

  /* ── Fotoğraf ─────────────────────────────────────────── */

  const preview = $('[data-foto-onizleme]', form);
  const emptyPreview = preview.innerHTML;
  const photoInput = form.elements.photo;
  const photoBtn = $('[data-foto-dugme]', form);
  const photoRemove = $('[data-foto-kaldir]', form);
  const photoHint = $('#ok-photo-ipucu');
  const photoHintText = photoHint.textContent;

  function clearPhoto() {
    photo = null;
    photoInput.value = '';
    preview.innerHTML = emptyPreview;
    photoBtn.textContent = 'Fotoğraf seç';
    photoRemove.hidden = true;
    photoHint.textContent = photoHintText;
  }
  photoRemove.addEventListener('click', () => { clearPhoto(); setError(photoInput, ''); photoInput.focus(); });

  const readUrl = (blob) => new Promise((ok, no) => {
    const r = new FileReader();
    r.onload = () => ok(r.result);
    r.onerror = no;
    r.readAsDataURL(blob);
  });
  const loadImg = (src) => new Promise((ok, no) => {
    const i = new Image();
    i.onload = () => ok(i);
    i.onerror = no;
    i.src = src;
  });
  const toJpeg = (canvas, q) => new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', q));

  /** Telefon fotoğrafını uzun kenarı 1200 px JPEG'e küçültür. */
  async function shrink(file) {
    const img = await loadImg(await readUrl(file));
    const k = Math.min(1, PHOTO_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(img.naturalWidth * k));
    c.height = Math.max(1, Math.round(img.naturalHeight * k));
    const x = c.getContext('2d');
    x.fillStyle = '#fff';
    x.fillRect(0, 0, c.width, c.height);
    x.drawImage(img, 0, 0, c.width, c.height);
    let blob = await toJpeg(c, 0.86);
    if (blob && blob.size > PHOTO_MAX) blob = await toJpeg(c, 0.6);
    return blob;
  }

  function pickPhoto(input) {
    const file = input.files && input.files[0];
    if (!file) return;  // seçim penceresi vazgeçilerek kapatıldı: eldeki fotoğraf kalır
    setError(input, '');
    photoHint.textContent = 'Fotoğraf hazırlanıyor…';
    const work = (async () => {
      let blob = null;
      let src = '';
      try {
        blob = await shrink(file);
        if (blob) src = await readUrl(blob);
      } catch (err) { blob = null; }
      if (photoWork !== work) return;
      if (!blob || blob.size > PHOTO_MAX) {
        const big = file.size > PHOTO_MAX && /^image\/(jpeg|png|webp)$/.test(file.type);
        clearPhoto();
        setError(input, big ? 'Fotoğraf 2 MB’tan büyük. Daha küçük bir fotoğraf seçin.' : 'Bu dosya açılamadı. JPG, PNG ya da WebP bir fotoğraf seçin.');
        return;
      }
      photo = blob;
      const img = new Image();
      img.alt = '';
      img.src = src;
      preview.replaceChildren(img);
      photoBtn.textContent = 'Değiştir';
      photoRemove.hidden = false;
      photoHint.textContent = 'Fotoğraf eklendi.';
    })();
    photoWork = work;
  }

  /* ── Özet ─────────────────────────────────────────────── */

  const text = (el) => {
    if (!el) return '';
    if (isChoice(el)) {
      const on = Array.from(el).find((r) => r.checked);
      return on ? on.nextElementSibling.textContent.trim() : '';
    }
    if (el.tagName === 'SELECT') return el.value === '' ? '' : el.selectedOptions[0].textContent.trim();
    return el.value.trim();
  };

  function buildSummary() {
    const f = form.elements;
    const birth = f.birth_date.value.split('-').reverse().join('.');
    const join = (a, b) => (text(a) + ' ' + text(b)).trim();
    const blocks = [
      [1, 'Öğrenci', [[
        ['Ad soyad', join(f.first_name, f.last_name)], ['TC kimlik no', text(f.tc_no)], ['Cep telefonu', text(f.phone)],
        ['Doğum tarihi', birth], ['Anne adı', text(f.anne_adi)], ['Baba adı', text(f.baba_adi)], ['E-posta', text(f.email)],
        ['Cinsiyet', text(f.gender)], ['Kan grubu', text(f.blood_type)], ['Fotoğraf', photo ? 'Eklendi' : ''],
      ]]],
      [2, 'Okul', [[
        ['Okul sınıfı', text(f.school_grade)], ['Alan', text(f.department_field)], ['Okul adı', text(f.school_name)],
        ['Bizi duyduğu yer', [text(f.reference_source), refRules[f.reference_source.value] ? text(refInput) : ''].filter(Boolean).join(': ')],
      ]]],
      [3, 'Veli', cards().map((c) => [
        [text(field(c, 'veli_relationship')) || 'Veli', join(field(c, 'veli_first_name'), field(c, 'veli_last_name'))],
        ['Cep telefonu', text(field(c, 'veli_phone'))], ['TC kimlik no', text(field(c, 'veli_tc_no'))],
      ])],
    ];
    const out = $('[data-ozet-icerik]', form);
    out.replaceChildren();
    blocks.forEach(([n, title, lists]) => {
      const s = document.createElement('section');
      const head = document.createElement('div');
      head.className = 'ozet-bas';
      const h = document.createElement('h4');
      h.textContent = title;
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'link-btn';
      b.textContent = 'Düzenle';
      b.setAttribute('aria-label', title + ' bilgilerini düzenle');
      b.addEventListener('click', () => { if (!busy) { toSummary = true; go(n); } });
      head.append(h, b);
      s.append(head);
      let any = false;
      lists.forEach((rows) => {
        const dl = document.createElement('dl');
        rows.filter((r) => r[1] !== '').forEach((r) => {
          const dt = document.createElement('dt');
          const dd = document.createElement('dd');
          dt.textContent = r[0];
          dd.textContent = r[1];
          dl.append(dt, dd);
          any = true;
        });
        if (dl.children.length) s.append(dl);
      });
      if (!any) {
        const p = document.createElement('p');
        p.className = 'form-hint';
        p.textContent = 'Bilgi girmediniz. Bu bölüm isteğe bağlı.';
        s.append(p);
      }
      out.append(s);
    });
    $('[data-ozet]', form).hidden = false;
  }

  /* ── Gönderim ─────────────────────────────────────────── */

  function newSubmitId(id) {
    const el = form.elements._submit_id;
    if (!el) return;
    if (!id) {
      const a = crypto.getRandomValues(new Uint8Array(16));
      id = Array.from(a, (b) => ('0' + b.toString(16)).slice(-2)).join('');
    }
    el.value = id;
  }

  function setBusy(on) {
    busy = on;
    form.setAttribute('aria-busy', on ? 'true' : 'false');
    sendBtn.setAttribute('aria-disabled', on ? 'true' : 'false');
    backBtn.disabled = on;
    sendBtn.innerHTML = on ? '<span class="donen" aria-hidden="true"></span>Gönderiliyor…' : 'Formu gönder';
    if (on) live.textContent = 'Form gönderiliyor.';
    else live.textContent = '';
  }

  /** Sayfayı arka planda alıp güvenlik jetonlarını tazeler. Form artık açık değilse false. */
  async function refreshTokens() {
    const r = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } });
    const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
    const meta = doc.querySelector('meta[name="csrf-token"]');
    if (!doc.getElementById('okForm') || !meta) return false;
    const token = meta.getAttribute('content');
    $('meta[name="csrf-token"]').setAttribute('content', token);
    form.elements._csrf_token.value = token;
    const sid = doc.querySelector('#okForm [name="_submit_id"]');
    newSubmitId(sid ? sid.value : '');
    return true;
  }

  function leave(url) {
    done = true;
    if (url) location.replace(url);
    else location.reload();
  }

  function fail(msg, retry) {
    setBusy(false);
    setNotice(msg, retry);
    notice.scrollIntoView({ block: 'center' });
    notice.focus({ preventScroll: true });
  }

  /** Sunucunun alan hatalarını yerine yazar ve ilk hatalı adıma gider. */
  function applyErrors(errors, fallback) {
    const left = [];
    let first = null;
    Object.keys(errors || {}).forEach((key) => {
      const msg = String(errors[key] || '');
      if (!msg) return;
      if (key === 'guardians') {
        veliSrv = msg;
        veliHata.textContent = msg;
        if (!first || first.step > 3) first = { step: 3, el: field(cards()[0], 'veli_relationship') };
        return;
      }
      const named = form.elements[key];
      const el = named && isChoice(named) ? named[0] : named;
      const sec = el && el.closest && el.closest('.adim');
      if (!sec) { left.push(msg); return; }
      setError(el, msg);
      if (!['file', 'checkbox', 'radio'].includes(el.type)) el._srv = { value: el.value, msg: msg };
      const n = Number(sec.getAttribute('data-adim'));
      if (!first || n < first.step) first = { step: n, el: el };
    });
    if (!first) { fail(left.join(' ') || fallback || 'Form kaydedilemedi. Bilgileri kontrol edip tekrar deneyin.'); return; }
    setBusy(false);
    setNotice(left.join(' '));
    toSummary = first.step < LAST;
    if (first.step !== step) go(first.step); else show(step);
    reportErrors(first.el);
  }

  async function send(isRetry) {
    if (busy && !isRetry) return;
    if (!isRetry) {
      setNotice('');
      const bad = firstInvalidStep(LAST);
      if (bad) {
        if (bad.step !== step) { toSummary = true; go(bad.step); }
        reportErrors(bad.el);
        return;
      }
      setBusy(true);
    }
    if (photoWork) await photoWork;

    let res;
    let data = null;
    try {
      const fd = new FormData(form);
      fd.delete('photo');
      if (photo) fd.append('photo', photo, 'fotograf.jpg');
      res = await fetch(form.action, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      });
      data = await res.json().catch(() => null);
    } catch (err) {
      // Jeton değişmez: istek sunucuya ulaşmış olsa bile ikinci kez kaydedilmez
      fail('Bağlantı kurulamadı. Bilgileriniz bu sayfada duruyor; internetinizi kontrol edip tekrar deneyin.', true);
      return;
    }

    if (res.ok && data && data.success) { leave(data.redirect); return; }
    if (res.status === 410) { leave(); return; }
    if (res.status === 419 || res.status === 409) {
      let open = null;
      try { open = await refreshTokens(); } catch (err) { /* ağ hatası: aşağıda */ }
      if (open === false) { leave(); return; }
      if (open && !isRetry) { await send(true); return; }
      fail('Sayfa uzun süre açık kaldığı için form gönderilemedi. Bilgileriniz duruyor, tekrar deneyin.', true);
      return;
    }
    newSubmitId();
    if (res.status === 422) { applyErrors(data && data.errors, data && data.error); return; }
    if (res.status === 413) {
      clearPhoto();
      applyErrors({ photo: 'Fotoğraf çok büyük olduğu için gönderilemedi. Başka bir fotoğraf seçin ya da fotoğrafsız gönderin.' });
      return;
    }
    fail((data && data.error) || 'Form şu anda kaydedilemedi. Bilgileriniz bu sayfada duruyor, biraz sonra tekrar deneyin.', true);
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (step < LAST) next();
    else send();
  });

  window.addEventListener('beforeunload', (e) => {
    if (!dirty || done) return;
    e.preventDefault();
    e.returnValue = '';
  });

  /* ── Açılış ───────────────────────────────────────────── */

  syncHealth();
  syncReference(false);
  renumber();
  // Sunucu hatayla geri çizdiyse (JavaScript sonradan açıldıysa) ilk hatalı adımdan başla
  const serverErr = $$('.adim .form-error').find((p) => p.textContent.trim() !== '');
  const start = serverErr ? Number(serverErr.closest('.adim').getAttribute('data-adim')) : 1;
  if (start > 1) { reached = LAST; go(start); } else show(1);
})();
