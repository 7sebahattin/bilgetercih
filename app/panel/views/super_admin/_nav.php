<?php
/**
 * Süper Admin Ortak Stil Yardımcıları & Bakım Modu Uyarı Bandı
 * (Üst yatay navigasyon kartı sol sidebar'daki 'Sistem' bölümüyle tekilleştirildiği için kaldırıldı.)
 */
$base        = defined('APP_BASE') ? APP_BASE : '';
$activeTab   = $sa_tab ?? 'index';
$maintActive = !empty($maintenance['enabled']);
?>
<style>
.sa-wrap {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}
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
    .sa-kv-row {
        flex-direction: column;
        align-items: flex-start;
        gap: .2rem;
    }
    .sa-kv-val { text-align: left; }
}
</style>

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
    <form data-buyuk-harf="hayir" method="POST" action="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>/panel/super-admin/bakim-modu" class="sa-inline-form">
        <?= CSRF::field() ?>
        <input type="hidden" name="mode" value="disable">
        <input type="hidden" name="return_to" value="<?= htmlspecialchars('/panel/super-admin' . ($activeTab === 'health' ? '/saglik' : ''), ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-warning btn-sm">Bakım Modunu Kapat</button>
    </form>
</div>
<?php endif; ?>
