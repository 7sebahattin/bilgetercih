<?php /* Öğrenci kartı › Mesajlar (v96): bu öğrenci için veliye / öğrenciye giden SMS ve WhatsApp mesajları */ ?>
<div class="d-flex align-center justify-between mb-3">
    <h2 style="font-size:1rem;font-weight:600;margin:0">Gönderilen Mesajlar</h2>
    <?php if ($canSendSms): ?>
    <a href="<?= $base ?>/panel/sms/gonder?ogrenci=<?= (int) $student['id'] ?>" class="btn btn-primary btn-sm">Mesaj gönder</a>
    <?php endif; ?>
</div>
<div class="card">
    <?php if (!$messages): ?>
    <div class="empty-state"><p>Bu öğrenci için gönderilmiş SMS ya da WhatsApp mesajı yok.</p></div>
    <?php else: ?>
    <?php foreach ($messages as $m): [$ml, $mc] = SmsBatches::statusLabel($m); ?>
    <div class="sms-msg">
        <div class="sms-msg-head">
            <span><?= dt_tr($m['created_at']) ?> · <?= $m['channel'] === 'whatsapp' ? 'WhatsApp' : 'SMS' ?> · <?= htmlspecialchars(Phone::display($m['phone'])) ?><?= trim((string) ($m['sender'] ?? '')) !== '' ? ' · ' . htmlspecialchars($m['sender']) : '' ?></span>
            <span class="badge badge-<?= $mc ?>"><?= $ml ?></span>
        </div>
        <p><?= htmlspecialchars((string) $m['message']) ?></p>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
