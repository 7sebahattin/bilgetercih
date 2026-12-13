<?php
/* Kurucu / Ortak — Gelir / Gider Detayı (Sıfır DB sorgusu) */
$base        = $base ?? (defined('APP_BASE') ? APP_BASE : '');
$donem       = $scope['donem'] ?? 'aktif';
$qSuffix     = $scope['querySuffix'] ?? ('?donem=' . $donem);
$scopeLabel  = $scope['label'] ?? 'Tüm Dönemler';
$dateRange   = $scope['dateRangeText'] ?? '';
$hasActive   = !empty($scope['hasActiveTerm']);

$totalIncome = (float) ($kpi['totalIncome'] ?? 0);
$collRate    = (float) ($kpi['collectionRate'] ?? 0);
$opExpense   = (float) ($kpi['totalOperatingExpense'] ?? 0);
$totalSalary = (float) ($kpi['totalSalary'] ?? 0);
$netTotal    = (float) ($kpi['netProfit'] ?? 0);

$aging0_30   = $aging['b0_30'] ?? ['label' => '0 – 30 Gün', 'count' => 0, 'amount' => 0.0, 'share' => 0.0];
$aging31_60  = $aging['b31_60'] ?? ['label' => '31 – 60 Gün', 'count' => 0, 'amount' => 0.0, 'share' => 0.0];
$aging60p    = $aging['b60_plus'] ?? ['label' => '60+ Gün', 'count' => 0, 'amount' => 0.0, 'share' => 0.0];
$agingCount  = (int) ($aging['total_count'] ?? 0);
$agingTotal  = (float) ($aging['total_amount'] ?? 0);

$fmtTl = static fn(float $v, int $dec = 0): string => '₺' . number_format($v, $dec, ',', '.');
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
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/gelir-gider' . $qSuffix) ?>" class="ortak-tab active">Gelir-Gider</a>
        <a href="<?= htmlspecialchars($base . '/panel/kurucu/istatistikler' . $qSuffix) ?>" class="ortak-tab">İstatistikler</a>
    </nav>
    <div class="ortak-scope-bar">
        <span class="ortak-scope-meta">
            <strong><?= htmlspecialchars($scopeLabel) ?></strong><?= $dateRange ? ' (' . htmlspecialchars($dateRange) . ')' : '' ?>
        </span>
        <div class="ortak-pill-group" role="group" aria-label="Dönem Filtresi">
            <a href="<?= htmlspecialchars($base . '/panel/kurucu/gelir-gider?donem=aktif') ?>"
               class="ortak-pill <?= $donem === 'aktif' ? 'active' : '' ?>"
               <?= !$hasActive ? 'title="Aktif dönem tanımlı değil, tüm veriler gösterilir"' : '' ?>>
                Aktif Dönem
            </a>
            <a href="<?= htmlspecialchars($base . '/panel/kurucu/gelir-gider?donem=tumu') ?>"
               class="ortak-pill <?= $donem === 'tumu' ? 'active' : '' ?>">
                Tüm Dönemler
            </a>
        </div>
    </div>
</div>

<!-- Özet KPI Kartları -->
<div class="stats-grid-4 mb-4">
    <div class="stat-card green">
        <div class="stat-card-label">Toplam Tahsilat</div>
        <div class="stat-card-value"><?= $fmtTl($totalIncome) ?></div>
        <div class="stat-card-sub">Tahsilat Oranı: %<?= number_format($collRate, 1, ',', '.') ?></div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">İşletme Gideri</div>
        <div class="stat-card-value"><?= $fmtTl($opExpense) ?></div>
        <div class="stat-card-sub"><?= htmlspecialchars($scopeLabel) ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Ödenen Maaşlar</div>
        <div class="stat-card-value"><?= $fmtTl($totalSalary) ?></div>
        <div class="stat-card-sub">Personel maaş ödemeleri</div>
    </div>
    <div class="stat-card <?= $netTotal >= 0 ? 'blue' : 'red' ?>">
        <div class="stat-card-label">Gerçek Net Kâr</div>
        <div class="stat-card-value"><?= ($netTotal < 0 ? '−' : '') . $fmtTl(abs($netTotal)) ?></div>
        <div class="stat-card-sub">Gelir − (Gider + Maaş)</div>
    </div>
</div>

