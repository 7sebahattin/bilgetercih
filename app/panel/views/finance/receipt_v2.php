<?php
/**
 * Tahsilat / geri ödeme makbuzu (Finans v2, Aşama 5b) — A5 veya 80 mm termal
 * Beklenen: $r (FinancePayments::receiptData), $format ('a5'|'80'), $back
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = defined('APP_BASE') ? APP_BASE : '';
$money = static fn($v): string => FinanceV2::money((float) $v);
$isRefund = $r['kind'] === 'iade';
$thermal = $format === '80';
$inst = $r['institution'];
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $h($r['title'] . ' ' . $r['number']) ?></title>
<style>
    @page { size: <?= $thermal ? '80mm auto' : 'A5 portrait' ?>; margin: <?= $thermal ? '3mm' : '10mm' ?>; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0f172a; background: #e2e8f0; }
    .sheet { background: #fff; margin: 16px auto; padding: <?= $thermal ? '10px 8px' : '22px 26px' ?>; width: <?= $thermal ? '80mm' : '148mm' ?>; min-height: <?= $thermal ? '0' : '200mm' ?>; position: relative; box-shadow: 0 2px 12px rgba(15,23,42,.15); }
    .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; border-bottom: 2px solid <?= $isRefund ? '#7c2d12' : '#0f2d5c' ?>; padding-bottom: 8px; <?= $thermal ? 'flex-direction:column;align-items:center;text-align:center;' : '' ?> }
    .head img { height: <?= $thermal ? '34px' : '46px' ?>; }
    .inst { text-align: <?= $thermal ? 'center' : 'right' ?>; font-size: <?= $thermal ? '10px' : '11px' ?>; color: #475569; line-height: 1.35; }
    .inst strong { color: #0f172a; font-size: <?= $thermal ? '12px' : '13px' ?>; display: block; }
    .title { display: flex; justify-content: space-between; align-items: baseline; margin: 12px 0 8px; gap: 8px; flex-wrap: wrap; }
    .title h1 { margin: 0; font-size: <?= $thermal ? '14px' : '17px' ?>; letter-spacing: .04em; color: <?= $isRefund ? '#7c2d12' : '#0f2d5c' ?>; }
    .no { font-size: <?= $thermal ? '11px' : '12px' ?>; color: #475569; }
    .amount { background: #f1f5f9; border-radius: 6px; padding: <?= $thermal ? '8px' : '12px 14px' ?>; margin-bottom: 10px; text-align: center; }
    .amount .big { font-size: <?= $thermal ? '22px' : '28px' ?>; font-weight: 800; }
    .amount .words { font-size: <?= $thermal ? '10px' : '11.5px' ?>; font-style: italic; color: #475569; margin-top: 2px; }
    table { width: 100%; border-collapse: collapse; font-size: <?= $thermal ? '11px' : '12.5px' ?>; }
    td { padding: 5px 0; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    td.k { color: #64748b; width: <?= $thermal ? '34%' : '30%' ?>; padding-right: 8px; }
    td.v { font-weight: 600; }
    .sign { display: flex; justify-content: space-between; gap: 16px; margin-top: <?= $thermal ? '18px' : '34px' ?>; font-size: 11px; color: #475569; text-align: center; }
    .sign div { flex: 1; border-top: 1px solid #94a3b8; padding-top: 4px; }
    .foot { margin-top: 14px; font-size: 10px; color: #94a3b8; text-align: center; }
    .void { position: absolute; top: 42%; left: 0; right: 0; text-align: center; transform: rotate(-18deg); font-size: <?= $thermal ? '30px' : '54px' ?>; font-weight: 900; color: rgba(185,28,28,.28); border: 0; pointer-events: none; letter-spacing: .08em; }
    .bar { text-align: center; margin: 14px auto 0; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }
    .bar a, .bar button { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; text-decoration: none; cursor: pointer; }
    .bar button.primary { background: #0f2d5c; color: #fff; border-color: #0f2d5c; }
    @media print { body { background: #fff; } .sheet { margin: 0; box-shadow: none; width: auto; min-height: 0; padding: 0; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar">
    <button type="button" class="primary" onclick="window.print()">Yazdır</button>
    <a href="?bicim=<?= $thermal ? 'a5' : '80' ?>"><?= $thermal ? 'A5 görünümü' : '80 mm fiş görünümü' ?></a>
    <a href="<?= $h($base . $back) ?>#odemeler">Öğrenci kartına dön</a>
</div>
<div class="sheet">
    <?php if ($r['void']): ?><div class="void">İPTAL EDİLDİ<?php if (!empty($r['void_at'])): ?><small style="display:block;font-size:.3em;letter-spacing:0"><?= $h($r['void_at']) ?></small><?php endif; ?></div><?php endif; ?>
    <div class="head">
        <img src="<?= $h($base) ?>/assets/Logo.png" alt="">
        <div class="inst">
            <strong><?= $h($inst['name']) ?></strong>
            <?php if ($inst['address'] !== ''): ?><?= $h($inst['address']) ?><br><?php endif; ?>
            <?= $h(implode(' · ', array_filter([$inst['phone'], $inst['email'], $inst['web']]))) ?>
        </div>
    </div>

    <div class="title">
        <h1><?= $h($r['title']) ?></h1>
        <span class="no"><?= $h($r['number']) ?> · <?= $h($r['stamp'] ?? ($r['date'] . ($r['time'] !== '' ? ' ' . $r['time'] : ''))) ?></span>
    </div>

    <div class="amount">
        <div class="big"><?= $isRefund ? '−' : '' ?><?= $h($r['amount_text']) ?></div>
        <div class="words">Yalnız: <?= $h($r['words']) ?></div>
    </div>

    <table>
        <?php if ($r['number'] !== ''): ?><tr><td class="k">Makbuz no</td><td class="v"><?= $h($r['number']) ?></td></tr><?php endif; ?>
        <tr><td class="k">Öğrenci</td><td class="v"><?= $h($r['student']) ?></td></tr>
        <?php if ($r['class'] !== ''): ?><tr><td class="k">Şube</td><td class="v"><?= $h($r['class']) ?></td></tr><?php endif; ?>
        <?php if ($r['term'] !== ''): ?><tr><td class="k">Dönem</td><td class="v"><?= $h($r['term']) ?></td></tr><?php endif; ?>
        <?php if ($r['guardian'] !== ''): ?><tr><td class="k">Veli</td><td class="v"><?= $h($r['guardian']) ?></td></tr><?php endif; ?>
        <?php if (!$isRefund && $r['payer'] !== '' && $r['payer'] !== $r['guardian']): ?><tr><td class="k">Ödeyen</td><td class="v"><?= $h($r['payer']) ?></td></tr><?php endif; ?>
        <tr><td class="k">Yöntem</td><td class="v"><?= $h($r['method'] ?: '—') ?></td></tr>
        <?php if ($r['avans'] > 0.004): ?><tr><td class="k">Avans</td><td class="v"><?= $money($r['avans']) ?></td></tr><?php endif; ?>
        <?php if (($_GET['borc'] ?? '') === '1' && isset($r['total_debt']) && $r['total_debt'] !== null): ?><tr><td class="k">Toplam borç</td><td class="v"><?= $money($r['total_debt']) ?></td></tr><?php endif; ?>
        <?php if ($r['reason'] !== ''): ?><tr><td class="k">Gerekçe</td><td class="v"><?= $h($r['reason']) ?></td></tr><?php endif; ?>
        <?php if ($r['note'] !== ''): ?><tr><td class="k">Not</td><td class="v"><?= $h($r['note']) ?></td></tr><?php endif; ?>
        <?php if ($r['void'] && $r['void_reason'] !== ''): ?><tr><td class="k">İptal gerekçesi</td><td class="v"><?= $h($r['void_reason']) ?></td></tr><?php endif; ?>
    </table>

    <div class="sign">
        <div><?= $isRefund ? 'Ödeyen' : 'Teslim alan' ?><br><strong><?= $h($r['collector'] ?: ' ') ?></strong></div>
        <div><?= $isRefund ? 'Teslim alan' : 'Ödeyen' ?><br><strong><?= $h($isRefund ? $r['guardian'] : ($r['payer'] ?: $r['guardian'])) ?: '&nbsp;' ?></strong></div>
    </div>
    <div class="foot"><?= $h($inst['name']) ?> · <?= $h($r['number']) ?></div>
</div>
</body>
</html>
