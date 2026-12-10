<?php
/**
 * Süper Admin — Uygulanan Migrasyonlar (Migrasyon Merkezi'nden ayrılan, tamamlanmış kartlar)
 * GET /panel/super-admin/migrasyon/uygulanan
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Uygulanan Migrasyonlar</h1>
            <p>Canlı INFORMATION_SCHEMA denetiminde tamamlanmış görünen kartlar; gerekirse tekrar doğrulanabilir</p>
        </div>
        <div class="page-header-right">
            <span class="badge badge-green" style="padding:.45rem .85rem;font-size:.82rem"><?= (int) $appliedCount ?> / <?= (int) $totalCount ?> Uygulandı</span>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <?php if (empty($cards)): ?>
    <div class="alert alert-info mb-0">Henüz uygulanmış migrasyon görünmüyor. Bekleyenler için <a href="<?= $e($base) ?>/panel/super-admin/migrasyon">Migrasyon Merkezi</a>'ni kullanın.</div>
    <?php else: ?>
    <div class="card-row" style="margin-bottom:0">
        <?php foreach ($cards as $card): ?>
        <?php include __DIR__ . '/_migration_card.php'; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>
