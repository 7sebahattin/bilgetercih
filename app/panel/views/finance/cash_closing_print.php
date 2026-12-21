<?php
/**
 * Gün sonu kapanış fişi (Finans v2, Aşama 5c)
 * Beklenen: $closing (FinanceCash::closingById, lines dahil), $inst, $moves (o günün iptal olmayan hareketleri),
 *           $breakdown (FinanceCashReport::breakdown; v72 Z raporu: yönteme ve türe göre)
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = defined('APP_BASE') ? APP_BASE : '';
$money = static fn($v): string => FinanceV2::money((float) $v);
$day = date('d.m.Y', strtotime((string) $closing['close_date']));
$reopened = $closing['reopened_at'] !== null;
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Kasa kapanışı · <?= $h($day) ?></title>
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
    h2 { font-size: 13px; margin: 16px 0 6px; color: #334155; }
    .meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 4px 16px; font-size: 12.5px; margin-bottom: 10px; }
    .meta span { color: #64748b; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th, td { padding: 6px 6px; border-bottom: 1px solid #e2e8f0; text-align: left; }
    th { background: #f1f5f9; font-weight: 700; color: #334155; }
    .r { text-align: right; white-space: nowrap; }
    .warn { margin: 10px 0; padding: 8px 10px; border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; font-size: 12px; border-radius: 6px; }
    .zgrid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .zgrid h2 { margin-top: 12px; }
    .sign { margin-top: 36px; display: flex; justify-content: space-between; gap: 24px; font-size: 12px; }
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
    <a href="<?= $h($base) ?>/panel/kasa?tarih=<?= $h($closing['close_date']) ?>">Kasaya dön</a>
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
    <h1>GÜN SONU KASA KAPANIŞI</h1>
    <div class="meta">
        <div><span>Gün:</span> <b><?= $h($day) ?></b></div>
        <div><span>Kapatan:</span> <?= $h($closing['closed_by_name'] ?? '') ?></div>
        <div><span>Kapanış saati:</span> <?= $h(date('d.m.Y H:i', strtotime((string) $closing['closed_at']))) ?></div>
        <div><span>Fiş no:</span> KPN-<?= (int) $closing['id'] ?></div>
    </div>
    <?php if ($reopened): ?>
    <div class="warn">Bu kapanış <?= $h(date('d.m.Y H:i', strtotime((string) $closing['reopened_at']))) ?> tarihinde <?= $h($closing['reopened_by_name'] ?? '') ?> tarafından yeniden açıldı. Gerekçe: <?= $h($closing['reopen_reason'] ?? '') ?></div>
    <?php endif; ?>

    <?php $blind = !empty($blind); ?>
    <table>
        <thead><tr><th>Hesap</th><th class="r">Devreden</th><th class="r">Giriş</th><th class="r">Çıkış</th><?php if (!$blind): ?><th class="r">Beklenen</th><?php endif; ?><th class="r">Sayılan</th><?php if (!$blind): ?><th class="r">Fark</th><?php endif; ?></tr></thead>
        <tbody>
        <?php $t = ['opening' => 0, 'total_in' => 0, 'total_out' => 0, 'expected' => 0, 'counted' => 0, 'difference' => 0];
        foreach ($closing['lines'] as $l): foreach ($t as $k => $_) { $t[$k] += (float) $l[$k]; } ?>
        <tr>
            <td><?= $h($l['account_name']) ?></td>
            <td class="r"><?= $h($money($l['opening'])) ?></td>
            <td class="r"><?= $h($money($l['total_in'])) ?></td>
            <td class="r"><?= $h($money($l['total_out'])) ?></td>
            <?php if (!$blind): ?><td class="r"><?= $h($money($l['expected'])) ?></td><?php endif; ?>
            <td class="r"><b><?= $h($money($l['counted'])) ?></b></td>
            <?php if (!$blind): ?><td class="r"><?= abs((float) $l['difference']) >= 0.005 ? $h(((float) $l['difference'] > 0 ? '+' : '−') . $money(abs((float) $l['difference']))) : '—' ?></td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
        <tr>
            <td><b>Toplam</b></td>
            <td class="r"><?= $h($money($t['opening'])) ?></td>
            <td class="r"><?= $h($money($t['total_in'])) ?></td>
            <td class="r"><?= $h($money($t['total_out'])) ?></td>
            <?php if (!$blind): ?><td class="r"><?= $h($money($t['expected'])) ?></td><?php endif; ?>
            <td class="r"><b><?= $h($money($t['counted'])) ?></b></td>
            <?php if (!$blind): ?><td class="r"><?= abs($t['difference']) >= 0.005 ? $h(($t['difference'] > 0 ? '+' : '−') . $money(abs($t['difference']))) : '—' ?></td><?php endif; ?>
        </tr>
        </tfoot>
    </table>
    <?php if (!empty($closing['note'])): ?>
    <p style="font-size:12px"><b>Açıklama:</b> <?= $h($closing['note']) ?></p>
    <?php endif; ?>

    <?php $bd = $breakdown ?? null; if ($bd && $bd['totals']['count'] > 0): ?>
    <div class="zgrid">
        <div>
            <h2>Ödeme yöntemine göre</h2>
            <table>
                <thead><tr><th>Yöntem</th><th class="r">Adet</th><th class="r">Giriş</th><th class="r">Çıkış</th></tr></thead>
                <tbody>
                <?php if (!$bd['methods']): ?>
                <tr><td colspan="4">Tahsilat / geri ödeme yok</td></tr>
                <?php endif; ?>
                <?php foreach ($bd['methods'] as $name => $r): ?>
                <tr><td><?= $h($name) ?></td><td class="r"><?= (int) $r['count'] ?></td><td class="r"><?= $h($money($r['in'])) ?></td><td class="r"><?= $r['out'] > 0 ? $h($money($r['out'])) : '—' ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div>
            <h2>İşlem türüne göre</h2>
            <table>
                <thead><tr><th>Tür</th><th class="r">Adet</th><th class="r">Giriş</th><th class="r">Çıkış</th></tr></thead>
                <tbody>
                <?php foreach ($bd['sources'] as $r): ?>
                <tr><td><?= $h($r['label']) ?></td><td class="r"><?= (int) $r['count'] ?></td><td class="r"><?= $r['in'] > 0 ? $h($money($r['in'])) : '—' ?></td><td class="r"><?= $r['out'] > 0 ? $h($money($r['out'])) : '—' ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td><b>Toplam</b></td><td class="r"><?= (int) $bd['totals']['count'] ?></td><td class="r"><b><?= $h($money($bd['totals']['in'])) ?></b></td><td class="r"><b><?= $h($money($bd['totals']['out'])) ?></b></td></tr></tfoot>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($moves): ?>
    <h2>Günün hareketleri</h2>
    <table>
        <thead><tr><th>Saat</th><th>Hesap</th><th>Tür</th><th>Açıklama</th><th class="r">Giriş</th><th class="r">Çıkış</th></tr></thead>
        <tbody>
        <?php foreach ($moves as $m): $in = $m['direction'] === 'giris'; ?>
        <tr>
            <td><?= $h(date('H:i', strtotime((string) $m['created_at']))) ?></td>
            <td><?= $h($m['account_name']) ?></td>
            <td><?= $h(FinanceCash::sourceLabel((string) $m['source_type'])) ?><?= !empty($m['method_id']) ? ' · ' . $h($m['method_name']) : '' ?></td>
            <td><?= $h($m['description']) ?></td>
            <td class="r"><?= $in ? $h($money($m['amount'])) : '' ?></td>
            <td class="r"><?= !$in ? $h($money($m['amount'])) : '' ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="sign">
        <div>Teslim eden</div>
        <div>Teslim alan</div>
    </div>
</div>
</body>
</html>
