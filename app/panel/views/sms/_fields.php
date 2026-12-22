<?php
/**
 * Hazır alan düğmeleri (v95): düğmeye basınca alan, metin kutusunda imlecin olduğu yere eklenir.
 * Beklenen: $fieldTarget (textarea id), $fieldVars (SmsTemplates::vars()).
 */
?>
<div class="sms-fields" data-sms-fields="<?= htmlspecialchars($fieldTarget) ?>"<?= !empty($fieldLive) ? ' data-live="1"' : '' ?> role="group" aria-label="Metne hazır bilgi ekle">
    <span class="sms-fields-label">Ekle:</span>
    <?php foreach ($fieldVars as $code => [$label, $sample]): ?>
    <button type="button" class="sms-chip" data-field="<?= htmlspecialchars($code) ?>" data-sample="<?= htmlspecialchars($sample) ?>">+ <?= htmlspecialchars($label) ?></button>
    <?php endforeach; ?>
</div>
<div class="sms-preview" data-sms-preview="<?= htmlspecialchars($fieldTarget) ?>" hidden><span>Örnek görünüm</span><p></p></div>
