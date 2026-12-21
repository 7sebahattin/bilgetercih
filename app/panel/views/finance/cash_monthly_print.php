<?php
/**
 * Aylık Kasa Dökümü yazdırma sayfası (A4, v73)
 * Beklenen: $ym, $label, $final (?array), $payload, $inst
 */
$h     = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base  = defined('APP_BASE') ? APP_BASE : '';
$money = static fn($v): string => FinanceV2::money((float) $v);
$p     = $payload;
$d     = $p['devir'] ?? [];
$s     = $p['sayim'] ?? [];
$al    = $p['alacak'] ?? [];
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Aylık kasa dökümü · <?= $h($label) ?></title>
<style>
    @page { size: A4 portrait; margin: 12mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0f172a; background: #e2e8f0; }
    .sheet { background: #fff; margin: 16px auto; padding: 24px 28px; max-width: 210mm; box-shadow: 0 2px 12px rgba(15,23,42,.15); }
    .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 2px solid #0f2d5c; padding-bottom: 10px; }
    .head img { height: 48px; }
    .inst { text-align: right; font-size: 11px; color: #475569; line-height: 1.4; }
    .inst strong { color: #0f172a; font-size: 13px; display: block; }
    h1 { font-size: 18px; margin: 14px 0 6px; color: #0f2d5c; letter-spacing: .03em; }
    h2 { font-size: 13px; margin: 14px 0 6px; color: #334155; }
    .meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 4px 16px; font-size: 12px; margin-bottom: 10px; }
    .meta span { color: #64748b; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th, td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; text-align: left; }
    th { background: #f1f5f9; font-weight: 700; color: #334155; }
    .r { text-align: right; white-space: nowrap; }
    .warn { margin: 10px 0; padding: 8px 10px; border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; font-size: 12px; border-radius: 6px; }
    .sign { margin-top: 30px; display: flex; justify-content: space-between; gap: 24px; font-size: 12px; }
    .sign div { flex: 1; border-top: 1px solid #94a3b8; padding-top: 6px; text-align: center; color: #475569; }
    .bar { text-align: center; margin: 14px auto 0; display: flex; gap: 8px; justify-content: center; }
    .bar a, .bar button { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; text-decoration: none; cursor: pointer; }
    .bar button { background: #0f2d5c; color: #fff; border-color: #0f2d5c; }
    @media print { body { background: #fff; } .sheet { margin: 0; box-shadow: none; padding: 0; max-width: none; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Yazdır</button>
    <a href="<?= $h($base) ?>/panel/kasa/aylik/<?= $h($ym) ?>">Döküme dön</a>
</div>
<div class="sheet">
    <div class="head">
        <img src="<?= $h($base) ?>/assets/Logo.png" alt="">
        <div class="inst">
            <strong><?= $h($inst['name']) ?></strong>
            <?php if ($inst['address'] !== ''): ?><?= $h($inst['address']) ?><br><?php endif; ?>
            <?= $h(implode(' · ', array_filter([$inst['phone'], $inst['email'], $inst['web']]))) ?>
        </div>
    </div>
    <h1>AYLIK KASA DÖKÜMÜ · <?= $h(TrUpper::text($label)) ?></h1>
    <div class="meta">
        <div><span>Durum:</span> <b><?= $final ? 'Kesinleşti' . (!empty($final['note']) ? ' (' . $h($final['note']) . ')' : '') : 'Önizleme' ?></b></div>
        <?php if ($final): ?>
        <div><span>Kesinleştiren:</span> <?= $h($final['closed_by_name'] ?? '') ?></div>
        <div><span>Tarih:</span> <?= $h(date('d.m.Y H:i', strtotime((string) $final['closed_at']))) ?></div>
        <div><span>Sürüm:</span> v<?= (int) $final['version'] ?></div>
        <?php endif; ?>
        <div><span>Kapanan gün:</span> <?= (int) ($p['kapanan_gun'] ?? 0) ?></div>
    </div>
    <?php if (!$final): ?>
    <div class="warn">Bu döküm önizlemedir; ay henüz kesinleştirilmemiştir.</div>
    <?php endif; ?>

    <div class="grid">
        <div>
            <h2>Tahsilat (yönteme göre)</h2>
            <table>
                <thead><tr><th>Yöntem</th><th class="r">Tutar</th></tr></thead>
                <tbody>
                <?php foreach ($p['tahsilat'] ?? [] as $k => $v): ?>
                <tr><td><?= $h($k) ?></td><td class="r"><?= $h($money($v)) ?></td></tr>
                <?php endforeach; ?>
                <tr><td><b>Toplam</b></td><td class="r"><b><?= $h($money($p['tahsilat_top'] ?? 0)) ?></b></td></tr>
                </tbody>
            </table>
        </div>
        <div>
            <h2>İade ve iptaller</h2>
            <table>
                <thead><tr><th>Yöntem</th><th class="r">Tutar</th></tr></thead>
                <tbody>
                <?php foreach ($p['iade'] ?? [] as $k => $v): ?>
                <tr><td><?= $h($k) ?></td><td class="r"><?= $h($money($v)) ?></td></tr>
                <?php endforeach; ?>
                <tr><td><b>Toplam</b></td><td class="r"><b><?= $h($money($p['iade_top'] ?? 0)) ?></b></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <h2>Gider (kategoriye göre) ve maaş</h2>
    <table>
        <thead><tr><th>Kalem</th><th class="r">Tutar</th></tr></thead>
        <tbody>
        <?php foreach ($p['gider'] ?? [] as $k => $v): ?>
        <tr><td><?= $h($k) ?></td><td class="r"><?= $h($money($v)) ?></td></tr>
        <?php endforeach; ?>
        <tr><td><b>Gider toplamı</b></td><td class="r"><b><?= $h($money($p['gider_top'] ?? 0)) ?></b></td></tr>
        <tr><td>Ödenen maaş</td><td class="r"><?= $h($money($p['maas_top'] ?? 0)) ?></td></tr>
        <?php if (($p['manuel_giris'] ?? 0) > 0 || ($p['manuel_cikis'] ?? 0) > 0): ?>
        <tr><td>Elle giriş</td><td class="r"><?= $h($money($p['manuel_giris'] ?? 0)) ?></td></tr>
        <tr><td>Elle çıkış</td><td class="r"><?= $h($money($p['manuel_cikis'] ?? 0)) ?></td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <h2>Hesap bakiyeleri</h2>
    <table>
        <thead><tr><th>Hesap</th><th class="r">Ay başı</th><th class="r">Ay sonu</th><th class="r">Değişim</th></tr></thead>
        <tbody>
        <?php foreach ($p['hesaplar'] ?? [] as $a): $chg = (float) $a['closing'] - (float) $a['opening']; ?>
        <tr>
            <td><?= $h($a['name']) ?></td>
            <td class="r"><?= $h($money($a['opening'])) ?></td>
            <td class="r"><b><?= $h($money($a['closing'])) ?></b></td>
            <td class="r"><?= ($chg >= 0 ? '+' : '−') . $h($money(abs($chg))) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="grid">
        <div>
            <h2>Müdüre devirler ve farklar</h2>
            <table>
                <tbody>
                <tr><td>Devir sayısı</td><td class="r"><?= (int) ($d['adet'] ?? 0) ?></td></tr>
                <tr><td>Teslim alınan</td><td class="r"><?= $h($money($d['teslim'] ?? 0)) ?></td></tr>
                <tr><td>Bırakılan bozukluk</td><td class="r"><?= $h($money($d['bozukluk'] ?? 0)) ?></td></tr>
                <tr><td>Devir farkı (eksik / fazla)</td><td class="r"><?= $h($money($d['fark_eksik'] ?? 0)) ?> / <?= $h($money($d['fark_fazla'] ?? 0)) ?></td></tr>
                </tbody>
            </table>
        </div>
        <div>
            <h2>Sayım farkı ve öğrenci alacağı</h2>
            <table>
                <tbody>
                <tr><td>Gün sonu açık / fazla</td><td class="r"><?= $h($money($s['acik'] ?? 0)) ?> / <?= $h($money($s['fazla'] ?? 0)) ?></td></tr>
                <tr><td>Kalan öğrenci alacağı (<?= (int) ($al['ogrenci'] ?? 0) ?>)</td><td class="r"><?= $h($money($al['kalan'] ?? 0)) ?></td></tr>
                <tr><td>Geciken tutar (<?= (int) ($al['geciken_ogr'] ?? 0) ?>)</td><td class="r"><?= $h($money($al['geciken'] ?? 0)) ?></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="sign">
        <div>Kurum Müdürü</div>
        <div>Kurucu</div>
    </div>
</div>
</body>
</html>
