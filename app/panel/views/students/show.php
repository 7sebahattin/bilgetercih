<?php /* Öğrenci Profili — 6 Sekme */ ?>
<?php
$tabLabels = [
    'genel'       => 'Genel Bilgiler',
    'devamsizlik' => 'Devamsızlık',
    'odevler'     => 'Ödevler',
    'sinavlar'    => 'Sınav Sonuçları',
    'rehberlik'   => 'Rehberlik',
    'finans'      => 'Finans',
];
$statusMap = ['active' => ['Aktif','green'], 'passive' => ['Pasif','gray'], 'inactive' => ['Pasif','gray'], 'suspended' => ['Askıda','amber']];
[$sl, $sc] = $statusMap[$student['status']] ?? ['—','gray'];
$initials  = strtoupper(mb_substr($student['first_name'], 0, 1) . mb_substr($student['last_name'], 0, 1));
?>

<!-- Profil Başlık Kartı -->
<div class="card mb-0" style="background:linear-gradient(135deg,#1e40af,#0891b2);border:none;color:#fff;border-radius:12px 12px 0 0">
    <div class="card-body d-flex align-center" style="gap:1.25rem;flex-wrap:wrap">

        <!-- Avatar -->
        <div style="position:relative;flex-shrink:0" id="avatarWrap">
            <?php if ($student['photo_path']): ?>
                <img id="profileAvatar"
                     src="<?= $base ?>/<?= htmlspecialchars($student['photo_path']) ?>"
                     style="width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid rgba(255,255,255,.4);display:block;cursor:pointer"
                     alt="" onclick="togglePhotoMenu(event)">
            <?php else: ?>
                <div id="profileAvatar"
                     style="width:80px;height:80px;border-radius:50%;background:rgba(255,255,255,.2);
                            display:flex;align-items:center;justify-content:center;
                            font-size:1.875rem;font-weight:700">
                    <?= $initials ?>
                </div>
            <?php endif; ?>

            <?php if ($canUpdate): ?>
            <?php if ($student['photo_path']): ?>
            <!-- Fotoğraf varsa: üzerine hover ikonu + tıkla menüsü -->
            <div id="avatarOverlay"
                 style="position:absolute;inset:0;border-radius:50%;background:rgba(0,0,0,.38);
                        display:flex;align-items:center;justify-content:center;
                        cursor:pointer;opacity:0;transition:opacity .2s;pointer-events:none">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2">
                    <circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>
                </svg>
            </div>
            <!-- Menü -->
            <div id="photoMenu"
                 style="display:none;position:absolute;top:88px;left:50%;transform:translateX(-50%);
                        background:#fff;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.18);
                        min-width:160px;z-index:100;overflow:hidden">
                <button onclick="openLightbox()"
                        style="width:100%;padding:.75rem 1rem;border:none;background:none;text-align:left;
                               cursor:pointer;font-size:.875rem;font-weight:500;color:#111827;display:flex;align-items:center;gap:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    Resmi Gör
                </button>
                <div style="height:1px;background:#f3f4f6"></div>
                <button onclick="deletePhoto()"
                        style="width:100%;padding:.75rem 1rem;border:none;background:none;text-align:left;
                               cursor:pointer;font-size:.875rem;font-weight:500;color:#dc2626;display:flex;align-items:center;gap:.5rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                    Resmi Sil
                </button>
            </div>
            <?php else: ?>
            <!-- Fotoğraf yoksa: kamera ikonu, tıklayınca yükle -->
            <label for="photoInput"
                   style="position:absolute;inset:0;border-radius:50%;background:rgba(0,0,0,.45);
                          display:flex;align-items:center;justify-content:center;
                          cursor:pointer;opacity:0;transition:opacity .2s"
                   id="avatarOverlay" title="Fotoğraf yükle">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.75">
                    <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                    <circle cx="12" cy="13" r="4"/>
                </svg>
            </label>
            <?php endif; ?>
            <input type="file" id="photoInput" accept="image/jpeg,image/png,image/webp" style="display:none">
            <?php endif; ?>
        </div>

        <!-- Lightbox Modal -->
        <?php if ($student['photo_path']): ?>
        <div id="photoLightbox"
             style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;
                    align-items:center;justify-content:center;cursor:zoom-out"
             onclick="closeLightbox()">
            <img src="<?= $base ?>/<?= htmlspecialchars($student['photo_path']) ?>" id="lightboxImg"
                 style="max-width:90vw;max-height:90vh;border-radius:12px;box-shadow:0 24px 48px rgba(0,0,0,.5)"
                 alt="">
        </div>
        <?php endif; ?>

        <div style="flex:1;min-width:0">
            <div style="font-size:1.375rem;font-weight:700">
                <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>
            </div>
            <div style="opacity:.8;font-size:.875rem;margin-top:.25rem">
                <?= htmlspecialchars($student['student_number'] ?? '—') ?>
                <?php if ($student['class_name']): ?>
                    &nbsp;·&nbsp; <?= htmlspecialchars($student['class_name']) ?>
                <?php endif; ?>
                <?php if ($student['school_grade']): ?>
                    &nbsp;·&nbsp; <?= htmlspecialchars($student['school_grade']) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex" style="gap:.625rem;align-items:center">
            <span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span>
            <?php if ($canUpdate): ?>
            <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/duzenle" class="btn btn-sm"
               style="background:rgba(255,255,255,.2);color:#fff;border-color:rgba(255,255,255,.3)">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                Düzenle
            </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Sekme Navigasyonu -->
