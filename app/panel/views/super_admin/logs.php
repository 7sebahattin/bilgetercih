<?php
/**
 * Loglar & Denetim — Denetim günlüğü (filtre, eski→yeni fark, CSV) + Hata Logu + Deploy Logu
 * GET /panel/super-admin/loglar?sekme=audit|error|deploy
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$qs   = static function (array $extra = []) use ($filters, $tab): string {
    $q = array_merge(['sekme' => $tab], array_filter($filters, static fn($v) => $v !== ''), $extra);
    return '?' . http_build_query($q);
};
?>
<div class="sa-wrap">
    <div class="page-header mb-0">
        <div class="page-header-left">
            <h1>Loglar &amp; Denetim</h1>
            <p>Kim, ne zaman, neyi değiştirdi — denetim günlüğü, hata logu ve deploy logu tek ekranda</p>
        </div>
    </div>

    <?php include __DIR__ . '/_nav.php'; ?>

    <div class="sa-subnav" style="padding:.4rem">
        <?php foreach (['audit' => 'Denetim Günlüğü', 'error' => 'Hata Logu', 'deploy' => 'Deploy Logu'] as $k => $lbl): ?>
            <a class="sa-tab <?= $tab === $k ? 'active' : '' ?>" href="<?= $e($base) ?>/panel/super-admin/loglar?sekme=<?= $e($k) ?>"><?= $e($lbl) ?></a>
        <?php endforeach; ?>
    </div>

<?php if ($tab === 'audit'): ?>
    <form data-buyuk-harf="hayir" method="GET" action="<?= $e($base) ?>/panel/super-admin/loglar" class="card" style="padding:.875rem 1rem">
        <input type="hidden" name="sekme" value="audit">
        <div class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div style="min-width:170px"><label class="text-xs text-muted">Kullanıcı</label>
                <input type="text" name="kullanici" class="form-control" value="<?= $e($filters['kullanici']) ?>" placeholder="Ad / kullanıcı adı"></div>
            <div style="min-width:150px"><label class="text-xs text-muted">İşlem</label>
                <select name="islem" class="form-control"><option value="">Tümü</option>
                <?php foreach ($actions as $a): ?><option value="<?= $e($a) ?>" <?= $filters['islem'] === $a ? 'selected' : '' ?>><?= $e($a) ?></option><?php endforeach; ?></select></div>
            <div style="min-width:140px"><label class="text-xs text-muted">Modül</label>
                <select name="modul" class="form-control"><option value="">Tümü</option>
                <?php foreach ($modules as $m): ?><option value="<?= $e($m) ?>" <?= $filters['modul'] === $m ? 'selected' : '' ?>><?= $e($m) ?></option><?php endforeach; ?></select></div>
            <div><label class="text-xs text-muted">Başlangıç</label><input type="date" name="bas" class="form-control" value="<?= $e($filters['bas']) ?>"></div>
            <div><label class="text-xs text-muted">Bitiş</label><input type="date" name="bit" class="form-control" value="<?= $e($filters['bit']) ?>"></div>
            <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
            <a href="<?= $e($base) ?>/panel/super-admin/loglar" class="btn btn-secondary btn-sm">Temizle</a>
            <a href="<?= $e($base) ?>/panel/super-admin/loglar<?= $e($qs(['export' => 'csv'])) ?>" class="btn btn-secondary btn-sm">CSV İndir</a>
        </div>
        <div class="text-xs text-muted" style="margin-top:.5rem"><strong><?= number_format((int) $total) ?></strong> kayıt</div>
    </form>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Zaman</th><th>Kullanıcı</th><th>İşlem</th><th>Modül</th><th>Hedef</th><th>IP</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="7"><div class="empty-state"><p>Kayıt bulunamadı.</p></div></td></tr>
                <?php else: foreach ($logs as $i => $log):
                    $act = strtoupper((string) ($log['action'] ?? ''));
                    $cls = match (true) {
                        str_contains($act, 'FAIL') || str_contains($act, 'PURGE') || str_contains($act, 'DELETE') || str_contains($act, 'DEACTIVATE') || str_contains($act, 'REVOKE') => 'red',
                        str_contains($act, 'CREATE') || str_contains($act, 'LOGIN') || str_contains($act, 'RESTORE') || str_contains($act, 'ACTIVATE') => 'green',
                        str_contains($act, 'MIGRATION') || str_contains($act, 'BACKUP') || str_contains($act, 'IMPERSONATE') => 'purple',
                        str_contains($act, 'UPDATE') || str_contains($act, 'MAINTENANCE') || str_contains($act, 'SETTINGS') || str_contains($act, 'PERMISSIONS') => 'amber',
                        default => 'gray',
                    };
                    $uName  = trim((string) (($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? '')));
                    $target = (string) ($log['target_type'] ?? '—') . (!empty($log['target_id']) ? ' #' . (int) $log['target_id'] : '');
                    $old = (string) ($log['old_values'] ?? '');
                    $new = (string) ($log['new_values'] ?? '');
                    $hasDiff = $old !== '' || $new !== '';
                ?>
                    <tr>
                        <td class="text-xs text-muted nowrap"><?= !empty($log['created_at']) ? date('d.m.Y H:i:s', strtotime($log['created_at'])) : '—' ?></td>
                        <td class="text-sm fw-600"><?= $uName !== '' ? $e($uName) : '<span class="text-muted">Sistem</span>' ?></td>
                        <td><span class="badge badge-<?= $cls ?> no-dot"><?= $e($log['action'] ?? '—') ?></span></td>
                        <td class="text-xs text-muted"><?= $e($log['module'] ?? '—') ?></td>
                        <td class="text-xs text-muted"><?= $e($target) ?></td>
                        <td class="text-xs text-muted nowrap"><?= $e($log['ip_address'] ?? '—') ?></td>
                        <td><?php if ($hasDiff): ?><button type="button" class="btn btn-secondary btn-xs" onclick="document.getElementById('diff<?= (int) $i ?>').toggleAttribute('hidden')">Ayrıntı</button><?php endif; ?></td>
                    </tr>
                    <?php if ($hasDiff): ?>
                    <tr id="diff<?= (int) $i ?>" hidden><td colspan="7" style="background:var(--content-bg)">
                        <div class="grid-2" style="gap:.75rem">
                            <div><div class="text-xs fw-600 text-muted mb-1">Eski değer</div><pre class="sa-terminal" style="max-height:200px"><?= $e($old !== '' ? $old : '—') ?></pre></div>
                            <div><div class="text-xs fw-600 text-muted mb-1">Yeni değer</div><pre class="sa-terminal" style="max-height:200px"><?= $e($new !== '' ? $new : '—') ?></pre></div>
                        </div>
                    </td></tr>
                    <?php endif; ?>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
        <div class="card-footer d-flex justify-between align-center" style="gap:.5rem;flex-wrap:wrap">
            <span class="text-xs text-muted">Sayfa <?= (int) $pageNo ?> / <?= (int) $totalPages ?></span>
            <span>
                <?php if ($pageNo > 1): ?><a class="btn btn-secondary btn-sm" href="<?= $e($base) ?>/panel/super-admin/loglar<?= $e($qs(['sayfa' => $pageNo - 1])) ?>">← Önceki</a><?php endif; ?>
                <?php if ($pageNo < $totalPages): ?><a class="btn btn-secondary btn-sm" href="<?= $e($base) ?>/panel/super-admin/loglar<?= $e($qs(['sayfa' => $pageNo + 1])) ?>">Sonraki →</a><?php endif; ?>
            </span>
        </div>
        <?php endif; ?>
    </div>

<?php else:
    $lg = $tab === 'error' ? $errorLog : $deployLog;
?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><?= $tab === 'error' ? 'Hata Logu (storage/error.log)' : 'Deploy Logu (storage/deploy.log)' ?></h2>
            <span class="text-xs text-muted">
                <?= !empty($lg['exists']) ? 'Boyut: ' . number_format(((int) $lg['size']) / 1024, 1) . ' KB' . (!empty($lg['mtime']) ? ' · Son değişiklik: ' . date('d.m.Y H:i', (int) $lg['mtime']) : '') : 'Dosya yok' ?>
            </span>
        </div>
        <div class="card-body">
            <?php if (empty($lg['lines'])): ?>
                <div class="empty-state"><p>Kayıt yok.</p></div>
            <?php else: ?>
                <pre class="sa-terminal"><?= $e(implode("\n", $lg['lines'])) ?></pre>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
</div>
