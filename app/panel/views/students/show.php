<?php /* Öğrenci Profili — 6 Sekme (v22: renkler CSS sınıflarında, satır içi renk yok) */ ?>
<?php
// Sekmeler kullanıcının yetkisine göre controller'dan gelir: anahtar => [etiket, adres eki]
$cardTabs = $cardTabs ?? [
    'genel'       => ['Genel Bilgiler', '?sekme=genel'],
    'devamsizlik' => ['Devamsızlık', '?sekme=devamsizlik'],
    'program'     => ['Ders Programı', '?sekme=program'],
    'odevler'     => ['Ödevler', '?sekme=odevler'],
    'sinavlar'    => ['Sınav Sonuçları', '?sekme=sinavlar'],
    'rehberlik'   => ['Rehberlik', '?sekme=rehberlik'],
];
$statusMap = ['active' => ['Aktif','green'], 'passive' => ['Pasif','gray'], 'inactive' => ['Pasif','gray'], 'suspended' => ['Askıda','amber']];
[$sl, $sc] = $statusMap[$student['status']] ?? ['—','gray'];
// v49: «Düzenle» bu sayfada pencere açar (bağlantı yedek: /duzenle sayfası)
$editOpenAttr = !empty($editForm) ? ' data-modal-open="studentEditModal"' : '';
$initials  = strtoupper(mb_substr($student['first_name'], 0, 1) . mb_substr($student['last_name'], 0, 1));
$isFemale  = ($student['gender'] ?? '') === 'female';
$hasLogo   = file_exists(APP_ROOT . '/assets/Logo.png');
?>

<!-- Profil Başlık Kartı -->
<div class="card mb-0 sp-hero<?= $isFemale ? ' sp-hero-female' : '' ?>">
    <div class="card-body">

        <!-- Avatar -->
        <div style="position:relative;flex-shrink:0" id="avatarWrap">
            <?php if ($student['photo_path']): ?>
                <img id="profileAvatar" class="sp-avatar"
                     src="<?= $base ?>/<?= htmlspecialchars($student['photo_path']) ?>"
                     alt="" onclick="togglePhotoMenu(event)">
            <?php elseif ($hasLogo): ?>
                <img id="profileAvatar" class="sp-avatar sp-avatar-logo"
                     src="<?= $base ?>/assets/Logo.png"
                     alt="Bilge Tercih">
            <?php else: ?>
                <div id="profileAvatar" class="sp-avatar"><?= $initials ?></div>
            <?php endif; ?>

            <?php if ($canUpdate): ?>
            <?php if ($student['photo_path']): ?>
            <!-- Fotoğraf varsa: üzerine hover ikonu + tıkla menüsü -->
            <div id="avatarOverlay" class="sp-avatar-overlay" style="pointer-events:none">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>
                </svg>
            </div>
            <!-- Menü -->
            <div id="photoMenu" class="sp-photo-menu" style="display:none">
                <button type="button" onclick="openLightbox()">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    Resmi Gör
                </button>
                <hr>
                <button type="button" class="danger" onclick="deletePhoto()">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                    Resmi Sil
                </button>
            </div>
            <?php else: ?>
            <!-- Fotoğraf yoksa: kamera ikonu, tıklayınca yükle -->
            <label for="photoInput" class="sp-avatar-overlay" id="avatarOverlay" title="Fotoğraf yükle">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                    <circle cx="12" cy="13" r="4"/>
                </svg>
            </label>
            <?php endif; ?>
            <input type="file" id="photoInput" accept="image/jpeg,image/png,image/webp" hidden>
            <?php endif; ?>
        </div>

        <!-- Lightbox Modal -->
        <?php if ($student['photo_path']): ?>
        <div id="photoLightbox" class="sp-lightbox" onclick="closeLightbox()">
            <img src="<?= $base ?>/<?= htmlspecialchars($student['photo_path']) ?>" id="lightboxImg" alt="">
        </div>
        <?php endif; ?>

        <div class="sp-hero-info">
            <div class="sp-hero-name">
                <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>
            </div>
            <div class="sp-hero-meta">
                <?= htmlspecialchars($student['student_number'] ?? '—') ?>
                <?php if ($student['class_name']): ?>
                    &nbsp;·&nbsp; <?= htmlspecialchars($student['class_name']) ?>
                <?php endif; ?>
                <?php if ($student['school_grade']): ?>
                    &nbsp;·&nbsp; <?= htmlspecialchars($student['school_grade']) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="sp-hero-actions">
            <div class="sp-hero-actions-row">
                <span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span>
                <?php if ($canUpdate): ?>
                <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/duzenle"<?= $editOpenAttr ?> class="btn btn-sm sp-hero-btn">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    Düzenle
                </a>
                <?php endif; ?>
            </div>
            <?php
            // v32: e-Arşiv aç-kapa (Finans v2; bu dönemin ücret kaydı varsa, Finans/Sözleşme sekmelerinde)
            $heroFin = (!empty($financeV2) && isset($fin) && is_array($fin) && !empty($fin['contract'])) ? $fin : null;
            if ($heroFin):
                $heroEa  = (int) ($heroFin['contract']['earsiv_enabled'] ?? 0) === 1;
                $heroCan = !empty($heroFin['can']['create']);
            ?>
            <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= (int) $student['id'] ?>/finans/earsiv" class="sp-earsiv-form" id="spEarsivForm">
                <?= CSRF::field() ?>
                <input type="hidden" name="enabled" value="0">
                <label class="bt-switch" title="<?= $heroCan ? 'e-Arşiv listesine alınsın mı?' : 'e-Arşiv durumunu değiştirme yetkiniz yok' ?>">
                    <input type="checkbox" name="enabled" value="1" id="spEarsiv"<?= $heroEa ? ' checked' : '' ?><?= $heroCan ? '' : ' disabled' ?>>
                    <span class="bt-switch-track" aria-hidden="true"></span>
                    <span>e-Arşiv</span>
                </label>
            </form>
            <?php if ($heroCan): ?>
            <script>
            /* e-Arşiv aç-kapa: sayfayı yenilemeden kaydeder; hata olursa düğme eski haline döner */
            (function () {
                var form = document.getElementById('spEarsivForm');
                var box  = document.getElementById('spEarsiv');
                if (!form || !box || !window.fetch) return;
                box.addEventListener('change', function () {
                    var want = box.checked;
                    var label = box.closest('.bt-switch');
                    label.classList.add('is-busy');
                    fetch(form.action, {
                        method: 'POST', body: new FormData(form), credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    }).then(function (r) { return r.json().catch(function () { return null; }); })
                      .then(function (j) {
                        if (!j || !j.success) throw new Error((j && (j.error || j.message)) || 'e-Arşiv kaydedilemedi.');
                        box.checked = !!j.enabled;
                        if (window.showToast) window.showToast(j.message || 'Kaydedildi.', 'success');
                      })
                      .catch(function (e) {
                        box.checked = !want;
                        if (window.showToast) window.showToast(e.message || 'e-Arşiv kaydedilemedi.', 'error');
                      })
                      .then(function () { label.classList.remove('is-busy'); });
                });
            })();
            </script>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Sekme Navigasyonu (v52: büyük düğmeler, kayan hap, yönlü geçiş; mobilde yatay kaydırılır) -->
