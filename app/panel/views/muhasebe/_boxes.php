<?php /* Anasayfa kutuları: sayfa açılışında ve canlı yenilemede aynı parça */ ?>
<?php if (empty($boxes)): ?>
<div class="card"><div class="empty-state">
    <h3>Gösterilecek bilgi yok</h3>
    <p>Bu ekrandaki kutular yetkilerinize göre açılır. Yetki için Süper Admin'e başvurun.</p>
</div></div>
<?php else: ?>
<div class="fd-counts">
    <?php foreach ($boxes as $key => $b): ?>
    <a class="fd-count" href="#fd-<?= $key ?>">
        <strong class="fd-num fd-<?= !$b['error'] && $b['count'] > 0 ? $b['tone'] : 'none' ?>"><?= $b['error'] ? '—' : (int) $b['count'] ?></strong>
        <span><?= $key === 'tahsilat' ? 'Bugünkü Tahsilat' : htmlspecialchars($b['title']) ?></span>
    </a>
    <?php endforeach; ?>
</div>
<div class="fd-grid">
    <?php foreach ($boxes as $key => $b): ?>
    <section class="card fd-box" id="fd-<?= $key ?>">
        <div class="card-header">
            <div style="min-width:0">
                <h3 class="card-title"><?= htmlspecialchars($b['title']) ?></h3>
                <?php if ($b['sub'] !== ''): ?><div class="text-xs text-muted"><?= htmlspecialchars($b['sub']) ?></div><?php endif; ?>
            </div>
            <?php if ($b['more']): ?><a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($base . $b['more']) ?>">Tümü</a><?php endif; ?>
        </div>
        <?php if ($b['error']): ?>
            <p class="fd-empty">Bu bilgi şu anda okunamadı.</p>
        <?php elseif (!$b['rows']): ?>
            <p class="fd-empty"><?= htmlspecialchars($b['empty']) ?></p>
        <?php else: foreach ($b['rows'] as $r): ?>
            <a class="list-item fd-row" href="<?= htmlspecialchars($base . $r['url']) ?>">
                <span class="list-item-body">
                    <span class="list-item-title"><?= htmlspecialchars((string) $r['title']) ?></span>
                    <span class="list-item-sub"><?= htmlspecialchars((string) $r['sub']) ?></span>
                </span>
                <?php if (!empty($r['badge'])): ?><span class="badge badge-<?= $r['tone'] ?> no-dot"><?= htmlspecialchars($r['badge']) ?></span><?php endif; ?>
            </a>
        <?php endforeach; endif; ?>
    </section>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<p class="fd-stamp text-xs text-muted">Son güncelleme <?= htmlspecialchars($updatedAt) ?> · bilgiler dakikada bir kendiliğinden yenilenir</p>
