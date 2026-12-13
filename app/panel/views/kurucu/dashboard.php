<?php
/* Kurucu / Ortak Yönetici KPI Kokpiti — Salt okunur + Analitik (Sıfır DB sorgusu) */
$base         = $base ?? (defined('APP_BASE') ? APP_BASE : '');
$donem        = $scope['donem'] ?? 'aktif';
$qSuffix      = $scope['querySuffix'] ?? ('?donem=' . $donem);
$scopeLabel   = $scope['label'] ?? 'Tüm Dönemler';
$dateRange    = $scope['dateRangeText'] ?? '';
$hasActive    = !empty($scope['hasActiveTerm']);

$contractNet  = (float) ($kpi['contractNetTotal'] ?? 0);
$totalIncome  = (float) ($kpi['totalIncome'] ?? 0);
$collRate     = (float) ($kpi['collectionRate'] ?? 0);
$opExpense    = (float) ($kpi['totalOperatingExpense'] ?? 0);
$totalSalary  = (float) ($kpi['totalSalary'] ?? 0);
$totalExpense = (float) ($kpi['totalExpense'] ?? 0);
$netProfit    = (float) ($kpi['netProfit'] ?? 0);
$activeStd    = (int) ($kpi['activeStudents'] ?? 0);
$activeCtr    = (int) ($kpi['activeContracts'] ?? 0);

$aging0_30    = $aging['b0_30'] ?? ['label' => '0 – 30 Gün', 'count' => 0, 'amount' => 0.0, 'share' => 0.0];
$aging31_60   = $aging['b31_60'] ?? ['label' => '31 – 60 Gün', 'count' => 0, 'amount' => 0.0, 'share' => 0.0];
$aging60p     = $aging['b60_plus'] ?? ['label' => '60+ Gün', 'count' => 0, 'amount' => 0.0, 'share' => 0.0];
$agingCount   = (int) ($aging['total_count'] ?? 0);
$agingTotal   = (float) ($aging['total_amount'] ?? 0);

$occClasses   = $occupancy['classes'] ?? [];
$occCount     = (int) ($occupancy['class_count'] ?? 0);
$occEnrolled  = (int) ($occupancy['total_enrolled'] ?? 0);
$occCapacity  = (int) ($occupancy['total_capacity'] ?? 0);
$occRate      = (float) ($occupancy['occupancy_rate'] ?? 0);

$bursAvail    = !empty($bursluluk['available']);
$bursTotal    = (int) ($bursluluk['total'] ?? 0);
$bursInterv   = (int) ($bursluluk['interviewed'] ?? 0);
$bursReg      = (int) ($bursluluk['registered'] ?? 0);
$bursIntRate  = (float) ($bursluluk['interview_rate'] ?? 0);
$bursConvRate = (float) ($bursluluk['conversion_rate'] ?? 0);
$bursI2RRate  = (float) ($bursluluk['interview_to_reg_rate'] ?? 0);

$fmtTl = static fn(float $v, int $dec = 0): string => '₺' . number_format($v, $dec, ',', '.');
$fmtShort = static function (float $v): string {
    if ($v >= 1000000) {
        return '₺' . number_format($v / 1000000, 1, ',', '.') . 'M';
    }
    if ($v >= 1000) {
        return '₺' . number_format($v / 1000, 0, ',', '.') . 'B';
    }
    return '₺' . number_format($v, 0, ',', '.');
};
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
    transition: width .25s ease;
}
.ortak-aging-row {
    padding: .75rem .875rem;
    border: 1px solid var(--border);
    border-radius: 10px;
    margin-bottom: .625rem;
    background: var(--surface-2, #f8fafc);
}
.ortak-aging-row:last-child {
    margin-bottom: 0;
}
.ortak-funnel-step {
    margin-bottom: .875rem;
}
.ortak-funnel-step:last-child {
    margin-bottom: 0;
}
.ortak-svg-wrap {
    width: 100%;
    overflow-x: auto;
}
.ortak-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    margin-top: .75rem;
    font-size: .78rem;
    color: var(--text-muted);
}
.ortak-legend-item {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
}
.ortak-legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    display: inline-block;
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
        <a href="<?= htmlspecialchars($base . '/panel/kurucu' . $qSuffix) ?>" class="ortak-tab active">Kokpit</a>
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/gelir-gider' . $qSuffix) ?>" class="ortak-tab">Gelir-Gider</a>
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/istatistikler' . $qSuffix) ?>" class="ortak-tab">İstatistikler</a>
    </nav>
    <div class="ortak-scope-bar">
        <span class="ortak-scope-meta">
            <strong><?= htmlspecialchars($scopeLabel) ?></strong><?= $dateRange ? ' (' . htmlspecialchars($dateRange) . ')' : '' ?>
        </span>
        <div class="ortak-pill-group" role="group" aria-label="Dönem Filtresi">
            <a href="<?= htmlspecialchars($base . '/panel/kurucu?donem=aktif') ?>"
               class="ortak-pill <?= $donem === 'aktif' ? 'active' : '' ?>"
               <?= !$hasActive ? 'title="Aktif dönem tanımlı değil, tüm veriler gösterilir"' : '' ?>>
                Aktif Dönem
            </a>
            <a href="<?= htmlspecialchars($base . '/panel/kurucu?donem=tumu') ?>"
               class="ortak-pill <?= $donem === 'tumu' ? 'active' : '' ?>">
                Tüm Dönemler
            </a>
        </div>
    </div>
