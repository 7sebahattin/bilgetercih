<?php
/**
 * Ders Programı — Menü ekranı (1. aşama tanımlar, 2. aşama ders dağıtımı, 3. aşama program ızgarası,
 * 4. aşama otomat, 5. aşama yayınlama + yedekleme)
 * Üstte araçlar (Geri al, Yinele, İşlem geçmişi, Ayarlar), altında 3 satırda 11 düğme.
 * Pencerelerin içi assets/panel/js/ders-programi.js ile çizilir; veri #dpBoot içinde.
 * Değişkenler: $sections, $institution, $boot
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

/** Pencere kabuğu: başlık + JS'in dolduracağı gövde. */
$window = static function (string $id, string $title, string $size, string $icon) use ($h): void { ?>
<div id="<?= $h($id) ?>" class="modal-backdrop dp-win-backdrop" role="dialog" aria-modal="true" aria-labelledby="<?= $h($id) ?>Title" data-static-backdrop="1">
    <div class="modal dp-win dp-win-<?= $h($size) ?>">
        <div class="modal-header dp-win-head">
            <h3 class="modal-title dp-win-title" id="<?= $h($id) ?>Title">
                <span class="dp-win-title-icon"><?= DersProgramiController::icon($icon, 20) ?></span>
                <?= $h($title) ?>
            </h3>
            <button type="button" class="modal-close" data-dp-close aria-label="Kapat">
                <svg viewBox="0 0 24 24" fill="none" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="dp-win-content" data-dp-body></div>
    </div>
</div>
<?php };
?>
<div class="dp-wrap" id="dpApp" data-base="<?= $h($base) ?>">
    <div class="dp-topbar">
        <div class="dp-term" title="Program çalışılan döneme aittir">
            <span class="dp-term-label">Dönem</span>
            <span class="dp-term-name"><?= $h($boot['term']['name'] ?: '—') ?></span>
        </div>
        <div class="dp-tools" role="toolbar" aria-label="Ders programı araçları">
            <button type="button" class="dp-tool" data-dp-action="geri_al" title="Geri al (Ctrl+Z)" disabled>
                <span class="dp-tool-icon"><?= DersProgramiController::icon('undo', 22) ?></span>
                <span class="dp-tool-label">Geri al</span>
            </button>
            <button type="button" class="dp-tool" data-dp-action="yinele" title="Yinele (Ctrl+Y)" disabled>
                <span class="dp-tool-icon"><?= DersProgramiController::icon('redo', 22) ?></span>
                <span class="dp-tool-label">Yinele</span>
            </button>
            <button type="button" class="dp-tool" data-dp-open="gecmis" title="Yapılan değişikliklerin listesi">
                <span class="dp-tool-icon"><?= DersProgramiController::icon('history', 22) ?></span>
                <span class="dp-tool-label">İşlem geçmişi</span>
            </button>
            <?php if (!empty($boot['yayin']['ready'])): ?>
            <button type="button" class="dp-tool dp-tool-publish" data-dp-open="yayinla" title="Programı kaydedip öğretmen, öğrenci ve velilere yayınla">
                <span class="dp-tool-icon"><?= DersProgramiController::icon('publish', 22) ?></span>
                <span class="dp-tool-label">Kaydet ve yayınla</span>
            </button>
            <?php endif; ?>
            <button type="button" class="dp-tool dp-tool-main" data-dp-open="ayarlar" title="Programın genel ayarları">
                <span class="dp-tool-icon"><?= DersProgramiController::icon('settings', 22) ?></span>
                <span class="dp-tool-label">Ayarlar</span>
            </button>
        </div>
    </div>

    <div class="dp-heading">
        <h1 class="dp-title">HAFTALIK DERS PROGRAMI</h1>
        <div class="dp-subtitle"><?= $h($institution) ?></div>
    </div>

    <div class="dp-presence" id="dpPresence" hidden role="status"></div>
    <div class="dp-mobile-note" role="note">
        <?= DersProgramiController::icon('board', 20) ?>
        <span>Düzenleme pencereleri bilgisayarda açılır. Bilgi Panosu ve İşlem Geçmişi telefonda da açılır.</span>
    </div>

    <?php foreach ($sections as $group): ?>
    <section class="dp-group" aria-label="<?= $h($group['title']) ?>">
        <h2 class="dp-group-title"><?= $h($group['title']) ?></h2>
        <div class="dp-grid">
            <?php foreach ($group['items'] as $slug => $s): $ready = $s['stage'] <= DersProgramiController::STAGE; ?>
            <button type="button" class="dp-tile dp-tone-<?= $h($s['tone']) ?><?= $ready ? '' : ' dp-tile-later' ?>"
                    <?php if ($ready): ?>data-dp-open="<?= $h($slug) ?>"<?php else: ?>data-dp-later="<?= (int) $s['stage'] ?>"<?php endif; ?>
                    title="<?= $h($s['title']) ?>">
                <span class="dp-tile-icon"><?= DersProgramiController::icon($s['icon'], 50) ?></span>
                <span class="dp-tile-label">
                    <?php foreach ($s['lines'] as $line): ?><span><?= $h($line) ?></span><?php endforeach; ?>
                </span>
                <?php if (!$ready): ?>
                <span class="dp-tile-badge"><?= (int) $s['stage'] ?>. aşama</span>
                <?php endif; ?>
            </button>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>

    <p class="dp-foot">
        Yayındaki programın şube ve öğretmen görünümü:
        <a href="<?= $h($base) ?>/panel/program">Haftalık Program</a>
        <span class="dp-muted">(ilk yayından sonra oradaki tek tek ders girişi kapanır)</span>
    </p>
