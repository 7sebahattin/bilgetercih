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
            <p>INFORMATION_SCHEMA canlı durum denetimi ile idempotent şema ve seed yönetimi</p>
        </div>
        <div class="page-header-right">
            <span class="badge badge-<?= $pendingCount > 0 ? 'amber' : 'green' ?>" style="padding:.45rem .85rem;font-size:.82rem">
                <?= (int) $appliedCount ?> / <?= count($cards) ?> Uygulandı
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

    <div class="card-row" style="margin-bottom:0">
        <?php foreach ($cards as $card):
            $isApplied = !empty($card['applied']);
        ?>
        <div class="card" style="display:flex;flex-direction:column;border-left:4px solid <?= $isApplied ? 'var(--success)' : 'var(--warning)' ?>">
            <div class="card-header">
                <div>
                    <div class="text-xs text-muted mb-1"><code><?= $e($card['key']) ?></code></div>
                    <h2 class="card-title"><?= $e($card['title']) ?></h2>
                </div>
                <span class="badge badge-<?= $isApplied ? 'green' : 'amber' ?>">
                    <?= $isApplied ? 'Uygulandı' : 'Bekliyor' ?>
                </span>
            </div>

            <div class="card-body" style="flex:1;display:flex;flex-direction:column;gap:.75rem">
                <p class="text-sm text-muted" style="margin:0">
                    <?= $e($card['description']) ?>
                </p>

                <div style="padding:.65rem .8rem;border-radius:var(--r-sm);background:var(--content-bg);border:1px solid var(--border);font-size:.82rem">
                    <div class="text-xs fw-600 text-muted mb-1">Canlı INFORMATION_SCHEMA Durumu</div>
                    <div class="<?= $isApplied ? 'text-success' : 'text-warning' ?> fw-600">
                        <?= $e($card['detail']) ?>
                    </div>
                </div>
            </div>

            <div class="card-footer d-flex justify-between align-center" style="flex-wrap:wrap;gap:.5rem">
                <span class="text-xs text-muted">Idempotent (tekrar çalıştırılabilir)</span>
                <form method="POST" action="<?= $e($base) ?>/panel/super-admin/migrasyon/calistir" class="sa-inline-form"
                      onsubmit="return confirm('<?= $e($card['title']) ?> (<?= $e($card['key']) ?>) migrasyon kartını çalıştırmak istediğinize emin misiniz?')">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="card" value="<?= $e($card['key']) ?>">
                    <button type="submit" class="btn <?= $isApplied ? 'btn-secondary' : 'btn-primary' ?> btn-sm">
                        <?= $isApplied ? 'Tekrar Doğrula / Uygula' : 'Uygula' ?>
                    </button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

</div>
