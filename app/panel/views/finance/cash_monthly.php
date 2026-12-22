<?php
/**
 * Aylık Kasa Dökümü (v73, kuruculara rapor) — yalnız toplamlar, öğrenci adı yok.
 * Beklenen: $ready, $isManager, $lockedUntil, $saved, $months, $selected (?array), $canExport
 */
$h     = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => FinanceV2::money((float) $v);
$isManager = !empty($isManager);
$canClose  = !empty($canClose); // ay kapat / yeniden aç yetkisi (v85)
$canExport = !empty($canExport);
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Aylık Kasa Dökümü<?= $selected ? ' · ' . $h($selected['label']) : '' ?></h1>
        <div class="text-sm text-muted">Kuruculara raporlanan aylık özet (yalnız toplamlar)</div>
    </div>
    <div class="kasa-actions">
        <?php if ($selected): ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/aylik">Tüm aylar</a>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/aylik/<?= $h($selected['ym']) ?>/yazdir" target="_blank" rel="noopener">Yazdır</a>
        <?php if ($canExport): ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/aylik/<?= $h($selected['ym']) ?>?excel=1">Excel</a>
        <?php endif; ?>
        <?php else: ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa">Kasaya dön</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">
    Aylık döküm ekranı, Süper Admin → Migrasyon Merkezi'nde «Kasa Defteri» kartı çalıştırıldıktan sonra açılır.
</div>
<?php elseif ($selected):
    $p     = $selected['payload'];
    $final = $selected['final'];
    $ym    = (string) $selected['ym'];
    $d     = $p['devir'] ?? [];
    $s     = $p['sayim'] ?? [];
    $al    = $p['alacak'] ?? [];
?>
<div class="card mb-4">
    <div class="card-body d-flex align-center justify-between" style="flex-wrap:wrap;gap:.75rem">
        <div>
            <?php if ($final): ?>
                <span class="badge badge-green no-dot">Kesinleşti</span>
                <?php if (!empty($final['note'])): ?><span class="badge badge-amber no-dot"><?= $h($final['note']) ?></span><?php endif; ?>
                <span class="text-sm text-muted" style="margin-left:.35rem">
                    <?= $h($final['closed_by_name'] ?? '') ?> · <?= $h(dt_tr((string) $final['closed_at'])) ?> · Sürüm <?= (int) $final['version'] ?>
                </span>
            <?php else: ?>
                <span class="badge badge-amber no-dot">Önizleme (henüz kesinleşmedi)</span>
                <span class="text-sm text-muted" style="margin-left:.35rem">Kurucular yalnız kesinleşmiş ayları görür.</span>
            <?php endif; ?>
        </div>
        <?php if ($canClose && !$final): ?>
            <?php if ($selected['closable']): ?>
            <form method="POST" action="<?= $base ?>/panel/kasa/aylik/<?= $h($ym) ?>/kapat" style="display:inline">
                <?= CSRF::field() ?>
                <button type="submit" class="btn btn-primary btn-sm">Ayı kapat ve kuruculara bildir</button>
            </form>
            <?php else: ?>
            <span class="text-sm text-muted">Ayı kapatmak için ayın son günü kasada kapatılmış olmalıdır.</span>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="kasa-sum mb-4">
    <div class="card"><span>Tahsilat</span><b><?= $h($money($p['tahsilat_top'] ?? 0)) ?></b></div>
    <div class="card warn"><span>İade / iptal</span><b><?= $h($money($p['iade_top'] ?? 0)) ?></b></div>
    <div class="card warn"><span>Gider + maaş</span><b><?= $h($money(($p['gider_top'] ?? 0) + ($p['maas_top'] ?? 0))) ?></b></div>
    <div class="card ok"><span>Kapanan gün</span><b><?= (int) ($p['kapanan_gun'] ?? 0) ?></b></div>
</div>

