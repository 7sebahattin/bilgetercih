/**
 * Bilge Tercih — Türkçe BÜYÜK HARF veri girişi (v27)
 * ─────────────────────────────────────────────────────────────
 * Varsayılan AÇIK: her <input type="text|search"> ve <textarea> yazarken
 * Türkçe kurala göre büyür (i→İ, ı→I). Sonradan eklenen modallar ve satırlar dahil.
 *
 * İstisna: alana ya da üstündeki forma/kaba data-buyuk-harf="hayir".
 * Ayrıca şifre, PIN, e-posta, kullanıcı adı, web adresi, jeton ve seans alanları
 * adlarından tanınıp hiç dokunulmaz. Seçim kutuları (select) ve gizli alanlar etkilenmez.
 *
 * Sunucu tarafı aynı kuralı core/TrUpper.php ile uygular (bu dosya yalnız görünüm + ilk katman).
 * CSS text-transform kullanmayın: gerçek değeri değiştirmez ve Türkçe i harfini bozar.
 */
(function () {
  'use strict';

  function trUpper(v) {
    return String(v == null ? '' : v).replace(/[iI]̇/g, 'İ').toLocaleUpperCase('tr-TR');
  }
  window.btTrUpper = trUpper;

  var NEVER_NAME = /(pass|sifre|şifre|pin|email|e_posta|eposta|username|kullanici_adi|kullanici\b|token|csrf|url|secret|api_?key|seans|website)/i;
  var NEVER_AC = /\b(username|email|current-password|new-password|one-time-code|url)\b/i;

  function eligible(el) {
    if (!el || el.nodeType !== 1 || el.disabled || el.readOnly) return false;
    var tag = el.tagName;
    if (tag === 'INPUT') {
      var tp = (el.getAttribute('type') || 'text').toLowerCase();
      if (tp !== 'text' && tp !== 'search') return false;
    } else if (tag !== 'TEXTAREA') {
      return false;
    }
    var box = el.closest ? el.closest('[data-buyuk-harf]') : null;
    if (box && (box.getAttribute('data-buyuk-harf') || '').toLowerCase() === 'hayir') return false;
    if (NEVER_AC.test(el.getAttribute('autocomplete') || '')) return false;
    var id = (el.getAttribute('name') || '') + ' ' + (el.id || '');
    if (id.trim() !== '' && NEVER_NAME.test(id)) return false;
    // Yalnız küçük harf kabul eden kalıp (ör. rol kodu [a-z0-9_]) bozulmasın
    var pat = el.getAttribute('pattern') || '';
    if (pat && /a-z/.test(pat) && !/A-Z/.test(pat)) return false;
    return true;
  }

  function apply(el) {
    if (!eligible(el)) return;
    var raw = el.value;
    if (!raw) return;
    var up = trUpper(raw);
    if (up === raw) return;
    var s = null, e = null;
    try { s = el.selectionStart; e = el.selectionEnd; } catch (_) {}
    el.value = up;
    if (s !== null && e !== null) {
      try {
        el.setSelectionRange(trUpper(raw.slice(0, s)).length, trUpper(raw.slice(0, e)).length);
      } catch (_) {}
    }
  }

  // Mobil Türkçe klavye (IME) birleşimi sürerken imleci bozma; bitince büyüt
  document.addEventListener('compositionstart', function (ev) {
    if (ev.target && ev.target.nodeType === 1) ev.target._btIme = true;
  }, true);
  document.addEventListener('compositionend', function (ev) {
    var el = ev.target;
    if (!el || el.nodeType !== 1) return;
    el._btIme = false;
    apply(el);
  }, true);
  // Yakalama evresi: sayfanın kendi input dinleyicileri büyümüş değeri okur
  document.addEventListener('input', function (ev) {
    var el = ev.target;
    if (!el || el.nodeType !== 1 || ev.isComposing || el._btIme) return;
    apply(el);
  }, true);
  document.addEventListener('change', function (ev) { apply(ev.target); }, true);

  // Gönderimde (form submit ve new FormData(form)) önceden dolu değerler de büyür
  document.addEventListener('formdata', function (ev) {
    var form = ev.target;
    if (!form || !form.elements || !ev.formData) return;
    var fd = ev.formData;
    var seen = {};
    for (var i = 0; i < form.elements.length; i++) {
      var el = form.elements[i];
      var name = el.name;
      if (!name || seen[name] || !eligible(el)) continue;
      // Aynı adlı birden çok alan (name[]) için tümünü sırayla yeniden yaz
      var vals = fd.getAll(name);
      var changed = false;
      for (var j = 0; j < vals.length; j++) {
        if (typeof vals[j] === 'string') {
          var u = trUpper(vals[j]);
          if (u !== vals[j]) { vals[j] = u; changed = true; }
        }
      }
      seen[name] = true;
      if (!changed) continue;
      // Yalnız tüm aynı adlı alanlar büyütülebiliyorsa topluca değiştir
      var all = form.querySelectorAll('[name="' + (window.CSS && CSS.escape ? CSS.escape(name) : name) + '"]');
      var ok = true;
      for (var k = 0; k < all.length; k++) { if (!eligible(all[k])) { ok = false; break; } }
      if (!ok) continue;
      fd.delete(name);
      for (var m = 0; m < vals.length; m++) fd.append(name, vals[m]);
    }
  }, true);
})();
