<?php /* Öğrenci — Devamsızlık Geçmişi */ ?>
<?php
$statusMap = [
    'present' => ['Katıldı', 'green'],
    'absent'  => ['Gelmedi', 'red'],
    'late'    => ['Geç',     'amber'],
    'excused' => ['Mazeretli', 'blue'],
];
$totalLessons   = (int) ($summary['total'] ?? 0);
$presentCount   = (int) ($summary['present'] ?? 0);
$absentCount    = (int) ($summary['absent'] ?? 0);
$lateCount      = (int) ($summary['late'] ?? 0);
$excusedCount   = (int) ($summary['excused'] ?? 0);
$pctNumeric     = attendance_rate($presentCount, $lateCount, $totalLessons);
$periodLabel    = $selectedMonth === 'tumu'
    ? 'Tüm Dönem'
    : date_tr('F Y', strtotime($selectedMonth . '-01'));
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Devamsızlığım</h1>
        <p><?= htmlspecialchars($periodLabel) ?> · <?= $totalLessons ?> yoklama kaydı</p>
    </div>
    <div class="page-header-right">
        <a href="<?= $base ?>/panel/ogrenci-panel" class="btn btn-secondary btn-sm">← Panele Dön</a>
    </div>
</div>

<!-- Dönem / Ay Filtresi -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/ogrenci-devamsizlik" class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="min-width:200px;flex:1;max-width:300px;margin:0">
                <label class="form-label" for="attMonthSelect" style="font-size:.75rem">Dönem / Ay</label>
                <select id="attMonthSelect" name="ay" class="form-control" onchange="this.form.submit()">
                    <option value="tumu" <?= $selectedMonth === 'tumu' ? 'selected' : '' ?>>Tüm Dönem</option>
                    <?php foreach ($monthOptions as $ym): ?>
                    <option value="<?= htmlspecialchars($ym) ?>" <?= $selectedMonth === $ym ? 'selected' : '' ?>>
                        <?= htmlspecialchars(date_tr('F Y', strtotime($ym . '-01'))) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                <button type="submit" class="btn btn-primary btn-sm">Göster</button>
                <?php if ($selectedMonth !== date('Y-m')): ?>
                <a href="<?= $base ?>/panel/ogrenci-devamsizlik?ay=<?= htmlspecialchars(date('Y-m')) ?>" class="btn btn-secondary btn-sm">Bu Ay</a>
                <?php endif; ?>
                <?php if ($selectedMonth !== 'tumu'): ?>
                <a href="<?= $base ?>/panel/ogrenci-devamsizlik?ay=tumu" class="btn btn-secondary btn-sm">Tüm Dönem</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Özet Kartları -->
<div class="stats-grid stats-grid-4">
    <div class="stat-card green">
        <div class="stat-card-label">Katıldı</div>
        <div class="stat-card-value"><?= $presentCount ?></div>
        <div class="stat-card-sub">Devam: <?= htmlspecialchars($attendanceRate) ?></div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">Gelmedi</div>
        <div class="stat-card-value"><?= $absentCount ?></div>
        <div class="stat-card-sub"><?= $totalLessons > 0 ? '%' . round($absentCount / $totalLessons * 100) . ' oran' : '—' ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Geç</div>
        <div class="stat-card-value"><?= $lateCount ?></div>
        <div class="stat-card-sub"><?= $totalLessons > 0 ? '%' . round($lateCount / $totalLessons * 100) . ' oran' : '—' ?></div>
    </div>
    <div class="stat-card blue">
        <div class="stat-card-label">Mazeretli</div>
        <div class="stat-card-value"><?= $excusedCount ?></div>
        <div class="stat-card-sub"><?= $totalLessons > 0 ? '%' . round($excusedCount / $totalLessons * 100) . ' oran' : '—' ?></div>
    </div>
</div>

