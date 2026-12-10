<?php /* Yeni Sözleşme Formu */ ?>
<?php
$o   = $old ?: [];
$val = fn($k, $d='') => htmlspecialchars($o[$k] ?? $d);
$err = fn($k) => isset($errors[$k]) ? '<div class="form-error">'.htmlspecialchars($errors[$k]).'</div>' : '';
?>

<?php if (!empty($errors['general'])): ?>
<div class="alert alert-danger mb-3">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
    <span><?= $errors['general'] ?></span>
</div>
<?php endif; ?>

<?php if (!empty($carryOver) && $carryOver['total'] > 0): ?>
<div class="alert alert-warning mb-3" style="align-items:flex-start">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:2px"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    <div>
        <strong>Önceki Dönemden Devreden Borç: <?= number_format($carryOver['total'], 2, ',', '.') ?> ₺</strong>
        (<?= (int) $carryOver['count'] ?> taksit)
        <div class="text-sm" style="margin-top:.25rem">
            <?php foreach ($carryOver['terms'] as $ct): ?>
                <?= htmlspecialchars($ct['term_name']) ?>: <?= number_format($ct['total'], 2, ',', '.') ?> ₺ (<?= (int) $ct['count'] ?> taksit)<br>
            <?php endforeach; ?>
            Bu tutar yeni sözleşmeye eklenmez; eski sözleşmenin taksitleri ayrıca tahsil edilmeye devam eder.
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Öğrenci Bilgisi -->
<div class="card mb-4" style="background:linear-gradient(135deg,#1e40af,#0891b2);border:none;color:#fff">
    <div class="card-body d-flex align-center" style="gap:1rem">
        <div class="avatar avatar-lg avatar-blue" style="background:rgba(255,255,255,.2)">
            <?= strtoupper(mb_substr($student['first_name'], 0, 1)) ?>
        </div>
        <div>
            <div style="font-size:1.125rem;font-weight:700">
                <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>
            </div>
            <div style="opacity:.8;font-size:.875rem">
                <?= htmlspecialchars($student['student_number'] ?? '—') ?>
                <?php if ($student['class_name']): ?> · <?= htmlspecialchars($student['class_name']) ?><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<form method="POST" action="<?= $base ?>/panel/sozlesme/kaydet" id="contractForm" novalidate>
    <?= CSRF::field() ?>
    <input type="hidden" name="student_id" value="<?= $student['id'] ?>">

    <div class="card-row">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Sözleşme Detayları</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Kurum Sınıfı</label>
                    <select name="class_id" class="form-control">
                        <option value="">— Seçiniz —</option>
                        <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['id'] ?>"
                            <?= ($student['class_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Başlangıç Tarihi <span class="req">*</span></label>
                    <input type="date" name="start_date" class="form-control <?= isset($errors['start_date']) ? 'is-error' : '' ?>"
                           value="<?= $val('start_date', date('Y-m-d')) ?>" required>
                    <?= $err('start_date') ?>
                </div>
                <div class="form-group">
                    <label class="form-label">Bitiş Tarihi</label>
                    <input type="date" name="end_date" class="form-control"
                           value="<?= $val('end_date', date('Y-m-d', strtotime('+1 year'))) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Taksit Sayısı</label>
                    <select name="installment_count" class="form-control" id="installCount">
                        <?php for ($i=1; $i<=12; $i++): ?>
                        <option value="<?= $i ?>" <?= ($o['installment_count'] ?? 1) == $i ? 'selected' : '' ?>>
                            <?= $i ?> Taksit
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Ücret Bilgileri</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Toplam Ücret (₺) <span class="req">*</span></label>
                    <input type="number" name="total_amount" id="totalAmount"
                           class="form-control <?= isset($errors['total_amount']) ? 'is-error' : '' ?>"
                           value="<?= $val('total_amount') ?>" step="0.01" min="0" required
                           oninput="calcNet()">
                    <?= $err('total_amount') ?>
                </div>
                <div class="form-group">
                    <label class="form-label">İndirim (₺)</label>
                    <input type="number" name="discount_amount" id="discountAmount"
                           class="form-control" value="<?= $val('discount_amount', '0') ?>"
                           step="0.01" min="0" oninput="calcNet()">
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Net Tutar</label>
                    <div class="form-control" id="netDisplay"
                         style="background:var(--content-bg);font-weight:700;color:var(--primary)">
                        ₺0,00
                    </div>
                    <div class="form-hint" id="installHint"></div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Notlar</label>
                <textarea name="notes" class="form-control" rows="2"><?= $val('notes') ?></textarea>
            </div>
        </div>
    </div>
    </div><!-- /card-row -->

    <div class="d-flex align-center justify-between">
        <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>?sekme=finans" class="btn btn-secondary">İptal</a>
        <button type="submit" class="btn btn-primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
            Sözleşme Oluştur
        </button>
    </div>
</form>

<script>
function calcNet() {
    const total    = parseFloat(document.getElementById('totalAmount').value) || 0;
    const discount = parseFloat(document.getElementById('discountAmount').value) || 0;
    const net      = Math.max(0, total - discount);
    const count    = parseInt(document.getElementById('installCount').value) || 1;
    document.getElementById('netDisplay').textContent = '₺' + net.toLocaleString('tr-TR', {minimumFractionDigits:2});
    const per = (net / count).toLocaleString('tr-TR', {minimumFractionDigits:2});
    document.getElementById('installHint').textContent = count > 1
        ? `${count} taksit × yaklaşık ₺${per}`
        : '';
}
document.getElementById('installCount').addEventListener('change', calcNet);
calcNet();
</script>