<div class="kasa-groups mb-4">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Tahsilat (yönteme göre)</h2></div>
        <div class="card-body">
            <?php if (empty($p['tahsilat'])): ?>
                <div class="text-sm text-muted">Kayıt yok.</div>
            <?php else: foreach ($p['tahsilat'] as $k => $v): ?>
                <div class="kasa-group-row"><span><?= $h($k) ?></span><b class="kasa-in"><?= $h($money($v)) ?></b></div>
            <?php endforeach; endif; ?>
            <div class="kasa-group-row fw-600" style="margin-top:.5rem"><span>Toplam</span><span><?= $h($money($p['tahsilat_top'] ?? 0)) ?></span></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">İade ve iptaller</h2></div>
        <div class="card-body">
            <?php if (empty($p['iade'])): ?>
                <div class="text-sm text-muted">Kayıt yok.</div>
            <?php else: foreach ($p['iade'] as $k => $v): ?>
                <div class="kasa-group-row"><span><?= $h($k) ?></span><b class="kasa-out"><?= $h($money($v)) ?></b></div>
            <?php endforeach; endif; ?>
            <div class="kasa-group-row fw-600" style="margin-top:.5rem"><span>Toplam</span><span><?= $h($money($p['iade_top'] ?? 0)) ?></span></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Gider (kategoriye göre) ve maaş</h2></div>
        <div class="card-body">
            <?php if (empty($p['gider'])): ?>
                <div class="text-sm text-muted">Gider kaydı yok.</div>
            <?php else: foreach ($p['gider'] as $k => $v): ?>
                <div class="kasa-group-row"><span><?= $h($k) ?></span><b class="kasa-out"><?= $h($money($v)) ?></b></div>
            <?php endforeach; endif; ?>
            <div class="kasa-group-row fw-600" style="margin-top:.5rem"><span>Gider toplamı</span><span><?= $h($money($p['gider_top'] ?? 0)) ?></span></div>
            <div class="kasa-group-row"><span>Ödenen maaş</span><b class="kasa-out"><?= $h($money($p['maas_top'] ?? 0)) ?></b></div>
            <?php if (($p['manuel_giris'] ?? 0) > 0 || ($p['manuel_cikis'] ?? 0) > 0): ?>
            <div class="kasa-group-row"><span>Elle giriş</span><b class="kasa-in"><?= $h($money($p['manuel_giris'] ?? 0)) ?></b></div>
            <div class="kasa-group-row"><span>Elle çıkış</span><b class="kasa-out"><?= $h($money($p['manuel_cikis'] ?? 0)) ?></b></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h2 class="card-title">Hesap bakiyeleri (ay başı / ay sonu)</h2></div>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Hesap</th><th>Tür</th><th class="text-right">Ay başı</th><th class="text-right">Ay sonu</th><th class="text-right">Değişim</th></tr></thead>
            <tbody>
            <?php if (empty($p['hesaplar'])): ?>
                <tr><td colspan="5" class="text-muted text-sm">Hesap hareketi yok.</td></tr>
            <?php else: foreach ($p['hesaplar'] as $a): $chg = (float) $a['closing'] - (float) $a['opening']; ?>
            <tr>
                <td data-label="Hesap" class="fw-600"><?= $h($a['name']) ?></td>
                <td data-label="Tür"><?= $h(FinanceV2::ACCOUNT_TYPES[$a['type']] ?? $a['type']) ?></td>
                <td data-label="Ay başı" class="text-right"><?= $h($money($a['opening'])) ?></td>
                <td data-label="Ay sonu" class="text-right fw-600"><?= $h($money($a['closing'])) ?></td>
                <td data-label="Değişim" class="text-right <?= $chg >= 0 ? 'kasa-in' : 'kasa-out' ?>"><?= ($chg >= 0 ? '+' : '−') . $h($money(abs($chg))) ?></td>
            </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="kasa-groups mb-4">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Müdüre devirler ve devir farkları</h2></div>
        <div class="card-body">
            <div class="kasa-group-row"><span>Devir sayısı</span><b><?= (int) ($d['adet'] ?? 0) ?></b></div>
            <div class="kasa-group-row"><span>Teslim alınan toplam</span><b><?= $h($money($d['teslim'] ?? 0)) ?></b></div>
            <div class="kasa-group-row"><span>Bırakılan bozukluk toplamı</span><b><?= $h($money($d['bozukluk'] ?? 0)) ?></b></div>
            <div class="kasa-group-row"><span>Devir farkı (eksik)</span><b class="kasa-out"><?= $h($money($d['fark_eksik'] ?? 0)) ?></b></div>
            <div class="kasa-group-row"><span>Devir farkı (fazla)</span><b class="kasa-in"><?= $h($money($d['fark_fazla'] ?? 0)) ?></b></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Gün sonu sayım farkı (açık / fazla)</h2></div>
        <div class="card-body">
            <div class="kasa-group-row"><span>Farklı gün sayısı</span><b><?= (int) ($s['gun'] ?? 0) ?></b></div>
            <div class="kasa-group-row"><span>Açık toplamı</span><b class="kasa-out"><?= $h($money($s['acik'] ?? 0)) ?></b></div>
            <div class="kasa-group-row"><span>Fazla toplamı</span><b class="kasa-in"><?= $h($money($s['fazla'] ?? 0)) ?></b></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Öğrenci alacağı (döküm anı)</h2></div>
        <div class="card-body">
            <div class="kasa-group-row"><span>Borçlu öğrenci sayısı</span><b><?= (int) ($al['ogrenci'] ?? 0) ?></b></div>
            <div class="kasa-group-row"><span>Toplam kalan alacak</span><b><?= $h($money($al['kalan'] ?? 0)) ?></b></div>
            <div class="kasa-group-row"><span>Geciken öğrenci sayısı</span><b><?= (int) ($al['geciken_ogr'] ?? 0) ?></b></div>
            <div class="kasa-group-row"><span>Geciken tutar</span><b class="kasa-out"><?= $h($money($al['geciken'] ?? 0)) ?></b></div>
        </div>
    </div>
