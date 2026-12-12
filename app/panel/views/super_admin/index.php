<?php
/**
 * Süper Admin Kontrol Kulesi — Ana Sayfa
 * GET /panel/super-admin
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="sa-wrap">

    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Süper Admin Kontrol Kulesi</h1>
            <p>Sistem sağlığı, veritabanı gecikmeleri, migrasyon durumu, oturumlar ve kritik denetim kayıtları</p>
        </div>
        <div class="page-header-right">
            <a href="<?= $e($base) ?>/panel/super-admin/migrasyon" class="btn btn-secondary btn-sm">
                Migrasyon Merkezi <?= $pendingMigrations > 0 ? '(' . (int) $pendingMigrations . ' bekleyen)' : '' ?>
            </a>
            <a href="<?= $e($base) ?>/panel/super-admin/yedek" class="btn btn-primary btn-sm">DB Yedek Al</a>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <!-- KPI Kartları -->
    <div class="stats-grid mb-0">
        <!-- Ana DB -->
        <div class="stat-card <?= $mainDb['ok'] ? 'green' : 'red' ?>">
            <div class="stat-card-icon <?= $mainDb['ok'] ? 'green' : 'red' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
            </div>
            <div class="stat-card-label">Ana Veritabanı</div>
            <div class="stat-card-value"><?= $mainDb['ok'] ? $e($mainDb['latency_ms']) . ' ms' : 'Hata' ?></div>
            <div class="stat-card-sub">
                <code><?= $e($mainDb['db_name']) ?></code> · <?= $mainDb['ok'] ? 'Bağlı' : $e($mainDb['error']) ?>
            </div>
        </div>

        <!-- Bursluluk DB -->
        <div class="stat-card <?= $bursDb['ok'] ? 'cyan' : 'red' ?>">
            <div class="stat-card-icon <?= $bursDb['ok'] ? 'cyan' : 'red' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
            </div>
            <div class="stat-card-label">Bursluluk DB</div>
            <div class="stat-card-value"><?= $bursDb['ok'] ? $e($bursDb['latency_ms']) . ' ms' : 'Kapalı' ?></div>
            <div class="stat-card-sub">
                <code><?= $e($bursDb['db_name']) ?></code> · <?= $bursDb['ok'] ? 'Bağlı' : 'Erişilemedi' ?>
            </div>
        </div>

        <!-- PHP & OPcache -->
        <div class="stat-card <?= !empty($opcache['enabled']) ? 'blue' : 'amber' ?>">
            <div class="stat-card-icon <?= !empty($opcache['enabled']) ? 'blue' : 'amber' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
            </div>
            <div class="stat-card-label">PHP &amp; OPcache</div>
            <div class="stat-card-value"><?= $e($phpVersion) ?></div>
            <div class="stat-card-sub">
                OPcache: <?= !empty($opcache['enabled']) ? 'Aktif' . ($opcache['hit_rate'] !== null ? ' (%' . $e($opcache['hit_rate']) . ')' : '') : 'Pasif' ?>
            </div>
        </div>

        <!-- Disk & Uploads -->
        <div class="stat-card purple">
            <div class="stat-card-icon purple">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
            </div>
            <div class="stat-card-label">Disk Boş / uploads/</div>
            <div class="stat-card-value"><?= $disk['available'] ? $e(SuperAdminController::formatBytes($disk['free'])) : '—' ?></div>
            <div class="stat-card-sub">
                uploads: <?= $e(SuperAdminController::formatBytes($uploads['bytes'])) ?> (<?= (int) $uploads['files'] ?> dosya)
            </div>
        </div>

        <!-- Aktif Oturumlar -->
        <div class="stat-card blue">
            <div class="stat-card-icon blue">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </div>
            <div class="stat-card-label">Aktif Token Oturumu</div>
            <div class="stat-card-value"><?= number_format((int) $activeSessions) ?></div>
            <div class="stat-card-sub">
                <a href="<?= $e($base) ?>/panel/super-admin/oturumlar">Oturumları yönet →</a>
            </div>
        </div>

        <!-- Bekleyen Migrasyon -->
        <div class="stat-card <?= $pendingMigrations > 0 ? 'amber' : 'green' ?>">
            <div class="stat-card-icon <?= $pendingMigrations > 0 ? 'amber' : 'green' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/></svg>
            </div>
            <div class="stat-card-label">Bekleyen Migrasyon</div>
            <div class="stat-card-value"><?= (int) $pendingMigrations ?> / <?= (int) $totalMigrations ?></div>
            <div class="stat-card-sub">
                <a href="<?= $e($base) ?>/panel/super-admin/migrasyon">
                    <?= $pendingMigrations > 0 ? 'Kartları incele →' : 'Tüm kartlar güncel →' ?>
                </a>
            </div>
        </div>
    </div>

    <?php $ov = $overview ?? ['students'=>0,'pending'=>0,'overdue'=>0,'roles'=>[],'users'=>0]; ?>
    <!-- İş KPI'ları (eski Admin Dashboard) -->
    <div class="stats-grid mb-0">
        <div class="stat-card blue">
            <div class="stat-card-label">Aktif Kullanıcı</div>
            <div class="stat-card-value"><?= number_format((int) $ov['users']) ?></div>
            <div class="stat-card-sub"><a href="<?= $e($base) ?>/panel/super-admin/kullanicilar">Kullanıcıları yönet →</a></div>
        </div>
        <div class="stat-card green">
            <div class="stat-card-label">Aktif Öğrenci (dönem)</div>
            <div class="stat-card-value"><?= number_format((int) $ov['students']) ?></div>
            <div class="stat-card-sub">Şubeye kayıtlı öğrenci</div>
        </div>
        <div class="stat-card amber">
            <div class="stat-card-label">Bekleyen Taksit</div>
            <div class="stat-card-value"><?= number_format((int) $ov['pending']) ?></div>
            <div class="stat-card-sub">Ödeme bekleyen kayıt</div>
        </div>
        <div class="stat-card red">
            <div class="stat-card-label">Gecikmiş Taksit</div>
            <div class="stat-card-value"><?= number_format((int) $ov['overdue']) ?></div>
            <div class="stat-card-sub stat-trend-down">Acil takip gerekli</div>
        </div>
    </div>

    <!-- Bakım Modu + Log Özeti -->
    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Sistem Durumu &amp; Hızlı Aksiyonlar</h2>
                <?php if (!empty($maintenance['enabled'])): ?>
                    <span class="badge badge-amber">Bakım Modu Açık</span>
                <?php else: ?>
                    <span class="badge badge-green">Normal Çalışma</span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="sa-kv-list mb-3">
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Bakım Bayrağı</span>
                        <span class="sa-kv-val"><code>storage/maintenance.flag</code> (<?= !empty($maintenance['enabled']) ? 'Mevcut' : 'Yok' ?>)</span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">PHP SAPI</span>
                        <span class="sa-kv-val"><?= $e($phpSapi) ?></span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">OPcache Script / Hit</span>
                        <span class="sa-kv-val">
                            <?= $opcache['available']
                                ? (int) $opcache['num_cached_scripts'] . ' script · %' . $e($opcache['hit_rate'])
                                : ($opcache['enabled'] ? 'Aktif (API kısıtlı)' : 'Kapalı') ?>
                        </span>
                    </div>
                    <div class="sa-kv-row">
                        <span class="sa-kv-label">Çöp Kutusu Bekleyen</span>
                        <span class="sa-kv-val"><a href="<?= $e($base) ?>/panel/super-admin/cop"><?= (int) $trashCount ?> kayıt</a></span>
                    </div>
                </div>

                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/bakim-modu" class="sa-inline-form"
                          onsubmit="return confirm('Bakım modunu <?= !empty($maintenance['enabled']) ? 'kapatmak' : 'açmak' ?> istediğinize emin misiniz?')">
                        <?= CSRF::field() ?>
                        <input type="hidden" name="return_to" value="/panel/super-admin">
                        <button type="submit" class="btn <?= !empty($maintenance['enabled']) ? 'btn-success' : 'btn-warning' ?> btn-sm">
                            <?= !empty($maintenance['enabled']) ? 'Bakım Modunu Kapat' : 'Bakım Modunu Aç' ?>
                        </button>
                    </form>

                    <form data-buyuk-harf="hayir" method="POST" action="<?= $e($base) ?>/panel/super-admin/opcache-temizle" class="sa-inline-form">
                        <?= CSRF::field() ?>
                        <input type="hidden" name="return_to" value="/panel/super-admin">
                        <button type="submit" class="btn btn-secondary btn-sm">OPcache Temizle</button>
                    </form>

                    <a href="<?= $e($base) ?>/panel/super-admin/saglik" class="btn btn-ghost btn-sm">Tüm Detaylar →</a>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Günlük Özeti (deploy.log &amp; error.log)</h2>
                <a href="<?= $e($base) ?>/panel/super-admin/saglik" class="btn btn-secondary btn-sm">Tam Loglar</a>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="d-flex justify-between align-center mb-1">
                        <span class="text-sm fw-600"><code>storage/deploy.log</code></span>
                        <span class="text-xs text-muted">
                            <?= $deployLogTail['exists'] ? $e(SuperAdminController::formatBytes($deployLogTail['size'])) : 'Dosya yok' ?>
                        </span>
                    </div>
                    <?php if (!empty($deployLogTail['lines'])): ?>
                        <pre class="sa-terminal" style="max-height:110px"><?= $e(implode("\n", $deployLogTail['lines'])) ?></pre>
                    <?php else: ?>
                        <div class="text-xs text-muted">Henüz deploy kaydı bulunmuyor.</div>
                    <?php endif; ?>
                </div>

                <div>
                    <div class="d-flex justify-between align-center mb-1">
                        <span class="text-sm fw-600"><code>storage/error.log</code></span>
                        <span class="text-xs text-muted">
                            <?= $errorLogTail['exists'] ? $e(SuperAdminController::formatBytes($errorLogTail['size'])) : 'Dosya yok' ?>
                        </span>
                    </div>
                    <?php if (!empty($errorLogTail['lines'])): ?>
                        <pre class="sa-terminal" style="max-height:110px"><?= $e(implode("\n", $errorLogTail['lines'])) ?></pre>
                    <?php else: ?>
                        <div class="text-xs text-muted">Hata günlüğü temiz.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($portalCards)): ?>
    <!-- 4+1 Portal Özeti -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">4+1 Portal Dağılımı</h2>
            <a href="<?= $e($base) ?>/panel/super-admin/roller" class="btn btn-secondary btn-sm">Rol &amp; Yetki Matrisi</a>
        </div>
        <div class="card-body">
            <div class="stats-grid mb-0" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr))">
                <?php foreach ($portalCards as $pc): ?>
                <div style="padding:.875rem;border:1px solid var(--border);border-radius:var(--r-md);background:var(--content-bg)">
                    <div class="text-xs text-muted fw-600"><?= $e($pc['key']) ?></div>
                    <div class="fw-700 mt-1"><?= $e($pc['label']) ?></div>
                    <div class="text-lg fw-700 text-primary mt-1"><?= (int) $pc['users'] ?> kullanıcı</div>
                    <div class="text-xs text-muted mt-1">
                        <?= !empty($pc['roles']) ? $e(implode(', ', $pc['roles'])) : 'Rol atanmamış' ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($ov['roles'])): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Kullanıcı Rolleri</h2>
            <a href="<?= $e($base) ?>/panel/super-admin/roller" class="btn btn-secondary btn-sm">Roller &amp; Yetkiler</a>
        </div>
        <div class="card-body">
            <?php foreach ($ov['roles'] as $row): $pct = $ov['users'] > 0 ? round($row['cnt'] / $ov['users'] * 100) : 0; ?>
            <div style="margin-bottom:.75rem">
                <div class="d-flex align-center justify-between mb-1">
                    <span class="text-sm fw-600"><?= $e($row['label']) ?></span>
                    <span class="badge badge-blue no-dot"><?= (int) $row['cnt'] ?></span>
                </div>
                <div class="progress"><div class="progress-bar" style="width:<?= (int) $pct ?>%;background:<?= $e($row['color_hex'] ?: '#2563eb') ?>"></div></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Son 10 Audit Log -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Son 10 Denetim Kaydı (audit_logs)</h2>
            <a href="<?= $e($base) ?>/panel/super-admin/loglar" class="btn btn-secondary btn-sm">Tüm Loglar</a>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Zaman</th>
                        <th>Kullanıcı</th>
                        <th>İşlem</th>
                        <th>Modül</th>
                        <th>Hedef</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recentLogs)): ?>
                    <tr><td colspan="6"><div class="empty-state"><p>Henüz denetim kaydı yok.</p></div></td></tr>
                <?php else: foreach ($recentLogs as $log):
                    $actUpper = strtoupper((string) ($log['action'] ?? ''));
                    $badgeCls = match (true) {
                        str_contains($actUpper, 'FAIL') || str_contains($actUpper, 'PURGE') || str_contains($actUpper, 'DELETE') || str_contains($actUpper, 'REVOKE') => 'red',
                        str_contains($actUpper, 'CREATE') || str_contains($actUpper, 'LOGIN') || str_contains($actUpper, 'RESTORE') => 'green',
                        str_contains($actUpper, 'MIGRATION') || str_contains($actUpper, 'BACKUP') || str_contains($actUpper, 'IMPERSONATE') => 'purple',
                        str_contains($actUpper, 'UPDATE') || str_contains($actUpper, 'MAINTENANCE') || str_contains($actUpper, 'OPCACHE') => 'amber',
                        default => 'gray',
                    };
                    $uName = trim((string) (($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? '')));
                    $targetDisplay = (string) ($log['target_type'] ?? '—');
                    if (!empty($log['target_id'])) {
                        $targetDisplay .= ' #' . (int) $log['target_id'];
                    }
                ?>
                    <tr>
                        <td class="text-xs text-muted nowrap"><?= $log['created_at'] ? date('d.m.Y H:i:s', strtotime($log['created_at'])) : '—' ?></td>
                        <td class="text-sm fw-600"><?= $uName !== '' ? $e($uName) : '<span class="text-muted">Sistem</span>' ?></td>
                        <td><span class="badge badge-<?= $badgeCls ?> no-dot"><?= $e($log['action'] ?? '—') ?></span></td>
                        <td class="text-xs text-muted"><?= $e($log['module'] ?? '—') ?></td>
                        <td class="text-xs text-muted"><?= $e($targetDisplay) ?></td>
                        <td class="text-xs text-muted nowrap"><?= $e($log['ip_address'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