<?php
$spTabIcons = [
    'genel'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
    'devamsizlik' => '<rect x="3" y="4.5" width="18" height="16.5" rx="2.5"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M10 13.5l4 4M14 13.5l-4 4"/>',
    'program'     => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9.5h18M9 4v16M15 4v16M3 14.75h18"/>',
    'odevler'     => '<rect x="5" y="3.5" width="14" height="18" rx="2"/><path d="M9 3.5h6v3H9zM8.5 12l2 2 4.5-4.5M8.5 17.5h7"/>',
    'sinavlar'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'rehberlik'   => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
    'mesajlar'    => '<path d="M20.5 4h-17A1.5 1.5 0 0 0 2 5.5v11A1.5 1.5 0 0 0 3.5 18H7v3.5L11.5 18h9a1.5 1.5 0 0 0 1.5-1.5v-11A1.5 1.5 0 0 0 20.5 4z"/><path d="M7 9h10M7 13h6"/>',
    'finans'      => '<rect x="2.5" y="6" width="19" height="14" rx="2.5"/><path d="M2.5 10h19M16 15h2.5M6 6l9-3 1.5 3"/>',
    'sozlesme'    => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M8.5 13h7M8.5 17c1.2-1.5 2-1.5 2.6 0s1.4 1.5 2.6 0 1.6-1 2.3.5"/>',
    'gecmis'      => '<path d="M3.5 12a8.5 8.5 0 1 0 2.5-6"/><path d="M3 3.5V8h4.5M12 7.5V12l3 2"/>',
];
?>
<nav class="sp-tabs" aria-label="Öğrenci sekmeleri" id="spTabs">
    <span class="sp-tabs-pill" aria-hidden="true"></span>
    <?php foreach ($cardTabs as $tk => [$tl, $tSuffix]): ?>
    <a href="<?= $base ?>/panel/ogrenci/<?= (int) $student['id'] ?><?= htmlspecialchars($tSuffix) ?>"
       class="sp-tab<?= $tab === $tk ? ' active' : '' ?>" data-sekme="<?= htmlspecialchars($tk) ?>"<?= $tab === $tk ? ' aria-current="page"' : '' ?>>
        <svg class="sp-tab-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $spTabIcons[$tk] ?? '<circle cx="12" cy="12" r="3"/>' ?></svg>
        <span class="sp-tab-label"><?= $tl ?></span>
    </a>
    <?php endforeach; ?>
</nav>
<script>
/* v52: Öğrenci kartı sekmeleri — kayan hap + yönlü içerik geçişi + önceden yükleme.
   Her sekme yine ayrı sayfadır (adresler aynı); geçiş sırasında tıklanan sekme hemen seçili
   görünür, yeni sayfa tıklanan yönden kayarak gelir. Desteklenen tarayıcılarda (Chrome/Edge)
   sekmenin üzerine gelince sayfa önceden hazırlanır, tıklayınca anında açılır. */
