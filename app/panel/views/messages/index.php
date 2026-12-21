<?php /* Mesajlar — Gelen/Gönderilen Kutusu */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Mesajlar</h1>
        <?php if ($unread > 0): ?>
        <div class="text-sm" style="color:var(--primary)"><?= $unread ?> okunmamış mesaj</div>
        <?php endif; ?>
    </div>
    <?php if (Auth::can('messages_create')): ?>
    <a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-primary btn-sm">+ Yeni Mesaj</a>
    <?php endif; ?>
</div>

<!-- Sekme -->
<div class="d-flex" style="gap:0;border-bottom:2px solid var(--border);margin-bottom:1.25rem">
    <a href="<?= $base ?>/panel/mesajlar?kutu=gelen"
       style="padding:.625rem 1.25rem;font-size:.875rem;font-weight:600;text-decoration:none;
              border-bottom:2px solid <?= $tab==='gelen'?'var(--primary)':'transparent' ?>;
              margin-bottom:-2px;color:<?= $tab==='gelen'?'var(--primary)':'var(--text-muted)' ?>">
        Gelen Kutusu
        <?php if ($unread > 0 && $tab!=='gelen'): ?>
        <span style="background:var(--primary);color:#fff;border-radius:999px;padding:1px 6px;font-size:.65rem;margin-left:.25rem"><?= $unread ?></span>
        <?php endif; ?>
    </a>
    <a href="<?= $base ?>/panel/mesajlar?kutu=gonderilen"
       style="padding:.625rem 1.25rem;font-size:.875rem;font-weight:600;text-decoration:none;
              border-bottom:2px solid <?= $tab==='gonderilen'?'var(--primary)':'transparent' ?>;
              margin-bottom:-2px;color:<?= $tab==='gonderilen'?'var(--primary)':'var(--text-muted)' ?>">
        Gönderilen
    </a>
</div>

<?php if (empty($messages)): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
        <polyline points="22,6 12,13 2,6"/>
    </svg>
    <h3><?= $tab === 'gelen' ? 'Gelen kutunuz boş' : 'Henüz mesaj göndermediniz' ?></h3>
    <?php if ($tab === 'gelen' && Auth::can('messages_create')): ?>
    <p><a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-primary btn-sm">Mesaj Gönder</a></p>
    <?php endif; ?>
</div></div>
<?php else: ?>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th style="width:24px"></th>
                    <th><?= $tab === 'gelen' ? 'Gönderen' : 'Konu / Alıcı Sayısı' ?></th>
                    <th>Konu</th>
                    <th>Tarih</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($messages as $m): ?>
            <?php $isUnread = ($tab === 'gelen' && !$m['is_read']); ?>
            <tr style="cursor:pointer;<?= $isUnread ? 'font-weight:600;background:var(--primary-faint,#f0f9ff)' : '' ?>"
                onclick="window.location.href='<?= $base ?>/panel/mesaj/<?= $m['id'] ?>'">
                <td style="padding:.5rem .625rem">
                    <?php if ($isUnread): ?>
                    <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--primary);flex-shrink:0"></span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($tab === 'gelen'): ?>
                    <span><?= htmlspecialchars($m['sender_name']) ?></span>
                    <?php else: ?>
                    <span class="text-sm text-muted"><?= (int)($m['recipient_count'] ?? 0) ?> kişiye · <?= (int)($m['read_count'] ?? 0) ?> okudu</span>
                    <?php endif; ?>
                </td>
                <td>
                    <span style="color:inherit">
                        <?= htmlspecialchars($m['subject'] ?? '(Konusuz)') ?>
                    </span>
                    <?php if (!empty($m['is_broadcast'])): ?>
                    <span class="badge badge-purple no-dot" style="font-size:.65rem">Toplu</span>
                    <?php endif; ?>
                </td>
                <td class="text-sm text-muted nowrap"><?= date('d.m.Y H:i', strtotime($m['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sayfalama -->
<?php if ($totalPages > 1): ?>
<div class="d-flex justify-between align-center mt-4">
    <span class="text-sm text-muted">Toplam <?= $total ?> mesaj</span>
    <div class="d-flex" style="gap:.375rem">
        <?php $qBase = '?kutu='.$tab.'&sayfa='; ?>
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