</div>

<?php
$window('dpWinAyarlar', 'Ayarlar', 'sm', 'settings');
$window('dpWinDersler', 'Dersler', 'lg', 'book');
$window('dpWinSiniflar', 'Sınıflar', 'md', 'group');
$window('dpWinOgretmenler', 'Öğretmenler', 'lg', 'teacher');
$window('dpWinGunluk', 'Günlük Ders Sayıları', 'lg', 'clock');
$window('dpWinSaatler', 'Günler ve Saatler', 'md', 'bell');
$window('dpWinOkutulan', 'Sınıflarda Okutulan Dersler', 'xl', 'board');
$window('dpWinAtama', 'Öğretmenlere Ders Atanması', 'xl', 'assign');
$window('dpWinProgram', 'Ders Programları', 'xl', 'tgrid');
$window('dpWinYeniTablo', 'Yeni Tablo Oluşturulması', 'sm', 'newtable');
$window('dpWinPano', 'Bilgi Panosu', 'xl', 'pin');
// Alt pencereler (üsttekilerin önünde açılır; DOM sırası katmanı belirler)
$window('dpWinKopyala', 'Ders Kopyala', 'md', 'board');
$window('dpWinOrtak', 'Ortak Ders Tanımlama', 'xl', 'group');
$window('dpWinBos', 'Boş Dersler', 'md', 'assign');
$window('dpWinOzel', 'Öğretmene Özel Ayarlar', 'sm', 'teacher');
$window('dpWinSil', 'Programı Sil', 'sm', 'tgrid');
$window('dpWinOtomat', 'Otomat', 'md', 'bolt');
$window('dpWinRapor', 'Yerleşmeyen Dersler', 'lg', 'report');
$window('dpWinOtomatAyar', 'Otomat Ayarları', 'md', 'settings');
$window('dpWinGecmis', 'İşlem Geçmişi', 'md', 'history');
$window('dpWinYayinla', 'Kaydet ve Yayınla', 'md', 'publish');
$window('dpWinYedekleme', 'Yedekleme', 'lg', 'backup');
$window('dpWinBaski', 'Baskı Önizleme', 'xl', 'print');
$window('dpWinExcel', "Excel'e Aktar", 'sm', 'sheet');
?>
<script type="application/json" id="dpBoot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
