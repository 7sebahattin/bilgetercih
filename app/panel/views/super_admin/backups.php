<?php
/**
 * Süper Admin — Veritabanı Yedekleme
 * GET  /panel/super-admin/yedek
 * POST /panel/super-admin/yedek/indir
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$extLabel = !empty($gzipSupported) ? '.sql.gz (Gzip Sıkıştırmalı)' : '.sql (Düz SQL)';
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Veritabanı Yedekleme (Saf PHP PDO)</h1>
            <p>exec() veya mysqldump gerektirmeden doğrudan PDO üzerinden tam SQL yedeği indirin</p>
        </div>
        <div class="page-header-right">
            <span class="badge badge-<?= !empty($gzipSupported) ? 'green' : 'blue' ?>" style="padding:.45rem .85rem">
                Format: <?= $e($extLabel) ?>
            </span>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <div class="alert alert-info mb-0">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
        </svg>
        <div>
            Yedekleme işlemi <code>SHOW FULL TABLES</code>, <code>SHOW CREATE TABLE</code> ve toplu <code>INSERT INTO</code>
            sorgularıyla saf PHP PDO üzerinden üretilir; paylaşımlı sunucularda da sorunsuz çalışır. Her indirme
            <code>DB_BACKUP_DOWNLOAD</code> olarak denetim günlüğüne kaydedilir.
        </div>
    </div>

    <div class="grid-2">
        <!-- Ana Veritabanı -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Ana Veritabanı</h2>
                    <span class="text-xs text-muted"><code><?= $e($mainDb['db_name']) ?></code></span>
                </div>
                <span class="badge badge-<?= $mainDb['ok'] ? 'green' : 'red' ?>">
                    <?= $mainDb['ok'] ? 'Çevrimiçi · ' . $e($mainDb['latency_ms']) . ' ms' : 'Hata' ?>
                </span>
            </div>
            <div class="card-body">
                <div class="sa-kv-list mb-4">
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Hedef Anahtarı</span>
                        <span class="sa-kv-val"><code>main</code></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Tablo Sayısı</span>
                        <span class="sa-kv-val"><?= number_format((int) $mainSummary['tables']) ?> tablo</span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Tahmini Toplam Satır</span>
                        <span class="sa-kv-val"><?= number_format((int) $mainSummary['rows']) ?> kayıt</span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Veri + İndeks Boyutu</span>
                        <span class="sa-kv-val"><?= $e(SuperAdminController::formatBytes($mainSummary['bytes'])) ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Çıktı Dosyası</span>
                        <span class="sa-kv-val"><code>bilgetercih_main_...<?= !empty($gzipSupported) ? '.sql.gz' : '.sql' ?></code></span>
                    </div>
                </div>

                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/yedek/indir">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="target" value="main">
                    <button type="submit" class="btn btn-primary w-100" <?= !$mainDb['ok'] ? 'disabled' : '' ?>>
                        Ana Veritabanı Yedeğini İndir
                    </button>
                </form>
            </div>
        </div>

        <!-- Bursluluk Veritabanı -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Bursluluk Veritabanı</h2>
                    <span class="text-xs text-muted"><code><?= $e($bursDb['db_name']) ?></code></span>
                </div>
                <span class="badge badge-<?= $bursDb['ok'] ? 'cyan' : 'red' ?>">
                    <?= $bursDb['ok'] ? 'Çevrimiçi · ' . $e($bursDb['latency_ms']) . ' ms' : 'Bağlantı Yok' ?>
                </span>
            </div>
            <div class="card-body">
                <?php if (!$bursDb['ok']): ?>
                    <div class="alert alert-warning">
                        Bursluluk veritabanına bağlanılamadı: <?= $e($bursDb['error'] ?? 'Erişim yok') ?>
                    </div>
                <?php endif; ?>

                <div class="sa-kv-list mb-4">
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Hedef Anahtarı</span>
                        <span class="sa-kv-val"><code>bursluluk</code></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Tablo Sayısı</span>
                        <span class="sa-kv-val"><?= number_format((int) $bursSummary['tables']) ?> tablo</span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Tahmini Toplam Satır</span>
                        <span class="sa-kv-val"><?= number_format((int) $bursSummary['rows']) ?> kayıt</span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Veri + İndeks Boyutu</span>
                        <span class="sa-kv-val"><?= $e(SuperAdminController::formatBytes($bursSummary['bytes'])) ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Çıktı Dosyası</span>
                        <span class="sa-kv-val"><code>bilgetercih_bursluluk_...<?= !empty($gzipSupported) ? '.sql.gz' : '.sql' ?></code></span>
                    </div>
                </div>

                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/yedek/indir">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="target" value="bursluluk">
                    <button type="submit" class="btn btn-success w-100" <?= !$bursDb['ok'] ? 'disabled' : '' ?>>
                        Bursluluk Veritabanı Yedeğini İndir
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Son Yedek İndirme Kayıtları -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Son Yedek İndirme Geçmişi</h2>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Tarih</th>
                        <th>Yönetici</th>
                        <th>Hedef</th>
                        <th>IP Adresi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recentBackups)): ?>
                    <tr><td colspan="4"><div class="empty-state"><p>Henüz indirilmiş veritabanı yedeği kaydı yok.</p></div></td></tr>
                <?php else: foreach ($recentBackups as $b):
                    $name = trim((string) (($b['first_name'] ?? '') . ' ' . ($b['last_name'] ?? '')));
                ?>
                    <tr>
                        <td class="text-sm nowrap"><?= $b['created_at'] ? date('d.m.Y H:i:s', strtotime($b['created_at'])) : '—' ?></td>
                        <td class="fw-600"><?= $name !== '' ? $e($name) : 'Admin' ?></td>
                        <td><span class="badge badge-purple no-dot"><?= $e($b['target_type'] ?? 'main') ?></span></td>
                        <td class="text-xs text-muted"><?= $e($b['ip_address'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