<!-- Devam Yüzdesi Özeti -->
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex align-center justify-between mb-2" style="flex-wrap:wrap;gap:.5rem">
            <div>
                <div class="text-sm fw-600">Genel Devam Yüzdesi</div>
                <div class="text-xs text-muted">
                    <?= $totalLessons === 0 ? 'Bu dönem için henüz yoklama kaydı girilmemiş.' : ($presentCount + $lateCount) . " / {$totalLessons} derse katılım sağlandı" . ($lateCount > 0 ? " ({$lateCount} derse geç)." : '.') ?>
                </div>
            </div>
            <div style="font-size:1.375rem;font-weight:800;color:<?= $pctNumeric === null ? 'var(--text-muted)' : ($pctNumeric >= 80 ? 'var(--success)' : ($pctNumeric >= 60 ? 'var(--warning)' : 'var(--danger)')) ?>">
                <?= htmlspecialchars($attendanceRate) ?>
            </div>
        </div>
        <div class="progress">
            <?php
            $barColor = $pctNumeric === null ? '' : ($pctNumeric >= 80 ? 'green' : ($pctNumeric >= 60 ? 'amber' : 'red'));
            ?>
            <div class="progress-bar <?= $barColor ?>" style="width:<?= $pctNumeric ?? 0 ?>%"></div>
        </div>
    </div>
</div>

<!-- Kronolojik Yoklama Kayıtları -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Yoklama Kayıtları</h2>
        <span class="badge badge-gray no-dot"><?= $totalLessons ?> kayıt</span>
    </div>
    <?php if (empty($records)): ?>
        <div class="empty-state">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
            </svg>
            <h3>Yoklama kaydı bulunamadı</h3>
            <p><?= htmlspecialchars($periodLabel) ?> için yoklama kaydınız bulunmuyor.</p>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Tarih</th>
                    <th>Ders</th>
                    <th>Öğretmen</th>
                    <th>Durum</th>
                    <th>Geç dk / Not</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($records as $r):
                [$statusLabel, $statusColor] = $statusMap[$r['status']] ?? [$r['status'] ?? '—', 'gray'];
                $lateMin  = (int) ($r['late_minutes'] ?? 0);
                $noteText = trim((string) ($r['note'] ?? ''));
            ?>
                <tr>
                    <td data-label="Tarih" class="nowrap">
                        <div class="fw-600"><?= date('d.m.Y', strtotime($r['session_date'])) ?></div>
                        <?php if (!empty($r['time_start']) && !empty($r['time_end'])): ?>
                        <div class="text-xs text-muted"><?= substr($r['time_start'], 0, 5) ?>–<?= substr($r['time_end'], 0, 5) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Ders">
                        <div class="d-flex align-center" style="gap:.5rem;justify-content:flex-end;flex-wrap:wrap">
                            <?php if (!empty($r['color_hex'])): ?>
                            <span style="width:8px;height:8px;border-radius:50%;background:<?= htmlspecialchars($r['color_hex']) ?>;flex-shrink:0"></span>
                            <?php endif; ?>
                            <span class="fw-600"><?= htmlspecialchars($r['course_name'] ?? 'Ders') ?></span>
                        </div>
                        <?php if (!empty($r['topic'])): ?>
                        <div class="text-xs text-muted"><?= htmlspecialchars($r['topic']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Öğretmen" class="text-sm text-muted">
                        <?= trim((string) ($r['teacher_name'] ?? '')) !== '' ? htmlspecialchars(trim($r['teacher_name'])) : '—' ?>
                    </td>
                    <td data-label="Durum">
                        <span class="badge badge-<?= $statusColor ?> no-dot"><?= htmlspecialchars($statusLabel) ?></span>
                    </td>
                    <td data-label="Geç dk / Not" class="text-sm text-muted">
                        <?php if ($r['status'] === 'late' && $lateMin > 0): ?>
                            <span class="badge badge-amber no-dot"><?= $lateMin ?> dk geç</span>
                            <?php if ($noteText !== ''): ?>
                                <div class="text-xs text-muted mt-1"><?= htmlspecialchars($noteText) ?></div>
                            <?php endif; ?>
                        <?php elseif ($noteText !== ''): ?>
                            <?= htmlspecialchars($noteText) ?>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
