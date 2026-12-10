<?php
/** Migrasyon kartı (bekleyen / uygulanan listelerinde ortak). Beklenen değişkenler: $card, $e, $base */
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
