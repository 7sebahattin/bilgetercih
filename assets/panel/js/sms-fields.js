/** SMS şablon alanları (v95): düğmeyle alan ekleme, örnek görünüm, gönderimde elle doldurulan alan kutuları. */
(function () {
  'use strict';
  const RE = /\{([^{}\s]{1,30})\}/g;

  function insert(area, text) {
    const a = area.selectionStart != null ? area.selectionStart : area.value.length;
    const b = area.selectionEnd != null ? area.selectionEnd : a;
    const before = area.value.slice(0, a);
    const pad = before && !/[\s(«"'“]$/.test(before) ? ' ' : '';
    area.focus();
    area.setRangeText(pad + text, a, b, 'end');
    area.dispatchEvent(new Event('input', { bubbles: true }));
  }

  document.querySelectorAll('[data-sms-fields]').forEach(box => {
    const area = document.getElementById(box.dataset.smsFields);
    const prev = document.querySelector('[data-sms-preview="' + box.dataset.smsFields + '"]');
    if (!area) return;
    if (prev) area.after(prev);
    const samples = {};
    box.querySelectorAll('[data-field]').forEach(b => {
      samples[b.dataset.field] = b.dataset.sample;
      b.addEventListener('click', () => insert(area, '{' + b.dataset.field + '}'));
    });
    const typed = () => {
      const out = {};
      document.querySelectorAll('[data-sms-var]').forEach(i => { if (i.value.trim()) out[i.dataset.smsVar] = i.value.trim(); });
      return out;
    };
    const paint = () => {
      if (!prev) return;
      const values = Object.assign({}, samples, box.dataset.live ? typed() : {});
      prev.hidden = area.value.trim() === '';
      prev.querySelector('p').textContent = area.value.replace(RE, (m, k) => values[k] || m);
    };
    area.addEventListener('input', paint);
    document.addEventListener('sms:vars', paint);
    paint();
  });

  // Gönderim ekranı: sistemin bilmediği alanlar için küçük kutular
  const vars = document.getElementById('smsVars');
  if (vars) {
    const area = document.getElementById(vars.dataset.area);
    const labels = JSON.parse(vars.dataset.labels);
    const auto = JSON.parse(vars.dataset.auto);
    const values = JSON.parse(vars.dataset.old || '{}') || {};
    const list = vars.querySelector('.sms-vars-list');
    let shown = '';
    const build = () => {
      const need = Array.from(new Set(Array.from(area.value.matchAll(RE), m => m[1]))).filter(k => auto.indexOf(k) === -1);
      if (need.join('|') === shown) return;
      shown = need.join('|');
      list.textContent = '';
      vars.hidden = need.length === 0;
      need.forEach(k => {
        const label = document.createElement('label');
        label.className = 'form-label';
        label.textContent = labels[k] || k;
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'form-control';
        input.name = 'vars[' + k + ']';
        input.dataset.smsVar = k;
        input.maxLength = 120;
        input.required = true;
        input.value = values[k] || '';
        input.addEventListener('input', () => {
          values[k] = input.value;
          document.dispatchEvent(new Event('sms:vars'));
        });
        label.appendChild(input);
        list.appendChild(label);
      });
      document.dispatchEvent(new Event('sms:vars'));
    };
    area.addEventListener('input', build);
    build();
  }

  // Kaydettikten sonra ilgili şablon açık gelsin
  if (/^#s\d+$/.test(location.hash)) {
    const d = document.getElementById(location.hash.slice(1));
    if (d) { d.open = true; d.scrollIntoView({ block: 'center' }); }
  }
})();
