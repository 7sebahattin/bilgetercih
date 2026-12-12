<?php
/**
 * Hesap ekstresi (Finans v2, Aşama 5b) — öğrencinin bu dönemki borç/ödeme/iade hareketleri ve yürüyen bakiye
 * Beklenen: $student, $contract, $party, $inst, $stmt (FinancePayments::buildStatement), $totals, $back
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = defined('APP_BASE') ? APP_BASE : '';
$money = static fn($v): string => FinanceV2::money((float) $v);
$closed = ($contract['plan_status'] ?? '') === 'kapali';
$bal = (float) $stmt['balance'];
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Hesap ekstresi · <?= $h($party['student']) ?></title>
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
    .meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 4px 16px; font-size: 12.5px; margin-bottom: 12px; }
    .meta span { color: #64748b; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th, td { padding: 6px 6px; border-bottom: 1px solid #e2e8f0; text-align: left; }
    th { background: #f1f5f9; font-weight: 700; color: #334155; }
    .r { text-align: right; white-space: nowrap; }
    tr.odeme td { color: #166534; }
    tr.iade td { color: #9a3412; }
    tfoot td { font-weight: 700; border-top: 2px solid #94a3b8; }
    .total { margin-top: 12px; display: flex; justify-content: flex-end; gap: 22px; font-size: 13px; flex-wrap: wrap; }
    .total b { font-size: 15px; }
    .note { margin-top: 10px; font-size: 11px; color: #64748b; }
    .bar { text-align: center; margin: 14px auto 0; display: flex; gap: 8px; justify-content: center; }
    .bar a, .bar button { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; text-decoration: none; cursor: pointer; }
    .bar button { background: #0f2d5c; color: #fff; border-color: #0f2d5c; }
    @media print { body { background: #fff; } .sheet { margin: 0; box-shadow: none; padding: 0; max-width: none; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Yazdır</button>
    <a href="<?= $h($base . $back) ?>#odemeler">Öğrenci kartına dön</a>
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
    <h1>HESAP EKSTRESİ</h1>
    <div class="meta">
        <div><span>Öğrenci:</span> <strong><?= $h($party['student']) ?></strong></div>
        <?php if ($party['class'] !== ''): ?><div><span>Şube:</span> <?= $h($party['class']) ?></div><?php endif; ?>
        <?php if ($party['term'] !== ''): ?><div><span>Dönem:</span> <?= $h($party['term']) ?></div><?php endif; ?>
        <?php if ($party['guardian']['name'] !== ''): ?><div><span>Veli:</span> <?= $h($party['guardian']['name']) ?></div><?php endif; ?>
        <div><span>Ücret:</span> <?= $money($contract['agreed_amount']) ?></div>
        <div><span>Düzenleme:</span> <?= date('d.m.Y H:i') ?></div>
    </div>

    <table>
        <thead><tr><th>Tarih</th><th>Açıklama</th><th class="r">Borç</th><th class="r">Alacak</th><th class="r">Bakiye</th></tr></thead>
        <tbody>
        <?php if (!$stmt['rows']): ?>
            <tr><td colspan="5">Hareket yok.</td></tr>
        <?php endif; ?>
        <?php foreach ($stmt['rows'] as $row): ?>
            <tr class="<?= $h($row['type']) ?>">
                <td class="r" style="text-align:left"><?= $h(($row['type'] ?? '') === 'borc' ? date('d.m.Y', strtotime($row['date'])) : op_stamp($row['date'], $row['created'] ?? '')) ?></td>
                <td><?= $h($row['label']) ?></td>
                <td class="r"><?= $row['debit'] > 0 ? $money($row['debit']) : '' ?></td>
                <td class="r"><?= $row['credit'] > 0 ? $money($row['credit']) : '' ?></td>
                <td class="r"><?= $money(abs($row['balance'])) ?><?= $row['balance'] < -0.004 ? ' (A)' : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="2">Toplam</td><td class="r"><?= $money($stmt['debit']) ?></td><td class="r"><?= $money($stmt['credit']) ?></td><td class="r"><?= $money(abs($bal)) ?><?= $bal < -0.004 ? ' (A)' : '' ?></td></tr></tfoot>
    </table>

    <div class="total">
        <span>Toplam ödenen: <b><?= $money($totals['received']) ?></b></span>
        <?php if ($totals['refunded'] > 0): ?><span>Geri ödenen: <b><?= $money($totals['refunded']) ?></b></span><?php endif; ?>
        <span><?= $bal < -0.004 ? 'Avans (alacak)' : 'Kalan borç' ?>: <b><?= $money(abs($bal)) ?></b></span>
    </div>
    <p class="note">
        Borç: peşinat ve taksit vadeleri ile geri ödemeler; alacak: alınan ödemeler. Bakiye sonundaki (A) öğrencinin alacaklı (avans) olduğunu gösterir.
        İptal edilen ödeme ve satırlar ekstreye girmez.<?= $closed ? ' Kayıt kapatılmıştır.' : '' ?>
    </p>
</div>
</body>
</html>
