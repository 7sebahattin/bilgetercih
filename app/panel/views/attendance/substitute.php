<?php /* Geçici derse giren öğretmen: şu an dersi olan sınıfı seç (v74) */
$phaseLabels = ['simdi' => ['Şu an derste', 'green'], 'birazdan' => ['Birazdan başlıyor', 'blue'], 'bitti' => ['Az önce bitti', 'amber']];
?>
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Geçici Ders Yoklaması</h1>
        <div class="text-sm text-muted"><?= date_tr('d F Y', strtotime($date)) ?> · <?= htmlspecialchars($nowLabel) ?></div>
    </div>
    <a href="<?= $base ?>/panel/yoklama" class="btn btn-secondary">← Yoklama</a>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">Girdiğiniz sınıfı seçin</h2></div>
    <?php if (empty($lessons)): ?>
        <div class="empty-state">
            <h3>Bu saatte dersi olan sınıf yok</h3>
            <p>Programda şu an başka bir öğretmenin dersi görünmüyor.</p>
        </div>
    <?php else: foreach ($lessons as $l): ?>
        <div class="list-item">
            <div style="width:4px;height:52px;background:<?= htmlspecialchars($l['color_hex'] ?: 'var(--primary)') ?>;border-radius:2px;flex-shrink:0"></div>
            <div class="list-item-body">
                <div class="list-item-title">
                    <?= htmlspecialchars($l['class_name']) ?> — <?= htmlspecialchars($l['course_name']) ?>
                </div>
                <div class="list-item-sub">
                    <?php if (isset($phaseLabels[$l['phase'] ?? ''])): [$pl, $pc] = $phaseLabels[$l['phase']]; ?>
                    <span class="badge badge-<?= $pc ?> no-dot"><?= $pl ?></span>
                    <?php endif; ?>
                    <?= htmlspecialchars(substr((string) $l['time_start'], 0, 5)) ?>–<?= htmlspecialchars(substr((string) $l['time_end'], 0, 5)) ?> ·
                    Dersin öğretmeni: <?= htmlspecialchars($l['teacher_first'] . ' ' . $l['teacher_last']) ?>
                </div>
            </div>
            <div class="list-item-right">
                <?php if ($l['taken']): ?>
                    <span class="badge badge-green no-dot">Alındı</span>
                <?php else: ?>
                    <a href="<?= $base ?>/panel/yoklama?program_id=<?= (int) $l['schedule_id'] ?>&tarih=<?= htmlspecialchars($date) ?>"
                       class="btn btn-<?= $l['mine'] ? 'secondary' : 'primary' ?> btn-sm"><?= $l['mine'] ? 'Görüntüle' : 'Yoklama Al' ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>
