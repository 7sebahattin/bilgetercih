<?php /* Ortak Dashboard — Salt okunur + Analitik */ ?>

<div class="stats-grid">
    <div class="stat-card green"><div class="stat-card-label">Toplam Gelir</div><div class="stat-card-value">₺<?= number_format($totalIncome, 0, ',', '.') ?></div><div class="stat-card-sub stat-trend-up">Tüm zamanlar</div></div>
    <div class="stat-card red"><div class="stat-card-label">Toplam Gider</div><div class="stat-card-value">₺<?= number_format($totalExpense, 0, ',', '.') ?></div><div class="stat-card-sub stat-trend-down">Tüm zamanlar</div></div>
    <div class="stat-card <?= $netProfit >= 0 ? 'blue' : 'red' ?>"><div class="stat-card-label">Net Kâr</div><div class="stat-card-value">₺<?= number_format(abs($netProfit), 0, ',', '.') ?></div><div class="stat-card-sub <?= $netProfit >= 0 ? 'stat-trend-up' : 'stat-trend-down' ?>"><?= $netProfit >= 0 ? '↑ Olumlu' : '↓ Olumsuz' ?></div></div>
    <div class="stat-card purple"><div class="stat-card-label">Aktif Sözleşme</div><div class="stat-card-value"><?= $activeContracts ?></div><div class="stat-card-sub"><?= $totalStudent ?> öğrenci</div></div>
</div>

<!-- Aylık Trend (basit HTML chart) -->
<div class="card mb-4">
    <div class="card-header"><h2 class="card-title">Son 6 Ay Gelir / Gider Trendi</h2><a href="<?= $base ?>/panel/ortak/gelir-gider" class="btn btn-secondary btn-sm">Detay</a></div>
    <div class="card-body">
    <?php if (empty($monthly)): ?>
        <div class="empty-state"><p>Henüz finansal veri yok.</p></div>
    <?php else:
        $maxVal = max(array_map(fn($r) => max((float)$r['gelir'], (float)$r['gider']), $monthly));
        $maxVal = $maxVal ?: 1;
    ?>
        <div style="display:flex;gap:1rem;align-items:flex-end;height:160px;padding-bottom:.5rem">
        <?php foreach ($monthly as $m):
            $gelirH  = round((float)$m['gelir']  / $maxVal * 130);
            $giderH  = round((float)$m['gider']  / $maxVal * 130);
            $ayLabel = substr($m['ay_str'], 0, 7);
        ?>
            <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:.25rem">
                <div style="display:flex;gap:3px;align-items:flex-end;height:130px">
                    <div title="Gelir: ₺<?= number_format((float)$m['gelir'],0) ?>" style="width:16px;height:<?= $gelirH ?>px;background:var(--success);border-radius:3px 3px 0 0;min-height:3px"></div>
                    <div title="Gider: ₺<?= number_format((float)$m['gider'],0) ?>" style="width:16px;height:<?= $giderH ?>px;background:var(--danger);border-radius:3px 3px 0 0;min-height:3px"></div>
                </div>
                <div style="font-size:.65rem;color:var(--text-muted)"><?= $ayLabel ?></div>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="d-flex" style="gap:1rem;margin-top:.5rem">
            <span style="display:flex;align-items:center;gap:.3rem;font-size:.75rem"><span style="width:10px;height:10px;border-radius:2px;background:var(--success);display:inline-block"></span>Gelir</span>
            <span style="display:flex;align-items:center;gap:.3rem;font-size:.75rem"><span style="width:10px;height:10px;border-radius:2px;background:var(--danger);display:inline-block"></span>Gider</span>
        </div>
    <?php endif; ?>
    </div>
</div>

<div class="alert alert-info">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <span>Bu panel yalnızca görüntüleme (read-only) yetkisindedir. Herhangi bir değişiklik yapamazsınız.</span>
</div>
