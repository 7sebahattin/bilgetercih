<?php
/**
 * Ders Programı — kurulum / bilgi ekranı (migrasyon kartı çalışmadı, dönem yok ya da hata)
 * Değişkenler: $reason ('migration'|'term'|'error'), $isAdmin, $detail (yalnız error)
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="dp-wrap">
    <div class="dp-heading">
        <h1 class="dp-title">HAFTALIK DERS PROGRAMI</h1>
        <div class="dp-subtitle"><?= $h($institution) ?></div>
    </div>
    <div class="card dp-empty">
        <span class="dp-tile-icon dp-tone-amber"><?= DersProgramiController::icon('settings', 36) ?></span>
        <?php if ($reason === 'migration'): ?>
            <h2 class="dp-empty-title">Ders Programı henüz kurulmadı</h2>
            <p class="dp-empty-text">
                Modülün tabloları <strong>Süper Admin › Migrasyon Merkezi › «Ders Programı»</strong> kartıyla kurulur.
                Kart çalıştırılınca bu ekran açılır; mevcut ders, şube ve öğretmen kayıtlarına dokunulmaz.
            </p>
            <?php if (!empty($isAdmin)): ?>
            <a href="<?= $h($base) ?>/panel/super-admin/migrasyon" class="btn btn-primary">Migrasyon Merkezi'ni aç</a>
            <?php endif; ?>
        <?php elseif ($reason === 'term'): ?>
            <h2 class="dp-empty-title">Çalışılan dönem yok</h2>
            <p class="dp-empty-text">Program döneme bağlıdır. Önce bir dönem açın ya da sol menüden çalışılacak dönemi seçin.</p>
        <?php else: ?>
            <h2 class="dp-empty-title">Ders programı açılamadı</h2>
            <p class="dp-empty-text">Bir hata oluştu, program değişmedi. Sayfayı yenileyip tekrar deneyin.<?= $h($detail ?? '') ?></p>
        <?php endif; ?>
        <a href="<?= $h($base) ?>/panel/program" class="btn btn-secondary">Haftalık Program ekranına git</a>
    </div>
</div>
