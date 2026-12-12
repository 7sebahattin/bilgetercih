/*
 * Telefon girişi: cep numarası başında 0 olmadan 10 rakam, «5xx xxx xx xx» biçiminde.
 * Kapsam: her input[type=tel] ve [data-telefon] (sonradan eklenen satır/modallar dahil).
 * İstisna: alana ya da üstündeki forma data-telefon="hayir" (kurum/sabit hat telefonu vb.).
 * Sunucu tarafı aynı kuralı core/Phone.php ile uygular; bu dosya yalnızca yazarken yardımcıdır.
 */
(function () {
  'use strict';

  var PATTERN = '5[0-9]{2} [0-9]{3} [0-9]{2} [0-9]{2}';
  var PLACEHOLDER = '5xx xxx xx xx';
  var HINT = 'Başında 0 olmadan 10 rakam: 5xx xxx xx xx';

  /** Rakamları ayıklar; baştaki 0090 / 90 / 0 önekini atar, en çok 10 rakam bırakır. */
  function digits(raw) {
    var d = String(raw == null ? '' : raw).replace(/\D+/g, '');
    if (d.indexOf('0090') === 0) d = d.slice(4);
    else if (d.length > 10 && d.indexOf('90') === 0) d = d.slice(2);
    while (d.charAt(0) === '0') d = d.slice(1);
    return d.slice(0, 10);
  }

  /** 10 rakamlı geçerli cep numarası ya da ''. */
  function normalize(raw) {
    var d = digits(raw);
    return /^5\d{9}$/.test(d) ? d : '';
  }

  /** Yazarken kısmi biçim: 532 / 532 123 / 532 123 45 / 532 123 45 67 */
  function format(raw) {
    var d = digits(raw);
    var out = d.slice(0, 3);
    if (d.length > 3) out += ' ' + d.slice(3, 6);
    if (d.length > 6) out += ' ' + d.slice(6, 8);
    if (d.length > 8) out += ' ' + d.slice(8, 10);
    return out;
  }

  /** WhatsApp için 905XXXXXXXXX ya da ''. */
  function intl(raw) {
    var p = normalize(raw);
    return p ? '90' + p : '';
  }

  function excluded(el) {
    if (!el || el.disabled) return true;
    if (el.closest && el.closest('[data-telefon="hayir"]')) return true;
    return false;
  }

  function isPhoneField(el) {
    if (!el || el.tagName !== 'INPUT') return false;
    var t = (el.getAttribute('type') || 'text').toLowerCase();
    if (el.hasAttribute('data-telefon')) return el.getAttribute('data-telefon') !== 'hayir';
    return t === 'tel';
  }

  function setup(el) {
    if (!isPhoneField(el) || excluded(el) || el.__btPhone) return;
    el.__btPhone = true;
    el.setAttribute('inputmode', 'numeric');
    el.setAttribute('maxlength', '13');
    el.setAttribute('autocomplete', el.getAttribute('autocomplete') || 'tel-national');
    // data-ornek="hayir": kutuya örnek yazı konmaz (v43, finans pencereleri)
    if (el.getAttribute('data-ornek') !== 'hayir' && (!el.getAttribute('placeholder') || /0\s*5|05/i.test(el.getAttribute('placeholder')))) {
      el.setAttribute('placeholder', PLACEHOLDER);
    }
    // Birden çok numara yazılan alanlarda (data-telefon="coklu") desen konmaz.
    if (el.getAttribute('data-telefon') !== 'coklu') {
      el.setAttribute('pattern', PATTERN);
      if (!el.getAttribute('title')) el.setAttribute('title', HINT);
      if (el.value) el.value = format(el.value);
    }
  }

  function scan(root) {
    if (!root || !root.querySelectorAll) return;
    if (root.tagName === 'INPUT') setup(root);
    var list = root.querySelectorAll('input[type="tel"], input[data-telefon]');
    for (var i = 0; i < list.length; i++) setup(list[i]);
  }

  document.addEventListener('input', function (e) {
    var el = e.target;
    if (!isPhoneField(el) || excluded(el) || el.getAttribute('data-telefon') === 'coklu') return;
    if (!el.__btPhone) setup(el);
    var before = el.value;
    var atEnd = el.selectionStart === before.length;
    var next = format(before);
    if (next !== before) {
      el.value = next;
      if (atEnd && el.setSelectionRange) {
        try { el.setSelectionRange(next.length, next.length); } catch (err) { /* yok say */ }
      }
    }
  }, true);

  // Yapıştırma ve otomatik doldurma sonrası da biçimle.
  document.addEventListener('change', function (e) {
    var el = e.target;
    if (!isPhoneField(el) || excluded(el) || el.getAttribute('data-telefon') === 'coklu') return;
    el.value = format(el.value);
  }, true);

  function start() {
    scan(document);
    if (window.MutationObserver) {
      new MutationObserver(function (muts) {
        for (var i = 0; i < muts.length; i++) {
          var added = muts[i].addedNodes;
          for (var j = 0; j < added.length; j++) {
            if (added[j].nodeType === 1) scan(added[j]);
          }
        }
      }).observe(document.documentElement, { childList: true, subtree: true });
    }
  }

  window.btPhone = { format: format, normalize: normalize, intl: intl, digits: digits };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
