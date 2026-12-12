<?php
/**
 * İl / İlçe sabit seçim alanları (v44, core/IlIlce.php) — öğrenci ekle (pencere) ve düzenle.
 *
 * Değişkenler:
 *   $ilIlceCity     string  kayıtlı / seçili il (BÜYÜK HARF; yeni kayıtta IlIlce::DEFAULT_IL)
 *   $ilIlceDistrict string  kayıtlı / seçili ilçe
 *   $ilIlceErrors   array   ['city' => hata, 'district' => hata]
 *   $ilIlceId       string  alan kimliği öneki (sayfada benzersiz)
 * Listede olmayan eski değer «(listede yok)» seçeneği olarak korunur.
 */
$ilIlceCity     = IlIlce::upper($ilIlceCity ?? '');
$ilIlceDistrict = IlIlce::upper($ilIlceDistrict ?? '');
$ilIlceErrors   = $ilIlceErrors ?? [];
$ilIlceId       = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($ilIlceId ?? 'ilIlce'));
$ilProvinces    = IlIlce::provinces();
$ilDistricts    = IlIlce::districts($ilIlceCity);
$ilEsc          = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="form-group">
    <label class="form-label" for="<?= $ilEsc($ilIlceId) ?>Il">İl</label>
    <select name="city" id="<?= $ilEsc($ilIlceId) ?>Il" class="form-control <?= isset($ilIlceErrors['city']) ? 'is-error' : '' ?>"
            data-il-sec data-ilce-hedef="<?= $ilEsc($ilIlceId) ?>Ilce">
        <option value="">— İl seçiniz —</option>
        <?php if ($ilIlceCity !== '' && !isset($ilProvinces[$ilIlceCity])): ?>
        <option value="<?= $ilEsc($ilIlceCity) ?>" selected><?= $ilEsc($ilIlceCity) ?> (listede yok)</option>
        <?php endif; ?>
        <?php foreach ($ilProvinces as $v => $label): ?>
        <option value="<?= $ilEsc($v) ?>" <?= $v === $ilIlceCity ? 'selected' : '' ?>><?= $ilEsc($label) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="form-error" data-err-for="city"><?= $ilEsc($ilIlceErrors['city'] ?? '') ?></div>
</div>
<div class="form-group">
    <label class="form-label" for="<?= $ilEsc($ilIlceId) ?>Ilce">İlçe</label>
    <select name="district" id="<?= $ilEsc($ilIlceId) ?>Ilce" class="form-control <?= isset($ilIlceErrors['district']) ? 'is-error' : '' ?>"
            <?= $ilIlceCity === '' ? 'disabled' : '' ?>>
        <option value=""><?= $ilIlceCity === '' ? '— Önce il seçiniz —' : '— İlçe seçiniz —' ?></option>
        <?php if ($ilIlceDistrict !== '' && !isset($ilDistricts[$ilIlceDistrict])): ?>
        <option value="<?= $ilEsc($ilIlceDistrict) ?>" selected><?= $ilEsc($ilIlceDistrict) ?> (listede yok)</option>
        <?php endif; ?>
        <?php foreach ($ilDistricts as $v => $label): ?>
        <option value="<?= $ilEsc($v) ?>" <?= $v === $ilIlceDistrict ? 'selected' : '' ?>><?= $ilEsc($label) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="form-error" data-err-for="district"><?= $ilEsc($ilIlceErrors['district'] ?? '') ?></div>
</div>
<?php if (empty($GLOBALS['__btIlIlceDataPrinted'])): $GLOBALS['__btIlIlceDataPrinted'] = true; ?>
<script type="application/json" id="btIlIlceData"><?= IlIlce::jsonMap() ?></script>
<script src="<?= $ilEsc(defined('APP_BASE') ? APP_BASE : '') ?>/assets/panel/js/il-ilce.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/panel/js/il-ilce.js') ?>"></script>
<?php endif; ?>
