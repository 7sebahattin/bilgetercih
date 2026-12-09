<?php /* Öğrenci Dashboard — App hissiyatı */ ?>
<?php
$u        = Auth::user();
$initials = strtoupper(mb_substr($u['first_name'] ?? '?', 0, 1) . mb_substr($u['last_name'] ?? '', 0, 1));
$csrf     = htmlspecialchars(\CSRF::token());
?>

<!-- Karşılama -->
<div class="card mb-4" style="background:linear-gradient(135deg,#1e3a8a,#2563eb);border:none;color:#fff">
    <div class="card-body d-flex align-center" style="gap:1rem">

        <!-- Profil Fotoğrafı -->
        <div style="position:relative;flex-shrink:0" id="dashAvatarWrap">
            <?php if (!empty($photoPath)): ?>
                <img id="dashAvatar"
                     src="<?= $base . '/' . htmlspecialchars($photoPath) ?>"
                     style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:3px solid rgba(255,255,255,.4);cursor:pointer;display:block"
                     alt="" onclick="dashToggleMenu(event)">
                <!-- Hover overlay -->
                <div id="dashAvatarOverlay"
                     style="position:absolute;inset:0;border-radius:50%;background:rgba(0,0,0,.38);
                            display:flex;align-items:center;justify-content:center;
                            cursor:pointer;opacity:0;transition:opacity .2s;pointer-events:none">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2">
                        <circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>
                    </svg>
                </div>
                <!-- Menü -->
                <div id="dashPhotoMenu"
                     style="display:none;position:absolute;top:72px;left:50%;transform:translateX(-50%);
                            background:#fff;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.18);
                            min-width:150px;z-index:200;overflow:hidden">
                    <button onclick="dashOpenLightbox()"
                            style="width:100%;padding:.65rem 1rem;border:none;background:none;text-align:left;
                                   cursor:pointer;font-size:.875rem;font-weight:500;color:#111827;display:flex;align-items:center;gap:.5rem">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        Resmi Gör
                    </button>
                    <div style="height:1px;background:#f3f4f6"></div>
                    <button onclick="document.getElementById('dashPhotoInput').click();document.getElementById('dashPhotoMenu').style.display='none'"
                            style="width:100%;padding:.65rem 1rem;border:none;background:none;text-align:left;
                                   cursor:pointer;font-size:.875rem;font-weight:500;color:#111827;display:flex;align-items:center;gap:.5rem">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                        Değiştir
                    </button>
                    <div style="height:1px;background:#f3f4f6"></div>
                    <button onclick="dashDeletePhoto()"
                            style="width:100%;padding:.65rem 1rem;border:none;background:none;text-align:left;
                                   cursor:pointer;font-size:.875rem;font-weight:500;color:#dc2626;display:flex;align-items:center;gap:.5rem">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
                        Sil
                    </button>
                </div>
            <?php else: ?>
                <!-- Fotoğraf yok — kamera overlay ile yükle -->
                <div id="dashAvatar"
                     style="width:64px;height:64px;border-radius:50%;background:rgba(255,255,255,.2);
                            display:flex;align-items:center;justify-content:center;
                            font-size:1.5rem;font-weight:700;cursor:pointer;position:relative"
                     onclick="document.getElementById('dashPhotoInput').click()">
                    <?= htmlspecialchars($initials) ?>
                </div>
                <label for="dashPhotoInput" id="dashAvatarOverlay"
                       style="position:absolute;inset:0;border-radius:50%;background:rgba(0,0,0,.45);
                              display:flex;align-items:center;justify-content:center;
                              cursor:pointer;opacity:0;transition:opacity .2s" title="Fotoğraf yükle">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.75">
                        <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>
                    </svg>
                </label>
            <?php endif; ?>
            <input type="file" id="dashPhotoInput" accept="image/jpeg,image/png,image/webp" style="display:none">
        </div>

        <!-- Lightbox -->
        <?php if (!empty($photoPath)): ?>
        <div id="dashLightbox" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;align-items:center;justify-content:center;cursor:zoom-out" onclick="dashCloseLightbox()">
            <img src="<?= $base . '/' . htmlspecialchars($photoPath) ?>" id="dashLightboxImg"
                 style="max-width:90vw;max-height:90vh;border-radius:12px;box-shadow:0 24px 48px rgba(0,0,0,.5)" alt="">
        </div>
        <?php endif; ?>

        <div style="min-width:0;flex:1">
            <div style="font-size:1.125rem;font-weight:700">Merhaba, <?= htmlspecialchars($u['first_name'] ?? '') ?>!</div>
            <div style="opacity:.85;font-size:.875rem">
                Bugün <?= $dayName ?> — <?= date_tr('d F Y') ?>
                <?php if (!empty($myClass)): ?>
                    · <a href="<?= $base ?>/panel/sinifim" style="color:#fff;font-weight:600;text-decoration:underline;text-underline-offset:2px"><?= htmlspecialchars($myClass['name']) ?></a>
                <?php endif; ?>
            </div>
            <div class="d-flex" style="gap:.5rem;flex-wrap:wrap;margin-top:.625rem">
                <a href="<?= $base ?>/panel/sinifim"
                   style="display:inline-flex;align-items:center;gap:.35rem;background:rgba(255,255,255,.18);color:#fff;padding:.3rem .75rem;border-radius:999px;font-size:.78rem;font-weight:600;text-decoration:none">
                    <?= !empty($myClass) ? 'Sınıfım: ' . htmlspecialchars($myClass['name']) : 'Sınıfım' ?> →
                </a>
                <a href="<?= $base ?>/panel/ogrenci-devamsizlik"
                   style="display:inline-flex;align-items:center;gap:.35rem;background:rgba(255,255,255,.18);color:#fff;padding:.3rem .75rem;border-radius:999px;font-size:.78rem;font-weight:600;text-decoration:none">
                    Devamsızlığım →
                </a>
                <a href="<?= $base ?>/panel/rehberlik-kosem"
                   style="display:inline-flex;align-items:center;gap:.35rem;background:rgba(255,255,255,.18);color:#fff;padding:.3rem .75rem;border-radius:999px;font-size:.78rem;font-weight:600;text-decoration:none">
                    Rehberlik Köşem →
                </a>
            </div>
        </div>
    </div>
