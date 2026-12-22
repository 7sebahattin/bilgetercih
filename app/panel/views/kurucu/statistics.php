<?php
/* Kurucu / Ortak — İstatistikler ve Akademik Analiz (Sıfır DB sorgusu) */
$base         = $base ?? (defined('APP_BASE') ? APP_BASE : '');
$donem        = $scope['donem'] ?? 'aktif';
$qSuffix      = $scope['querySuffix'] ?? ('?donem=' . $donem);
$scopeLabel   = $scope['label'] ?? 'Tüm Dönemler';
$dateRange    = $scope['dateRangeText'] ?? '';
$hasActive    = !empty($scope['hasActiveTerm']);

$collRate     = (float) ($kpi['collectionRate'] ?? 0);
$totalIncome  = (float) ($kpi['totalIncome'] ?? 0);
$contractNet  = (float) ($kpi['contractNetTotal'] ?? 0);

$attRate      = (float) ($attSummary['rate'] ?? 0);
$attLabel     = (string) ($attSummary['label'] ?? 'Son 30 Gün');
$attTotal     = (int) ($attSummary['total'] ?? 0);

$occClasses   = $occupancy['classes'] ?? [];
$occCount     = (int) ($occupancy['class_count'] ?? 0);
$occEnrolled  = (int) ($occupancy['total_enrolled'] ?? 0);
$occCapacity  = (int) ($occupancy['total_capacity'] ?? 0);
$occRate      = (float) ($occupancy['occupancy_rate'] ?? 0);

$bursAvail    = !empty($bursluluk['available']);
$bursTotal    = (int) ($bursluluk['total'] ?? 0);
$bursInterv   = (int) ($bursluluk['interviewed'] ?? 0);
$bursReg      = (int) ($bursluluk['registered'] ?? 0);
$bursConvRate = (float) ($bursluluk['conversion_rate'] ?? 0);
$bursByGrade  = $bursluluk['by_grade'] ?? [];

$totalWeeklyHours   = array_sum(array_map(fn($t) => (float) ($t['weekly_hours'] ?? 0), $teacherWorkload ?? []));
$totalMonthSessions = array_sum(array_map(fn($t) => (int) ($t['monthly_sessions'] ?? 0), $teacherWorkload ?? []));
?>