</div>

<!-- 1. Satır KPI Kartları: Finansal Özet -->
<div class="stats-grid-4 mb-4">
    <div class="stat-card blue">
        <div class="stat-card-label">Sözleşme Net Tutarı</div>
        <div class="stat-card-value"><?= $fmtTl($contractNet) ?></div>
        <div class="stat-card-sub"><?= $activeCtr ?> aktif sözleşme · <?= $activeStd ?> aktif öğrenci</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Tahsil Edilen</div>
        <div class="stat-card-value"><?= $fmtTl($totalIncome) ?></div>
        <div class="stat-card-sub stat-trend-up">Tahsilat Oranı: <strong>%<?= number_format($collRate, 1, ',', '.') ?></strong></div>
        <div class="ortak-progress" style="margin-top:.45rem">
            <div class="ortak-progress-bar" style="width:<?= min(100, max(0, $collRate)) ?>%;background:var(--success,#10b981)"></div>
        </div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">Gider + Ödenen Maaş</div>
        <div class="stat-card-value"><?= $fmtTl($totalExpense) ?></div>
        <div class="stat-card-sub">
            Gider: <?= $fmtTl($opExpense) ?> · Maaş: <?= $fmtTl($totalSalary) ?>
        </div>
    </div>
    <div class="stat-card <?= $netProfit >= 0 ? 'purple' : 'red' ?>">
        <div class="stat-card-label">Gerçek Net Kâr</div>
        <div class="stat-card-value"><?= ($netProfit < 0 ? '−' : '') . $fmtTl(abs($netProfit)) ?></div>
        <div class="stat-card-sub <?= $netProfit >= 0 ? 'stat-trend-up' : 'stat-trend-down' ?>">
            <?= $netProfit >= 0 ? '↑ Olumlu' : '↓ Olumsuz' ?> · Gelir − (Gider + Maaş)
        </div>
    </div>
</div>

<!-- 2. Satır KPI Kartları: Operasyonel Özet -->
<div class="stats-grid-4 mb-4">
    <div class="stat-card cyan">
        <div class="stat-card-label">Aktif Öğrenci / Sözleşme</div>
        <div class="stat-card-value"><?= number_format($activeStd, 0, ',', '.') ?></div>
        <div class="stat-card-sub"><?= number_format($activeCtr, 0, ',', '.') ?> aktif sözleşme</div>
    </div>
    <div class="stat-card <?= $occRate >= 85 ? 'green' : ($occRate >= 60 ? 'blue' : 'amber') ?>">
        <div class="stat-card-label">Şube Doluluk Oranı</div>
        <div class="stat-card-value">%<?= number_format($occRate, 1, ',', '.') ?></div>
        <div class="stat-card-sub"><?= $occEnrolled ?> / <?= $occCapacity ?> kontenjan (<?= $occCount ?> şube)</div>
    </div>
    <div class="stat-card <?= $agingTotal > 0 ? 'amber' : 'green' ?>">
        <div class="stat-card-label">Geciken Alacak Toplamı</div>
        <div class="stat-card-value"><?= $fmtTl($agingTotal) ?></div>
        <div class="stat-card-sub"><?= $agingCount ?> geciken taksit</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-card-label">Bursluluk → Kayıt</div>
        <div class="stat-card-value"><?= $bursAvail ? '%' . number_format($bursConvRate, 1, ',', '.') : '—' ?></div>
        <div class="stat-card-sub">
            <?= $bursAvail ? ($bursReg . ' kayıt / ' . $bursTotal . ' aday') : 'Bursluluk verisine ulaşılamadı' ?>
        </div>
    </div>
</div>