(function () {
    var nav = document.getElementById('spTabs');
    if (!nav) return;
    var pill = nav.querySelector('.sp-tabs-pill');
    var tabs = Array.prototype.slice.call(nav.querySelectorAll('a.sp-tab'));
    var cur  = nav.querySelector('a.sp-tab.active');
    var root = document.documentElement;
    var KEY  = 'bt_sp_tab';
    var az   = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function pathOf(a) { try { var u = new URL(a.href, location.href); return u.pathname + u.search; } catch (e) { return ''; } }
    function place(a, animate) {
        if (!pill || !a) return;
        if (!animate) pill.style.transition = 'none';
        pill.style.width  = a.offsetWidth + 'px';
        pill.style.height = a.offsetHeight + 'px';
        pill.style.transform = 'translate(' + a.offsetLeft + 'px,' + a.offsetTop + 'px)';
        pill.style.opacity = '1';
        if (!animate) { void pill.offsetWidth; pill.style.transition = ''; }
    }
    function setOn(a) {
        tabs.forEach(function (t) { t.classList.toggle('is-on', t === a); });
    }
    function edges() {
        var max = nav.scrollWidth - nav.clientWidth;
        nav.classList.toggle('fade-left',  max > 2 && nav.scrollLeft > 4);
        nav.classList.toggle('fade-right', max > 2 && nav.scrollLeft < max - 4);
    }
    function center(a, smooth) {
        if (!a || nav.scrollWidth <= nav.clientWidth) return;
        var x = a.offsetLeft - (nav.clientWidth - a.offsetWidth) / 2;
        try { nav.scrollTo({ left: Math.max(0, x), behavior: smooth && !az ? 'smooth' : 'auto' }); } catch (e) { nav.scrollLeft = x; }
    }

    if (pill && cur) { nav.classList.add('js-pill'); place(cur, false); setOn(cur); }
    center(cur, false);
    edges();
    nav.addEventListener('scroll', edges, { passive: true });
    window.addEventListener('resize', function () { place(nav.querySelector('a.sp-tab.is-on') || cur, false); edges(); });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { place(nav.querySelector('a.sp-tab.is-on') || cur, false); });

    /* Tıklama: hap hemen yeni sekmeye kayar, içerik soluklaşır; bilgi yeni sayfaya aktarılır */
    nav.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('a.sp-tab') : null;
        if (!a || a === cur || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var dir = tabs.indexOf(a) > tabs.indexOf(cur) ? 'ileri' : 'geri';
        try { sessionStorage.setItem(KEY, JSON.stringify({ to: pathOf(a), from: cur ? cur.getAttribute('data-sekme') : '', dir: dir, t: Date.now() })); } catch (err) {}
        setOn(a); place(a, true); center(a, true);
        root.classList.add('sp-cikis');
    });

    /* Geri tuşuyla önbellekten dönülürse soluk görünüm kalmasın */
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        root.classList.remove('sp-cikis', 'sp-giris', 'sp-ileri', 'sp-geri');
        if (cur) { setOn(cur); place(cur, false); }
    });

    /* Yeni sayfa: tıklanan sekmeden geldiysek hap eski yerden kayar, içerik yönünden girer */
    function arrive() {
        var info = null;
        try { info = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (e) {}
        if (!info || !cur || info.to !== pathOf(cur) || Date.now() - info.t > 8000) return;
        if (az) return;
        var prev = null;
        tabs.forEach(function (t) { if (t.getAttribute('data-sekme') === info.from) prev = t; });
        if (prev && pill && Date.now() - info.t < 300) {
            place(prev, false); setOn(prev);
            requestAnimationFrame(function () { setOn(cur); place(cur, true); });
        }
        if (location.hash) return; /* adres bir pencereyi açıyorsa içerik kaymasın */
        root.classList.add('sp-giris', info.dir === 'geri' ? 'sp-geri' : 'sp-ileri');
        setTimeout(function () { root.classList.remove('sp-giris', 'sp-ileri', 'sp-geri'); }, 450);
    }
    if (document.prerendering) {
        document.addEventListener('prerenderingchange', arrive, { once: true });
    } else {
        arrive();
    }

    /* Önceden yükleme (Speculation Rules): fareyle üzerine gelince, dokunmatikte basınca */
    if (!az && window.HTMLScriptElement && HTMLScriptElement.supports && HTMLScriptElement.supports('speculationrules')) {
        var fine = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        var sr = document.createElement('script');
        sr.type = 'speculationrules';
        sr.textContent = JSON.stringify({ prerender: [{
            where: { selector_matches: '#spTabs a.sp-tab:not(.active)' },
            eagerness: fine ? 'moderate' : 'conservative'
        }] });
        document.head.appendChild(sr);
    }
})();
</script>

<?php if ($canUpdate): ?>
<script>
var csrf = document.querySelector('meta[name="csrf-token"]').content;
var photoMenu     = document.getElementById('photoMenu');
var avatarOverlay = document.getElementById('avatarOverlay');
var avatarWrap    = document.getElementById('avatarWrap');

/* ── Hover efekti (sadece overlay, menüyü kapatmaz) ── */
if (avatarWrap && avatarOverlay) {
    avatarWrap.addEventListener('mouseenter', function(){ avatarOverlay.style.opacity = '1'; });
    avatarWrap.addEventListener('mouseleave', function(e){
        /* Fare menüye geçiyorsa overlay'i kapat ama menüyü kapatma */
        if (!photoMenu || !photoMenu.contains(e.relatedTarget)) {
            avatarOverlay.style.opacity = '0';
        }
    });
}

