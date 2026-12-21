<?php
/**
 * Bursluluk → Kesin Kayda Aktar.
 * Öğrenci listesindeki «Yeni Öğrenci Ekle» penceresinin aynısı (students/_new_student_window.php),
 * bursluluk bilgileri ve varsa online başvurudan doldurulmuş olarak açılır.
 * Ücret burada alınmaz: kayıttan sonra öğrenci kartının Finans sekmesinde önerilen ücret onaylanır.
 */
$base       = defined('APP_BASE') ? APP_BASE : '';
$money      = [BurslulukController::class, 'money'];
$sid        = (int) $s['id'];
$fees       = $fees ?? [];
$kayitTuru  = (string) ($kayitTuru ?? 'YAZ+KIŞ');
$h          = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$feeText    = static function (float $v) use ($money): string {
    return $v > 0 ? $money($v) : 'öneri yok';
};

ob_start();
?>
<div class="ns-burs-notice">
    <div class="ns-burs-row">
        <label class="form-label" for="nsBursKayitTuru">Kayıt türü <span class="req">*</span></label>
        <select name="kayit_turu" id="nsBursKayitTuru" class="form-control" data-buyuk-harf="hayir">
            <?php foreach ($kayitTurleri as $tur): ?>
                <option value="<?= $h($tur) ?>" data-fee="<?= $h($feeText((float) ($fees[$tur] ?? 0))) ?>" <?= $tur === $kayitTuru ? 'selected' : '' ?>><?= $h($tur) ?></option>
            <?php endforeach; ?>
        </select>
        <span>Önerilen ücret: <strong id="nsBursFee"><?= $h($feeText((float) ($fees[$kayitTuru] ?? 0))) ?></strong></span>
    </div>
    <div class="form-error" data-err-for="kayit_turu"><?= $h($modalErrors['kayit_turu'] ?? '') ?></div>
    <div class="ns-burs-help">
        Kayıttan sonra öğrencinin Finans sekmesi açılır; ücreti orada kontrol edip kaydedersiniz.
        <?php if (!empty($application)): ?>
            TC, okul ve veli bilgileri aynı ad ve telefonla yapılmış online başvurudan alındı.
        <?php else: ?>
            Aynı ad ve telefonla online başvuru bulunamadı; TC ve okul bilgisini elle girin.
        <?php endif; ?>
    </div>
    <?php if ((int) ($s['kayit_durumu'] ?? 0) === 1): ?>
        <div class="ns-burs-warn">
            Bu öğrenci bursluluk listesinde zaten KAYITLI görünüyor
            (<?= $h($s['kayit_turu'] ?: 'tür belirtilmemiş') ?>). Aynı öğrenciyi iki kez eklememek için öğrenci listesine bakın.
        </div>
    <?php endif; ?>
</div>
<?php
$nsNotice = ob_get_clean();

$nsOpt = [
    'action'    => $base . '/panel/bursluluk/ogrenci/' . $sid . '/kesin-kayit',
    'title'     => 'Kesin Kayda Aktar',
    'subtitle'  => (string) $s['ad_soyad'] . ' · ' . (string) $s['sinif'] . ((int) ($s['burs_orani'] ?? 0) > 0 ? ' · Burs %' . (int) $s['burs_orani'] : ''),
    'submit'    => 'Kayda Al',
    'notice'    => $nsNotice,
    'tc_renew'  => false,
    'close_url' => $base . '/panel/bursluluk/ogrenci/' . $sid,
];
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div class="burs-card">
        <div class="burs-card-head">
            <h3>Kesin Kayda Aktar — <?= $h($s['ad_soyad']) ?></h3>
        </div>
        <div class="burs-card-body">
            <p style="margin:0 0 12px">Öğrenci kayıt penceresi bursluluk bilgileriyle doldurulmuş olarak açılır.</p>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" id="openNewStudentBtn" class="burs-btn burs-btn-blue burs-btn-sm">Kayıt penceresini aç</button>
                <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= $sid ?>" class="burs-btn burs-btn-sm">&#8592; Öğrenci profiline dön</a>
            </div>
        </div>
    </div>
</div>

<?php require APP_ROOT . '/app/panel/views/students/_new_student_window.php'; ?>

<script>
(function () {
    var sel = document.getElementById('nsBursKayitTuru');
    var out = document.getElementById('nsBursFee');
    if (sel && out) {
        sel.addEventListener('change', function () {
            var opt = sel.options[sel.selectedIndex];
            out.textContent = opt ? (opt.getAttribute('data-fee') || '') : '';
        });
    }
})();
</script>
