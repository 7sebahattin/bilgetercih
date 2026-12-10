<?php
/**
 * Süper Admin — Kontrollü Migrasyon Merkezi
 * GET  /panel/super-admin/migrasyon
 * POST /panel/super-admin/migrasyon/calistir
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Kontrollü Migrasyon Merkezi</h1>
            <p>Bekleyen migrasyonlar — uygulananlar «Uygulanan Migrasyonlar» sayfasında</p>
        </div>
        <div class="page-header-right">
            <span class="badge badge-<?= $pendingCount > 0 ? 'amber' : 'green' ?>" style="padding:.45rem .85rem;font-size:.82rem">
                <?= (int) $appliedCount ?> / <?= (int) $totalCount ?> Uygulandı
                <?= $pendingCount > 0 ? '· ' . (int) $pendingCount . ' Bekliyor' : '· Tümü Hazır' ?>
            </span>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <div class="alert alert-info mb-0">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
        </svg>
        <div>
            <strong>Güvenli Kontrollü DDL Politikası:</strong>
            Sayfa yüklenirken hiçbir DDL sorgusu otomatik çalıştırılmaz. Her kart canlı <code>INFORMATION_SCHEMA</code>
            durumunu denetler; yalnızca <strong>Uygula</strong> butonuna bastığınız kart idempotent olarak çalıştırılır ve
            denetim günlüğüne (<code>MIGRATION_RUN</code>) işlenir.
        </div>
    </div>

    <?php if (empty($cards)): ?>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:2rem">
            <div style="font-size:2rem">&#9989;</div>
            <strong>Bekleyen migrasyon yok.</strong>
            <p class="text-sm text-muted" style="margin:.5rem 0 1rem">Tüm şema/seed adımları uygulanmış. Uygulananları görmek ve gerekirse tekrar doğrulamak için aşağıdaki sayfayı açın.</p>
            <a href="<?= $e($base) ?>/panel/super-admin/migrasyon/uygulanan" class="btn btn-secondary btn-sm">Uygulanan Migrasyonlar (<?= (int) $appliedCount ?>) →</a>
        </div>
    </div>
    <?php else: ?>
    <div class="card-row" style="margin-bottom:0">
        <?php foreach ($cards as $card): ?>
        <?php include __DIR__ . '/_migration_card.php'; ?>
        <?php endforeach; ?>
    </div>
    <?php if ($appliedCount > 0): ?>
    <div class="text-sm text-muted">
        <?= (int) $appliedCount ?> migrasyon zaten uygulandı ve bu listeden çıkarıldı.
        <a href="<?= $e($base) ?>/panel/super-admin/migrasyon/uygulanan">Uygulanan Migrasyonlar →</a>
    </div>
    <?php endif; ?>
    <?php endif; ?>

</div>
