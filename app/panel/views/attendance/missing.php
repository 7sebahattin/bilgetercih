<?php /* Alınmayan yoklamalar: yönetici / muhasebe takibi (v75) */ ?>
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Alınmayan Yoklamalar</h1>
        <div class="text-sm text-muted"><?= date_tr('d F Y', strtotime($date)) ?> · biten <?= (int) $endedCount ?> dersin <?= count($lessons) ?> tanesinde yoklama yok</div>
    </div>
    <form method="GET" action="<?= $base ?>/panel/yoklama/alinmayan">
        <input type="date" name="tarih" value="<?= htmlspecialchars($date) ?>" max="<?= date('Y-m-d') ?>"
               class="form-control" style="width:160px" onchange="this.form.submit()">
    </form>
</div>

<?php if (!$ready): ?>
<div class="card mb-4"><div class="card-body text-sm">
    Bildirimler ve «Öğretmeni uyar» için Süper Admin › Migrasyon Merkezi'nde «Yoklama Hatırlatmaları» kartı çalıştırılmalı.
</div></div>
<?php endif; ?>

<div class="card">
    <?php if (empty($lessons)): ?>
        <div class="empty-state"><h3>Alınmayan yoklama yok</h3><p>Bu tarihte biten derslerin hepsinin yoklaması alınmış ya da ders yok.</p></div>
    <?php else: foreach ($lessons as $l): $w = $warnings[(int) $l['schedule_id']] ?? null; ?>
        <div class="list-item">
            <div style="width:4px;height:52px;background:<?= htmlspecialchars($l['color_hex'] ?: 'var(--primary)') ?>;border-radius:2px;flex-shrink:0"></div>
            <div class="list-item-body">
                <div class="list-item-title"><?= htmlspecialchars($l['teacher_first'] . ' ' . $l['teacher_last']) ?></div>
                <div class="list-item-sub">
                    <?= htmlspecialchars(substr((string) $l['time_start'], 0, 5)) ?>–<?= htmlspecialchars(substr((string) $l['time_end'], 0, 5)) ?> ·
                    <?= htmlspecialchars($l['class_name']) ?> · <?= htmlspecialchars($l['course_name']) ?>
                    <?php if ($w): ?>
                    <br>Uyarıldı: <?= htmlspecialchars(dt_tr($w['at'])) ?> · <?= htmlspecialchars($w['by']) ?><?= $w['count'] > 1 ? ' (' . (int) $w['count'] . ' kez)' : '' ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($ready): ?>
            <form method="POST" action="<?= $base ?>/panel/yoklama/uyar" class="list-item-right">
                <?= CSRF::field() ?>
                <input type="hidden" name="schedule_id" value="<?= (int) $l['schedule_id'] ?>">
                <input type="hidden" name="session_date" value="<?= htmlspecialchars($date) ?>">
                <button type="submit" class="btn btn-<?= $w ? 'secondary' : 'warning' ?> btn-sm"><?= $w ? 'Tekrar uyar' : 'Öğretmeni uyar' ?></button>
            </form>
            <?php endif; ?>
        </div>
    <?php endforeach; endif; ?>
</div>