<!-- Saf Inline SVG — Son 6 Ay Gelir vs (Gider + Maaş) Grafiği + Tablosu -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Son 6 Ay Gelir vs (Gider + Maaş)</h2>
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/gelir-gider' . $qSuffix) ?>" class="btn btn-secondary btn-sm">12 Aylık Detay</a>
    </div>
    <div class="card-body">
        <?php if (empty($monthly)): ?>
            <div class="empty-state"><p>Seçilen dönem için aylık finansal veri bulunamadı.</p></div>
        <?php else:
            $n      = count($monthly);
            $maxVal = 0.0;
            foreach ($monthly as $m) {
                $maxVal = max($maxVal, (float) $m['gelir'], (float) $m['toplam_gider']);
            }
            $yMax   = $maxVal > 0 ? $maxVal * 1.12 : 1000.0;
            $svgW   = 680;
            $svgH   = 250;
            $padL   = 62;
            $padR   = 18;
            $padT   = 18;
            $padB   = 38;
            $plotW  = $svgW - $padL - $padR;
            $plotH  = $svgH - $padT - $padB;
            $slotW  = $plotW / max(1, $n);
            $barW   = min(28, max(12, (int) floor($slotW * 0.28)));
            $barGap = 5;
        ?>
            <div class="ortak-svg-wrap">
                <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" width="100%" style="max-height:260px;min-width:320px;display:block" role="img" aria-label="Son 6 Ay Gelir ve Gider+Maaş Grafiği">
                    <!-- Yatay Izgara Çizgileri ve Y Ekseni Etiketleri -->
                    <?php for ($g = 0; $g <= 4; $g++):
                        $ratio = $g / 4;
                        $yPos  = round($padT + $plotH - ($ratio * $plotH), 2);
                        $yVal  = $yMax * $ratio;
                    ?>
                        <line x1="<?= $padL ?>" y1="<?= $yPos ?>" x2="<?= $svgW - $padR ?>" y2="<?= $yPos ?>"
                              style="stroke:var(--border)" stroke-width="1" <?= $g > 0 ? 'stroke-dasharray="4 4"' : '' ?> />
                        <text x="<?= $padL - 8 ?>" y="<?= $yPos + 4 ?>" text-anchor="end"
                              fill="#64748b" font-size="11" font-family="system-ui, -apple-system, sans-serif">
                            <?= htmlspecialchars($fmtShort($yVal)) ?>
                        </text>
                    <?php endfor; ?>

                    <!-- Aylık Çubuk Grupları -->
                    <?php foreach ($monthly as $idx => $m):
                        $gelir = max(0.0, (float) $m['gelir']);
                        $gider = max(0.0, (float) $m['gider']);
                        $maas  = max(0.0, (float) $m['maas']);
                        $topG  = $gider + $maas;

                        $cx      = $padL + ($idx + 0.5) * $slotW;
                        $xGelir  = round($cx - $barW - ($barGap / 2), 2);
                        $xOut    = round($cx + ($barGap / 2), 2);

                        $hGelir  = $gelir > 0 ? max(3, round(($gelir / $yMax) * $plotH, 2)) : 0;
                        $yGelir  = round($padT + $plotH - $hGelir, 2);

                        $hGider  = $gider > 0 ? max(2, round(($gider / $yMax) * $plotH, 2)) : 0;
                        $hMaas   = $maas > 0 ? max(2, round(($maas / $yMax) * $plotH, 2)) : 0;
                        $yGider  = round($padT + $plotH - $hGider, 2);
                        $yMaas   = round($yGider - $hMaas, 2);
                    ?>
                        <!-- Gelir Çubuğu -->
                        <?php if ($hGelir > 0): ?>
                        <rect x="<?= $xGelir ?>" y="<?= $yGelir ?>" width="<?= $barW ?>" height="<?= $hGelir ?>"
                              rx="3" fill="#10b981">
                            <title><?= htmlspecialchars($m['ay_label'] . ' Gelir: ' . $fmtTl($gelir, 2)) ?></title>
                        </rect>
                        <?php endif; ?>

                        <!-- İşletme Gideri Çubuğu (Alt) -->
                        <?php if ($hGider > 0): ?>
                        <rect x="<?= $xOut ?>" y="<?= $yGider ?>" width="<?= $barW ?>" height="<?= $hGider ?>"
                              rx="<?= $hMaas > 0 ? '0' : '3' ?>" fill="#ef4444">
                            <title><?= htmlspecialchars($m['ay_label'] . ' İşletme Gideri: ' . $fmtTl($gider, 2)) ?></title>
                        </rect>
                        <?php endif; ?>

                        <!-- Ödenen Maaş Çubuğu (Üst — Gider+Maaş Yığını) -->
                        <?php if ($hMaas > 0): ?>
                        <rect x="<?= $xOut ?>" y="<?= $yMaas ?>" width="<?= $barW ?>" height="<?= $hMaas ?>"
                              rx="3" fill="#f59e0b">
                            <title><?= htmlspecialchars($m['ay_label'] . ' Ödenen Maaş: ' . $fmtTl($maas, 2) . ' (Toplam Gider+Maaş: ' . $fmtTl($topG, 2) . ')') ?></title>
                        </rect>
                        <?php endif; ?>

                        <!-- X Ekseni Ay Etiketi -->
                        <text x="<?= round($cx, 2) ?>" y="<?= $svgH - 14 ?>" text-anchor="middle"
                              style="fill:var(--text-secondary)" font-size="11.5" font-weight="600" font-family="system-ui, -apple-system, sans-serif">
                            <?= htmlspecialchars($m['ay_label']) ?>
                        </text>
                    <?php endforeach; ?>
                </svg>
            </div>

            <div class="ortak-legend">
                <span class="ortak-legend-item"><span class="ortak-legend-dot" style="background:#10b981"></span>Gelir (Tahsilat)</span>
                <span class="ortak-legend-item"><span class="ortak-legend-dot" style="background:#ef4444"></span>İşletme Gideri</span>
                <span class="ortak-legend-item"><span class="ortak-legend-dot" style="background:#f59e0b"></span>Ödenen Maaş</span>
            </div>

            <!-- 6 Aylık Sayısal Tablo -->
            <div class="table-wrap" style="margin-top:1rem">
                <table class="table bt-responsive-table">
                    <thead>
                        <tr>
                            <th>Ay</th>
                            <th>Gelir</th>
                            <th>İşletme Gideri</th>
                            <th>Ödenen Maaş</th>
                            <th>Toplam Çıkış</th>
                            <th>Net Kâr</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monthly as $m):
                        $net = (float) $m['net'];
                    ?>
                        <tr>
                            <td data-label="Ay" style="font-weight:600"><?= htmlspecialchars($m['ay_label']) ?></td>
                            <td data-label="Gelir" style="color:#10b981;font-weight:600"><?= $fmtTl((float) $m['gelir']) ?></td>
                            <td data-label="İşletme Gideri" style="color:#ef4444"><?= $fmtTl((float) $m['gider']) ?></td>
                            <td data-label="Ödenen Maaş" style="color:#d97706"><?= $fmtTl((float) $m['maas']) ?></td>
                            <td data-label="Toplam Çıkış" style="font-weight:600"><?= $fmtTl((float) $m['toplam_gider']) ?></td>
                            <td data-label="Net Kâr" style="font-weight:700;color:<?= $net >= 0 ? '#10b981' : '#ef4444' ?>">
                                <?= ($net >= 0 ? '+' : '−') . $fmtTl(abs($net)) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Geciken Alacak Yaşlandırma + Bursluluk Dönüşüm Hunisi -->
