<?php
/**
 * «Kaydı kapat» penceresi (v35: öğrenci Düzenle formunun sol altındaki kırmızı düğme açar).
 * students/form.php içinden, öğrenci formunun DIŞINDA çağrılır.
 * Beklenen: $finBase, $h, $money, $closeCanRefund, $refundable, $hasAcc, $methods, $accounts, $selectOptions, $accountOptions
 * Davranış: assets/panel/js/finance-close.js (iade seçimi, yöntem → hesap, onay + çift gönderim koruması)
 */
?>
<!-- KAYDI KAPAT -->
<div id="finCloseModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:560px">
        <form method="POST" action="<?= $h($finBase) ?>/kapat" autocomplete="off" id="finCloseForm"
              data-fin-confirm="Kayıt kapatılsın mı? Ödenmemiş taksitler iptal edilir ve bu işlem geri alınamaz.">
            <?= CSRF::field() ?>
            <div class="modal-header">
                <h3 class="modal-title">Kaydı kapat</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <p class="text-sm" style="margin-top:0">
                    Ödenmemiş satırlar iptal edilir, kısmen ödenen satır ödenen tutara iner. Alınan ödemeler ve makbuzlar kalır.
                    Kapatılan kayıtta yeni ödeme alınamaz.
                </p>
                <div class="form-group">
                    <span class="form-label">İade edilecek tutar var mı?</span>
                    <div class="fin-alloc-mode">
                        <label><input type="radio" name="iade_var" value="0" checked> İadesiz kapat</label>
                        <?php if ($closeCanRefund && $refundable > 0 && $hasAcc): ?>
                        <label><input type="radio" name="iade_var" value="1"> İade girerek kapat</label>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($closeCanRefund && $refundable > 0 && $hasAcc): ?>
                <div id="finCloseRefund" hidden>
                    <p class="text-sm text-muted">En çok <?= $money($refundable) ?> iade edilebilir.</p>
                    <?php $closeMode = true; require __DIR__ . '/_finance_refund_fields.php'; $closeMode = false; ?>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label class="form-label" for="finCloseReason">Gerekçe</label>
                    <input type="text" id="finCloseReason" name="reason" data-upper class="form-control" maxlength="500" required minlength="3" placeholder="ÖR. KAYDINI SİLDİRDİ">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-danger">Kaydı kapat</button>
            </div>
        </form>
    </div>
</div>
