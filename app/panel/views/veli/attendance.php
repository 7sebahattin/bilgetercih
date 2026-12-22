<?php /* Veli — Çocuğun Devamsızlık Detayı */ ?>
<?php
$base           = defined('APP_BASE') ? APP_BASE : '';
$sid            = (int) $student['id'];
$linkedChildren = $linkedChildren ?? [];
$activeChildId  = (int) ($activeChildId ?? $sid);
$veliTab        = 'devamsizlik';
require __DIR__ . '/_child_switcher.php';

$periodLabel = $selectedMonth === 'tumu'
    ? 'Tüm Kayıtlar'
    : date_tr('F Y', strtotime($selectedMonth . '-01'));
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">
            <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?> — Devamsızlık
        </h1>
        <div class="text-sm text-muted">
            Dönem: <strong><?= htmlspecialchars($periodLabel) ?></strong>
            <?= !empty($student['class_name']) ? ' · ' . htmlspecialchars($student['class_name']) : '' ?>
        </div>
    </div>

    <form method="GET" action="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>/devamsizlik" class="d-flex align-center" style="gap:.5rem">
        <label for="aySelect" class="text-xs text-muted fw-600 nowrap">Dönem:</label>
        <select id="aySelect" name="ay" class="form-control" style="min-width:170px" onchange="this.form.submit()">
            <option value="tumu" <?= $selectedMonth === 'tumu' ? 'selected' : '' ?>>Tüm Kayıtlar</option>
            <?php foreach ($availableMonths as $ym): ?>
            <option value="<?= htmlspecialchars($ym) ?>" <?= $selectedMonth === $ym ? 'selected' : '' ?>>
                <?= htmlspecialchars(date_tr('F Y', strtotime($ym . '-01'))) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<!-- 4 Özet Kart -->
<div class="stats-grid stats-grid-4">
    <div class="stat-card green">
        <div class="stat-card-label">Katıldı</div>
        <div class="stat-card-value" style="color:var(--success)"><?= (int) $summary['present'] ?></div>
        <div class="stat-card-sub">
            <?= $summary['total'] > 0 ? '%' . (int) $summary['rate'] . ' katılım oranı' : 'Kayıt yok' ?>
        </div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">Gelmedi (Devamsız)</div>
        <div class="stat-card-value" style="color:var(--danger)"><?= (int) $summary['absent'] ?></div>
        <div class="stat-card-sub">Toplam <?= (int) $summary['total'] ?> ders içinde</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Geç Geldi</div>
        <div class="stat-card-value" style="color:var(--warning)"><?= (int) $summary['late'] ?></div>
        <div class="stat-card-sub">Geç katılım kaydı</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-card-label">Devamsızlık Gün Sayısı</div>
        <div class="stat-card-value"><?= (int) ($summary['absent_days'] ?? 0) ?></div>
        <div class="stat-card-sub">En az 1 dersten yok yazılan gün</div>
    </div>
</div>

<?php if ($summary['total'] > 0): ?>
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex align-center justify-between mb-2">
            <span class="text-sm fw-600">Katılım Oranı</span>
            <span class="text-sm fw-700" style="color:var(--primary)">%<?= (int) $summary['rate'] ?></span>
        </div>
        <div class="progress">
            <?php $barClass = $summary['rate'] >= 90 ? 'green' : ($summary['rate'] >= 75 ? 'amber' : 'red'); ?>
            <div class="progress-bar <?= $barClass ?>" style="width:<?= (int) $summary['rate'] ?>%"></div>
        </div>
        <?php if ($summary['absent'] >= 3): ?>
        <div class="alert alert-warning mt-3 mb-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
            <span>Seçili dönemde <?= (int) $summary['absent'] ?> devamsızlık bulunuyor. Detay için öğretmen veya rehberlik birimiyle iletişime geçebilirsiniz.</span>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Detaylı Yoklama Tablosu -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Yoklama Geçmişi</h3>
        <span class="text-sm text-muted"><?= count($records) ?> kayıt</span>
    </div>

    <?php if (empty($records)): ?>
    <div class="empty-state">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
        </svg>
        <h3>Yoklama kaydı bulunamadı</h3>
        <p><?= htmlspecialchars($periodLabel) ?> için kayıtlı yoklama bilgisi yer almıyor.</p>
        <?php if ($selectedMonth !== 'tumu'): ?>
        <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sid ?>/devamsizlik?ay=tumu" class="btn btn-secondary btn-sm mt-2">Tüm Kayıtları Gör</a>
        <?php endif; ?>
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
                    <th>Not</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $statusMap = [
                'present' => ['Katıldı',   'green'],
                'absent'  => ['Gelmedi',   'red'],
                'late'    => ['Geç Geldi', 'amber'],
                'excused' => ['Mazeretli', 'blue'],
            ];
            foreach ($records as $r):
                [$sLabel, $sColor] = $statusMap[$r['status']] ?? ['—', 'gray'];
                $dotColor = $r['color_hex'] ?: '#2563eb';
            ?>
                <tr style="<?= $r['status'] === 'absent' ? 'background:rgba(220,38,38,.03)' : '' ?>">
                    <td data-label="Tarih" class="nowrap">
                        <div class="fw-600"><?= date('d.m.Y', strtotime($r['session_date'])) ?></div>
                        <?php if (!empty($r['time_start']) && !empty($r['time_end'])): ?>
                        <div class="text-xs text-muted"><?= substr($r['time_start'], 0, 5) ?> – <?= substr($r['time_end'], 0, 5) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Ders">
                        <div class="fw-600">
                            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?= htmlspecialchars($dotColor) ?>;margin-right:.375rem;vertical-align:middle"></span>
                            <?= htmlspecialchars($r['course_name'] ?: 'Genel Yoklama') ?>
                        </div>
                        <?php if (!empty($r['topic'])): ?>
                        <div class="text-xs text-muted"><?= htmlspecialchars($r['topic']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Öğretmen" class="text-sm text-muted">
                        <?= htmlspecialchars($r['teacher_name'] ?: '—') ?>
                    </td>
                    <td data-label="Durum">
                        <span class="badge badge-<?= $sColor ?> no-dot">
                            <?= $sLabel ?>
                            <?php if ($r['status'] === 'late' && !empty($r['late_minutes'])): ?>
                                (<?= (int) $r['late_minutes'] ?> dk)
                            <?php endif; ?>
                        </span>
                    </td>
                    <td data-label="Not" class="text-sm text-muted">
                        <?= !empty($r['note']) ? htmlspecialchars($r['note']) : '—' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
