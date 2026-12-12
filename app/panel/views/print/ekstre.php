<?php
/**
 * Öğrenci Finansal Ekstresi
 * /panel/yazdir?type=ekstre&student_id={id}
 */
$docType      = 'FİNANSAL EKSTRE';
$docRef       = ($student['student_number'] ?? '') . ' — ' . $student['first_name'] . ' ' . $student['last_name'];
$withSignature= true;
$sigLabels    = ['Hazırlayan (Muhasebe)', 'Öğrenci / Veli İmzası'];

include APP_ROOT . '/app/panel/views/print/_header.php';

$statusMap  = ['active'=>'Aktif','completed'=>'Tamamlandı','cancelled'=>'İptal'];
$instMap    = ['pending'=>'Bekliyor','partial'=>'Kısmi','paid'=>'Ödendi',
               'overdue'=>'Gecikti','cancelled'=>'İptal'];
$methodMap  = ['nakit'=>'Nakit','kart'=>'Kart','havale'=>'Havale','eft'=>'EFT','diger'=>'Diğer'];
?>

<!-- Öğrenci Bilgileri -->
<div class="info-grid" style="margin-bottom:14pt">
    <div class="k">Öğrenci Adı</div>
    <div class="v"><strong><?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></strong></div>
    <div class="k">Öğrenci No</div>
    <div class="v"><?= htmlspecialchars($student['student_number'] ?? '—') ?></div>
    <?php if (!empty($student['class_name'])): ?>
    <div class="k">Sınıf</div>
    <div class="v"><?= htmlspecialchars($student['class_name']) ?></div>
    <?php endif; ?>
    <?php if (!empty($student['school_name'])): ?>
    <div class="k">Okul</div>
    <div class="v"><?= htmlspecialchars($student['school_name']) ?> <?= $student['school_grade'] ? '(' . $student['school_grade'] . '. Sınıf)' : '' ?></div>
    <?php endif; ?>
    <?php if (!empty($student['phone'])): ?>
    <div class="k">Telefon</div>
    <div class="v"><?= htmlspecialchars(Phone::display((string) ($student['phone'] ?? ''))) ?></div>
    <?php endif; ?>
</div>

<!-- Özet Satırı -->
<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8pt;margin-bottom:14pt" class="no-break">
    <?php
    $summCards = [
        ['Toplam Sözleşme',  '₺' . number_format($totalContract,0,',','.'), '#1e3a5f','#e0f2fe'],
        ['Toplam Ödenen',    '₺' . number_format($totalPaid,0,',','.'),     '#14532d','#dcfce7'],
        ['Kalan Borç',       '₺' . number_format($totalRemain,0,',','.'),   ($totalRemain > 0 ? '#7f1d1d' : '#14532d'), ($totalRemain > 0 ? '#fee2e2' : '#dcfce7')],
    ];
    foreach ($summCards as [$lbl,$val,$tc,$bg]): ?>
    <div style="background:<?= $bg ?>;border-radius:4pt;padding:8pt 10pt;text-align:center">
        <div style="font-size:8pt;color:<?= $tc ?>;opacity:.75"><?= $lbl ?></div>
        <div style="font-size:14pt;font-weight:800;color:<?= $tc ?>"><?= $val ?></div>
    </div>
    <?php endforeach; ?>
</div>

<?php
// Sözleşme → taksit grupla
$byContract = [];
foreach ($installments as $row) {
    $byContract[$row['contract_id']][] = $row;
}
foreach ($contracts as $c):
    $cId   = $c['id'];
    $cInst = $byContract[$cId] ?? [];
?>

<!-- Sözleşme Başlığı -->
<div style="background:#f1f5f9;border-left:3pt solid #0f172a;padding:5pt 9pt;
            margin-bottom:6pt;font-size:9pt;font-weight:700;color:#0f172a" class="no-break">
    Sözleşme #<?= $c['id'] ?>
    &nbsp;&middot;&nbsp; Başlangıç: <?= date('d.m.Y', strtotime($c['start_date'])) ?>
    &nbsp;&middot;&nbsp; <?= $statusMap[$c['status']] ?? $c['status'] ?>
    &nbsp;&middot;&nbsp; Net Tutar: ₺<?= number_format($c['net_amount'],2,',','.') ?>
    <?php if ($c['discount_amount'] > 0): ?>
        &nbsp;(İndirim: ₺<?= number_format($c['discount_amount'],2,',','.') ?>)
    <?php endif; ?>