/* ── Fotoğraf varsa: menü aç/kapat (click-based) ── */
function togglePhotoMenu(e) {
    if (!photoMenu) return;
    e.stopPropagation();
    var open = photoMenu.style.display !== 'none';
    photoMenu.style.display = open ? 'none' : 'block';
}

/* ── Menü dışı tıklamada kapat ── */
document.addEventListener('click', function(e){
    if (photoMenu && !photoMenu.contains(e.target) &&
        e.target.id !== 'profileAvatar') {
        photoMenu.style.display = 'none';
    }
});

/* ── Lightbox ── */
var lightbox = document.getElementById('photoLightbox');
function openLightbox() {
    if (!lightbox) return;
    photoMenu.style.display = 'none';
    lightbox.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeLightbox() {
    if (!lightbox) return;
    lightbox.style.display = 'none';
    document.body.style.overflow = '';
}
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeLightbox(); });

/* ── Fotoğraf sil ── */
function deletePhoto() {
    if (!confirm('Fotoğraf silinecek. Emin misiniz?')) return;
    if (photoMenu) photoMenu.style.display = 'none';
    var fd = new FormData();
    fd.append('_csrf_token', csrf);
    fetch('<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/foto-sil', {
        method: 'POST', body: fd, credentials: 'same-origin'
    })
    .then(function(r){ return r.json(); })
    .then(function(d){
        if (d.success) { showToast('Fotoğraf silindi.', 'success'); setTimeout(function(){ location.reload(); }, 800); }
        else showToast(d.error || 'Hata.', 'error');
    })
    .catch(function(){ showToast('Bağlantı hatası.', 'error'); });
}

/* ── Fotoğraf yükle (foto yokken) ── */
var photoInput = document.getElementById('photoInput');
if (photoInput) {
    /* Fotoğraf yoksa label hover */
    var noPhotoOverlay = document.querySelector('label[for="photoInput"]');
    if (avatarWrap && noPhotoOverlay) {
        avatarWrap.addEventListener('mouseenter', function(){ noPhotoOverlay.style.opacity = '1'; });
        avatarWrap.addEventListener('mouseleave', function(){ noPhotoOverlay.style.opacity = '0'; });
    }

    photoInput.addEventListener('change', function(){
        if (!this.files || !this.files[0]) return;
        var file = this.files[0];
        if (file.size > 2 * 1024 * 1024) { showToast('Dosya 2MB\'dan büyük olamaz.', 'error'); return; }

        var fd = new FormData();
        fd.append('photo', file);
        fd.append('_csrf_token', csrf);

        fetch('<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/foto', {
            method: 'POST', body: fd, credentials: 'same-origin'
        })
        .then(function(r){ return r.json(); })
        .then(function(d){
            if (d.success) { showToast('Fotoğraf yüklendi.', 'success'); setTimeout(function(){ location.reload(); }, 800); }
            else showToast(d.error || 'Yükleme başarısız.', 'error');
        })
        .catch(function(){ showToast('Bağlantı hatası.', 'error'); });
    });
}
</script>
<?php endif; ?>

<div class="sp-body" id="spBody">
<!-- ═══════════════════════════════════════════════════════
     SEKME: GENEL BİLGİLER
═══════════════════════════════════════════════════════ -->
<?php if ($tab === 'genel'): ?>