<!-- Geciken Alacak Yaşlandırma (3 Kademe) -->
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Geciken Alacak Yaşlandırma</h3>
        <span class="badge <?= $agingCount > 0 ? 'badge-red' : 'badge-green' ?> no-dot">
            Toplam: <?= $agingCount ?> taksit · <?= $fmtTl($agingTotal) ?>
        </span>
    </div>
    <div class="card-body">
        <div class="stats-grid-3">
            <div class="stat-card amber" style="margin:0">
                <div class="stat-card-label"><?= htmlspecialchars($aging0_30['label']) ?></div>
                <div class="stat-card-value"><?= $fmtTl((float) $aging0_30['amount']) ?></div>
                <div class="stat-card-sub"><?= (int) $aging0_30['count'] ?> geciken taksit · %<?= number_format((float) $aging0_30['share'], 1, ',', '.') ?></div>
            </div>
            <div class="stat-card red" style="margin:0">
                <div class="stat-card-label"><?= htmlspecialchars($aging31_60['label']) ?></div>
                <div class="stat-card-value"><?= $fmtTl((float) $aging31_60['amount']) ?></div>
                <div class="stat-card-sub"><?= (int) $aging31_60['count'] ?> geciken taksit · %<?= number_format((float) $aging31_60['share'], 1, ',', '.') ?></div>
            </div>
            <div class="stat-card red" style="margin:0">
                <div class="stat-card-label"><?= htmlspecialchars($aging60p['label']) ?></div>
                <div class="stat-card-value"><?= $fmtTl((float) $aging60p['amount']) ?></div>
                <div class="stat-card-sub"><?= (int) $aging60p['count'] ?> geciken taksit · %<?= number_format((float) $aging60p['share'], 1, ',', '.') ?></div>
            </div>
        </div>
    </div>
</div>

<!-- 12 Aylık Özet Tablosu -->
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Aylık Özet (Son 12 Ay)</h3>
        <span class="text-xs text-muted"><?= htmlspecialchars($scopeLabel) ?></span>
    </div>
    <?php if (empty($monthly)): ?>
        <div class="card-body text-sm text-muted">Veri yok.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead>
                    <tr>
                        <th>Ay</th>
                        <th>Gelir</th>
                        <th>Gider</th>
                        <th>Ödenen Maaş</th>
                        <th>Net Kâr</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $sumGelir = 0.0;
                $sumGider = 0.0;
                $sumMaas  = 0.0;
                foreach ($monthly as $m):
                    $gelir = (float) $m['gelir'];
                    $gider = (float) $m['gider'];
                    $maas  = (float) $m['maas'];
                    $net   = (float) $m['net'];
                    $sumGelir += $gelir;
                    $sumGider += $gider;
                    $sumMaas  += $maas;
                ?>
                    <tr>
                        <td data-label="Ay" style="font-weight:600"><?= htmlspecialchars($m['ay_label']) ?> <span class="text-xs text-muted">(<?= htmlspecialchars($m['ay_str']) ?>)</span></td>
                        <td data-label="Gelir" style="color:#10b981;font-weight:600"><?= number_format($gelir, 2, ',', '.') ?> ₺</td>
                        <td data-label="Gider" style="color:#ef4444;font-weight:600"><?= number_format($gider, 2, ',', '.') ?> ₺</td>
                        <td data-label="Ödenen Maaş" style="color:#f59e0b;font-weight:600"><?= number_format($maas, 2, ',', '.') ?> ₺</td>
                        <td data-label="Net Kâr" style="font-weight:700;color:<?= $net >= 0 ? '#10b981' : '#ef4444' ?>">
                            <?= ($net >= 0 ? '+' : '−') . number_format(abs($net), 2, ',', '.') ?> ₺
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php $sumNet = $sumGelir - ($sumGider + $sumMaas); ?>
                <tfoot>
                    <tr style="background:var(--surface-2,#f8fafc);font-weight:700">
                        <td data-label="Dönem">TOPLAM</td>
                        <td data-label="Gelir" style="color:#10b981"><?= number_format($sumGelir, 2, ',', '.') ?> ₺</td>
                        <td data-label="Gider" style="color:#ef4444"><?= number_format($sumGider, 2, ',', '.') ?> ₺</td>
                        <td data-label="Ödenen Maaş" style="color:#f59e0b"><?= number_format($sumMaas, 2, ',', '.') ?> ₺</td>
                        <td data-label="Net Kâr" style="color:<?= $sumNet >= 0 ? '#10b981' : '#ef4444' ?>">
                            <?= ($sumNet >= 0 ? '+' : '−') . number_format(abs($sumNet), 2, ',', '.') ?> ₺
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Kategori Bazlı Gider Dağılımı -->
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title">Kategori Bazlı Gider Dağılımı</h3>
        <span class="text-xs text-muted">Toplam İşletme Gideri: <?= $fmtTl($opExpense) ?></span>
    </div>
    <?php if (empty($expenseByCategory)): ?>
        <div class="card-body text-sm text-muted">Seçilen dönem için kategori bazlı gider kaydı yok.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead>
                    <tr>
                        <th>Kategori</th>
                        <th>Kayıt Adedi</th>
                        <th>Toplam Tutar</th>
                        <th>Pay (%)</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($expenseByCategory as $cat):
                    $share = (float) $cat['share'];
                ?>
                    <tr>
                        <td data-label="Kategori" style="font-weight:600"><?= htmlspecialchars($cat['category_name']) ?></td>
                        <td data-label="Kayıt Adedi" class="text-sm text-muted"><?= (int) $cat['item_count'] ?> işlem</td>
                        <td data-label="Toplam Tutar" style="font-weight:600;color:#ef4444"><?= number_format((float) $cat['total_amount'], 2, ',', '.') ?> ₺</td>
                        <td data-label="Pay (%)" style="min-width:160px">
                            <div class="d-flex justify-between text-xs" style="margin-bottom:.2rem">
                                <span style="font-weight:700">%<?= number_format($share, 1, ',', '.') ?></span>
                            </div>
                            <div class="ortak-progress">
                                <div class="ortak-progress-bar" style="width:<?= min(100, max(0, $share)) ?>%;background:#ef4444"></div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Son Tahsilatlar ve Son Giderler -->
