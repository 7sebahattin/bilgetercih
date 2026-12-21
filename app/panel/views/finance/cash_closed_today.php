<?php
/**
 * Kasa — bugün kapalı (kısıtlı muhasebeci görünümü, v73)
 * Muhasebeci bugünü kapattıktan sonra kapalı güne ya da geçmiş günlere erişemez.
 */
?>
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Kasa</h1>
        <div class="text-sm text-muted">Günlük kasa defteri</div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="alert alert-info" style="margin-bottom:1rem">
            Bugünün (<?= date('d.m.Y') ?>) kasa günü kapatılmıştır. Kapanan gün ve geçmiş defter sayfaları yalnız kurum müdürü, Süper Admin ve kurucu tarafından görüntülenir.
        </div>
        <p class="text-sm text-muted" style="margin:0">
            Yeni bir işlem ya da düzeltme gerekiyorsa kurum müdürünün günü yeniden açması gerekir.
        </p>
    </div>
</div>
