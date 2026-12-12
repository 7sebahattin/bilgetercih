/**
 * Öğrenci Düzenle → «Kaydı kapat» penceresi (Finans v2, v35)
 * - İade seçilince iade alanları açılır, tutar zorunlu olur
 * - Ödeme yöntemi seçilince varsayılan hesap gelir
 * - Gönderimde onay + çift gönderim koruması
 */
(function () {
  'use strict';
  const form = document.getElementById('finCloseForm');
  if (!form) return;

  form.querySelectorAll('select[data-fin-method]').forEach((sel) => {
    const target = document.getElementById(sel.dataset.finMethod);
    const apply = () => {
      const acc = sel.selectedOptions[0] && sel.selectedOptions[0].dataset.account;
      if (target && acc && acc !== '0' && target.querySelector('option[value="' + acc + '"]')) target.value = acc;
    };
    sel.addEventListener('change', apply);
    apply();
  });

  const box = document.getElementById('finCloseRefund');
  const sync = () => {
    const on = (form.querySelector('input[name="iade_var"]:checked') || {}).value === '1';
    if (box) {
      box.hidden = !on;
      const amt = document.getElementById('finCloseRAmount');
      if (amt) amt.required = on;
    }
  };
  form.querySelectorAll('input[name="iade_var"]').forEach((r) => r.addEventListener('change', sync));
  sync();

  form.addEventListener('submit', (e) => {
    if (form.dataset.finConfirm && !window.confirm(form.dataset.finConfirm)) { e.preventDefault(); return; }
    if (form.dataset.sending === '1') { e.preventDefault(); return; }
    form.dataset.sending = '1';
    form.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = true; });
  });
})();
