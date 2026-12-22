<?php /* Duyuru Detay */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div class="text-sm text-muted"><a href="<?= $base ?>/panel/duyurular">← Duyurular</a></div>
    <?php if (!empty($canEdit) || !empty($canDelete)): ?>
    <div class="d-flex" style="gap:.375rem">
        <?php if (!empty($canEdit)): ?>
        <a href="<?= $base ?>/panel/duyuru/<?= $announcement['id'] ?>/duzenle" class="btn btn-secondary btn-sm">Düzenle</a>
        <?php endif; ?>
        <?php if (!empty($canDelete)): ?>
        <form method="POST" action="<?= $base ?>/panel/duyuru/<?= $announcement['id'] ?>/sil"
              onsubmit="return confirm('Bu duyuruyu silmek istediğinize emin misiniz?')">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-secondary btn-sm" style="color:#ef4444">Sil</button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="card" style="max-width:860px">
    <div class="card-body" style="padding:2rem">
        <div class="d-flex align-center" style="gap:.5rem;margin-bottom:.75rem;flex-wrap:wrap">
            <?php if ($announcement['is_pinned']): ?>
            <span style="color:var(--primary)">📌</span>
            <?php endif; ?>
            <h1 style="font-size:1.375rem;font-weight:700;margin:0">
                <?= htmlspecialchars($announcement['title']) ?>
            </h1>
            <?php if (!$announcement['published_at'] || strtotime($announcement['published_at']) > time()): ?>
            <span class="badge badge-gray no-dot"><?= $announcement['published_at'] ? 'İleri tarihli' : 'Taslak' ?></span>
            <?php endif; ?>
        </div>

        <div class="text-sm text-muted mb-4" style="display:flex;gap:1rem;flex-wrap:wrap">
            <span>Yazar: <?= htmlspecialchars($announcement['author_name']) ?></span>
            <?php if ($announcement['published_at']): ?>
            <span>Yayın: <?= date('d.m.Y H:i', strtotime($announcement['published_at'])) ?></span>
            <?php endif; ?>
            <?php if ($announcement['expires_at']): ?>
            <span>Son: <?= date('d.m.Y H:i', strtotime($announcement['expires_at'])) ?></span>
            <?php endif; ?>
            <?php if ($announcement['target_label']): ?>
            <span>Hedef: <strong><?= htmlspecialchars($announcement['target_label']) ?></strong></span>
            <?php endif; ?>
            <?php if ($announcement['target_class_label']): ?>
            <span>Sınıf: <strong><?= htmlspecialchars($announcement['target_class_label']) ?></strong></span>
            <?php endif; ?>
        </div>

        <div style="line-height:1.8;white-space:pre-wrap;font-size:.9375rem"><?= htmlspecialchars($announcement['content']) ?></div>
    </div>
</div>
