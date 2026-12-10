/**
 * Bursluluk yazdırma şablonları — Excel benzeri tablo çıktısı.
 * Panel sayfasındaki bildirimler/menüler çıktıya girmez; ayrı bir pencerede temiz bir belge oluşturulur.
 *
 *   bursPrint({ title, meta:[], headers:[], rows:[[]], align:[], widths:[], landscape:true, numbered:true,
 *               signature:'', blankCols:['İmza'] })
 *   bursPrintTable(tableElOrId, { title, meta:[], landscape:true, numbered:true })
 */
(function () {
    'use strict';

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    var CSS = [
        '@page{size:A4 %ORIENT%;margin:10mm 9mm}',
        '*{box-sizing:border-box}',
        'body{font-family:"Segoe UI",Arial,sans-serif;color:#111;margin:0;font-size:11px}',
        '.hd{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2px solid #111;padding-bottom:6px;margin-bottom:8px}',
        '.hd .brand{font-size:10px;font-weight:700;letter-spacing:.8px;color:#555;text-transform:uppercase}',
        '.hd h1{margin:2px 0 0;font-size:17px;font-weight:800}',
        '.hd .dt{font-size:10px;color:#555;text-align:right;white-space:nowrap}',
        '.meta{display:flex;flex-wrap:wrap;gap:4px 18px;font-size:11px;margin:0 0 8px;color:#222}',
        '.meta b{font-weight:700}',
        'table{width:100%;border-collapse:collapse;table-layout:auto}',
        'thead{display:table-header-group}',
        'tr{page-break-inside:avoid}',
        'th,td{border:1px solid #555;padding:4px 6px;vertical-align:middle;line-height:1.3}',
        'th{background:#e5e7eb;font-weight:800;text-align:left;font-size:10.5px;text-transform:none}',
        'td{white-space:pre-line}',
        'td.c,th.c{text-align:center}',
        'td.r,th.r{text-align:right}',
        'td.n,th.n{text-align:center;width:28px;color:#444}',
        'td.blank{min-width:70px}',
        'tbody tr:nth-child(even) td{background:#f8fafc}',
        '.ft{margin-top:10px;font-size:10.5px;color:#333;display:flex;justify-content:space-between;gap:20px}',
        '.sig{margin-top:22px;font-size:11px;color:#111}',
        '.empty{padding:26px;text-align:center;color:#666;border:1px solid #999}',
        '@media screen{body{padding:14px}}'
    ].join('\n');

    function build(opt) {
        var headers = opt.headers || [];
        var rows    = opt.rows || [];
        var align   = opt.align || [];
        var widths  = opt.widths || [];
        var blank   = opt.blankCols || [];
        var numbered = opt.numbered !== false;
        var allHeaders = headers.concat(blank);

        var h = '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>' + esc(opt.title || 'Bursluluk') + '</title><style>'
            + CSS.replace('%ORIENT%', opt.landscape === false ? 'portrait' : 'landscape') + '</style></head><body>';

        h += '<div class="hd"><div><div class="brand">Bilge Tercih</div><h1>' + esc(opt.title || '') + '</h1></div>'
            + '<div class="dt">' + esc(new Date().toLocaleDateString('tr-TR')) + '</div></div>';

        if (opt.meta && opt.meta.length) {
            h += '<div class="meta">';
            opt.meta.forEach(function (m) {
                if (m && typeof m === 'object') {
                    if (m[1] === '' || m[1] == null) return;
                    h += '<span>' + esc(m[0]) + ': <b>' + esc(m[1]) + '</b></span>';
                } else if (m) {
                    h += '<span>' + esc(m) + '</span>';
                }
            });
            h += '</div>';
        }

        if (!rows.length) {
            h += '<div class="empty">Yazdırılacak kayıt bulunmuyor.</div>';
        } else {
            h += '<table><thead><tr>';
            if (numbered) h += '<th class="n">#</th>';
            allHeaders.forEach(function (t, i) {
                var cls = align[i] ? ' class="' + align[i] + '"' : '';
                var w = widths[i] ? ' style="width:' + esc(widths[i]) + '"' : '';
                h += '<th' + cls + w + '>' + esc(t) + '</th>';
            });
            h += '</tr></thead><tbody>';
            rows.forEach(function (r, ri) {
                h += '<tr>';
                if (numbered) h += '<td class="n">' + (ri + 1) + '</td>';
                headers.forEach(function (_, i) {
                    var cls = align[i] ? ' class="' + align[i] + '"' : '';
                    h += '<td' + cls + '>' + esc(r[i]) + '</td>';
                });
                blank.forEach(function () { h += '<td class="blank">&nbsp;</td>'; });
                h += '</tr>';
            });
            h += '</tbody></table>';
        }

        h += '<div class="ft"><span>Toplam: <b>' + rows.length + '</b> kayıt</span><span>' + esc(opt.footer || '') + '</span></div>';
        if (opt.signature) {
            h += '<div class="sig">' + esc(opt.signature) + '</div>';
        }
        h += '</body></html>';
        return h;
    }

    function open(html) {
        var win = window.open('', '_blank', 'width=1100,height=800');
        if (!win) {
            alert('Yazdırma penceresi engellendi. Lütfen bu site için açılır pencerelere izin verin.');
            return;
        }
        win.document.open();
        win.document.write(html);
        win.document.close();
        win.focus();
        setTimeout(function () { try { win.print(); } catch (e) {} }, 350);
    }

    window.bursPrint = function (opt) {
        open(build(opt || {}));
    };

    function cellText(cell) {
        if (cell.hasAttribute('data-print')) return cell.getAttribute('data-print');
        var c = cell.cloneNode(true);
        c.querySelectorAll('.no-print, form, button, script, style, select, input, svg').forEach(function (n) { n.remove(); });
        c.querySelectorAll('br').forEach(function (n) { n.replaceWith('\n'); });
        c.querySelectorAll('div, p, li').forEach(function (n) { n.appendChild(document.createTextNode('\n')); });
        return (c.textContent || '')
            .split('\n').map(function (l) { return l.replace(/\s+/g, ' ').trim(); })
            .filter(Boolean).join('\n');
    }

    window.bursPrintTable = function (tableOrId, opt) {
        opt = opt || {};
        var table = typeof tableOrId === 'string' ? document.getElementById(tableOrId) : tableOrId;
        if (!table) return;
        if (table.tagName !== 'TABLE') table = table.querySelector('table');
        if (!table) return;

        var keep = [], headers = [], align = [];
        var ths = table.querySelectorAll('thead th');
        ths.forEach(function (th, i) {
            if (th.classList.contains('no-print')) return;
            keep.push(i);
            headers.push(th.textContent.replace(/\s+/g, ' ').trim());
            var st = (th.getAttribute('style') || '') + ' ' + th.className;
            align.push(/text-align:\s*right/.test(st) ? 'r' : (/text-align:\s*center/.test(st) ? 'c' : ''));
        });

        var rows = [];
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            var tds = tr.children;
            if (tds.length < keep.length) return; // "kayıt yok" gibi birleştirilmiş satırlar
            var r = keep.map(function (i) { return cellText(tds[i]); });
            if (r.some(function (v) { return v !== ''; })) rows.push(r);
        });

        window.bursPrint({
            title: opt.title, meta: opt.meta, landscape: opt.landscape !== false,
            numbered: opt.numbered !== false, headers: headers, rows: rows, align: align,
            footer: opt.footer, signature: opt.signature, blankCols: opt.blankCols
        });
    };
})();
