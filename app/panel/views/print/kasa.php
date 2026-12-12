<?php
/**
 * Kasa Raporu
 * /panel/yazdir?type=kasa&baslangic=2026-03-01&bitis=2026-03-31
 */
$docType       = 'KASA RAPORU';
$docRef        = date('d.m.Y', strtotime($baslangic)) . ' – ' . date('d.m.Y', strtotime($bitis));
$withSignature = true;
$sigLabels     = ['Muhasebe Yetkilisi', 'Yönetici / Ortak İmzası'];

include APP_ROOT . '/app/panel/views/print/_header.php';

$methodLabels = ['nakit'=>'Nakit','kart'=>'Kart','havale'=>'Havale/EFT','diger'=>'Diğer'];
?>

<!-- Özet Kartlar -->
<div style="display:grid;grid-template-columns:repeat(5,1fr);gap:7pt;margin-bottom:14pt" class="no-break">
    <?php
    $cards = [
        ['Toplam Tahsilat',  '₺' . number_format($totals['toplam'],2,',','.'), '#1e3a5f','#dbeafe'],
        ['Nakit',            '₺' . number_format($totals['nakit'],2,',','.'),  '#14532d','#dcfce7'],
        ['Kart',             '₺' . number_format($totals['kart'],2,',','.'),   '#1e40af','#e0f2fe'],
        ['Havale / EFT',     '₺' . number_format($totals['havale'],2,',','.'), '#6b21a8','#f3e8ff'],
        ['Toplam Gider',     '₺' . number_format($totalExpense,2,',','.'),     '#7f1d1d','#fee2e2'],
    ];
    foreach ($cards as [$lbl,$val,$tc,$bg]):
    ?>
    <div style="background:<?= $bg ?>;border-radius:4pt;padding:7pt 8pt;text-align:center">
        <div style="font-size:7.5pt;color:<?= $tc ?>;opacity:.8"><?= $lbl ?></div>
        <div style="font-size:11pt;font-weight:800;color:<?= $tc ?>"><?= $val ?></div>
    </div>
    <?php endforeach; ?>
</div>
<!-- Net Bakiye -->
<?php $net = $totals['toplam'] - $totalExpense; ?>
<div class="amt-box no-break" style="margin-bottom:14pt">
    <div class="lbl">NET BAKİYE (Tahsilat – Gider)</div>
    <div class="val" style="color:<?= $net >= 0 ? '#16a34a' : '#dc2626' ?>">
        ₺<?= number_format($net, 2, ',', '.') ?>
    </div>
</div>

<!-- Günlük Tahsilat Kırılımı -->
<div style="font-weight:700;font-size:10pt;margin-bottom:6pt;color:#0f172a">
    Günlük Tahsilat Kırılımı
</div>
<table class="pt" style="margin-bottom:16pt">
    <thead>
        <tr>
            <th>Tarih</th>
            <th class="c">İşlem</th>
            <th class="r">Toplam</th>
            <th class="r">Nakit</th>
            <th class="r">Kart</th>
            <th class="r">Havale/EFT</th>
            <th class="r">Diğer</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($dailyRows as $r): ?>
    <tr>
        <td><?= date('d.m.Y', strtotime($r['payment_date'])) ?>
            <span class="sm" style="margin-left:4pt"><?= ['','Pzt','Sal','Çar','Per','Cum','Cmt','Paz'][(int)date('N', strtotime($r['payment_date']))] ?></span>
        </td>
        <td class="c sm"><?= $r['islem'] ?></td>
        <td class="r b">₺<?= number_format($r['toplam'],2,',','.') ?></td>
        <td class="r sm">₺<?= number_format($r['nakit'],2,',','.') ?></td>
        <td class="r sm">₺<?= number_format($r['kart'],2,',','.') ?></td>
        <td class="r sm">₺<?= number_format($r['havale'],2,',','.') ?></td>
        <td class="r sm">₺<?= number_format($r['diger'],2,',','.') ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($dailyRows)): ?>
    <tr><td colspan="7" class="c sm" style="padding:12pt">Bu tarih aralığında tahsilat kaydı yok.</td></tr>
    <?php endif; ?>
    </tbody>
    <tfoot>
        <tr>
            <td>TOPLAM</td>
            <td class="c"><?= $totals['islem'] ?></td>
            <td class="r">₺<?= number_format($totals['toplam'],2,',','.') ?></td>
            <td class="r">₺<?= number_format($totals['nakit'],2,',','.') ?></td>
            <td class="r">₺<?= number_format($totals['kart'],2,',','.') ?></td>
            <td class="r">₺<?= number_format($totals['havale'],2,',','.') ?></td>
            <td class="r">₺<?= number_format($totals['diger'],2,',','.') ?></td>
        </tr>
    </tfoot>
</table>

<!-- Gider Özeti -->
<?php if (!empty($expenses)): ?>
<div class="page-break no-print" style="height:0"></div>
<div style="font-weight:700;font-size:10pt;margin-bottom:6pt;color:#0f172a">
    Dönem Giderleri Özeti
</div>
<table class="pt" style="margin-bottom:16pt">
    <thead>
        <tr>
            <th>Kategori</th>
            <th class="c">Adet</th>
            <th class="r">Tutar</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($expenses as $e): ?>
    <tr>
        <td><?= htmlspecialchars($e['kategori'] ?? 'Diğer') ?></td>
        <td class="c sm"><?= $e['adet'] ?></td>
        <td class="r">₺<?= number_format($e['tutar'],2,',','.') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr>
            <td>TOPLAM GİDER</td>
            <td></td>
            <td class="r">₺<?= number_format($totalExpense,2,',','.') ?></td>
        </tr>
    </tfoot>
</table>
<?php endif; ?>

<!-- Bireysel Ödeme Dökümü -->
<?php if (!empty($payments)): ?>
<div style="font-weight:700;font-size:10pt;margin-bottom:6pt;color:#0f172a">
    Bireysel Tahsilat Dökümü (<?= count($payments) ?> işlem)
</div>
<table class="pt" style="font-size:8.5pt">
    <thead>
        <tr>
            <th style="width:18pt">#</th>
            <th>Tarih</th>
            <th>Öğrenci</th>
            <th class="c">Taksit</th>
            <th>Yöntem</th>
            <th class="r">Tutar</th>
            <th>Makbuz No</th>
            <th>Tahsil Eden</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($payments as $idx => $p): ?>
    <tr>
        <td class="c sm"><?= $idx + 1 ?></td>
        <td><?= htmlspecialchars(op_stamp((string) $p['payment_date'], (string) ($p['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
        <td>
            <?= htmlspecialchars($p['ogrenci_adi']) ?>
            <?php if ($p['student_number']): ?>
                <span class="sm">(<?= $p['student_number'] ?>)</span>
            <?php endif; ?>
        </td>
        <td class="c sm"><?= $p['installment_no'] ?>. Taksit</td>
        <td class="sm"><?= $methodLabels[$p['payment_method']] ?? $p['payment_method'] ?></td>
        <td class="r b">₺<?= number_format($p['amount_paid'],2,',','.') ?></td>
        <td class="sm"><?= htmlspecialchars($p['makbuz_no']) ?></td>
        <td class="sm"><?= htmlspecialchars($p['tahsil_eden'] ?? '—') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="5">TOPLAM</td>
            <td class="r">₺<?= number_format($totals['toplam'],2,',','.') ?></td>
            <td colspan="2"></td>
        </tr>
    </tfoot>
</table>
<?php endif; ?>

<?php include APP_ROOT . '/app/panel/views/print/_footer.php'; ?>
