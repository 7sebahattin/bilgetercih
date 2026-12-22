/**
 * Sayfa başlığını üst bara taşır (v92, kullanıcı kararı).
 *
 * Üst bar zaten sayfanın adını yazıyor; sayfanın en üstündeki tekrar eden
 * başlık (h1) kaldırılır:
 *   - h1 metni üst barın başlığı olur (sayfa adından daha ayrıntılıysa onu yazar),
 *   - başlığın alt satırı (ör. «513 kayıt») üst barda başlığın yanına yazılır,
 *   - başlığın sağındaki düğmeler masaüstünde üst barın sağına, telefonda
 *     başlığın olduğu yere (yalnız düğmeler) taşınır.
 * Düğmeler kopyalanmaz, taşınır: kimlikleri ve olayları aynen çalışır.
 *
 * Yalnız sayfanın İLK görünen öğesi başlıksa taşınır. İstisna:
 * h1 ya da üstündeki bir kap `data-baslik-koru` taşırsa ve bursluluk
 * (`.burs-wrap`) sayfaları.
 */
(function () {
    'use strict';

    var main = document.querySelector('.panel-content');
    var titleEl = document.getElementById('topbarTitle');
    var subEl = document.getElementById('topbarSub');
    var actionsEl = document.getElementById('topbarPageActions');
    if (!main || !titleEl || !subEl || !actionsEl) return;

    var SKIP_TAGS = /^(SCRIPT|STYLE|LINK|META|TEMPLATE|NOSCRIPT|DIALOG|INPUT)$/;
    var HEAVY = 'table, .card, .table-wrap, textarea, canvas, iframe, video, ul, ol, h1, h2, h3, .stats-grid, .stat-card';
    var INTERACTIVE = 'a, button, select, input:not([type="hidden"]), form, label';

    function clean(text) {
        return String(text || '').replace(/\s+/g, ' ').trim();
    }

    function isEmptySpacer(el) {
        return clean(el.textContent) === '' &&
            !el.querySelector('img, svg, input, select, textarea, button, canvas, iframe, video, table');
    }

    /* Başlıktan önce gelip görmezden gelinebilecek öğeler (stil, gizli alan,
       pencere, dönem bandı, bildirim kutusu, boş ara boşluğu) */
    function skippable(el) {
        if (SKIP_TAGS.test(el.tagName)) return true;
        if (el.hidden || el.id === 'termBanner') return true;
        if (el.classList.contains('alert') || el.classList.contains('modal') ||
            el.classList.contains('modal-overlay') || el.classList.contains('modal-backdrop')) return true;
        var cs = window.getComputedStyle(el);
        if (cs.display === 'none' || cs.position === 'fixed') return true;
        return isEmptySpacer(el);
    }

    /* h1 sayfanın ilk görünen içeriği mi? */
    /* Başlığın hemen önündeki kısa öğe: «← Geri» düğmesi ya da yol satırı
       («Dönem Yönetimi / …»). Yalnız başlıkla aynı kutuda kabul edilir. */
    function lightLead(el) {
        if (clean(el.textContent).length > 120) return false;
        if (el.matches(HEAVY) || el.querySelector(HEAVY)) return false;
        if (el.matches('form, select, input, textarea') || el.querySelector('form, select, input, textarea')) return false;
        return el.matches('a, button') || !!el.querySelector('a') ||
            /text-(sm|muted)|breadcrumb|crumb/.test(el.className || '');
    }

    function isFirstContent(h1) {
        var node = h1;
        var depth = 0;
        while (node && node !== main) {
            var prev = node.previousElementSibling;
            while (prev) {
                if (!skippable(prev) && !(depth === 0 && lightLead(prev))) return false;
                prev = prev.previousElementSibling;
            }
            node = node.parentElement;
            depth++;
        }
        return node === main;
    }

    function isTextOnly(el) {
        return !el.querySelector(HEAVY) && !el.matches(HEAVY);
    }

    function hasInteractive(el) {
        return el.matches(INTERACTIVE) || !!el.querySelector(INTERACTIVE);
    }

    /* Düğme ya da düğme kutusu mu? (yazı satırı değil) */
    function isActionish(el) {
        return el.matches('a.btn, button, select, form, .btn') ||
            !!el.querySelector('button, select, input:not([type="hidden"]), form, .btn');
    }

    var h1 = main.querySelector('h1');
    if (!h1) return;
    if (h1.closest('[data-baslik-koru], .burs-wrap, .card, .modal, dialog')) return;
    if (!isFirstContent(h1)) return;

    /* Başlık grubu: h1 + altındaki kısa yazılar */
    var group = h1;
    var parent = h1.parentElement;
    if (parent && parent !== main && !parent.matches('.card, .card-body') &&
        clean(parent.textContent).length <= 400) {
        var onlyText = Array.prototype.every.call(parent.children, function (c) {
            return c === h1 || skippable(c) || (isTextOnly(c) && !isActionish(c));
        });
        if (onlyText) group = parent;
    }

    /* Başlık satırı: başlık grubu + yanındaki düğmeler */
    var row = null;
    var rowCand = group.parentElement;
    if (group !== h1 && rowCand && rowCand !== main && !rowCand.matches('.card, .card-body')) {
        var others = Array.prototype.filter.call(rowCand.children, function (c) {
            return c !== group && !skippable(c);
        });
        var actionLike = others.length <= 4 && others.every(function (c) {
            return !c.querySelector('table, .card, .table-wrap, textarea, canvas, iframe, video, h1, h2, h3') &&
                clean(c.textContent).length <= 200;
        });
        if (actionLike) row = rowCand;
    }
    if (group === h1 && h1.parentElement && h1.parentElement !== main && !row) {
        /* h1 ile düğmeleri doğrudan yan yana tutan satır (ör. «← Geri» + h1) */
        var p2 = h1.parentElement;
        var sib = Array.prototype.filter.call(p2.children, function (c) { return c !== h1 && !skippable(c); });
        if (!p2.matches('.card, .card-body') && sib.length <= 4 && sib.every(function (c) {
            return hasInteractive(c) && !c.querySelector('table, .card, .table-wrap, textarea, h2, h3') &&
                clean(c.textContent).length <= 200;
        })) {
            row = p2;
        }
    }

    /* ── Başlık metni ve rozetler ─────────────────────────────────── */
    var clone = h1.cloneNode(true);
    var badges = [];
    Array.prototype.forEach.call(h1.children, function (c, i) {
        var cc = clone.children[i];
        var st = c.getAttribute('style') || '';
        if (c.tagName === 'SVG' || c.tagName === 'svg' || c.tagName === 'IMG') {
            if (cc) cc.remove();
        } else if (/badge/.test(c.className || '') || /background/.test(st)) {
            badges.push(c);
            if (cc) cc.remove();
        }
    });
    Array.prototype.forEach.call(clone.querySelectorAll('svg, img'), function (n) { n.remove(); });
    var title = clean(clone.textContent);
    if (title) {
        titleEl.textContent = title;
        titleEl.title = title;
    }
    var heading = titleEl.parentElement;
    badges.forEach(function (b) {
        b.classList.add('tb-title-badge');
        heading.insertBefore(b, subEl);
    });

    /* ── Alt bilgi (h1'den sonraki kısa yazılar) ─────────────────── */
    var subs = [];
    var leads = [];
    var actions = [];
    if (group !== h1) {
        var seenH1 = false;
        Array.prototype.forEach.call(group.children, function (c) {
            if (c === h1) { seenH1 = true; return; }
            if (skippable(c)) return;
            if (!seenH1) {
                /* Başlığın üstündeki yol (ör. «Dönem Yönetimi / …»): bağlantıları başa */
                Array.prototype.forEach.call(c.querySelectorAll('a'), function (a) { leads.push(a); });
                return;
            }
            subs.push(c);
        });
    } else {
        var next = h1.nextElementSibling;
        if (next && !skippable(next) && /^(P|DIV|SMALL|SPAN)$/.test(next.tagName) &&
            isTextOnly(next) && !next.querySelector('button, select, input, form') &&
            clean(next.textContent).length > 0 && clean(next.textContent).length <= 240 &&
            (next.tagName === 'P' || /text-(sm|muted)|intro|sub/.test(next.className || ''))) {
            subs.push(next);
        }
    }
    var subParts = [];
    subs.forEach(function (s) {
        var t = clean(s.textContent);
        if (!t) return;
        if (subParts.length) subEl.appendChild(document.createTextNode(' · '));
        while (s.firstChild) subEl.appendChild(s.firstChild);
        subParts.push(t);
        s.remove();
    });
    if (subParts.length) {
        subEl.hidden = false;
        subEl.title = subParts.join(' · ');
    }

    leads.forEach(function (a) {
        a.classList.add('tb-crumb');
        heading.insertBefore(a, titleEl);
    });

    /* ── Düğmeler ─────────────────────────────────────────────────── */
    var holder = row || group;
    if (row) {
        var before = true;
        Array.prototype.forEach.call(row.children, function (c) {
            if (c === group || c === h1) { before = false; return; }
            if (skippable(c)) return;
            /* Başlıktan önceki düğme (ör. «← Geri») başlığın soluna, sonrakiler sağa */
            if (before) {
                c.classList.add('tb-lead');
                heading.insertBefore(c, titleEl);
            } else {
                actions.push(c);
            }
        });
    }

    /* Başlığın yerinde kalan ara boşluğu (ör. «height:1.25rem» boş kutu) */
    var spacer = holder.previousElementSibling;
    if (spacer && !SKIP_TAGS.test(spacer.tagName) && spacer.id !== 'termBanner' &&
        !spacer.classList.contains('alert') && isEmptySpacer(spacer) && !spacer.className) {
        spacer.remove();
    }

    var mobileSlot = null;
    if (actions.length) {
        mobileSlot = document.createElement('div');
        mobileSlot.className = 'page-actions-m';
        mobileSlot.id = 'pageActionsMobile';
        holder.parentNode.insertBefore(mobileSlot, holder);
    }
    holder.remove();

    if (actions.length) {
        var mq = window.matchMedia('(max-width: 767px)');
        var topbar = actionsEl.closest('.topbar') || actionsEl.parentNode;
        var place = function () {
            var inBar = !mq.matches;
            actions.forEach(function (a) { (inBar ? actionsEl : mobileSlot).appendChild(a); });
            /* Üst bara sığmıyorsa (dar tablet, çok düğme) içerikte kalsın: yana taşma olmasın */
            if (inBar && topbar.scrollWidth > topbar.clientWidth + 1) {
                inBar = false;
                actions.forEach(function (a) { mobileSlot.appendChild(a); });
            }
            mobileSlot.hidden = inBar;
        };
        place();
        if (mq.addEventListener) mq.addEventListener('change', place);
        else if (mq.addListener) mq.addListener(place);
        var rt = null;
        window.addEventListener('resize', function () {
            clearTimeout(rt);
            rt = setTimeout(place, 150);
        });
    }

    document.documentElement.classList.add('bt-baslik-ustte');
})();