<div class="grid-2" style="gap:1rem;align-items:start">

    <!-- Kişisel Bilgiler + İdareci Notları -->
    <div style="display:flex;flex-direction:column;gap:1rem">

    <!-- Kişisel Bilgiler -->
    <div class="card card-head-color head-navy">
        <div class="card-header">
            <h2 class="card-title">Kişisel Bilgiler</h2>
            <?php if (!empty($canSharePass) && ($student['status'] ?? '') === 'active'): ?>
            <button type="button" class="btn btn-secondary btn-sm" data-share-user="<?= (int) $student['id'] ?>"
                    data-share-name="<?= htmlspecialchars(trim($student['first_name'] . ' ' . $student['last_name']), ENT_QUOTES, 'UTF-8') ?> (öğrenci)">Şifre paylaş</button>
            <?php endif; ?>
        </div>
        <div class="sp-rows">
        <?php
        $fields = [
            'TC Kimlik No'  => tc_display($student['tc_no'] ?? null) ?: null,
            'Telefon'       => $student['phone'],
            'E-posta'       => $student['email'],
            'Doğum Tarihi'  => $student['birth_date'] ? date('d.m.Y', strtotime($student['birth_date'])) : null,
            'Cinsiyet'      => match($student['gender'] ?? '') { 'male' => 'Erkek', 'female' => 'Kız', default => null },
            'Kan Grubu'     => $student['blood_type'],
            'Referans'      => $student['reference_source'] ?? null,
            'İl / İlçe'     => trim(($student['city'] ?? '') . ' / ' . ($student['district'] ?? ''), ' /') ?: null,
            'Adres'         => $student['address'],
        ];
        $shown = 0;
        foreach ($fields as $label => $val):
            if (!$val) continue;
            $shown++;
        ?>
        <div class="sp-row">
            <span class="sp-row-label"><?= $label ?></span>
            <span class="sp-row-value">
                <?php if ($label === 'Telefon'): ?>
                    <a href="tel:<?= htmlspecialchars(Phone::telHref($val)) ?>" class="fw-600"><?= htmlspecialchars(Phone::display($val)) ?></a>
                <?php else: ?>
                    <?= htmlspecialchars($val) ?>
                <?php endif; ?>
            </span>
        </div>
        <?php endforeach; ?>

        <?php if ($student['health_notes']): $shown++; ?>
        <div class="sp-row sp-row-warn">
            <span class="sp-row-label" style="display:flex;align-items:center;gap:.3rem">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
                Sağlık
            </span>
            <span class="sp-row-value"><?= htmlspecialchars($student['health_notes']) ?></span>
        </div>
        <?php endif; ?>

        <?php if (!empty($student['notes'])): $shown++; ?>
        <div class="sp-row">
            <span class="sp-row-label">Not</span>
            <span class="sp-row-value sp-row-pre"><?= htmlspecialchars($student['notes']) ?></span>
        </div>
        <?php endif; ?>
        </div>
        <?php if ($shown === 0): ?>
        <div class="sp-empty">Kişisel bilgi girilmemiş.</div>
        <?php endif; ?>
    </div>

    <?php if (!empty($canViewAdminNotes)): ?>
        <?php include __DIR__ . '/_admin_notes.php'; ?>
    <?php endif; ?>

    </div>

    <!-- Okul + Veli -->
    <div style="display:flex;flex-direction:column;gap:1rem">

        <!-- Okul Bilgileri -->
        <div class="card card-head-color head-teal">
            <div class="card-header"><h2 class="card-title">Okul Bilgileri</h2></div>
            <div class="sp-rows">
            <?php
            $okulFields = [
                'Okul'               => $student['school_name'] ?? null,
                'Okul Sınıfı'        => $student['school_grade'] ?? null,
                'Kurum Şubesi'       => $student['class_name'] ?? null,
                'Kurs Tipi'          => $student['course_type'] ?? null,
                'Danışman Öğretmen'  => $student['advisor_teacher_name'] ?? null,
                'Alan Bölüm Dal'     => $student['department_field'] ?? null,
            ];
            $oIdx = 0;
            foreach ($okulFields as $label => $val):
                if (!$val) continue;
                $oIdx++;
            ?>
            <div class="sp-row">
                <span class="sp-row-label"><?= $label ?></span>
                <span class="sp-row-value">
                    <?php if ($label === 'Kurum Şubesi'): ?>
                        <span class="badge badge-blue no-dot"><?= htmlspecialchars($val) ?></span>
                    <?php else: ?>
                        <?= htmlspecialchars($val) ?>
                    <?php endif; ?>
                </span>
            </div>
            <?php endforeach; ?>
            </div>
            <?php if ($oIdx === 0): ?>
            <div class="sp-empty">Okul bilgisi girilmemiş.</div>
            <?php endif; ?>
        </div>

        <!-- Veliler -->
        <div class="card card-head-color head-burgundy">
            <div class="card-header">
                <h2 class="card-title">Veli / Vasi Bilgileri</h2>
                <?php if ($canUpdate): ?>
                <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/duzenle"<?= $editOpenAttr ?> class="btn btn-secondary btn-sm">Düzenle</a>
                <?php endif; ?>
            </div>
            <?php if (!empty($guardians)): ?>
                <?php foreach ($guardians as $gi => $g): ?>
                <?php
                $relMap = ['anne'=>'Anne','baba'=>'Baba','kardes'=>'Kardeş','1derece'=>'1. Derece','2derece'=>'2. Derece','diger'=>'Diğer'];
                $relLabel = $relMap[$g['relationship']] ?? $g['relationship'];
                $vFields = [
                    'Ad Soyad'    => htmlspecialchars($g['first_name'] . ' ' . $g['last_name']),
                    'Yakınlık'    => htmlspecialchars($relLabel) . ($g['is_primary'] ? ' <span class="badge badge-green no-dot">Öncelikli</span>' : ''),
                    'Telefon'     => '<a href="tel:'.htmlspecialchars(Phone::telHref($g['phone'])).'" class="fw-600">'.htmlspecialchars(Phone::display($g['phone'])).'</a>',
                    'E-posta'     => !empty($g['email']) ? htmlspecialchars($g['email']) : null,
                    'Ödeme İkazı' => !empty($g['no_payment_reminder']) ? '<span class="badge badge-amber no-dot">Ödeme ikazı gönderilmesin</span>' : null,
                ];
                ?>
                <div class="sp-rows sp-rows-narrow sp-guardian">
                <?php foreach ($vFields as $vl => $vv): if ($vv === null) continue; ?>
                <div class="sp-row">
                    <span class="sp-row-label"><?= $vl ?></span>
                    <span class="sp-row-value"><?= $vv ?></span>
                </div>
                <?php endforeach; ?>
                <div class="sp-row">
                    <span class="sp-row-label"></span>
                    <span class="sp-row-value">
                        <a href="tel:<?= htmlspecialchars(Phone::telHref($g['phone'])) ?>" class="btn btn-secondary btn-sm">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.790 19.790 0 0 1-8.63-3.07A19.500 19.500 0 0 1 4.690 12a19.790 19.790 0 0 1-3.07-8.67A2 2 0 0 1 3.600 1.200h3a2 2 0 0 1 2 1.720c.127.960.361 1.903.700 2.810a2 2 0 0 1-.450 2.110L7.910 8.690a16 16 0 0 0 6.290 6.290l1.060-1.060a2 2 0 0 1 2.110-.450c.907.339 1.850.573 2.810.700A2 2 0 0 1 22 16.920z"/></svg>
                            Ara
                        </a>
                        <?php if (!empty($canSharePass) && !empty($g['guardian_id']) && ($g['guardian_status'] ?? '') === 'active'): ?>
                        <button type="button" class="btn btn-secondary btn-sm" data-share-user="<?= (int) $g['guardian_id'] ?>"
                                data-share-name="<?= htmlspecialchars(trim($g['first_name'] . ' ' . $g['last_name']), ENT_QUOTES, 'UTF-8') ?> (veli)">Şifre paylaş</button>
                        <?php endif; ?>
                    </span>
                </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="sp-empty">
                    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom:.75rem;opacity:.6"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <p style="margin:0 0 .75rem">Veli bilgisi girilmemiş.</p>
                    <?php if ($canUpdate): ?>
                    <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/duzenle"<?= $editOpenAttr ?> class="btn btn-secondary btn-sm">+ Veli Ekle</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>

