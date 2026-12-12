<?php
/**
 * Tahsilat Makbuzu
 * /panel/yazdir?type=receipt&id={payment_id}
 */
$p            = $payment;
$docType      = 'TAHSİLAT MAKBUZU';
$docRef       = $p['receipt_number'] ?? ($p['receipt_no'] ?? '—');
$withSignature= true;
$sigLabels    = ['Tahsil Eden', 'Veli / Öğrenci İmzası'];

include APP_ROOT . '/app/panel/views/print/_header.php';

$methodLabels = ['nakit'=>'Nakit','kart'=>'Kredi/Banka Kartı',
                 'havale'=>'Havale','eft'=>'EFT','diger'=>'Diğer'];
$methodLabel  = $methodLabels[$p['payment_method']] ?? $p['payment_method'];
$isPartial    = (bool)($p['is_partial'] ?? false);
$remaining    = (float)($p['remaining_amount'] ?? 0);
$amountWords  = amountToWords((float)$p['amount_paid']);
?>

<!-- Öğrenci & Ödeme Bilgileri -->
<div class="info-grid">
    <div class="k">Öğrenci Adı</div>
    <div class="v"><strong><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></strong></div>
    <div class="k">Öğrenci No</div>
    <div class="v"><?= htmlspecialchars($p['student_number'] ?? '—') ?></div>
    <?php if (!empty($p['class_name'])): ?>
    <div class="k">Sınıf</div>
    <div class="v"><?= htmlspecialchars($p['class_name']) ?></div>
    <?php endif; ?>
    <div class="k">Taksit</div>
    <div class="v">
        <?= (int)$p['installment_no'] ?>. Taksit
        &nbsp;&middot;&nbsp; Vade: <?= date('d.m.Y', strtotime($p['due_date'])) ?>
        &nbsp;&middot;&nbsp; Taksit Tutarı: <strong>₺<?= number_format((float)$p['inst_amount'],2,',','.') ?></strong>
    </div>
    <div class="k">Ödeme Tarihi</div>
    <div class="v"><?= htmlspecialchars(op_stamp((string) $p['payment_date'], (string) ($p['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') ?></div>
    <div class="k">Ödeme Yöntemi</div>
    <div class="v"><?= htmlspecialchars($methodLabel) ?></div>
    <div class="k">Tahsil Eden</div>
    <div class="v"><?= htmlspecialchars($p['collector_name'] ?? '—') ?></div>
    <?php if (!empty($p['notes'])): ?>
    <div class="k">Not</div>
    <div class="v"><?= htmlspecialchars($p['notes']) ?></div>
    <?php endif; ?>
</div>

<!-- Tutar Vurgu Kutusu -->
<div class="amt-box no-break">
    <div class="lbl">TAHSİL EDİLEN TUTAR</div>
    <div class="val">₺<?= number_format((float)$p['amount_paid'], 2, ',', '.') ?></div>
</div>

<!-- Yazıyla Tutar -->
<div class="amt-words">
    Yalnız <strong><?= htmlspecialchars($amountWords) ?></strong>
</div>

<!-- Kısmi Ödeme Uyarısı -->
<?php if ($isPartial && $remaining > 0): ?>
<div style="background:#fef3c7;border:1pt solid #f59e0b;border-radius:3pt;
            padding:5pt 9pt;font-size:9pt;color:#92400e;margin-bottom:12pt" class="no-break">
    ⚠ Bu bir <strong>kısmi ödeme</strong> makbuzudur.
    Bu taksit için kalan borç: <strong>₺<?= number_format($remaining,2,',','.') ?></strong>
</div>
<?php endif; ?>

<?php include APP_ROOT . '/app/panel/views/print/_footer.php'; ?>