</div>

<?php if ($canClose && $final): ?>
<details class="card mb-4 kasa-reopen">
    <summary class="card-body">Ayı yeniden aç</summary>
    <form method="POST" action="<?= $base ?>/panel/kasa/aylik/<?= $h($ym) ?>/ac" class="card-body" style="padding-top:0">
        <?= CSRF::field() ?>
        <p class="text-sm text-muted" style="margin-top:0">Ay yeniden açıldığında kurucular bu ayı tekrar kapatana kadar görmez; yeniden kapatıldığında döküm «DÜZELTİLDİ» notuyla çıkar.</p>
        <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
            <input type="text" name="reason" data-upper class="form-control" style="flex:1;min-width:220px" maxlength="500" required minlength="3" placeholder="Gerekçe" aria-label="Yeniden açma gerekçesi">
            <button type="submit" class="btn btn-secondary">Yeniden aç</button>
        </div>
    </form>
</details>
<?php endif; ?>

<?php else: ?>

<?php if ($isManager && $months): ?>
<div class="card mb-4">
    <div class="card-header"><h2 class="card-title">Aylar (son 12 ay)</h2></div>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Ay</th><th>Durum</th><th>Kesinleştiren</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($months as $m): $f = $m['final']; ?>
            <tr>
                <td data-label="Ay" class="fw-600"><?= $h($m['label']) ?></td>
                <td data-label="Durum">
                    <?php if ($f): ?>
                        <span class="badge badge-green no-dot">Kesinleşti</span>
                        <?php if (!empty($f['note'])): ?><span class="badge badge-amber no-dot"><?= $h($f['note']) ?></span><?php endif; ?>
                    <?php elseif ($m['closable']): ?>
                        <span class="badge badge-amber no-dot">Kapatılmaya hazır</span>
                    <?php else: ?>
                        <span class="badge badge-gray no-dot">Açık / son gün kapanmadı</span>
                    <?php endif; ?>
                </td>
                <td data-label="Kesinleştiren"><?= $f ? $h(($f['closed_by_name'] ?? '') . ' · ' . dt_tr((string) $f['closed_at'])) : '—' ?></td>
                <td data-label="" class="text-right"><a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/aylik/<?= $h($m['ym']) ?>">Aç</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header"><h2 class="card-title"><?= $isManager ? 'Kesinleşmiş ve geçmiş dökümler' : 'Kesinleşmiş aylık dökümler' ?></h2></div>
    <?php if (!$saved): ?>
    <div class="card-body text-sm text-muted">Henüz kesinleşmiş aylık döküm yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Ay</th><th>Sürüm</th><th>Kesinleştiren</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($saved as $r): $re = $r['reopened_at'] !== null; ?>
            <tr>
                <td data-label="Ay" class="fw-600"><?= $h(CashLedger::monthLabel((string) $r['ym'])) ?></td>
                <td data-label="Sürüm">v<?= (int) $r['version'] ?><?= !empty($r['note']) ? ' · ' . $h($r['note']) : '' ?></td>
                <td data-label="Kesinleştiren"><?= $h($r['closed_by_name'] ?? '') ?> · <?= $h(dt_tr((string) $r['closed_at'])) ?></td>
                <td data-label="Durum">
                    <?php if ($re): ?>
                        <span class="badge badge-amber no-dot" title="<?= $h($r['reopen_reason'] ?? '') ?>">Yeniden açıldı · <?= $h(dt_tr((string) $r['reopened_at'])) ?></span>
                    <?php else: ?>
                        <span class="badge badge-green no-dot">Geçerli</span>
                    <?php endif; ?>
                </td>
                <td data-label="" class="text-right">
                    <?php if (!$re): ?>
                    <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/aylik/<?= $h($r['ym']) ?>">Görüntüle</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
