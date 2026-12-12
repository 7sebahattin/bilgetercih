<?php
/**
 * Elle / toplu veli SMS penceresi (Finans v2, Aşama 5d). Açan öğe: [data-fin-sms-open].
 * Beklenen: $smsText (hazır metin), $base. Metin BÜYÜK HARF kuralından muaftır.
 */
$hS = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div id="finSmsModal" class="modal-backdrop" data-base="<?= $hS($base) ?>" data-buyuk-harf="hayir">
    <div class="modal" style="max-width:560px">
        <div class="modal-header">
            <h3 class="modal-title" id="finSmsTitle">Veliye SMS</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
            <label class="form-label" for="finSmsText">Mesaj</label>
            <textarea id="finSmsText" class="form-control" rows="4" maxlength="<?= FinanceReminders::MAX_TEMPLATE ?>" data-sms-count
                      data-default="<?= $hS($smsText) ?>"><?= $hS($smsText) ?></textarea>
            <div class="text-sm text-muted" style="margin:.35rem 0 .75rem">
                Değişkenler: {veli} {ogrenci} {tutar} (geciken, yoksa kalan) {vade} {gecikme_gun} {kalan_borc} {kurum}. Yalnızca bilgilendirme metni yazın.
            </div>
            <div id="finSmsInfo" aria-live="polite"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close>Kapat</button>
            <button type="button" class="btn btn-secondary" id="finSmsPreview">Önizle</button>
            <button type="button" class="btn btn-primary" id="finSmsSend" disabled>Gönder</button>
        </div>
    </div>
</div>