</div>

<!-- Taksit Tablosu -->
<table class="pt" style="margin-bottom:14pt">
    <thead>
        <tr>
            <th style="width:22pt">#</th>
            <th>Vade Tarihi</th>
            <th class="r">Taksit Tutar</th>
            <th>Durum</th>
            <th>Ödeme Tarihi</th>
            <th>Yöntem</th>
            <th class="r">Ödenen</th>
            <th class="r">Kalan</th>
            <th>Makbuz No</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($cInst as $inst):
        $isOverdue = in_array($inst['status'], ['overdue','partial'])
                     && strtotime($inst['due_date']) < time();
        $statusLabel = $instMap[$inst['status']] ?? $inst['status'];
        $rowStyle    = '';
        if ($inst['status'] === 'paid')    $rowStyle = 'color:#16a34a';
        if ($inst['status'] === 'overdue') $rowStyle = 'color:#dc2626';
        if ($inst['status'] === 'partial') $rowStyle = 'color:#d97706';
    ?>
    <tr>
        <td class="c" style="<?= $rowStyle ?>"><?= $inst['installment_no'] ?></td>
        <td style="<?= $isOverdue ? 'color:#dc2626;font-weight:700' : '' ?>">
            <?= date('d.m.Y', strtotime($inst['due_date'])) ?>
        </td>
        <td class="r">₺<?= number_format($inst['amount'],2,',','.') ?></td>
        <td style="<?= $rowStyle ?>;font-weight:700"><?= $statusLabel ?></td>
        <td class="sm">
            <?= $inst['payment_date'] ? date('d.m.Y', strtotime($inst['payment_date'])) : '—' ?>
        </td>
        <td class="sm">
            <?= $inst['payment_method'] ? ($methodMap[$inst['payment_method']] ?? $inst['payment_method']) : '—' ?>
        </td>
        <td class="r" style="color:#16a34a">
            <?= $inst['amount_paid'] > 0 ? '₺' . number_format($inst['amount_paid'],2,',','.') : '—' ?>
        </td>
        <td class="r" style="color:<?= $inst['remaining_amount'] > 0 ? '#dc2626' : '#16a34a' ?>">
            <?= $inst['remaining_amount'] > 0 ? '₺' . number_format($inst['remaining_amount'],2,',','.') : '✓' ?>
        </td>
        <td class="sm"><?= htmlspecialchars($inst['receipt_number'] ?? '—') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="6" style="font-weight:700;padding:5pt 6pt">Sözleşme Toplamı</td>
            <td class="r">₺<?= number_format($c['toplam_odenen'],2,',','.') ?></td>
            <td class="r" style="color:<?= $c['toplam_kalan'] > 0 ? '#dc2626' : '#16a34a' ?>">
                <?= $c['toplam_kalan'] > 0 ? '₺' . number_format($c['toplam_kalan'],2,',','.') : '✓' ?>
            </td>
            <td></td>
        </tr>
    </tfoot>
</table>

<?php endforeach; ?>

<!-- Genel Toplam -->
<div class="amt-box no-break">
    <div>
        <div class="lbl">GENEL TOPLAM ÖDENEN</div>
        <div style="font-size:8.5pt;color:#64748b;margin-top:2pt">
            Tüm sözleşmeler dahil
        </div>
    </div>
    <div>
        <div class="val" style="color:#16a34a">₺<?= number_format($totalPaid,2,',','.') ?></div>
        <?php if ($totalRemain > 0): ?>
        <div style="text-align:right;font-size:9pt;color:#dc2626;font-weight:700;margin-top:2pt">
            Kalan: ₺<?= number_format($totalRemain,2,',','.') ?>
        </div>
        <?php else: ?>
        <div style="text-align:right;font-size:9pt;color:#16a34a;font-weight:700;margin-top:2pt">
            Tüm borç ödendi ✓
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include APP_ROOT . '/app/panel/views/print/_footer.php'; ?>
