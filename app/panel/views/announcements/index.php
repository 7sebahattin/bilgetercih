<?php /* Duyurular Listesi */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Duyurular</h1>
        <div class="text-sm text-muted"><?= $total ?> duyuru</div>
    </div>
    <?php if (!empty($canCreate)): ?>
    <a href="<?= $base ?>/panel/duyuru/yeni" class="btn btn-primary btn-sm">+ Yeni Duyuru</a>
    <?php endif; ?>
</div>

<!-- Filtreler -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/duyurular" class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="flex:1;min-width:200px;margin:0">
                <label class="form-label" style="font-size:.75rem">Ara</label>
                <input type="text" name="ara" class="form-control" placeholder="Başlık veya içerik..."
                       value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Filtre</label>
                <select name="sabitlenen" class="form-control">
                    <option value="">Tümü</option>
                    <option value="1" <?= $pinned==='1'?'selected':'' ?>>Sadece Sabitlenmiş</option>
                </select>
            </div>
            <div style="margin:0;display:flex;gap:.375rem">
                <button type="submit" class="btn btn-primary btn-sm">Ara</button>
                <?php if ($search || $pinned): ?>
                <a href="<?= $base ?>/panel/duyurular" class="btn btn-secondary btn-sm">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if (empty($announcements)): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
        <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
    </svg>
    <h3>Duyuru bulunamadı</h3>
    <?php if (!empty($canCreate)): ?>
    <p><a href="<?= $base ?>/panel/duyuru/yeni" class="btn btn-primary btn-sm">İlk duyuruyu ekle</a></p>
    <?php endif; ?>
</div></div>
<?php else: ?>

<div style="display:flex;flex-direction:column;gap:1rem">
<?php foreach ($announcements as $a): ?>
<div class="card" style="cursor:pointer;transition:box-shadow .15s;<?= $a['is_pinned'] ? 'border-left:3px solid var(--primary)' : '' ?>"
     onclick="if(!event.target.closest('a.btn'))window.location.href='<?= $base ?>/panel/duyuru/<?= $a['id'] ?>'">
    <div class="card-body" style="padding:1.25rem">
        <div class="d-flex align-start justify-between" style="gap:1rem;flex-wrap:wrap">
            <div style="flex:1">
                <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap;margin-bottom:.375rem">
                    <?php if ($a['is_pinned']): ?>
                    <span style="font-size:.75rem;color:var(--primary)">📌</span>
                    <?php endif; ?>
                    <span style="font-size:1rem;font-weight:700;color:inherit">
                        <?= htmlspecialchars($a['title']) ?>
                    </span>
                    <?php if (!$a['published_at'] || strtotime($a['published_at']) > time()): ?>
                    <span class="badge badge-gray no-dot" style="font-size:.65rem">Taslak</span>
                    <?php endif; ?>
                    <?php if ($a['target_role_name']): ?>
                    <span class="badge badge-blue no-dot" style="font-size:.65rem"><?= htmlspecialchars($a['target_role_name']) ?></span>
                    <?php endif; ?>
                    <?php if ($a['target_class_name']): ?>
                    <span class="badge badge-green no-dot" style="font-size:.65rem"><?= htmlspecialchars($a['target_class_name']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="text-sm" style="color:var(--text);line-height:1.6;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">
                    <?= nl2br(htmlspecialchars(mb_substr(strip_tags($a['content']), 0, 200))) ?>
                </div>
                <div class="text-xs text-muted" style="margin-top:.5rem">
                    <?= htmlspecialchars($a['author_name']) ?> ·
                    <?= $a['published_at'] ? date('d.m.Y H:i', strtotime($a['published_at'])) : 'Yayınlanmadı' ?>
                    <?php if ($a['expires_at']): ?>
                    · Son: <?= date('d.m.Y', strtotime($a['expires_at'])) ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($isAdmin): ?>
            <div class="d-flex" style="gap:.25rem;flex-shrink:0">
                <a href="<?= $base ?>/panel/duyuru/<?= $a['id'] ?>/duzenle" class="btn btn-secondary btn-sm">Düzenle</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>

<!-- Sayfalama -->
<?php if ($totalPages > 1): ?>
<div class="d-flex justify-between align-center mt-4">
    <span class="text-sm text-muted">Toplam <?= $total ?> duyuru</span>
    <div class="d-flex" style="gap:.375rem">
        <?php
        $qs    = array_filter(['ara'=>$search,'sabitlenen'=>$pinned]);
        $qBase = $qs ? '?'.http_build_query($qs).'&sayfa=' : '?sayfa=';
        ?>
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