</div><!-- /grid-2 -->

<!-- ═══════════════════════════════════════════════════════
     SEKME: DEVAMSIZLIK
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'devamsizlik'): ?>

<!-- Özet Kartlar -->
<div class="stats-grid stats-grid-4" style="margin-bottom:1rem">
    <div class="stat-card green"><div class="stat-card-label">Katıldı</div><div class="stat-card-value"><?= $attendanceSummary['present'] ?></div></div>
    <div class="stat-card red"><div class="stat-card-label">Devamsızlık</div><div class="stat-card-value"><?= $attendanceSummary['absent'] ?></div><div class="stat-card-sub">Gelmediği toplam ders</div></div>
    <div class="stat-card amber"><div class="stat-card-label">Devamsızlık Gün Sayısı</div><div class="stat-card-value"><?= $attendanceSummary['absent_days'] ?></div><div class="stat-card-sub">En az 1 dersten yok yazıldığı gün</div></div>
    <div class="stat-card blue"><div class="stat-card-label">Geç Geldi</div><div class="stat-card-value"><?= $attendanceSummary['late'] ?></div></div>
</div>

<?php if ($absenceByCourse): ?>
<!-- Ders bazlı devamsızlık (v110) -->
<div class="card card-head-color head-burgundy" style="margin-bottom:1rem">
    <div class="card-header"><h2 class="card-title">Derslere Göre Devamsızlık</h2><span class="text-sm text-muted">Gelmediği ders sayısı</span></div>
    <div class="att-courses">
        <?php foreach ($absenceByCourse as $c): ?>
        <div class="att-course<?= $c['count'] > 0 ? ' has-absence' : '' ?>">
            <span><?= htmlspecialchars($c['name']) ?></span>
            <strong><?= $c['count'] ?></strong>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card card-head-color head-navy">
    <div class="card-header"><h2 class="card-title">Yoklama Kayıtları</h2><span class="text-sm text-muted">Son 60 kayıt</span></div>
    <?php if (empty($attendance)): ?>
        <div class="empty-state"><p>Henüz yoklama kaydı yok.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Tarih</th><th>Ders</th><th>Sınıf</th><th>Saat</th><th>Durum</th><th>Veliye giden SMS</th></tr></thead>
            <tbody>
            <?php
            $attMap = [
                'present' => ['Katıldı','green'],
                'absent'  => ['Gelmedi','red'],
                'excused' => ['Mazeretli','amber'],
                'late'    => ['Geç Geldi','blue'],
            ];
            foreach ($attendance as $ri => $r):
                $smsList = $r['sms'] ?? [];
                $note    = trim((string) ($r['note'] ?? ''));
                [$al, $ac] = $attMap[$r['status']] ?? ['—','gray'];
            ?>
                <tr>
                    <td class="nowrap"><?= date('d.m.Y', strtotime($r['session_date'])) ?></td>
                    <td><?= htmlspecialchars($r['course_name'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($r['class_name'] ?? '—') ?></td>
                    <td class="nowrap text-sm text-muted"><?= !empty($r['time_start']) ? substr($r['time_start'], 0, 5) . '–' . substr((string) $r['time_end'], 0, 5) : '—' ?></td>
                    <td><span class="badge badge-<?= $ac ?> no-dot"><?= $al ?><?= $r['status'] === 'late' && !empty($r['late_minutes']) ? ' (' . (int) $r['late_minutes'] . ' dk)' : '' ?></span></td>
                    <td class="text-sm">
                        <?php if ($smsList): [$sl, $sc] = SmsBatches::statusLabel($smsList[0]); ?>
                        <button type="button" class="att-sms-btn" aria-expanded="false" aria-controls="attSms<?= $ri ?>" data-att-sms>
                            <span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span>
                            <span class="nowrap"><?= dt_tr($smsList[0]['created_at']) ?></span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <?php elseif (in_array($r['status'], ['absent', 'late'], true)): ?>
                        <span class="text-muted">SMS gitmedi</span>
                        <?php endif; ?>
                        <?php if ($note !== ''): ?><div class="text-xs text-muted">Not: <?= htmlspecialchars($note) ?></div><?php endif; ?>
                    </td>
                </tr>
                <?php if ($smsList): ?>
                <tr class="att-sms-row" id="attSms<?= $ri ?>" hidden>
                    <td colspan="6">
                        <?php foreach ($smsList as $m): [$sl] = SmsBatches::statusLabel($m); ?>
                        <p><span class="text-xs text-muted"><?= dt_tr($m['created_at']) ?> · <?= $sl ?></span><br><?= htmlspecialchars((string) $m['message']) ?></p>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
document.querySelectorAll('[data-att-sms]').forEach(function (b) {
    b.addEventListener('click', function () {
        var row = document.getElementById(b.getAttribute('aria-controls'));
        row.hidden = !row.hidden;
        b.setAttribute('aria-expanded', row.hidden ? 'false' : 'true');
    });
});
</script>

<!-- ═══════════════════════════════════════════════════════
     SEKME: DERS PROGRAMI (v110)
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'program'): ?>
<div class="card card-head-color head-navy">
    <div class="card-header">
        <h2 class="card-title">Ders Programı<?= $scheduleClass !== '' ? ' — ' . htmlspecialchars($scheduleClass) : '' ?></h2>
        <?php if ($scheduleByDay): ?><?= ScheduleGrid::shareButton() ?><?php endif; ?>
    </div>
    <?php if (!$scheduleByDay): ?>
        <div class="empty-state"><p><?= $scheduleClass === '' ? 'Öğrenci bir kurum şubesine kayıtlı değil.' : 'Bu şubenin yayında ders programı yok.' ?></p></div>
    <?php else:
        $gridOpt = [
            'mode'  => 'class',
            'title' => $scheduleClass . ' Sınıfı',
            'sub'   => $scheduleTerm,
            'inst'  => ScheduleGrid::institution(),
            'today' => (int) date('N'),
        ];
    ?>
        <?= ScheduleGrid::html($scheduleByDay, $gridOpt) ?>
        <?= ScheduleGrid::listHtml($scheduleByDay, $gridOpt) ?>
        <?= ScheduleGrid::script((string) $base) ?>
    <?php endif; ?>
</div>

<!-- ═══════════════════════════════════════════════════════
     SEKME: ÖDEVLER
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'odevler'): ?>

