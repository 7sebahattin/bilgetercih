<?php
/**
 * Süper Admin — Sistem Sağlığı, Loglar & Bakım Modu
 * GET /panel/super-admin/saglik
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

$mainTotalBytes = array_sum(array_map(static fn($t) => (int) ($t['total_bytes'] ?? 0), $mainTables));
$mainTotalRows  = array_sum(array_map(static fn($t) => (int) ($t['table_rows'] ?? 0), $mainTables));
$bursTotalBytes = array_sum(array_map(static fn($t) => (int) ($t['total_bytes'] ?? 0), $bursTables));
$bursTotalRows  = array_sum(array_map(static fn($t) => (int) ($t['table_rows'] ?? 0), $bursTables));
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Sistem Sağlığı, Loglar &amp; Bakım</h1>
            <p>Veritabanı tablo boyutları, PHP/OPcache metrikleri, log kuyrukları ve bakım bayrağı yönetimi</p>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <!-- Bakım Modu + PHP & OPcache -->
    <div class="grid-2">
        <!-- Bakım Modu Formu -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Bakım Modu (<code>storage/maintenance.flag</code>)</h2>
                <?php if (!empty($maintenance['enabled'])): ?>
                    <span class="badge badge-amber">AKTİF</span>
                <?php else: ?>
                    <span class="badge badge-green">KAPALI</span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!empty($maintenance['enabled'])): ?>
                    <div class="alert alert-warning">
                        <div>
                            <strong>Bakım modu şu anda etkin.</strong><br>
                            <span class="text-xs">
                                Son güncelleyen: <?= $e($maintenance['updated_by_name'] ?? 'Admin') ?> ·
                                <?= !empty($maintenance['updated_at']) ? $e(date('d.m.Y H:i:s', strtotime($maintenance['updated_at']))) : '—' ?>
                            </span>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-sm text-muted mb-3">
                        Bakım modu açıldığında <code>storage/maintenance.flag</code> dosyası oluşturulur; kapatıldığında silinir.
                    </p>
                <?php endif; ?>

                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/bakim-modu">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="return_to" value="/panel/super-admin/saglik">
                    <input type="hidden" name="mode" value="<?= !empty($maintenance['enabled']) ? 'disable' : 'enable' ?>">

                    <?php if (empty($maintenance['enabled'])): ?>
                    <div class="form-group">
                        <label class="form-label" for="maintMsg">Bakım Mesajı (Opsiyonel)</label>
                        <textarea id="maintMsg" name="message" class="form-control" rows="2"
                                  placeholder="Sistem kısa süreli bakım çalışması nedeniyle geçici olarak hizmet dışıdır."><?= $e($maintenance['message'] ?? '') ?></textarea>
                    </div>
                    <?php endif; ?>

                    <div class="d-flex gap-2" style="flex-wrap:wrap">
                        <?php if (!empty($maintenance['enabled'])): ?>
                            <button type="submit" class="btn btn-success btn-sm">Bakım Modunu Kapat (Sil)</button>
                        <?php else: ?>
                            <button type="submit" class="btn btn-warning btn-sm"
                                    onclick="return confirm('Bakım modunu aktif etmek istediğinize emin misiniz?')">
                                Bakım Modunu Aç
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- PHP & OPcache & Disk -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">PHP, OPcache &amp; Depolama</h2>
                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/opcache-temizle" class="sa-inline-form">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="return_to" value="/panel/super-admin/saglik">
                    <button type="submit" class="btn btn-secondary btn-sm">OPcache Temizle</button>
                </form>
            </div>
            <div class="card-body">
                <div class="sa-kv-list">
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">PHP Sürümü / SAPI</span>
                        <span class="sa-kv-val"><?= $e($phpInfo['version']) ?> (<?= $e($phpInfo['sapi']) ?>)</span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Limitler (Memory / Max Exec / Upload)</span>
                        <span class="sa-kv-val"><?= $e($phpInfo['memory_limit']) ?> · <?= $e($phpInfo['max_execution_time']) ?>s · <?= $e($phpInfo['upload_max_filesize']) ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">OPcache Durumu</span>
                        <span class="sa-kv-val">
                            <?php if ($opcache['available']): ?>
                                <span class="badge badge-green">Aktif</span>
                                Hit: %<?= $e($opcache['hit_rate']) ?> · Script: <?= (int) $opcache['num_cached_scripts'] ?> / <?= (int) $opcache['max_cached_keys'] ?>
                            <?php elseif ($opcache['enabled']): ?>
                                <span class="badge badge-amber">Etkin (opcache_get_status kapalı)</span>
                            <?php else: ?>
                                <span class="badge badge-gray">Pasif</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if ($opcache['available']): ?>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">OPcache Bellek (Kullanılan / Boş / Kayıp)</span>
                        <span class="sa-kv-val">
                            <?= $e(SuperAdminController::formatBytes($opcache['used_memory'])) ?> /
                            <?= $e(SuperAdminController::formatBytes($opcache['free_memory'])) ?> /
                            <?= $e(SuperAdminController::formatBytes($opcache['wasted_memory'])) ?> (%<?= $e($opcache['wasted_pct']) ?>)
                        </span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">OPcache Hits / Misses</span>
                        <span class="sa-kv-val"><?= number_format((int) $opcache['hits']) ?> / <?= number_format((int) $opcache['misses']) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Disk Kullanımı</span>
                        <span class="sa-kv-val">
                            <?= $disk['available']
                                ? $e(SuperAdminController::formatBytes($disk['free'])) . ' boş / ' . $e(SuperAdminController::formatBytes($disk['total'])) . ' (%' . $e($disk['used_pct']) . ' dolu)'
                                : 'Ölçülemedi' ?>
                        </span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label"><code>uploads/</code> Klasörü</span>
                        <span class="sa-kv-val"><?= $e(SuperAdminController::formatBytes($uploads['bytes'])) ?> (<?= number_format((int) $uploads['files']) ?> dosya)</span>
                    </div>
                </div>
                <?php if ($disk['available']): ?>
                <div class="progress mt-3">
                    <div class="progress-bar <?= $disk['used_pct'] > 85 ? 'red' : ($disk['used_pct'] > 70 ? 'amber' : 'green') ?>"
                         style="width:<?= min(100, (float) $disk['used_pct']) ?>%"></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Veritabanı Tablo Boyutları -->
    <div class="grid-2">
        <!-- Ana DB Tabloları -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Ana DB Tabloları (<code><?= $e($mainDb['db_name']) ?></code>)</h2>
                    <span class="text-xs text-muted">
                        <?= count($mainTables) ?> tablo · ~<?= number_format($mainTotalRows) ?> satır · <?= $e(SuperAdminController::formatBytes($mainTotalBytes)) ?>
                    </span>
                </div>
                <span class="badge badge-<?= $mainDb['ok'] ? 'green' : 'red' ?>">
                    <?= $mainDb['ok'] ? $e($mainDb['latency_ms']) . ' ms' : 'Hata' ?>
                </span>
            </div>
            <div class="table-wrap" style="max-height:380px;overflow-y:auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tablo</th>
                            <th>Motor</th>
                            <th class="text-right">Satır</th>
                            <th class="text-right">Veri</th>
                            <th class="text-right">İndeks</th>
                            <th class="text-right">Toplam</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($mainTables)): ?>
                        <tr><td colspan="6" class="text-center text-muted">Tablo bilgisi alınamadı.</td></tr>
                    <?php else: foreach ($mainTables as $t): ?>
                        <tr>
                            <td><code><?= $e($t['table_name']) ?></code></td>
                            <td class="text-xs text-muted"><?= $e($t['engine'] ?? '—') ?></td>
                            <td class="text-right text-sm"><?= number_format((int) $t['table_rows']) ?></td>
                            <td class="text-right text-xs text-muted"><?= $e(SuperAdminController::formatBytes($t['data_length'])) ?></td>
                            <td class="text-right text-xs text-muted"><?= $e(SuperAdminController::formatBytes($t['index_length'])) ?></td>
                            <td class="text-right fw-600 text-sm nowrap"><?= $e(SuperAdminController::formatBytes($t['total_bytes'])) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bursluluk DB Tabloları -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Bursluluk DB Tabloları (<code><?= $e($bursDb['db_name']) ?></code>)</h2>
                    <span class="text-xs text-muted">
                        <?= count($bursTables) ?> tablo · ~<?= number_format($bursTotalRows) ?> satır · <?= $e(SuperAdminController::formatBytes($bursTotalBytes)) ?>
                    </span>
                </div>
                <span class="badge badge-<?= $bursDb['ok'] ? 'cyan' : 'red' ?>">
                    <?= $bursDb['ok'] ? $e($bursDb['latency_ms']) . ' ms' : 'Bağlantı Yok' ?>
                </span>
            </div>
            <?php if (!$bursDb['ok']): ?>
                <div class="card-body">
                    <div class="alert alert-warning mb-0">
                        Bursluluk veritabanına bağlanılamadı: <?= $e($bursDb['error'] ?? 'Bilinmeyen hata') ?>
                    </div>
                </div>
            <?php else: ?>
            <div class="table-wrap" style="max-height:380px;overflow-y:auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tablo</th>
                            <th>Motor</th>
                            <th class="text-right">Satır</th>
                            <th class="text-right">Veri</th>
                            <th class="text-right">İndeks</th>
                            <th class="text-right">Toplam</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($bursTables)): ?>
                        <tr><td colspan="6" class="text-center text-muted">Tablo bulunamadı.</td></tr>
                    <?php else: foreach ($bursTables as $t): ?>
                        <tr>
                            <td><code><?= $e($t['table_name']) ?></code></td>
                            <td class="text-xs text-muted"><?= $e($t['engine'] ?? '—') ?></td>
                            <td class="text-right text-sm"><?= number_format((int) $t['table_rows']) ?></td>
                            <td class="text-right text-xs text-muted"><?= $e(SuperAdminController::formatBytes($t['data_length'])) ?></td>
                            <td class="text-right text-xs text-muted"><?= $e(SuperAdminController::formatBytes($t['index_length'])) ?></td>
                            <td class="text-right fw-600 text-sm nowrap"><?= $e(SuperAdminController::formatBytes($t['total_bytes'])) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Log Görüntüleyiciler -->
    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title"><code>storage/deploy.log</code> (Son 50 Satır)</h2>
                    <span class="text-xs text-muted">
                        <?= $deployLog['exists'] ? $e(SuperAdminController::formatBytes($deployLog['size'])) . ($deployLog['mtime'] ? ' · ' . date('d.m.Y H:i', $deployLog['mtime']) : '') : 'Dosya henüz oluşturulmamış' ?>
                    </span>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($deployLog['lines'])): ?>
                    <div class="text-sm text-muted">Deploy günlüğü boş veya bulunmuyor.</div>
                <?php else: ?>
                    <pre class="sa-terminal"><?= $e(implode("\n", $deployLog['lines'])) ?></pre>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title"><code>storage/error.log</code> (Son 60 Satır)</h2>
                    <span class="text-xs text-muted">
                        <?= $errorLog['exists'] ? $e(SuperAdminController::formatBytes($errorLog['size'])) . ($errorLog['mtime'] ? ' · ' . date('d.m.Y H:i', $errorLog['mtime']) : '') : 'Dosya henüz oluşturulmamış' ?>
                    </span>
                </div>
                <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/error-log-temizle" class="sa-inline-form"
                      onsubmit="return confirm('storage/error.log dosyasını tamamen sıfırlamak istediğinize emin misiniz?')">
                    <?= CSRF::field() ?>
                    <button type="submit" class="btn btn-danger btn-sm">Logu Sıfırla</button>
                </form>
            </div>
            <div class="card-body">
                <?php if (empty($errorLog['lines'])): ?>
                    <div class="text-sm text-muted">Hata günlüğü boş.</div>
                <?php else: ?>
                    <pre class="sa-terminal"><?= $e(implode("\n", $errorLog['lines'])) ?></pre>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>
