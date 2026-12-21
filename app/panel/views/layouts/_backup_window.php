<?php
/**
 * Günlük yedek indirme penceresi (v67) — layouts/main.php içinden çizilir.
 * $__dbbWin: DbBackup::windowFor() sonucu (postpone_left, failed, setup).
 * Pencere paneli kapatır; yedek indirilip doğrulanınca ya da 30 dk ertelenince kalkar.
 * Yedek şifresi burada hiç yoktur (dosya şifreli gelir).
 */
$__dbbE = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$__dbbSetup = !empty($__dbbWin['setup']);
?>
<div class="dbb-overlay" id="dbbOverlay" role="dialog" aria-modal="true" aria-labelledby="dbbTitle"
     data-base="<?= $__dbbE($base) ?>"
     data-setup="<?= $__dbbSetup ? '1' : '0' ?>"
     data-failed="<?= !empty($__dbbWin['failed']) ? '1' : '0' ?>"
     data-left="<?= (int) ($__dbbWin['postpone_left'] ?? 0) ?>"
     data-folder="<?= $__dbbE(DbBackup::FOLDER_NAME) ?>"
     data-buyuk-harf="hayir" hidden>
    <div class="dbb-card">
        <div class="dbb-icon" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/></svg>
        </div>
<?php if ($__dbbSetup): ?>
        <h2 id="dbbTitle">Yedek şifresi belirlenmedi</h2>
        <p>Günlük yedek indirme penceresinin çalışması için önce bir yedek şifresi belirleyin. Şifre belirlenene kadar yöneticilere pencere çıkmaz.</p>
        <div class="dbb-btns">
            <a class="btn btn-primary" href="<?= $__dbbE($base) ?>/panel/super-admin/yedek#sifre">Yedek ayarlarına git</a>
            <button type="button" class="btn btn-secondary" data-dbb-later>Şimdi değil</button>
        </div>
<?php else: ?>
        <h2 id="dbbTitle">Bugünün yedeğini bilgisayara alın</h2>
        <p class="dbb-lead">Ana veritabanının bugünkü yedeği bilgisayarınıza kaydedilmeden panele devam edilemez. Dosya şifrelidir; yalnız yedek şifresiyle açılır.</p>
        <div class="dbb-note dbb-note-warn" data-dbb-failed hidden>Bugünkü otomatik yedek alınamadı; şimdi yeni bir yedek alınıyor.</div>

        <div class="dbb-file" data-dbb-file>
            <div class="dbb-spin" aria-hidden="true"></div>
            <span data-dbb-file-text>Yedek hazırlanıyor…</span>
        </div>

        <div class="dbb-folder" data-dbb-folder hidden>
            Kayıt yeri: <strong data-dbb-folder-name></strong><span data-dbb-folder-sub></span>
            <button type="button" class="dbb-link" data-dbb-change>Klasörü değiştir</button>
        </div>
        <div class="dbb-note" data-dbb-first hidden>
            İlk seferde açılan pencerede <strong><?= $__dbbE(DbBackup::FOLDER_HINT) ?></strong> klasörünü seçin (yoksa «Yeni klasör» ile oluşturun). Sonraki günlerde yedek bu klasöre, ay klasörü içine kendiliğinden kaydedilir.
        </div>

        <div class="dbb-msg" data-dbb-msg role="status" aria-live="polite"></div>

        <div class="dbb-btns">
            <button type="button" class="btn btn-primary" data-dbb-save disabled>Klasöre kaydet</button>
            <button type="button" class="btn btn-secondary" data-dbb-download disabled>Bilgisayara indir</button>
            <button type="button" class="btn btn-secondary" data-dbb-retry hidden>Tekrar dene</button>
            <button type="button" class="btn btn-primary" data-dbb-close hidden>Panele devam et</button>
        </div>
        <div class="dbb-foot">
            <button type="button" class="dbb-link" data-dbb-postpone hidden></button>
        </div>
<?php endif; ?>
    </div>
</div>
<script src="<?= $base ?>/assets/panel/js/backup-window.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/backup-window.js') ?>"></script>
