<?php
/**
 * cPanel › Cron Jobs kurulum kutusu (v99): zaman ve komut ayrı, her biri kendi «Kopyala» düğmesiyle.
 * Beklenen: $cronBox = CronLine::build(...). Kopyalama panel.js `[data-cron-copy]` ile çalışır.
 * Aynı görünüm ders-programi.js `cronBoxHtml()` içinde de üretilir; ikisini birlikte değiştirin.
 */
$cbE = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cb = $cronBox ?? null;
if (!is_array($cb) || empty($cb['command'])) {
    return;
}
?>
<div class="cron-box" data-cron-box="<?= $cbE($cb['every']) ?>">
    <div class="cron-box-step">
        <span class="cron-box-num">1</span>
        <div>
            <strong>Zaman (<?= $cbE($cb['label']) ?>)</strong>
            <span class="cron-box-text">cPanel › Cron Jobs › <em>Add New Cron Job</em> bölümünde <em>Common Settings</em> listesinden
                <strong class="cron-box-preset"><?= $cbE($cb['preset']) ?></strong> seçin. Alttaki kutular kendiliğinden böyle dolar; listede yoksa kutulara elle yazın.</span>
        </div>
    </div>
    <div class="cron-box-fields">
        <?php foreach ($cb['fields'] as $key => $val): $lbl = $cb['field_labels'][$key] ?? [$key, $key]; ?>
        <div class="cron-field">
            <span class="cron-field-label"><?= $cbE($lbl[0]) ?> <small><?= $cbE($lbl[1]) ?></small></span>
            <code class="cron-field-val"><?= $cbE($val) ?></code>
            <button type="button" class="btn btn-secondary btn-xs" data-cron-copy="<?= $cbE($val) ?>" aria-label="<?= $cbE($lbl[1]) ?> değerini kopyala">Kopyala</button>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="cron-box-step">
        <span class="cron-box-num">2</span>
        <div>
            <strong>Komut</strong>
            <span class="cron-box-text"><em>Command</em> kutusuna yalnız şunu yapıştırın. Başına yıldız (<code>*</code>) eklemeyin, sonra <em>Add New Cron Job</em> düğmesine basın.</span>
        </div>
    </div>
    <div class="cron-box-cmd">
        <code><?= $cbE($cb['command']) ?></code>
        <button type="button" class="btn btn-secondary btn-sm" data-cron-copy="<?= $cbE($cb['command']) ?>">Kopyala</button>
    </div>
</div>
