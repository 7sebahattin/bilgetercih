<?php
/**
 * Ders Programı — Menü ekranı (v46)
 * Üstte Ayarlar (pencere), altında 15 bölüm düğmesi (3 satır × 5).
 * Değişkenler: $sections, $institution
 */
$base = $base ?? (defined('APP_BASE') ? APP_BASE : '');
?>
<div class="dp-wrap">
    <div class="dp-topbar">
        <button type="button" class="dp-tool" data-modal-open="dpAyarlarModal">
            <span class="dp-tool-icon"><?= DersProgramiController::icon('settings', 26) ?></span>
            <span class="dp-tool-label">Ayarlar</span>
        </button>
        <a href="<?= htmlspecialchars($base) ?>/panel/program" class="dp-tool dp-tool-link" title="Şubelere tek tek ders girilen mevcut ekran">
            <span class="dp-tool-icon"><?= DersProgramiController::icon('grid', 26) ?></span>
            <span class="dp-tool-label">Haftalık Program</span>
        </a>
    </div>

    <div class="dp-heading">
        <h1 class="dp-title">HAFTALIK DERS PROGRAMI</h1>
        <div class="dp-subtitle"><?= htmlspecialchars($institution) ?></div>
    </div>

    <nav class="dp-grid" aria-label="Ders Programı bölümleri">
        <?php foreach ($sections as $slug => $s): ?>
        <a class="dp-tile dp-tone-<?= htmlspecialchars($s['tone']) ?>"
           href="<?= htmlspecialchars($base) ?>/panel/ders-programi/<?= htmlspecialchars($slug) ?>">
            <span class="dp-tile-icon"><?= DersProgramiController::icon($s['icon'], 40) ?></span>
            <span class="dp-tile-label">
                <?php foreach ($s['lines'] as $line): ?>
                <span><?= htmlspecialchars($line) ?></span>
                <?php endforeach; ?>
            </span>
        </a>
        <?php endforeach; ?>
    </nav>
</div>

<?php include __DIR__ . '/_ayarlar_modal.php'; ?>
