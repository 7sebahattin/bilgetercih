<?php /* Bildirimler */ ?>
<?php
$typeIcons = [
    'announcement' => '📢',
    'message'      => '✉️',
    'payment_due'  => '💳',
    'absence'      => '📋',
    'exam_result'  => '🎯',
    'default'      => '🔔',
];
?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Bildirimler</h1>
        <?php if ($unread > 0): ?>
        <div class="text-sm" style="color:var(--primary)"><?= $unread ?> okunmamış</div>
        <?php endif; ?>
    </div>
    <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap;justify-content:flex-end">
    <?php if (class_exists('WebPush') && WebPush::publicKeyForClient() !== ''): ?>
        <button type="button" class="btn btn-secondary btn-sm" data-push-toggle hidden>Bu cihazda bildirimlere izin ver</button>
    <?php endif; ?>
    <?php if ($unread > 0): ?>
    <form method="POST" action="<?= $base ?>/panel/bildirimler/tumunu-oku">
        <?= CSRF::field() ?>
        <button type="submit" class="btn btn-secondary btn-sm">Tümünü Okundu İşaretle</button>
    </form>
    <?php endif; ?>
    <?php if (!empty($notifications)): ?>
    <form method="POST" action="<?= $base ?>/panel/bildirimler/sil">
        <?= CSRF::field() ?>
        <input type="hidden" name="hangi" value="okunan">
        <button type="submit" class="btn btn-secondary btn-sm">Okunanları Sil</button>
    </form>
    <form method="POST" action="<?= $base ?>/panel/bildirimler/sil" onsubmit="return confirm('Bütün bildirimleriniz silinecek. Emin misiniz?')">
        <?= CSRF::field() ?>
        <input type="hidden" name="hangi" value="hepsi">
        <button type="submit" class="btn btn-danger btn-sm">Tümünü Sil</button>
    </form>
    <?php endif; ?>
    </div>
</div>
<?php if (class_exists('WebPush') && WebPush::publicKeyForClient() !== ''): ?>
<p class="text-xs text-muted" data-push-status style="margin:-.75rem 0 1rem"></p>
<?php endif; ?>

<!-- Filtre -->
<div class="d-flex" style="gap:0;border-bottom:2px solid var(--border);margin-bottom:1.25rem">
    <a href="<?= $base ?>/panel/bildirimler"
       style="padding:.625rem 1.25rem;font-size:.875rem;font-weight:600;text-decoration:none;
              border-bottom:2px solid <?= $filter===''?'var(--primary)':'transparent' ?>;
              margin-bottom:-2px;color:<?= $filter===''?'var(--primary)':'var(--text-muted)' ?>">
        Tümü
    </a>
    <a href="<?= $base ?>/panel/bildirimler?filtre=okunmamis"
       style="padding:.625rem 1.25rem;font-size:.875rem;font-weight:600;text-decoration:none;
              border-bottom:2px solid <?= $filter==='okunmamis'?'var(--primary)':'transparent' ?>;
              margin-bottom:-2px;color:<?= $filter==='okunmamis'?'var(--primary)':'var(--text-muted)' ?>">
        Okunmamış
        <?php if ($unread > 0): ?>
        <span style="background:var(--primary);color:#fff;border-radius:999px;padding:1px 6px;font-size:.65rem;margin-left:.25rem"><?= $unread ?></span>
        <?php endif; ?>
    </a>
</div>

<?php if (empty($notifications)): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
        <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
    </svg>
    <h3>Bildirim yok</h3>
</div></div>
<?php else: ?>

<div style="display:flex;flex-direction:column;gap:.5rem">
<?php foreach ($notifications as $n): ?>
<form method="POST" action="<?= $base ?>/panel/bildirim/<?= $n['id'] ?>/oku" id="nf-<?= $n['id'] ?>" style="margin:0">
    <?= CSRF::field() ?>
</form>
<div style="display:flex;align-items:flex-start;gap:.875rem;padding:.875rem 1rem;cursor:pointer;
            background:var(--surface);border:1px solid var(--border);border-radius:.5rem;transition:box-shadow .15s;
            <?= !$n['is_read'] ? 'border-left:3px solid var(--primary);background:var(--primary-faint,#f0f9ff)' : '' ?>"
     onclick="if(!event.target.closest('.btn'))document.getElementById('nf-<?= $n['id'] ?>').submit()">

    <div style="font-size:1.25rem;flex-shrink:0;line-height:1.4">
        <?= $typeIcons[$n['type']] ?? $typeIcons['default'] ?>
    </div>

    <div style="flex:1;min-width:0">
        <div style="font-weight:<?= $n['is_read'] ? '400' : '600' ?>;font-size:.9375rem;margin-bottom:.125rem">
            <?= htmlspecialchars($n['title']) ?>
        </div>
        <?php if ($n['body']): ?>
        <div class="text-sm text-muted"><?= htmlspecialchars($n['body']) ?></div>
        <?php endif; ?>
        <div class="text-xs text-muted" style="margin-top:.25rem"><?= date('d.m.Y H:i', strtotime($n['created_at'])) ?></div>
    </div>

    <?php if (!$n['is_read']): ?>
    <button type="submit" form="nf-<?= $n['id'] ?>" class="btn btn-secondary btn-sm" title="Okundu işaretle" style="flex-shrink:0;padding:.25rem .5rem;font-size:.7rem">✓</button>
    <?php endif; ?>
    <form method="POST" action="<?= $base ?>/panel/bildirim/<?= (int) $n['id'] ?>/sil" style="margin:0;flex-shrink:0">
        <?= CSRF::field() ?>
        <input type="hidden" name="filtre" value="<?= htmlspecialchars($filter) ?>">
        <input type="hidden" name="sayfa" value="<?= (int) $page ?>">
        <button type="submit" class="btn btn-secondary btn-sm notif-del" title="Bildirimi sil" aria-label="Bildirimi sil">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v5M14 11v5"/></svg>
        </button>
    </form>
</div>
<?php endforeach; ?>
</div>

<!-- Sayfalama -->
<?php if ($totalPages > 1): ?>
<div class="d-flex justify-between align-center mt-4">
    <span class="text-sm text-muted">Toplam <?= $total ?> bildirim</span>
    <div class="d-flex" style="gap:.375rem">
        <?php $qBase = $filter ? '?filtre='.$filter.'&sayfa=' : '?sayfa='; ?>
        <?php if ($page > 1): ?>
        <a href="<?= $qBase.($page-1) ?>" class="btn btn-secondary btn-sm">‹</a>
        <?php endif; ?>
        <?php for ($i=max(1,$page-2);$i<=min($totalPages,$page+2);$i++): ?>
        <a href="<?= $qBase.$i ?>" class="btn btn-sm <?= $i===$page?'btn-primary':'btn-secondary' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
        <a href="<?= $qBase.($page+1) ?>" class="btn btn-secondary btn-sm">›</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>