<style>
.ortak-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .875rem;
    margin-bottom: 1.25rem;
    padding: .875rem 1.125rem;
    background: var(--card-bg, #fff);
    border: 1px solid var(--border);
    border-radius: var(--radius, 12px);
}
.ortak-subtabs {
    display: flex;
    flex-wrap: wrap;
    gap: .375rem;
}
.ortak-tab {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .45rem .9rem;
    border-radius: 8px;
    font-size: .84rem;
    font-weight: 600;
    color: var(--text-muted);
    background: transparent;
    border: 1px solid transparent;
    text-decoration: none;
    transition: all .15s ease;
}
.ortak-tab:hover {
    color: var(--text-main, #0f172a);
    background: var(--content-bg, #f1f5f9);
}
.ortak-tab.active {
    color: #fff;
    background: var(--primary, #2563eb);
    border-color: var(--primary, #2563eb);
}
.ortak-scope-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem;
}
.ortak-scope-meta {
    font-size: .78rem;
    color: var(--text-muted);
    margin-right: .25rem;
}
.ortak-pill-group {
    display: inline-flex;
    padding: 3px;
    background: var(--content-bg, #f1f5f9);
    border: 1px solid var(--border);
    border-radius: 9px;
    gap: 2px;
}
.ortak-pill {
    padding: .32rem .72rem;
    border-radius: 6px;
    font-size: .78rem;
    font-weight: 600;
    color: var(--text-muted);
    text-decoration: none;
    transition: all .15s ease;
}
.ortak-pill.active {
    background: var(--card-bg);
    color: var(--primary, #2563eb);
    box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
}
.ortak-two-col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    margin-bottom: 1.25rem;
}
.ortak-progress {
    width: 100%;
    height: 7px;
    background: var(--border, #e2e8f0);
    border-radius: 999px;
    overflow: hidden;
}
.ortak-progress-bar {
    height: 100%;
    border-radius: 999px;
}
@media (max-width: 900px) {
    .ortak-two-col {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 640px) {
    .ortak-toolbar {
        flex-direction: column;
        align-items: stretch;
    }
    .ortak-scope-bar {
        justify-content: space-between;
    }
}
</style>

<!-- Üst Sekme ve Dönem Geçiş Çubuğu -->
<div class="ortak-toolbar">
    <nav class="ortak-subtabs" aria-label="Kurucu Panel Sekmeleri">
        <a href="<?= htmlspecialchars($base . '/panel/kurucu' . $qSuffix) ?>" class="ortak-tab">Kokpit</a>
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/gelir-gider' . $qSuffix) ?>" class="ortak-tab">Gelir-Gider</a>
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/istatistikler' . $qSuffix) ?>" class="ortak-tab active">İstatistikler</a>
    </nav>
    <div class="ortak-scope-bar">
        <span class="ortak-scope-meta">
            <strong><?= htmlspecialchars($scopeLabel) ?></strong><?= $dateRange ? ' (' . htmlspecialchars($dateRange) . ')' : '' ?>
        </span>
        <div class="ortak-pill-group" role="group" aria-label="Dönem Filtresi">
            <a href="<?= htmlspecialchars($base . '/panel/kurucu/istatistikler?donem=aktif') ?>"
               class="ortak-pill <?= $donem === 'aktif' ? 'active' : '' ?>"
               <?= !$hasActive ? 'title="Aktif dönem tanımlı değil, tüm veriler gösterilir"' : '' ?>>
                Aktif Dönem
            </a>
            <a href="<?= htmlspecialchars($base . '/panel/kurucu/istatistikler?donem=tumu') ?>"
               class="ortak-pill <?= $donem === 'tumu' ? 'active' : '' ?>">
                Tüm Dönemler
            </a>
        </div>
    </div>
</div>

<!-- Özet KPI Kartları -->
<div class="stats-grid-4 mb-4">
    <div class="stat-card blue">
        <div class="stat-card-label">Tahsilat Oranı</div>
        <div class="stat-card-value">%<?= number_format($collRate, 1, ',', '.') ?></div>
        <?php if (!empty($showFinance)): ?>
        <div class="stat-card-sub">₺<?= number_format($totalIncome, 0, ',', '.') ?> / ₺<?= number_format($contractNet, 0, ',', '.') ?></div>
        <?php endif; ?>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Genel Devam Oranı</div>
        <div class="stat-card-value">%<?= number_format($attRate, 1, ',', '.') ?></div>
        <div class="stat-card-sub"><?= htmlspecialchars($attLabel) ?> (<?= number_format($attTotal, 0, ',', '.') ?> kayıt)</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Şube Doluluk Oranı</div>
        <div class="stat-card-value">%<?= number_format($occRate, 1, ',', '.') ?></div>
        <div class="stat-card-sub"><?= $occEnrolled ?> / <?= $occCapacity ?> kontenjan (<?= $occCount ?> şube)</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-card-label">Bursluluk Dönüşüm</div>
        <div class="stat-card-value"><?= $bursAvail ? '%' . number_format($bursConvRate, 1, ',', '.') : '—' ?></div>
        <div class="stat-card-sub"><?= $bursAvail ? ($bursReg . ' kayıt / ' . $bursTotal . ' aday') : 'Bağlantı yok' ?></div>
    </div>
</div>

<!-- Şube Doluluk Tablosu -->
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Şube Doluluk Tablosu</h3>
        <span class="badge badge-blue no-dot"><?= $occEnrolled ?> / <?= $occCapacity ?> · %<?= number_format($occRate, 1, ',', '.') ?></span>
    </div>
    <?php if (empty($occClasses)): ?>
        <div class="card-body text-sm text-muted">Aktif şube bulunamadı.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead>
                    <tr>
                        <th>Sınıf / Şube</th>
                        <th>Akademik Yıl</th>
                        <th>Kontenjan</th>
                        <th>Mevcut</th>
                        <th>Doluluk %</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($occClasses as $cl):
                    $cap   = (int) $cl['capacity'];
                    $enr   = (int) $cl['enrolled'];
                    $rate  = (float) $cl['rate'];
                    $color = $rate >= 90 ? '#ef4444' : ($rate >= 70 ? '#f59e0b' : '#10b981');
                ?>
                    <tr>
                        <td data-label="Sınıf / Şube" style="font-weight:600"><?= htmlspecialchars($cl['name']) ?></td>
                        <td data-label="Akademik Yıl" class="text-sm text-muted"><?= htmlspecialchars($cl['academic_year'] ?: '—') ?></td>
                        <td data-label="Kontenjan"><?= $cap > 0 ? $cap : '—' ?></td>
                        <td data-label="Mevcut" style="font-weight:600"><?= $enr ?></td>
                        <td data-label="Doluluk %" style="min-width:170px">
                            <?php if ($cap > 0): ?>
                                <div class="d-flex justify-between text-xs" style="margin-bottom:.2rem">
                                    <span style="font-weight:700;color:<?= $color ?>">%<?= number_format($rate, 1, ',', '.') ?></span>
                                    <span class="text-muted"><?= $enr ?> / <?= $cap ?></span>
                                </div>
                                <div class="ortak-progress">
                                    <div class="ortak-progress-bar" style="width:<?= min(100, max(0, $rate)) ?>%;background:<?= $color ?>"></div>
                                </div>
                            <?php else: ?>
                                <span class="text-xs text-muted">Kontenjan tanımsız</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Öğretmen Ders Yükü Tablosu -->
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Öğretmen Ders Yükü ve Bu Ay Yoklama Aktivitesi</h3>
        <span class="text-xs text-muted">
            Toplam: <?= number_format($totalWeeklyHours, 1, ',', '.') ?> saat/hafta · Bu ay <?= $totalMonthSessions ?> yoklama
        </span>
    </div>
    <?php if (empty($teacherWorkload)): ?>
        <div class="card-body text-sm text-muted">Aktif öğretmen kaydı bulunamadı.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead>
                    <tr>
                        <th>Öğretmen</th>
                        <th>Şube Sayısı</th>
                        <th>Haftalık Ders</th>
                        <th>Haftalık Saat</th>
                        <th>Bu Ay Yoklama</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($teacherWorkload as $tw):
                    $hours = (float) $tw['weekly_hours'];
                    $sess  = (int) $tw['monthly_sessions'];
                ?>
                    <tr>
                        <td data-label="Öğretmen" style="font-weight:600"><?= htmlspecialchars($tw['teacher_name']) ?></td>
                        <td data-label="Şube Sayısı" class="text-sm text-muted"><?= (int) $tw['class_count'] ?> şube</td>
                        <td data-label="Haftalık Ders"><?= (int) $tw['weekly_lessons'] ?> ders</td>
                        <td data-label="Haftalık Saat" style="font-weight:700;color:var(--primary,#2563eb)">
                            <?= number_format($hours, 1, ',', '.') ?> saat
                        </td>
                        <td data-label="Bu Ay Yoklama">
                            <span class="badge <?= $sess > 0 ? 'badge-green' : 'badge-gray' ?> no-dot"><?= $sess ?> oturum</span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Aylık Devam Oranları + Aylık Öğrenci Kaydı -->
<div class="ortak-two-col">

    <!-- Aylık Devam Oranları -->
    <div class="card">
        <div class="card-header"><h3 class="card-title">Aylık Devam Oranları</h3></div>
        <?php if (empty($monthlyAttendance)): ?>
            <div class="card-body text-sm text-muted">Yoklama verisi bulunamadı.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead>
                        <tr>
                            <th>Ay</th>
                            <th>Katıldı</th>
                            <th>Devamsız</th>
                            <th>Geç / Maz.</th>
                            <th>Devam %</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monthlyAttendance as $ma):
                        $rate  = (float) $ma['rate'];
                        $color = $rate >= 85 ? '#10b981' : ($rate >= 70 ? '#f59e0b' : '#ef4444');
                    ?>
                        <tr>
                            <td data-label="Ay" style="font-weight:600"><?= htmlspecialchars($ma['ay_label']) ?></td>
                            <td data-label="Katıldı" style="color:#10b981;font-weight:600"><?= (int) $ma['present'] ?></td>
                            <td data-label="Devamsız" style="color:#ef4444"><?= (int) $ma['absent'] ?></td>
                            <td data-label="Geç / Maz." class="text-xs text-muted"><?= (int) $ma['late'] ?> / <?= (int) $ma['excused'] ?></td>
                            <td data-label="Devam %">
                                <span style="font-weight:700;color:<?= $color ?>">%<?= number_format($rate, 1, ',', '.') ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Aylık Öğrenci Kaydı Trendi -->
    <div class="card">
        <div class="card-header"><h3 class="card-title">Aylık Öğrenci Kaydı (Son 6 Ay)</h3></div>
        <?php if (empty($enrollTrend)): ?>
            <div class="card-body text-sm text-muted">Kayıt verisi bulunamadı.</div>
        <?php else: ?>
            <div class="card-body">
                <?php
                $maxCnt = max(array_map(fn($t) => (int) ($t['cnt'] ?? 0), $enrollTrend)) ?: 1;
                foreach ($enrollTrend as $t):
                    $cnt = (int) $t['cnt'];
                    $pct = round(($cnt / $maxCnt) * 100);
                ?>
                    <div style="margin-bottom:.75rem">
                        <div class="d-flex justify-between text-xs" style="margin-bottom:.25rem">
                            <span style="font-weight:600"><?= htmlspecialchars($t['ay_label']) ?></span>
                            <span style="font-weight:700"><?= $cnt ?> öğrenci</span>
                        </div>
                        <div class="ortak-progress" style="height:8px">
                            <div class="ortak-progress-bar" style="width:<?= $pct ?>%;background:var(--primary,#2563eb)"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- Sınav Başvuruları + Bursluluk Dönüşüm İstatistikleri -->
<div class="ortak-two-col">

    <!-- Sınav Başvuru İstatistikleri -->
    <div class="card">
        <div class="card-header"><h3 class="card-title">Sınavlar — Başvuru Sayıları</h3></div>
        <?php if (empty($examStats)): ?>
            <div class="card-body text-sm text-muted">Sınav bulunamadı.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead><tr><th>Sınav</th><th>Tarih</th><th>Başvuru</th></tr></thead>
                    <tbody>
                    <?php foreach ($examStats as $e): ?>
                        <tr>
                            <td data-label="Sınav" style="font-weight:600"><?= htmlspecialchars($e['title']) ?></td>
                            <td data-label="Tarih" class="text-sm text-muted nowrap"><?= !empty($e['date_start']) ? date('d.m.Y', strtotime($e['date_start'])) : '—' ?></td>
                            <td data-label="Başvuru" style="font-weight:700;color:var(--primary,#2563eb)"><?= (int) $e['applications'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Bursluluk Dönüşüm İstatistikleri -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Bursluluk Dönüşüm Analizi</h3>
            <?php if ($bursAvail): ?>
                <span class="badge badge-purple no-dot">%<?= number_format($bursConvRate, 1, ',', '.') ?></span>
            <?php endif; ?>
        </div>
        <?php if (!$bursAvail): ?>
            <div class="card-body text-sm text-muted">Bursluluk veritabanı bağlantısı şu an erişilebilir değil.</div>
        <?php else: ?>
            <div class="card-body" style="padding-bottom:.5rem">
                <div class="stats-grid-3" style="margin-bottom:.75rem">
                    <div class="stat-card blue" style="margin:0;padding:.75rem">
                        <div class="stat-card-label">Aday</div>
                        <div class="stat-card-value" style="font-size:1.35rem"><?= number_format($bursTotal, 0, ',', '.') ?></div>
                    </div>
                    <div class="stat-card purple" style="margin:0;padding:.75rem">
                        <div class="stat-card-label">Görüşülen</div>
                        <div class="stat-card-value" style="font-size:1.35rem"><?= number_format($bursInterv, 0, ',', '.') ?></div>
                    </div>
                    <div class="stat-card green" style="margin:0;padding:.75rem">
                        <div class="stat-card-label">Kayıtlı</div>
                        <div class="stat-card-value" style="font-size:1.35rem"><?= number_format($bursReg, 0, ',', '.') ?></div>
                    </div>
                </div>
            </div>
            <?php if (!empty($bursByGrade)): ?>
                <div class="table-wrap">
                    <table class="table bt-responsive-table">
                        <thead><tr><th>Sınıf Düzeyi</th><th>Aday</th><th>Kayıtlı</th><th>Dönüşüm %</th></tr></thead>
                        <tbody>
                        <?php foreach ($bursByGrade as $bg): ?>
                            <tr>
                                <td data-label="Sınıf Düzeyi" style="font-weight:600"><?= htmlspecialchars($bg['sinif']) ?></td>
                                <td data-label="Aday"><?= (int) $bg['toplam'] ?></td>
                                <td data-label="Kayıtlı" style="color:#10b981;font-weight:600"><?= (int) $bg['kayitli'] ?></td>
                                <td data-label="Dönüşüm %" style="font-weight:700;color:var(--purple,#7c3aed)">%<?= number_format((float) $bg['oran'], 1, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

</div>