<div class="ortak-two-col">

    <!-- Geciken Alacak Yaşlandırma -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Geciken Alacak Yaşlandırma</h3>
            <span class="badge <?= $agingCount > 0 ? 'badge-red' : 'badge-green' ?> no-dot">
                <?= $agingCount ?> taksit · <?= $fmtTl($agingTotal) ?>
            </span>
        </div>
        <div class="card-body">
            <?php
            $buckets = [
                ['data' => $aging0_30,  'color' => '#f59e0b', 'badge' => 'badge-amber'],
                ['data' => $aging31_60, 'color' => '#f97316', 'badge' => 'badge-red'],
                ['data' => $aging60p,   'color' => '#dc2626', 'badge' => 'badge-red'],
            ];
            foreach ($buckets as $b):
                $bd = $b['data'];
            ?>
            <div class="ortak-aging-row">
                <div class="d-flex justify-between" style="align-items:center;margin-bottom:.35rem;gap:.5rem">
                    <div style="display:flex;align-items:center;gap:.5rem">
                        <span style="font-weight:700;font-size:.875rem"><?= htmlspecialchars($bd['label']) ?></span>
                        <span class="badge <?= $b['badge'] ?> no-dot"><?= (int) $bd['count'] ?> taksit</span>
                    </div>
                    <div style="font-weight:700;color:<?= $b['color'] ?>">
                        <?= $fmtTl((float) $bd['amount']) ?>
                        <span class="text-xs text-muted" style="font-weight:500">(%<?= number_format((float) $bd['share'], 1, ',', '.') ?>)</span>
                    </div>
                </div>
                <div class="ortak-progress">
                    <div class="ortak-progress-bar" style="width:<?= min(100, max(0, (float) $bd['share'])) ?>%;background:<?= $b['color'] ?>"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Bursluluk → Kayıt Dönüşüm Hunisi -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Bursluluk → Kayıt Dönüşüm Hunisi</h3>
            <?php if ($bursAvail): ?>
                <span class="badge badge-purple no-dot">Dönüşüm: %<?= number_format($bursConvRate, 1, ',', '.') ?></span>
            <?php else: ?>
                <span class="badge badge-gray no-dot">Pasif</span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (!$bursAvail): ?>
                <div class="empty-state" style="padding:1.5rem .5rem">
                    <p class="text-sm text-muted">Bursluluk veritabanı bağlantısı şu an kullanılamıyor. Ana panel verileri etkilenmeden görüntülenmeye devam eder.</p>
                </div>
            <?php else:
                $funnelSteps = [
                    [
                        'label' => '1. Toplam Bursluluk Adayı',
                        'count' => $bursTotal,
                        'pct'   => $bursTotal > 0 ? 100.0 : 0.0,
                        'sub'   => 'Sınava katılan / kayıtlı aday',
                        'color' => '#3b82f6',
                    ],
                    [
                        'label' => '2. Görüşülen Aday',
                        'count' => $bursInterv,
                        'pct'   => min(100.0, $bursIntRate),
                        'sub'   => 'Adayların %' . number_format($bursIntRate, 1, ',', '.') . '’i ile görüşüldü',
                        'color' => '#8b5cf6',
                    ],
                    [
                        'label' => '3. Kesin Kayıt',
                        'count' => $bursReg,
                        'pct'   => min(100.0, $bursConvRate),
                        'sub'   => 'Görüşmeden kayda: %' . number_format($bursI2RRate, 1, ',', '.') . ' · Genel: %' . number_format($bursConvRate, 1, ',', '.'),
                        'color' => '#10b981',
                    ],
                ];
                foreach ($funnelSteps as $step):
            ?>
                <div class="ortak-funnel-step">
                    <div class="d-flex justify-between" style="align-items:baseline;margin-bottom:.25rem;gap:.5rem">
                        <span style="font-weight:600;font-size:.875rem"><?= htmlspecialchars($step['label']) ?></span>
                        <span style="font-weight:700;color:<?= $step['color'] ?>"><?= number_format($step['count'], 0, ',', '.') ?> kişi</span>
                    </div>
                    <div class="ortak-progress" style="height:10px">
                        <div class="ortak-progress-bar" style="width:<?= max(0, min(100, $step['pct'])) ?>%;background:<?= $step['color'] ?>"></div>
                    </div>
                    <div class="text-xs text-muted" style="margin-top:.2rem"><?= htmlspecialchars($step['sub']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- Şube Doluluk Özeti -->
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Şube Doluluk Özeti</h3>
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/istatistikler' . $qSuffix) ?>" class="btn btn-secondary btn-sm">Tüm İstatistikler</a>
    </div>
    <?php if (empty($occClasses)): ?>
        <div class="card-body text-sm text-muted">Aktif şube bulunamadı.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead>
                    <tr>
                        <th>Şube</th>
                        <th>Mevcut</th>
                        <th>Kontenjan</th>
                        <th>Doluluk Oranı</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach (array_slice($occClasses, 0, 8) as $cl):
                    $rate  = (float) $cl['rate'];
                    $color = $rate >= 90 ? '#ef4444' : ($rate >= 70 ? '#f59e0b' : '#10b981');
                ?>
                    <tr>
                        <td data-label="Şube" style="font-weight:600"><?= htmlspecialchars($cl['name']) ?></td>
                        <td data-label="Mevcut"><?= (int) $cl['enrolled'] ?> öğrenci</td>
                        <td data-label="Kontenjan"><?= (int) $cl['capacity'] > 0 ? (int) $cl['capacity'] : '—' ?></td>
                        <td data-label="Doluluk Oranı" style="min-width:160px">
                            <?php if ((int) $cl['capacity'] > 0): ?>
                                <div class="d-flex justify-between text-xs" style="margin-bottom:.2rem">
                                    <span style="font-weight:700;color:<?= $color ?>">%<?= number_format($rate, 1, ',', '.') ?></span>
                                    <span class="text-muted"><?= (int) $cl['enrolled'] ?>/<?= (int) $cl['capacity'] ?></span>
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

<div class="alert alert-info">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <span>Bu kokpit salt okunur (read-only) yönetici görünümüdür. Dönem filtresini üst çubuktan anlık değiştirebilirsiniz.</span>
</div>