<div class="card card-head-color head-violet">
    <div class="card-header"><h2 class="card-title">Ödevler</h2></div>
    <?php if (empty($assignments)): ?>
        <div class="empty-state"><p>Bu öğrenciye atanmış ödev bulunamadı.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Ödev</th><th>Ders</th><th>Son Tarih</th><th>Teslim</th><th>Not</th></tr></thead>
            <tbody>
            <?php foreach ($assignments as $a): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($a['title']) ?></strong></td>
                    <td><?= htmlspecialchars($a['course_name']) ?></td>
                    <td class="nowrap <?= strtotime($a['due_date']) < time() && !$a['submitted_at'] ? 'text-danger' : '' ?>">
                        <?= date('d.m.Y', strtotime($a['due_date'])) ?>
                    </td>
                    <td>
                        <?php if ($a['submitted_at']): ?>
                            <span class="badge badge-green no-dot">Teslim Edildi</span>
                            <div class="text-xs text-muted"><?= date('d.m.Y H:i', strtotime($a['submitted_at'])) ?></div>
                        <?php elseif (strtotime($a['due_date']) < time()): ?>
                            <span class="badge badge-red no-dot">Teslim Edilmedi</span>
                        <?php else: ?>
                            <span class="badge badge-amber no-dot">Bekliyor</span>
                        <?php endif; ?>
                    </td>
                    <td class="fw-700"><?= $a['grade'] !== null ? htmlspecialchars($a['grade']) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- ═══════════════════════════════════════════════════════
     SEKME: SINAV SONUÇLARI
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'sinavlar'): ?>

<div class="card card-head-color head-amber">
    <div class="card-header"><h2 class="card-title">Sınav Sonuçları</h2></div>
    <?php if (empty($examResults)): ?>
        <div class="empty-state"><p>Henüz sınav sonucu yok.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Sınav</th><th>Tarih</th><th>Toplam Puan</th><th>Sıralama</th><th>Ders Puanları</th></tr></thead>
            <tbody>
            <?php foreach ($examResults as $er): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($er['title']) ?></strong></td>
                    <td class="nowrap text-muted"><?= date('d.m.Y', strtotime($er['date_start'])) ?></td>
                    <td class="fw-700"><?= number_format($er['total_score'], 2, ',', '.') ?></td>
                    <td class="text-muted"><?= $er['rank_in_exam'] ? '#' . $er['rank_in_exam'] : '—' ?></td>
                    <td class="text-sm text-muted">
                        <?php if ($er['subjects']): ?>
                            <?php foreach (explode('|', $er['subjects']) as $sub): ?>
                                <?php [$sn, $sv] = explode(':', $sub, 2); ?>
                                <span class="badge badge-purple no-dot">
                                    <?= htmlspecialchars($sn) ?>: <?= htmlspecialchars($sv) ?>
                                </span>
                            <?php endforeach; ?>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'mesajlar'): ?>
<?php include __DIR__ . '/_messages.php'; ?>

<!-- ═══════════════════════════════════════════════════════
     SEKME: REHBERLİK
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'rehberlik'): ?>

