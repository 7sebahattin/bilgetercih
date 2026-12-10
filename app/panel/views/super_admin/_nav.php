<?php
/**
 * Süper Admin Alt Navigasyon & Ortak Stil Yardımcıları
 */
$base         = defined('APP_BASE') ? APP_BASE : '';
$activeTab    = $sa_tab ?? 'index';
$pendingCount = (int) ($pendingMigrations ?? 0);
$trashBadge   = (int) ($trashCount ?? 0);
$maintActive  = !empty($maintenance['enabled']);

$saTabs = [
    ['key' => 'index',      'label' => 'Kontrol Kulesi',   'url' => '/panel/super-admin'],
    ['key' => 'users',      'label' => 'Kullanıcılar',     'url' => '/panel/super-admin/kullanicilar'],
    ['key' => 'roles',      'label' => 'Roller & Yetkiler','url' => '/panel/super-admin/roller'],
    ['key' => 'sessions',   'label' => 'Oturumlar & Taklit','url' => '/panel/super-admin/oturumlar'],
    ['key' => 'logs',       'label' => 'Loglar & Denetim', 'url' => '/panel/super-admin/loglar'],
    ['key' => 'health',     'label' => 'Sağlık & Bakım',   'url' => '/panel/super-admin/saglik'],
    ['key' => 'settings',   'label' => 'Ayarlar',          'url' => '/panel/super-admin/ayarlar'],
    ['key' => 'migrations', 'label' => 'Migrasyon Merkezi','url' => '/panel/super-admin/migrasyon', 'badge' => $pendingCount, 'badge_cls' => 'amber'],
    ['key' => 'migrations_applied', 'label' => 'Uygulanan Migrasyonlar','url' => '/panel/super-admin/migrasyon/uygulanan'],
    ['key' => 'backups',    'label' => 'DB Yedekleme',     'url' => '/panel/super-admin/yedek'],
    ['key' => 'trash',      'label' => 'Çöp Kutusu',       'url' => '/panel/super-admin/cop',       'badge' => $trashBadge,   'badge_cls' => 'gray'],
    ['key' => 'feedback',   'label' => 'Geri Bildirimler', 'url' => '/panel/super-admin/geribildirimler'],
];
?>
<style>
.sa-wrap {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}
.sa-subnav {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem;
    padding: .75rem;
    background: var(--card-bg, #fff);
    border: 1px solid var(--border, #e5e7eb);
    border-radius: var(--card-radius, 12px);
    box-shadow: var(--card-shadow);
}
.sa-tab {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    padding: .5rem .875rem;
    border-radius: var(--r-md, 10px);
    font-size: .84rem;
    font-weight: 600;
    color: var(--text-secondary, #374151);
    background: var(--content-bg, #f0f2f5);
    border: 1px solid transparent;
    text-decoration: none;
    transition: background var(--tr-fast), color var(--tr-fast), border-color var(--tr-fast);
    white-space: nowrap;
}
.sa-tab:hover {
    background: #eff6ff;
    color: var(--primary, #2563eb);
    border-color: #bfdbfe;
    text-decoration: none;
}
.sa-tab.active {
    background: #0f172a;
    color: #fff;
}
.sa-tab-badge {
    font-size: .7rem;
    font-weight: 700;
    padding: .1rem .42rem;
    border-radius: 999px;
    line-height: 1.3;
}
.sa-tab-badge.amber { background: #fef3c7; color: #b45309; }
.sa-tab-badge.gray  { background: #e2e8f0; color: #334155; }
.sa-tab.active .sa-tab-badge.amber { background: #f59e0b; color: #111827; }
.sa-tab.active .sa-tab-badge.gray  { background: rgba(255,255,255,.2); color: #fff; }

.sa-terminal {
    background: #0f172a;
    color: #e2e8f0;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: .76rem;
    line-height: 1.55;
    padding: .875rem 1rem;
    border-radius: var(--r-md, 10px);
    overflow-x: auto;
    max-height: 360px;
    overflow-y: auto;
    white-space: pre-wrap;
    word-break: break-word;
    margin: 0;
}
.sa-kv-list {
    display: flex;
    flex-direction: column;
    gap: .5rem;
}
.sa-kv-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .75rem;
    padding: .45rem 0;
    border-bottom: 1px dashed var(--border, #e5e7eb);
    font-size: .875rem;
}
.sa-kv-row:last-child { border-bottom: none; }
.sa-kv-label { color: var(--text-muted, #6b7280); font-weight: 500; }
.sa-kv-val   { color: var(--text-primary, #111827); font-weight: 600; text-align: right; }

.sa-btn-xs {
    padding: .28rem .6rem;
    font-size: .76rem;
    border-radius: var(--r-sm, 6px);
}
.sa-inline-form { display: inline-flex; align-items: center; gap: .35rem; margin: 0; }

@media (max-width: 768px) {
    .sa-subnav {
        flex-wrap: nowrap;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    .sa-kv-row {
        flex-direction: column;
        align-items: flex-start;
        gap: .2rem;
    }
    .sa-kv-val { text-align: left; }
}
</style>

<div class="sa-subnav">
    <?php foreach ($saTabs as $t):
        $isActive = ($activeTab === $t['key']);
    ?>
    <a href="<?= htmlspecialchars($base . $t['url'], ENT_QUOTES, 'UTF-8') ?>"
       class="sa-tab <?= $isActive ? 'active' : '' ?>">
        <span><?= htmlspecialchars($t['label'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php if (!empty($t['badge']) && (int) $t['badge'] > 0): ?>
            <span class="sa-tab-badge <?= htmlspecialchars($t['badge_cls'] ?? 'gray', ENT_QUOTES, 'UTF-8') ?>">
                <?= (int) $t['badge'] ?>
            </span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<?php if ($maintActive): ?>
<div class="alert alert-warning mb-0" style="align-items:center;justify-content:space-between;flex-wrap:wrap">
    <div class="d-flex align-center gap-2">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
            <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
        <div>
            <strong>Bakım Modu AKTİF</strong> (<code>storage/maintenance.flag</code>) —
            <?= htmlspecialchars($maintenance['message'] ?? 'Bakım çalışması devam ediyor.', ENT_QUOTES, 'UTF-8') ?>
        </div>
    </div>
    <form method="POST" action="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>/panel/super-admin/bakim-modu" class="sa-inline-form">
        <?= CSRF::field() ?>
        <input type="hidden" name="mode" value="disable">
        <input type="hidden" name="return_to" value="<?= htmlspecialchars('/panel/super-admin' . ($activeTab === 'health' ? '/saglik' : ''), ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-warning btn-sm">Bakım Modunu Kapat</button>
    </form>
</div>
<?php endif; ?>