<div class="card mb-4" style="border-radius:0 0 12px 12px;border-top:1px solid rgba(255,255,255,.1);background:#fff;box-shadow:0 4px 12px rgba(0,0,0,.06)">
    <div style="display:flex;gap:0;overflow-x:auto;-webkit-overflow-scrolling:touch;padding:0 .25rem">
        <?php foreach ($tabLabels as $tk => $tl): ?>
        <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>?sekme=<?= $tk ?>"
           style="padding:.875rem 1.25rem;font-size:.875rem;font-weight:600;white-space:nowrap;
                  border-bottom:3px solid <?= $tab === $tk ? '#2563eb' : 'transparent' ?>;
                  color:<?= $tab === $tk ? '#2563eb' : '#6b7280' ?>;
                  text-decoration:none;transition:color .15s,border-color .15s;
                  <?= $tab === $tk ? 'background:rgba(37,99,235,.05);' : '' ?>">
            <?= $tl ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>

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

<!-- ═══════════════════════════════════════════════════════
     SEKME: GENEL BİLGİLER
═══════════════════════════════════════════════════════ -->
<?php if ($tab === 'genel'): ?>

<div class="grid-2" style="gap:1rem;align-items:start">

    <!-- Kişisel Bilgiler -->
    <div class="card" style="overflow:hidden">
        <div class="card-header"><h2 class="card-title">Kişisel Bilgiler</h2></div>
        <?php
        $fields = [
            'TC Kimlik No'  => $student['tc_no'],
            'Telefon'       => $student['phone'],
            'E-posta'       => $student['email'],
            'Doğum Tarihi'  => $student['birth_date'] ? date('d.m.Y', strtotime($student['birth_date'])) : null,
            'Cinsiyet'      => match($student['gender'] ?? '') { 'male' => 'Erkek', 'female' => 'Kız', default => null },
            'Kan Grubu'     => $student['blood_type'],
            'İl / İlçe'     => trim(($student['city'] ?? '') . ' / ' . ($student['district'] ?? ''), ' /') ?: null,
            'Adres'         => $student['address'],
        ];
        $rowIdx = 0;
        foreach ($fields as $label => $val):
            if (!$val) continue;
            $bg = ($rowIdx % 2 === 1) ? 'background:#f9fafb' : '';
            $rowIdx++;
        ?>
        <div style="display:grid;grid-template-columns:140px 1fr;gap:.5rem 1rem;padding:.625rem 1.25rem;border-top:1px solid #e5e7eb;<?= $bg ?>">
            <span style="font-size:.8125rem;font-weight:600;color:#6b7280;align-self:start;padding-top:.05rem"><?= $label ?></span>
            <span style="font-size:.875rem;color:#111827;word-break:break-word"><?= htmlspecialchars($val) ?></span>
        </div>
        <?php endforeach; ?>

        <?php if ($student['health_notes']): $bg = ($rowIdx % 2 === 1) ? 'background:#f9fafb' : ''; $rowIdx++; ?>
        <div style="display:grid;grid-template-columns:140px 1fr;gap:.5rem 1rem;padding:.625rem 1.25rem;border-top:1px solid #e5e7eb;<?= $bg ?>">
            <span style="font-size:.8125rem;font-weight:600;color:#92400e;align-self:start;padding-top:.05rem;display:flex;align-items:center;gap:.3rem">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
                Sağlık
            </span>
            <span style="font-size:.875rem;color:#92400e;word-break:break-word"><?= htmlspecialchars($student['health_notes']) ?></span>
        </div>
        <?php endif; ?>

        <?php if (!empty($student['notes'])): $bg = ($rowIdx % 2 === 1) ? 'background:#f9fafb' : ''; ?>
        <div style="display:grid;grid-template-columns:140px 1fr;gap:.5rem 1rem;padding:.625rem 1.25rem;border-top:1px solid #e5e7eb;<?= $bg ?>">
            <span style="font-size:.8125rem;font-weight:600;color:#6b7280;align-self:start;padding-top:.05rem">Not</span>
            <span style="font-size:.875rem;color:#111827;white-space:pre-wrap;word-break:break-word"><?= htmlspecialchars($student['notes']) ?></span>
        </div>
        <?php endif; ?>
    </div>

    <!-- Okul + Veli -->
    <div style="display:flex;flex-direction:column;gap:1rem">

        <!-- Okul Bilgileri -->
        <div class="card" style="overflow:hidden">
            <div class="card-header"><h2 class="card-title">Okul Bilgileri</h2></div>
            <?php
            $okulFields = [
                'Okul'          => $student['school_name'] ?? null,
                'Okul Sınıfı'   => $student['school_grade'] ?? null,
                'Kurum Şubesi'  => $student['class_name'] ?? null,
            ];
            $oIdx = 0;
            foreach ($okulFields as $label => $val):
                if (!$val) continue;
                $bg = ($oIdx % 2 === 1) ? 'background:#f9fafb' : '';
                $oIdx++;
            ?>
            <div style="display:grid;grid-template-columns:130px 1fr;gap:.5rem 1rem;padding:.625rem 1.25rem;border-top:1px solid #e5e7eb;<?= $bg ?>">
                <span style="font-size:.8125rem;font-weight:600;color:#6b7280;align-self:center"><?= $label ?></span>
                <span style="font-size:.875rem;color:#111827">
                    <?php if ($label === 'Kurum Şubesi'): ?>
                        <span class="badge badge-blue no-dot"><?= htmlspecialchars($val) ?></span>
                    <?php else: ?>
                        <?= htmlspecialchars($val) ?>
                    <?php endif; ?>
                </span>
            </div>
            <?php endforeach; ?>
            <?php if ($oIdx === 0): ?>
            <div style="padding:1.25rem;text-align:center;color:#9ca3af;font-size:.875rem">Okul bilgisi girilmemiş.</div>
            <?php endif; ?>
        </div>

        <!-- Veliler -->
        <div class="card" style="overflow:hidden">
            <div class="card-header">
                <h2 class="card-title">Veli / Vasi Bilgileri</h2>
                <?php if ($canUpdate): ?>
                <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/duzenle" class="btn btn-secondary btn-sm">Düzenle</a>
                <?php endif; ?>
            </div>
            <?php if (!empty($guardians)): ?>
                <?php foreach ($guardians as $gi => $g): ?>
                <?php
                $relMap = ['anne'=>'Anne','baba'=>'Baba','kardes'=>'Kardeş','1derece'=>'1. Derece','2derece'=>'2. Derece','diger'=>'Diğer'];
                $relLabel = $relMap[$g['relationship']] ?? $g['relationship'];
                $vFields = [
                    'Ad Soyad'    => htmlspecialchars($g['first_name'] . ' ' . $g['last_name']),
                    'Yakınlık'    => htmlspecialchars($relLabel) . ($g['is_primary'] ? ' <span class="badge badge-green no-dot" style="font-size:.7rem;padding:.1rem .45rem">Öncelikli</span>' : ''),
                    'Telefon'     => '<a href="tel:'.htmlspecialchars($g['phone']).'" style="color:#2563eb;font-weight:500">'.htmlspecialchars($g['phone']).'</a>',
                    'E-posta'     => !empty($g['email']) ? htmlspecialchars($g['email']) : null,
                ];
                ?>
                <?php if ($gi > 0): ?>
                <div style="height:6px;background:#f3f4f6;border-top:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb"></div>
                <?php endif; ?>
                <?php $vIdx = 0; foreach ($vFields as $vl => $vv): if ($vv === null) continue; $bg = ($vIdx % 2 === 1) ? 'background:#f9fafb' : ''; $vIdx++; ?>
                <div style="display:grid;grid-template-columns:100px 1fr;gap:.5rem 1rem;padding:.5rem 1.25rem;border-top:1px solid #e5e7eb;<?= $bg ?>">
                    <span style="font-size:.8125rem;font-weight:600;color:#6b7280;align-self:center"><?= $vl ?></span>
                    <span style="font-size:.875rem;color:#111827;display:flex;align-items:center;gap:.4rem"><?= $vv ?></span>
                </div>
                <?php endforeach; ?>
                <div style="padding:.5rem 1.25rem;border-top:1px solid #e5e7eb;<?= ($vIdx % 2 === 1) ? 'background:#f9fafb' : '' ?>">
                    <a href="tel:<?= htmlspecialchars($g['phone']) ?>" class="btn btn-secondary btn-sm">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.6 1.2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.69a16 16 0 0 0 6.29 6.29l1.06-1.06a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        Ara
                    </a>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="padding:2rem;text-align:center">
                    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#d1d5db" stroke-width="1.5" style="margin-bottom:.75rem"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <p style="font-size:.875rem;color:#9ca3af;margin:0 0 .75rem">Veli bilgisi girilmemiş.</p>
                    <?php if ($canUpdate): ?>
                    <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>/duzenle" class="btn btn-secondary btn-sm">+ Veli Ekle</a>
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
<div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1rem">
    <div class="stat-card green"><div class="stat-card-label">Katıldı</div><div class="stat-card-value"><?= $attendanceSummary['present'] ?></div></div>
    <div class="stat-card red"><div class="stat-card-label">Devamsız</div><div class="stat-card-value"><?= $attendanceSummary['absent'] ?></div></div>
    <div class="stat-card amber"><div class="stat-card-label">Mazeretli</div><div class="stat-card-value"><?= $attendanceSummary['excused'] ?></div></div>
    <div class="stat-card blue"><div class="stat-card-label">Geç Geldi</div><div class="stat-card-value"><?= $attendanceSummary['late'] ?></div></div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Yoklama Kayıtları</h2><span class="text-sm text-muted">Son 60 kayıt</span></div>
    <?php if (empty($attendance)): ?>
        <div class="empty-state"><p>Henüz yoklama kaydı yok.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Tarih</th><th>Ders</th><th>Sınıf</th><th>Saat</th><th>Durum</th><th>Not</th></tr></thead>
            <tbody>
            <?php
            $attMap = [
                'present' => ['Katıldı','green'],
                'absent'  => ['Gelmedi','red'],
                'excused' => ['Mazeretli','amber'],
                'late'    => ['Geç Geldi','blue'],
            ];
            foreach ($attendance as $r):
                [$al, $ac] = $attMap[$r['status']] ?? ['—','gray'];
            ?>
                <tr>
                    <td class="nowrap"><?= date('d.m.Y', strtotime($r['session_date'])) ?></td>
                    <td><?= htmlspecialchars($r['course_name']) ?></td>
                    <td><?= htmlspecialchars($r['class_name']) ?></td>
                    <td class="nowrap text-sm text-muted"><?= date('H:i', strtotime($r['time_start'])) ?>–<?= date('H:i', strtotime($r['time_end'])) ?></td>
                    <td><span class="badge badge-<?= $ac ?> no-dot"><?= $al ?></span></td>
                    <td class="text-muted text-sm"><?= htmlspecialchars($r['note'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- ═══════════════════════════════════════════════════════
     SEKME: ÖDEVLER
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'odevler'): ?>

<div class="card">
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

<div class="card">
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
                                <span class="badge badge-purple no-dot" style="margin-right:2px">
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

<!-- ═══════════════════════════════════════════════════════
     SEKME: REHBERLİK
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'rehberlik'): ?>