<div class="ortak-two-col">

    <!-- Son Tahsilatlar -->
    <div class="card">
        <div class="card-header"><h3 class="card-title">Son Tahsilatlar</h3></div>
        <?php if (empty($recentPayments)): ?>
            <div class="card-body text-sm text-muted">Kayıt yok.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead><tr><th>Öğrenci</th><th>Tutar</th><th>Yöntem</th><th>Tarih</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentPayments as $p): ?>
                        <tr>
                            <td data-label="Öğrenci" class="text-sm" style="font-weight:600"><?= htmlspecialchars($p['student_name']) ?></td>
                            <td data-label="Tutar" style="font-weight:600;color:#10b981"><?= number_format((float) $p['amount_paid'], 2, ',', '.') ?> ₺</td>
                            <td data-label="Yöntem" class="text-xs text-muted"><?= htmlspecialchars($p['payment_method_label'] ?? '—') ?></td>
                            <td data-label="Tarih" class="text-xs text-muted nowrap"><?= !empty($p['payment_date']) ? htmlspecialchars(op_stamp((string) $p['payment_date'], (string) ($p['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Son Giderler -->
    <div class="card">
        <div class="card-header"><h3 class="card-title">Son Giderler</h3></div>
        <?php if (empty($recentExpenses)): ?>
            <div class="card-body text-sm text-muted">Kayıt yok.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table bt-responsive-table">
                    <thead><tr><th>Kategori</th><th>Tutar</th><th>Tarih</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentExpenses as $e): ?>
                        <tr>
                            <td data-label="Kategori">
                                <div class="text-sm" style="font-weight:600"><?= htmlspecialchars($e['category'] ?? '—') ?></div>
                                <?php if (!empty($e['description'])): ?>
                                    <div class="text-xs text-muted"><?= htmlspecialchars(mb_substr((string) $e['description'], 0, 48)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Tutar" style="font-weight:600;color:#ef4444"><?= number_format((float) $e['amount'], 2, ',', '.') ?> ₺</td>
                            <td data-label="Tarih" class="text-xs text-muted nowrap"><?= !empty($e['expense_date']) ? htmlspecialchars(op_stamp((string) $e['expense_date'], (string) ($e['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- Son Ödenen Maaşlar -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Son Ödenen Maaşlar</h3></div>
    <?php if (empty($recentSalaries)): ?>
        <div class="card-body text-sm text-muted">Ödenmiş maaş kaydı yok.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead><tr><th>Personel</th><th>Dönem</th><th>Tutar</th><th>Ödeme Tarihi</th></tr></thead>
                <tbody>
                <?php foreach ($recentSalaries as $sal): ?>
                    <tr>
                        <td data-label="Personel">
                            <div class="text-sm" style="font-weight:600"><?= htmlspecialchars($sal['staff_name']) ?></div>
                            <?php if (!empty($sal['role_label'])): ?>
                                <div class="text-xs text-muted"><?= htmlspecialchars($sal['role_label']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-label="Dönem" class="text-sm text-muted"><?= htmlspecialchars($sal['month']) ?></td>
                        <td data-label="Tutar" style="font-weight:600;color:#f59e0b"><?= number_format((float) $sal['net_salary'], 2, ',', '.') ?> ₺</td>
                        <td data-label="Ödeme Tarihi" class="text-xs text-muted nowrap"><?= !empty($sal['paid_date']) ? date('d.m.Y', strtotime($sal['paid_date'])) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
