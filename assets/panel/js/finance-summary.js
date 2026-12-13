/**
 * Öğrenci kartı → Finans → Ödenen · Kalan · Geciken döküm pencereleri (v39)
 * «Yazdır»: pencerenin içindeki belge (.fin-doc) ayrı pencerede temiz A4 sayfa olarak basılır.
 * Panel menüsü, bildirimler ve düğmeler çıktıya girmez. Yazdırma tarih + saati basım anında eklenir.
 */
(function () {
  'use strict';

  // tema-sabit-basla: ayrı yazdırma penceresi temayı yüklemez
  var CSS = [
    '@page{size:A4 portrait;margin:12mm 11mm}',
    '*{box-sizing:border-box}',
    'body{font-family:"Segoe UI",Arial,sans-serif;color:#111;margin:0;font-size:11.5px}',
    '.fin-doc-head{border-bottom:2px solid #111;padding-bottom:7px;margin-bottom:10px}',
    '.fin-doc-inst{font-size:15px;font-weight:800}',
    '.fin-doc-title{font-size:13px;font-weight:700;margin-top:2px;color:#333}',
    '.fin-doc-meta{display:flex;flex-wrap:wrap;gap:4px 18px;margin-top:6px;font-size:11px;color:#222}',
    '.fin-doc-meta b{font-weight:700}',
    'table{width:100%;border-collapse:collapse}',
    'thead{display:table-header-group}',
    'tr{page-break-inside:avoid}',
    '.fin-doc-table th,.fin-doc-table td{border:1px solid #666;padding:4px 6px;vertical-align:middle;text-align:left}',
    '.fin-doc-table th{background:#e5e7eb;font-weight:800;font-size:10.5px}',
    '.fin-doc-table tbody tr:nth-child(even) td{background:#f8fafc}',
    '.text-right{text-align:right!important}',
    '.nowrap{white-space:nowrap}',
    '.fw-600{font-weight:700}',
    '.text-sm{font-size:10.5px}',
    '.fin-doc-neg td{color:#991b1b}',
    '.fin-doc-totals{width:auto;min-width:260px;margin:10px 0 0 auto;border-collapse:collapse}',
    '.fin-doc-totals td{padding:3px 6px;border-bottom:1px solid #ddd}',
    '.fin-doc-totals td:last-child{text-align:right;white-space:nowrap;font-weight:600}',
    '.fin-doc-grand td{font-weight:800;font-size:12.5px;border-top:2px solid #111;border-bottom:2px solid #111}',
    '.fin-doc-empty{padding:18px;text-align:center;color:#555;border:1px solid #999}',
    '@media screen{body{padding:16px;max-width:820px;margin:0 auto}}'
  ].join('\n'); // tema-sabit-bitir

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function stamp() {
    var d = new Date();
    return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function printDoc(docId, title) {
    var doc = document.getElementById(docId);
    if (!doc) return;
    var copy = doc.cloneNode(true);
    copy.querySelectorAll('button, script, .no-print').forEach(function (n) { n.remove(); });
    var st = copy.querySelector('[data-print-stamp] b');
    if (st) st.textContent = stamp();
    var win = window.open('', '_blank', 'width=900,height=900');
    if (!win) {
      alert('Yazdırma penceresi engellendi. Bu site için açılır pencerelere izin verin.');
      return;
    }
    win.document.open();
    win.document.write('<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>' + esc(title || 'Döküm')
      + '</title><style>' + CSS + '</style></head><body>' + copy.innerHTML + '</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function () { try { win.print(); } catch (e) { /* yoksay */ } }, 300);
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-fin-doc-print]');
    if (!b) return;
    e.preventDefault();
    printDoc(b.getAttribute('data-fin-doc-print'), b.getAttribute('data-title'));
  });
})();
