<?php
$typeLabels  = ['bug' => 'Hata', 'suggestion' => 'Öneri', 'request' => 'İstek'];
$typeColors  = ['bug' => '#dc2626', 'suggestion' => '#2563eb', 'request' => '#8b5cf6'];
$statusLabels = ['new' => 'Yeni', 'read' => 'Okundu', 'resolved' => 'Çözüldü'];
$statusColors = ['new' => '#dc2626', 'read' => '#d97706', 'resolved' => '#16a34a'];
?>
<?php $sa_tab = 'feedback'; include APP_ROOT . '/app/panel/views/super_admin/_nav.php'; ?>
<div style="height:1.25rem"></div>


<div class="d-flex justify-between align-center mb-4" style="flex-wrap:wrap;gap:.75rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">
        Geri Bildirimler
        <?php if ($newCount > 0): ?>
        <span style="font-size:.8rem;background:var(--t-red-bg);color:#dc2626;padding:2px 8px;border-radius:999px;margin-left:8px"><?= $newCount ?> yeni</span>
        <?php endif; ?>
    </h1>
    <div class="d-flex" style="gap:.375rem">
        <a href="?durum=all" class="btn btn-sm <?= $status === 'all' ? 'btn-primary' : 'btn-secondary' ?>">Tümü</a>
        <a href="?durum=new" class="btn btn-sm <?= $status === 'new' ? 'btn-primary' : 'btn-secondary' ?>">Yeni</a>
        <a href="?durum=read" class="btn btn-sm <?= $status === 'read' ? 'btn-primary' : 'btn-secondary' ?>">Okundu</a>
        <a href="?durum=resolved" class="btn btn-sm <?= $status === 'resolved' ? 'btn-primary' : 'btn-secondary' ?>">Çözüldü</a>
    </div>
</div>

<?php if (empty($feedbacks)): ?>
<div class="card">
    <div class="card-body" style="text-align:center;padding:3rem;color:var(--text-secondary)">
        <p>Geri bildirim bulunmuyor.</p>
    </div>
</div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:.75rem">
<?php foreach ($feedbacks as $fb): ?>
    <div class="card" style="border-left:4px solid <?= $typeColors[$fb['type']] ?? '#6b7280' ?>">
        <div class="card-body" style="padding:1rem 1.25rem">
            <div class="d-flex justify-between align-center" style="margin-bottom:.5rem;flex-wrap:wrap;gap:.5rem">
                <div class="d-flex align-center" style="gap:.5rem">
                    <span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:.7rem;font-weight:700;
                                 background:<?= $typeColors[$fb['type']] ?? '#6b7280' ?>18;color:<?= $typeColors[$fb['type']] ?? '#6b7280' ?>">
                        <?= $typeLabels[$fb['type']] ?? $fb['type'] ?>
                    </span>
                    <span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:.7rem;font-weight:600;
                                 background:<?= $statusColors[$fb['status']] ?? '#6b7280' ?>18;color:<?= $statusColors[$fb['status']] ?? '#6b7280' ?>">
                        <?= $statusLabels[$fb['status']] ?? $fb['status'] ?>
                    </span>
                    <span style="font-size:.8rem;font-weight:600"><?= htmlspecialchars($fb['first_name'] . ' ' . $fb['last_name']) ?></span>
                    <span style="font-size:.7rem;padding:1px 6px;border-radius:999px;
                                 background:<?= htmlspecialchars($fb['color_hex'] ?? '#6b7280') ?>22;
                                 color:<?= htmlspecialchars($fb['color_hex'] ?? '#6b7280') ?>">
                        <?= htmlspecialchars($fb['role_label']) ?>
                    </span>
                </div>
                <span class="text-xs text-muted"><?= date('d.m.Y H:i', strtotime($fb['created_at'])) ?></span>
            </div>

            <p style="margin:0 0 .5rem;font-size:.9rem;color:var(--text-primary,#0f172a);line-height:1.5"><?= nl2br(htmlspecialchars($fb['message'])) ?></p>

            <?php if ($fb['page_url']): ?>
            <p style="margin:0 0 .5rem;font-size:.75rem;color:var(--text-muted,#94a3b8)">Sayfa: <?= htmlspecialchars($fb['page_url']) ?></p>
            <?php endif; ?>

            <?php if ($fb['admin_note']): ?>
            <div style="margin-top:.5rem;padding:.5rem .75rem;background:var(--t-green-bg);border-radius:6px;font-size:.82rem;color:var(--t-green-fg)">
                <strong>Admin notu:</strong> <?= nl2br(htmlspecialchars($fb['admin_note'])) ?>
            </div>
            <?php endif; ?>

            <form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/super-admin/geribildirim/<?= $fb['id'] ?>" class="d-flex align-center" style="gap:.5rem;margin-top:.75rem;flex-wrap:wrap">
                <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">
                <select name="status" class="form-control" style="width:auto;font-size:.8rem;padding:.3rem .5rem">
                    <option value="new" <?= $fb['status']==='new'?'selected':'' ?>>Yeni</option>
                    <option value="read" <?= $fb['status']==='read'?'selected':'' ?>>Okundu</option>
                    <option value="resolved" <?= $fb['status']==='resolved'?'selected':'' ?>>Çözüldü</option>
                </select>
                <input type="text" name="admin_note" class="form-control" style="flex:1;font-size:.8rem;padding:.3rem .5rem;min-width:200px"
                       placeholder="Admin notu (opsiyonel)" value="<?= htmlspecialchars($fb['admin_note'] ?? '') ?>">
                <button type="submit" class="btn btn-primary btn-xs">Güncelle</button>
            </form>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php if ($page['total_pages'] > 1): ?>
<?php $currentPage = (int) ($page['page'] ?? $page['current'] ?? 1); ?>
<div class="d-flex justify-between align-center" style="margin-top:1rem">
    <div class="text-sm text-muted">Toplam <?= $total ?></div>
    <div class="d-flex" style="gap:.375rem">
        <?php if ($currentPage > 1): ?>
        <a href="?durum=<?= urlencode((string) $status) ?>&sayfa=<?= $currentPage - 1 ?>" class="btn btn-secondary btn-sm">‹</a>
        <?php endif; ?>
        <span class="btn btn-secondary btn-sm" style="cursor:default"><?= $currentPage ?>/<?= $page['total_pages'] ?></span>
        <?php if ($currentPage < $page['total_pages']): ?>
        <a href="?durum=<?= urlencode((string) $status) ?>&sayfa=<?= $currentPage + 1 ?>" class="btn btn-secondary btn-sm">›</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