</div>

<script>
(function(){
var wrap    = document.getElementById('dashAvatarWrap');
var overlay = document.getElementById('dashAvatarOverlay');
var menu    = document.getElementById('dashPhotoMenu');
var input   = document.getElementById('dashPhotoInput');
var csrf    = '<?= $csrf ?>';
var base    = '<?= $base ?>';

// Hover
if (wrap && overlay) {
    wrap.addEventListener('mouseenter', function(){ overlay.style.opacity='1'; });
    wrap.addEventListener('mouseleave', function(e){
        if (!menu || !menu.contains(e.relatedTarget)) overlay.style.opacity='0';
    });
}

// Menü aç/kapat
window.dashToggleMenu = function(e) {
    if (!menu) return;
    e.stopPropagation();
    menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
};
document.addEventListener('click', function(e){
    if (menu && !menu.contains(e.target) && e.target.id !== 'dashAvatar') menu.style.display='none';
});

// Lightbox
window.dashOpenLightbox = function(){
    var lb = document.getElementById('dashLightbox');
    if (!lb) return;
    if (menu) menu.style.display='none';
    lb.style.display='flex';
    document.body.style.overflow='hidden';
};
window.dashCloseLightbox = function(){
    var lb = document.getElementById('dashLightbox');
    if (lb) { lb.style.display='none'; document.body.style.overflow=''; }
};
document.addEventListener('keydown', function(e){ if(e.key==='Escape') dashCloseLightbox(); });

// Fotoğraf yükle
if (input) {
    input.addEventListener('change', function(){
        if (!this.files || !this.files[0]) return;
        if (this.files[0].size > 2*1024*1024) { alert('Dosya 2MB\'dan büyük olamaz.'); return; }
        var fd = new FormData();
        fd.append('photo', this.files[0]);
        fd.append('_csrf_token', csrf);
        fetch(base + '/panel/profil/foto', { method:'POST', body:fd, credentials:'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (d.success) location.reload();
                else alert(d.error || 'Yükleme başarısız.');
            })
            .catch(function(){ alert('Bağlantı hatası.'); });
        this.value='';
    });
}

// Fotoğraf sil
window.dashDeletePhoto = function(){
    if (!confirm('Fotoğraf silinsin mi?')) return;
    var fd = new FormData();
    fd.append('_csrf_token', csrf);
    fetch(base + '/panel/profil/foto-sil', { method:'POST', body:fd, credentials:'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(d){ if(d.success) location.reload(); })
        .catch(function(){ alert('Bağlantı hatası.'); });
};
})();
</script>

<!-- Hızlı İstatistik -->
<?php
$statCards = 0;
if (Auth::can('attendance_read')) $statCards++;
if (Auth::can('assignments_read')) $statCards++;
if (Auth::can('exams_read')) $statCards++;
$gridClass = $statCards >= 2 ? 'stats-grid-' . $statCards : '';
?>
<?php if ($statCards > 0): ?>
<div class="stats-grid<?= $gridClass ? ' ' . $gridClass : '' ?>">
    <?php
    $presentCount = (int)($attendance['present_count'] ?? 0);
    $absentCount  = (int)($attendance['absent_count']  ?? 0);
    $totalCount   = (int)($attendance['total_count']   ?? 0);
    $rateDisplay  = $totalCount > 0 ? round($presentCount / $totalCount * 100) . '%' : '—';
    $pendingAsgn  = count($pendingAssignments);
    $recentExam   = count($recentResults) > 0 ? $recentResults[0]['net_score'] : '—';
    ?>
    <?php if (Auth::can('attendance_read')): ?>
    <a href="<?= $base ?>/panel/ogrenci-devamsizlik" class="stat-card green" style="text-align:center;text-decoration:none;color:inherit">
        <div class="stat-card-label">Devam Oranı</div>
        <div class="stat-card-value"><?= $rateDisplay ?></div>
        <div class="stat-card-sub" style="justify-content:center">
            <span><?= $totalCount > 0 ? $presentCount . '/' . $totalCount . ' ders' : 'Henüz yoklama yok' ?></span>
            <span style="color:var(--primary);font-weight:600">· Detay →</span>
        </div>
    </a>
    <?php endif; ?>
    <?php if (Auth::can('assignments_read')): ?>
    <div class="stat-card amber" style="text-align:center">
        <div class="stat-card-label">Bekleyen Ödev</div>
        <div class="stat-card-value"><?= $pendingAsgn ?></div>
        <div class="stat-card-sub">Teslim edilmedi</div>
    </div>
    <?php endif; ?>
    <?php if (Auth::can('exams_read')): ?>
    <div class="stat-card blue" style="text-align:center">
        <div class="stat-card-label">Son Net Puan</div>
        <div class="stat-card-value"><?= is_numeric($recentExam) ? number_format((float)$recentExam, 2) : '—' ?></div>
        <div class="stat-card-sub">En son sınav</div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="grid-2" style="gap:1rem">

    <!-- Bugünkü Ders Programı -->
    <?php if (Auth::can('schedule_read')): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Bugünkü Derslerim</h2>
            <a href="<?= $base ?>/panel/program" class="btn btn-secondary btn-sm">Tüm Program</a>
        </div>
        <?php if (empty($todaySchedule)): ?>
            <div class="empty-state">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <h3>Bugün ders yok</h3>
                <p>Dinlenme günün kutlu olsun!</p>
            </div>
        <?php else: ?>
            <?php foreach ($todaySchedule as $cls): ?>
            <div class="list-item">
                <div style="width:4px;height:40px;background:<?= htmlspecialchars($cls['color_hex'] ?? '#2563eb') ?>;border-radius:2px;flex-shrink:0"></div>
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($cls['course_name']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($cls['teacher_name']) ?></div>
                </div>
                <div class="list-item-right">
                    <span class="badge badge-blue no-dot"><?= date('H:i', strtotime($cls['time_start'])) ?> – <?= date('H:i', strtotime($cls['time_end'])) ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Bekleyen Ödevler -->
    <?php if (Auth::can('assignments_read')): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Yaklaşan Ödevler</h2>
            <a href="<?= $base ?>/panel/odevler" class="btn btn-secondary btn-sm">Tüm Ödevler</a>
        </div>
        <?php if (empty($pendingAssignments)): ?>
            <div class="empty-state">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                <h3>Ödev yok</h3>
                <p>Tüm ödevler tamamlandı!</p>
            </div>
        <?php else: ?>
            <?php foreach ($pendingAssignments as $asgn):
                $daysLeft = (int)((strtotime($asgn['due_date']) - time()) / 86400);
                $urgency  = $daysLeft <= 1 ? 'red' : ($daysLeft <= 3 ? 'amber' : 'green');
            ?>
            <div class="list-item">
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($asgn['title']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($asgn['course_name']) ?> · <?= htmlspecialchars($asgn['teacher_name']) ?></div>
                </div>
                <div class="list-item-right">
                    <span class="badge badge-<?= $urgency ?> no-dot">
                        <?= $daysLeft <= 0 ? 'Bugün!' : ($daysLeft === 1 ? 'Yarın' : $daysLeft . ' gün') ?>
                    </span>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Son Sınav Sonuçları -->
    <?php if (Auth::can('exams_read')): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Son Sınav Sonuçlarım</h2>
            <a href="<?= $base ?>/panel/sinav-sonuclarim" class="btn btn-secondary btn-sm">Tümü</a>
        </div>
        <?php if (empty($recentResults)): ?>
            <div class="empty-state"><p>Henüz sınav sonucu yok.</p></div>
        <?php else: ?>
            <?php foreach ($recentResults as $r): ?>
            <div class="list-item">
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($r['exam_title']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($r['exam_type']) ?></div>
                </div>
                <div class="list-item-right">
                    <div class="fw-700" style="color:var(--primary)"><?= number_format((float)$r['net_score'], 2) ?> net</div>
                    <?php if ($r['class_rank']): ?>
                        <div class="text-xs text-muted"><?= $r['class_rank'] ?>. sınıf sırası</div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Sınav Başvurularım -->
    <?php if (Auth::can('exams_read')): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Sınav Başvurularım</h2>
            <a href="<?= $base ?>/panel/sinav-basvuru" class="btn btn-primary btn-sm">Sınava Başvur</a>
        </div>
        <?php if (empty($applications)): ?>
            <div class="empty-state"><p>Aktif başvuru bulunmuyor.</p></div>
        <?php else: ?>
            <?php foreach ($applications as $app):
                $statusMap = [
                    'applied'           => ['Başvuruldu',      'amber'],
                    'payment_notified'  => ['Ödeme Bildirildi','blue'],
                    'paid'              => ['Ödendi',           'green'],
                    'cancelled'         => ['İptal',            'gray'],
                ];
                [$statusLabel, $statusColor] = $statusMap[$app['status']] ?? ['—', 'gray'];
            ?>
            <div class="list-item">
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($app['title']) ?></div>
                    <div class="list-item-sub"><?= date('d.m.Y', strtotime($app['date_start'])) ?></div>
                </div>
                <div class="list-item-right">
                    <span class="badge badge-<?= $statusColor ?> no-dot"><?= $statusLabel ?></span>
                    <?php if ($app['status'] === 'applied'): ?>
                        <div class="text-xs text-muted mt-1"><?= number_format((float)$app['total_amount'], 0) ?> ₺</div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div>
