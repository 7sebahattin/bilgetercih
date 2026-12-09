<?php /* Öğrenci — Sınıfım ve Öğretmenlerim */ ?>
<?php
$formatWeeklyDuration = static function (int $lessons, int $minutes): string {
    $parts = [$lessons . ' ders'];
    if ($minutes > 0) {
        $hours = intdiv($minutes, 60);
        $rem   = $minutes % 60;
        if ($hours > 0 && $rem > 0) {
            $parts[] = "{$hours} sa {$rem} dk";
        } elseif ($hours > 0) {
            $parts[] = "{$hours} sa";
        } else {
            $parts[] = "{$rem} dk";
        }
    }
    return implode(' · ', $parts);
};
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Sınıfım</h1>
        <p>Aktif şube bilgileriniz ve ders veren öğretmenleriniz</p>
    </div>
    <div class="page-header-right">
        <a href="<?= $base ?>/panel/program" class="btn btn-secondary btn-sm">Ders Programım</a>
        <a href="<?= $base ?>/panel/ogrenci-panel" class="btn btn-secondary btn-sm">← Panele Dön</a>
    </div>
</div>

<?php if (!$myClass): ?>
<div class="card">
    <div class="empty-state">
        <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/>
            <rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>
        </svg>
        <h3>Aktif şube kaydı bulunamadı</h3>
        <p>Henüz bir şubeye yerleştirilmemiş görünüyorsunuz. Bilgi almak için kurum yönetimi ile iletişime geçebilirsiniz.</p>
    </div>
</div>
<?php else: ?>

<!-- Aktif Şube Özet Kartı -->
<div class="card mb-4" style="background:linear-gradient(135deg,#1e3a8a,#2563eb);border:none;color:#fff">
    <div class="card-body d-flex align-center justify-between" style="flex-wrap:wrap;gap:1rem">
        <div>
            <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.06em;opacity:.8">Aktif Şube</div>
            <div style="font-size:1.5rem;font-weight:800;margin:.15rem 0"><?= htmlspecialchars($myClass['name']) ?></div>
            <div style="font-size:.875rem;opacity:.85">
                <?php if (!empty($myClass['academic_year'])): ?>
                    Akademik Yıl: <strong><?= htmlspecialchars($myClass['academic_year']) ?></strong>
                <?php endif; ?>
                <?php if (!empty($myClass['enrolled_at'])): ?>
                    · Kayıt: <?= date('d.m.Y', strtotime($myClass['enrolled_at'])) ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex" style="gap:1.25rem;flex-wrap:wrap">
            <div style="background:rgba(255,255,255,.15);padding:.625rem 1rem;border-radius:10px;text-align:center">
                <div style="font-size:1.25rem;font-weight:800"><?= (int) ($myClass['student_count'] ?? 0) ?></div>
                <div style="font-size:.7rem;opacity:.85">Sınıf Mevcudu<?= !empty($myClass['capacity']) ? ' / ' . (int) $myClass['capacity'] : '' ?></div>
            </div>
            <div style="background:rgba(255,255,255,.15);padding:.625rem 1rem;border-radius:10px;text-align:center">
                <div style="font-size:1.25rem;font-weight:800"><?= count($teachers) ?></div>
                <div style="font-size:.7rem;opacity:.85">Öğretmen</div>
            </div>
            <div style="background:rgba(255,255,255,.15);padding:.625rem 1rem;border-radius:10px;text-align:center">
                <div style="font-size:1.25rem;font-weight:800"><?= $totalWeeklyLessons ?></div>
                <div style="font-size:.7rem;opacity:.85">Haftalık Ders</div>
            </div>
        </div>
    </div>
</div>

<!-- Şubeye Ders Veren Öğretmenler -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Şube Öğretmenleri</h2>
        <span class="badge badge-blue no-dot"><?= count($teachers) ?> öğretmen</span>
    </div>
    <?php if (empty($teachers)): ?>
        <div class="empty-state">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
            </svg>
            <h3>Henüz ders programı tanımlanmamış</h3>
            <p>Şubeniz için haftalık ders programı eklendiğinde öğretmenleriniz burada listelenecektir.</p>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğretmen</th>
                    <th>Dersler</th>
                    <th>Haftalık Ders Saati</th>
                    <th style="width:150px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($teachers as $t):
                $fullName = trim(($t['first_name'] ?? '') . ' ' . ($t['last_name'] ?? ''));
                $initials = strtoupper(mb_substr($t['first_name'] ?? 'Ö', 0, 1) . mb_substr($t['last_name'] ?? '', 0, 1));
                $lessons  = (int) ($t['weekly_lessons'] ?? 0);
                $minutes  = (int) ($t['weekly_minutes'] ?? 0);
                $photoRel = ltrim((string) ($t['photo_path'] ?? ''), '/');
                $hasPhoto = $photoRel !== '' && str_starts_with($photoRel, 'uploads/') && !str_contains($photoRel, '..');
            ?>
                <tr>
                    <td data-label="Öğretmen">
                        <div class="d-flex align-center" style="gap:.625rem">
                            <?php if ($hasPhoto): ?>
                                <img src="<?= $base ?>/<?= htmlspecialchars($photoRel) ?>" alt=""
                                     style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0">
                            <?php else: ?>
                                <div class="avatar avatar-md avatar-blue" style="width:36px;height:36px;font-size:.8rem">
                                    <?= htmlspecialchars($initials) ?>
                                </div>
                            <?php endif; ?>
                            <div class="fw-600"><?= htmlspecialchars($fullName) ?></div>
                        </div>
                    </td>
                    <td data-label="Dersler" class="text-sm">
                        <?= htmlspecialchars($t['course_names'] ?? '—') ?>
                    </td>
                    <td data-label="Haftalık Ders Saati" class="nowrap">
                        <span class="badge badge-blue no-dot">
                            <?= htmlspecialchars($formatWeeklyDuration($lessons, $minutes)) ?>
                        </span>
                    </td>
                    <td data-label="" class="td-actions">
                        <a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-primary btn-sm">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                            </svg>
                            Mesaj Gönder
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php endif; ?>
