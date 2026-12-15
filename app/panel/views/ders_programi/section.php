<?php
/**
 * Ders Programı — Bölüm sayfası (v46: yapım aşamasında)
 * Değişkenler: $slug, $section
 */
$base = $base ?? (defined('APP_BASE') ? APP_BASE : '');
?>
<div class="dp-wrap">
    <div class="dp-page-head">
        <a href="<?= htmlspecialchars($base) ?>/panel/ders-programi" class="btn btn-secondary btn-sm dp-back">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
            Menüye dön
        </a>
        <div class="dp-crumb">Ders Programı <span aria-hidden="true">›</span> <?= htmlspecialchars($section['title']) ?></div>
    </div>

    <div class="card dp-empty">
        <span class="dp-tile-icon dp-tone-<?= htmlspecialchars($section['tone']) ?>"><?= DersProgramiController::icon($section['icon'], 40) ?></span>
        <h1 class="dp-empty-title"><?= htmlspecialchars($section['title']) ?></h1>
        <p class="dp-empty-text">Bu bölüm yapım aşamasında. İçeriği ve çalışma mantığı sırayla eklenecek.</p>
        <a href="<?= htmlspecialchars($base) ?>/panel/ders-programi" class="btn btn-primary">Ders Programı menüsüne dön</a>
    </div>
</div>