<div class="d-flex align-center justify-between mb-3">
    <h2 style="font-size:1rem;font-weight:600;margin:0">Rehberlik Notları</h2>
    <?php if (Auth::hasRole(['admin', 'rehberlik'])): ?>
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
                <span class="badge badge-blue no-dot" style="margin-left:.25rem"><?= htmlspecialchars($gn['session_type']) ?></span>
            </div>
            <div class="text-sm text-muted"><?= date('d.m.Y', strtotime($gn['session_date'])) ?></div>
        </div>
        <div class="card-body">
            <p class="text-sm" style="margin:0;white-space:pre-line"><?= htmlspecialchars($gn['note']) ?></p>
        </div>
        <?php if ($gn['follow_up_date'] || $gn['counselor_first']): ?>
        <div class="card-footer d-flex justify-between" style="font-size:.8rem;color:var(--text-muted)">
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
     SEKME: FİNANS
═══════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'finans'): ?>

<!-- Özet -->
<div class="stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:1rem">
    <div class="stat-card green"><div class="stat-card-label">Ödenen</div><div class="stat-card-value">₺<?= number_format($financeTotals['paid'], 0, ',', '.') ?></div></div>
    <div class="stat-card amber"><div class="stat-card-label">Bekleyen</div><div class="stat-card-value">₺<?= number_format($financeTotals['pending'], 0, ',', '.') ?></div></div>
    <div class="stat-card red"><div class="stat-card-label">Gecikmiş</div><div class="stat-card-value">₺<?= number_format($financeTotals['overdue'], 0, ',', '.') ?></div></div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Ödeme Planı</h2>
        <?php if (Auth::hasRole(['admin', 'yonetici', 'muhasebe'])): ?>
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