<div class="d-flex align-center justify-between mb-3">
    <h2 style="font-size:1rem;font-weight:600;margin:0">Rehberlik Notları</h2>
    <?php if (Auth::can('guidance_create')): ?>
    <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $student['id'] ?>" class="btn btn-primary btn-sm">+ Yeni Görüşme</a>
    <?php endif; ?>
</div>

<?php if (empty($guidanceNotes)): ?>
    <div class="card"><div class="empty-state"><p>Henüz rehberlik notu yok.</p></div></div>
<?php else: ?>
    <?php foreach ($guidanceNotes as $gn): ?>
    <div class="card mb-3">
        <div class="card-header">
            <div>
                <span class="badge badge-purple no-dot"><?= htmlspecialchars($gn['category']) ?></span>
                <span class="badge badge-blue no-dot"><?= htmlspecialchars($gn['session_type']) ?></span>
            </div>
            <div class="text-sm text-muted"><?= date('d.m.Y', strtotime($gn['session_date'])) ?></div>
        </div>
        <div class="card-body">
            <p class="text-sm" style="margin:0;white-space:pre-line"><?= htmlspecialchars($gn['note']) ?></p>
        </div>
        <?php if ($gn['follow_up_date'] || $gn['counselor_first']): ?>
        <div class="card-footer d-flex justify-between text-sm text-muted">
            <span>
                <?= htmlspecialchars($gn['counselor_first'] . ' ' . $gn['counselor_last']) ?>
            </span>
            <?php if ($gn['follow_up_date']): ?>
            <span>Takip: <strong><?= date('d.m.Y', strtotime($gn['follow_up_date'])) ?></strong></span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════
     SEKME: İŞLEM GEÇMİŞİ (v37)
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'gecmis'): ?>

<?php include __DIR__ . '/_history.php'; ?>

<!-- ═══════════════════════════════════════════════════════
     SEKME: FİNANS
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'finans' && !empty($financeV2)): ?>

<?php include __DIR__ . '/_finance_v2.php'; ?>

<?php elseif ($tab === 'sozlesme'): ?>

<?php if (!empty($financeV2)): ?>
<?php include __DIR__ . '/_contract_v2.php'; ?>
<?php else: ?>
<div class="card"><div class="card-body text-muted">
    Sözleşme sekmesi, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı çalıştırıldıktan sonra açılır.
</div></div>
<?php endif; ?>

<?php elseif ($tab === 'finans'): ?>

<!-- Özet (eski görünüm: Finans v2 kartı çalıştırılmadan önce) -->
<div class="stats-grid stats-grid-3" style="margin-bottom:1rem">
    <div class="stat-card green"><div class="stat-card-label">Ödenen</div><div class="stat-card-value">₺<?= number_format($financeTotals['paid'], 0, ',', '.') ?></div></div>
    <div class="stat-card amber"><div class="stat-card-label">Bekleyen</div><div class="stat-card-value">₺<?= number_format($financeTotals['pending'], 0, ',', '.') ?></div></div>
    <div class="stat-card red"><div class="stat-card-label">Gecikmiş</div><div class="stat-card-value">₺<?= number_format($financeTotals['overdue'], 0, ',', '.') ?></div></div>
</div>

<div class="card card-head-color head-green">
    <div class="card-header">
        <h2 class="card-title">Ödeme Planı</h2>
        <?php if (Auth::can('finance_create')): ?>
        <a href="<?= $base ?>/panel/sozlesme/yeni/<?= $student['id'] ?>" class="btn btn-secondary btn-sm">+ Sözleşme</a>
        <?php endif; ?>
    </div>
    <?php if (empty($installments)): ?>
        <div class="empty-state"><p>Bu öğrenciye ait sözleşme / ödeme planı bulunamadı.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>#</th><th>Sözleşme</th><th>Vade</th><th>Tutar</th><th>Durum</th><th>Ödeme Tarihi</th></tr></thead>
            <tbody>
            <?php
            $instMap = ['pending'=>['Bekliyor','amber'],'paid'=>['Ödendi','green'],'overdue'=>['Gecikti','red'],'cancelled'=>['İptal','gray']];
            foreach ($installments as $inst):
                [$il, $ic] = $instMap[$inst['status']] ?? ['—','gray'];
            ?>
                <tr>
                    <td class="text-muted"><?= $inst['installment_no'] ?>.</td>
                    <td class="text-sm text-muted truncate" style="max-width:120px"><?= htmlspecialchars($inst['contract_title']) ?></td>
                    <td class="nowrap"><?= date('d.m.Y', strtotime($inst['due_date'])) ?></td>
                    <td class="fw-600">₺<?= number_format($inst['amount'], 2, ',', '.') ?></td>
                    <td><span class="badge badge-<?= $ic ?> no-dot"><?= $il ?></span></td>
                    <td class="text-muted nowrap"><?= $inst['payment_date'] ? date('d.m.Y', strtotime($inst['payment_date'])) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php endif; ?>
</div><!-- /#spBody -->

<?php if (!empty($canSharePass)) include APP_ROOT . '/app/panel/views/admin/_password_share.php'; ?>

<?php if (!empty($editForm)):
    // v49: Düzenle penceresi; form.php kendi kapsamında çizilir (sayfa değişkenleriyle karışmasın)
    (static function (array $__v, string $base): void {
        extract($__v, EXTR_SKIP);
        require __DIR__ . '/form.php';
    })($editForm, (string) $base);
endif; ?>
