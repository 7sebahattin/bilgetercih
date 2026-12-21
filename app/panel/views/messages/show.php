<?php /* Mesaj Detay + Thread */ ?>
<?php $userId = Auth::id(); ?>

<div class="d-flex align-center justify-between mb-4">
    <div class="text-sm text-muted"><a href="<?= $base ?>/panel/mesajlar">← Mesajlar</a></div>
    <?php if (Auth::can('messages_delete')): ?>
    <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/mesaj/<?= $message['id'] ?>/sil"
          onsubmit="return confirm('Bu mesajı silmek istediğinize emin misiniz?')">
        <?= CSRF::field() ?>
        <button type="submit" class="btn btn-secondary btn-sm" style="color:#ef4444">Sil</button>
    </form>
    <?php endif; ?>
</div>

<!-- Ana Mesaj -->
<div class="card mb-3" style="max-width:760px">
    <div class="card-body" style="padding:1.5rem">
        <h2 style="font-size:1.125rem;font-weight:700;margin:0 0 .75rem">
            <?= htmlspecialchars($message['subject'] ?? '(Konusuz)') ?>
        </h2>

        <div class="d-flex align-center justify-between mb-3" style="flex-wrap:wrap;gap:.5rem">
            <div class="text-sm">
                <strong><?= htmlspecialchars($message['sender_name']) ?></strong>
                <span class="text-muted"> gönderdi</span>
            </div>
            <div class="text-xs text-muted"><?= date('d.m.Y H:i', strtotime($message['created_at'])) ?></div>
        </div>

        <div style="line-height:1.8;white-space:pre-wrap;font-size:.9375rem;border-top:1px solid var(--border);padding-top:.75rem">
            <?= nl2br(htmlspecialchars($message['body'])) ?>
        </div>

        <?php /* Alıcılar (v64): yalnız gönderen görür — toplu mesajda alıcılar birbirini görmez */ ?>
        <?php if (!empty($recipients) && !empty($isSender)): ?>
        <div style="border-top:1px solid var(--border);padding-top:.75rem;margin-top:.75rem">
            <div class="text-xs text-muted mb-1">Alıcılar</div>
            <div class="d-flex" style="gap:.375rem;flex-wrap:wrap">
                <?php foreach ($recipients as $r): ?>
                <span class="badge badge-gray no-dot" style="font-size:.7rem">
                    <?= htmlspecialchars($r['name']) ?>
                    <?php if ($r['is_read']): ?> ✓<?php endif; ?>
                </span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Yanıt Zinciri -->
<?php foreach ($replies as $reply): ?>
<div class="card mb-3" style="max-width:760px;margin-left:<?= (int)$reply['sender_id'] === (int)$userId ? '0' : '2rem' ?>">
    <div class="card-body" style="padding:1rem 1.5rem">
        <div class="d-flex align-center justify-between mb-2" style="flex-wrap:wrap;gap:.5rem">
            <div class="text-sm">
                <strong><?= htmlspecialchars($reply['sender_name']) ?></strong>
                <?php if ((int)$reply['sender_id'] === (int)$userId): ?>
                <span class="badge badge-blue no-dot" style="font-size:.65rem;margin-left:.25rem">Siz</span>
                <?php endif; ?>
            </div>
            <div class="text-xs text-muted"><?= date('d.m.Y H:i', strtotime($reply['created_at'])) ?></div>
        </div>
        <div style="line-height:1.7;white-space:pre-wrap;font-size:.875rem">
            <?= nl2br(htmlspecialchars($reply['body'])) ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php if (Auth::can('messages_create')): ?>
<!-- Yanıt Formu -->
<div class="card mt-4" style="max-width:760px">
    <div class="card-header"><h3 class="card-title">Yanıtla</h3></div>
    <div class="card-body">
        <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/mesaj/<?= $message['id'] ?>/yanitla" id="replyForm">
            <?= CSRF::field() ?>
            <div class="form-group mb-3">
                <textarea name="body" class="form-control" rows="4" required
                          placeholder="Yanıtınızı yazın..." style="resize:vertical"></textarea>
            </div>
            <div class="d-flex justify-end">
                <button type="submit" class="btn btn-primary" id="replyBtn">Yanıt Gönder</button>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('replyForm').addEventListener('submit', () => {
    document.getElementById('replyBtn').disabled = true;
    document.getElementById('replyBtn').textContent = 'Gönderiliyor...';
});
</script>
<?php endif; ?>
