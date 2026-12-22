<?php
/* Bir gönderimin ayrıntısı (v97): özet, alıcı listesi, başarısızlara tekrar gönder */
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
[$bl, $bc] = SmsBatches::batchLabel($batch);
$sure  = count($retry['sure']);
$maybe = count($retry['maybe']);
$form  = static function (int $n, bool $uncertain, string $label, string $ask, string $class) use ($base, $batch, $h): void { ?>
    <form method="post" action="<?= $base ?>/panel/sms/loglar/<?= (int) $batch['id'] ?>/tekrar" style="margin:0" onsubmit="return confirm(<?= $h(json_encode($ask, JSON_UNESCAPED_UNICODE)) ?>)">
        <?= CSRF::field() ?>
        <?php if ($uncertain): ?><input type="hidden" name="belirsiz" value="1"><?php endif; ?>
        <button type="submit" class="btn <?= $class ?>"><?= $h($label) ?> (<?= $n ?>)</button>
    </form>
<?php };
?>
<div class="d-flex align-center justify-between mb-4">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Gönderim Ayrıntısı</h1>
    <a href="<?= $base ?>/panel/sms/loglar" class="btn btn-secondary btn-sm">← Geri</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="sms-batch-head">
            <strong><?= $h(SmsTemplates::readable((string) $batch['title'])) ?></strong>
            <span class="badge badge-<?= $bc ?>"><?= $bl ?></span>
        </div>
        <p class="text-sm text-muted" style="margin:.25rem 0 .75rem"><?= dt_tr($batch['created_at']) ?> · <?= $h($batch['sender']) ?> · <?= $batch['channel'] === 'whatsapp' ? 'WhatsApp' : 'SMS' ?> · <?= $h($batch['audience']) ?></p>
        <?php if ($batch['body']): ?><p class="sms-body"><?= $h(SmsTemplates::readable((string) $batch['body'])) ?></p><?php endif; ?>
        <div class="sms-sum">
            <div><b><?= (int) $batch['total'] ?></b> alıcı</div>
            <div><b><?= (int) $batch['sent'] ?></b> gönderildi</div>
            <div><b><?= (int) $batch['failed'] ?></b> gönderilemedi</div>
            <div><b><?= (int) $batch['skipped'] ?></b> atlandı</div>
        </div>
        <?php if ($sure || $maybe): ?>
        <div class="sms-retry">
            <?php if ($sure) {
                $form($sure, false, 'Başarısızlara tekrar gönder', $sure . ' mesaj yeniden gönderilecek. Onaylıyor musunuz?', 'btn-primary');
            }
            if ($maybe) {
                $form($sure + $maybe, true, 'Belirsizler dahil tekrar gönder', 'Belirsiz görünenlere mesaj ulaşmış olabilir; ikinci kez alabilirler. Yine de gönderilsin mi?', 'btn-secondary');
            } ?>
        </div>
        <?php if ($maybe): ?><p class="text-sm text-muted" style="margin:.5rem 0 0">«Belirsiz»: SMS firmasından yanıt gelmedi, mesaj ulaşmış da olabilir.</p><?php endif; ?>
        <?php endif; ?>
        <?php if ($batch['parent_id']): ?><p class="text-sm" style="margin:.5rem 0 0"><a href="<?= $base ?>/panel/sms/loglar/<?= (int) $batch['parent_id'] ?>">İlk gönderimi aç</a></p><?php endif; ?>
    </div>
</div>

<div class="card">
    <?php if (!$logs): ?>
    <div class="empty-state"><p>Bu gönderimin alıcı kaydı yok.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table bt-responsive-table">
        <thead><tr><th>Alıcı</th><th>Telefon</th><th>Öğrenci</th><th>Mesaj</th><th>Durum</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $l): [$sl, $sc] = SmsBatches::statusLabel($l); $stu = trim((string) $l['student']); ?>
        <tr>
            <td data-label="Alıcı"><?= $h(trim((string) $l['recipient']) ?: '—') ?></td>
            <td data-label="Telefon" class="nowrap"><?= $h(Phone::display($l['phone'])) ?></td>
            <td data-label="Öğrenci"><?php if ($stu === ''): ?>—<?php elseif ($cardLinks): ?><a href="<?= $base ?>/panel/ogrenci/<?= (int) $l['student_id'] ?>?sekme=mesajlar"><?= $h($stu) ?></a><?php else: ?><?= $h($stu) ?><?php endif; ?></td>
            <td data-label="Mesaj" class="sms-cell"><?= $h($l['message']) ?></td>
            <td data-label="Durum"><span class="badge badge-<?= $sc ?>"><?= $sl ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>
