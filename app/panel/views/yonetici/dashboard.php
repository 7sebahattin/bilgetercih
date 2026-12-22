<?php /* Yönetici Dashboard — öğrenci adları ve şube dolulukları yalnız ilgili yetkiyle (v85) */
$canStudents = Auth::can('students_read');
$canClasses  = Auth::can('classes_read');
?>

<div class="stats-grid">
    <div class="stat-card blue"><div class="stat-card-icon blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div><div class="stat-card-label">Toplam Öğrenci</div><div class="stat-card-value"><?= $totalStudents ?></div><div class="stat-card-sub">Aktif kayıtlı</div></div>
    <div class="stat-card green"><div class="stat-card-icon green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg></div><div class="stat-card-label">Aktif Sınıf</div><div class="stat-card-value"><?= $totalClasses ?></div><div class="stat-card-sub">Bu dönem</div></div>
    <div class="stat-card purple"><div class="stat-card-icon purple"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></div><div class="stat-card-label">Öğretmen</div><div class="stat-card-value"><?= $totalTeachers ?></div><div class="stat-card-sub">Aktif personel</div></div>
    <div class="stat-card amber"><div class="stat-card-icon amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></div><div class="stat-card-label">Yaklaşan Sınav</div><div class="stat-card-value"><?= $upcomingExams ?></div><div class="stat-card-sub">Yayınlanmış</div></div>
</div>

<div class="grid-21" style="gap:1rem">
    <?php if ($canStudents): ?>
    <!-- Son Kayıtlar -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Son Kayıtlı Öğrenciler</h2><a href="<?= $base ?>/panel/ogrenciler" class="btn btn-secondary btn-sm">Tüm Öğrenciler</a></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Ad Soyad</th><th>Sınıf</th><th>Okul</th><th>Kayıt Tarihi</th></tr></thead>
                <tbody>
                <?php if (empty($recentStudents)): ?>
                    <tr><td colspan="4"><div class="empty-state"><p>Henüz öğrenci kaydı yok.</p></div></td></tr>
                <?php else: foreach ($recentStudents as $s): ?>
                    <tr>
                        <td><a href="<?= $base ?>/panel/ogrenci/<?= $s['id'] ?>"><strong><?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?></strong></a></td>
                        <td><?= htmlspecialchars($s['school_grade'] ?? '—') ?></td>
                        <td class="text-muted truncate" style="max-width:150px"><?= htmlspecialchars($s['school_name'] ?? '—') ?></td>
                        <td class="text-muted nowrap"><?= date('d.m.Y', strtotime($s['created_at'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (Auth::can('students_create')): ?>
        <div class="card-footer"><a href="<?= $base ?>/panel/ogrenciler?yeni=1" class="btn btn-primary btn-sm">+ Yeni Öğrenci Ekle</a></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($canClasses): ?>
    <!-- Sınıf Doluluk -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Sınıf Dolulukları</h2></div>
        <div class="card-body">
        <?php if (empty($classCapacity)): ?>
            <div class="empty-state"><p>Sınıf bulunamadı.</p></div>
        <?php else: foreach ($classCapacity as $cls):
            $pct = $cls['capacity'] > 0 ? round($cls['enrolled']/$cls['capacity']*100) : 0;
            $color = $pct >= 90 ? 'red' : ($pct >= 70 ? 'amber' : 'green');
        ?>
            <div style="margin-bottom:.875rem">
                <div class="d-flex align-center justify-between mb-1">
                    <span class="text-sm fw-600"><?= htmlspecialchars($cls['name']) ?></span>
                    <span class="text-xs text-muted"><?= $cls['enrolled'] ?>/<?= $cls['capacity'] ?></span>
                </div>
                <div class="progress"><div class="progress-bar <?= $color ?>" style="width:<?= $pct ?>%"></div></div>
            </div>
        <?php endforeach; endif; ?>
        </div>
        <div class="card-footer"><a href="<?= $base ?>/panel/siniflar" class="btn btn-secondary btn-sm w-100">Sınıfları Yönet</a></div>
    </div>
    <?php endif; ?>
</div>
