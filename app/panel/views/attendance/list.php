<?php /* Yoklama Ana Sayfa — Ders Listesi */ ?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Yoklama</h1>
        <div class="text-sm text-muted">
            <?= date_tr('d F Y', strtotime($date)) ?><?= !empty($activeTerm['name']) ? ' · ' . htmlspecialchars($activeTerm['name']) : '' ?>
        </div>
    </div>
    <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
        <?php if (is_array($substituteBusy ?? null)):
            $subBusyNow = (bool) array_filter($substituteBusy, static fn (array $r): bool => $nowMinutes >= $r[0] && $nowMinutes < $r[1]);
        ?>
        <a href="<?= $base ?>/panel/yoklama/gecici" class="btn btn-primary" id="substituteBtn"
           data-busy="<?= htmlspecialchars((string) json_encode($substituteBusy)) ?>" data-now="<?= (int) $nowMinutes ?>"
           style="<?= $subBusyNow ? 'display:none' : '' ?>">Geçici Derse Gir</a>
        <script>
        // Sayfa açık kalırsa düğme, kendi ders saati başlayınca gizlenir, bitince geri gelir
        (function () {
            const btn = document.getElementById('substituteBtn');
            const busy = JSON.parse(btn.dataset.busy), start = Number(btn.dataset.now), opened = Date.now();
            const tick = function () {
                const now = start + (Date.now() - opened) / 60000;
                btn.style.display = busy.some(r => now >= r[0] && now < r[1]) ? 'none' : '';
            };
            setInterval(tick, 30000);
            document.addEventListener('visibilitychange', tick);
        })();
        </script>
        <?php endif; ?>
        <?php if (!empty($lessonSwitch)): ?>
        <div class="d-flex" style="gap:.25rem">
            <?php foreach (['benim' => 'Derslerim', 'tumu' => 'Tüm dersler'] as $k => $lbl): ?>
            <a href="<?= $base ?>/panel/yoklama?tarih=<?= htmlspecialchars($date) ?>&dersler=<?= $k ?>"
               class="btn btn-sm <?= $lessonSwitch === $k ? 'btn-primary' : 'btn-secondary' ?>"<?= $lessonSwitch === $k ? ' aria-current="page"' : '' ?>><?= $lbl ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <!-- Tarih Seçici -->
        <form method="GET" action="<?= $base ?>/panel/yoklama" class="d-flex align-center" style="gap:.5rem">
            <input type="date" name="tarih" value="<?= htmlspecialchars($date) ?>"
                   class="form-control" style="width:160px" onchange="this.form.submit()">
            <?php if (!empty($lessonSwitch)): ?><input type="hidden" name="dersler" value="<?= $lessonSwitch ?>"><?php endif; ?>
        </form>
    </div>
</div>

<?php if (!empty($pending)): ?>
<!-- Alınmamış Yoklamalar -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Alınmamış Yoklamalar</h2>
        <span class="badge badge-red no-dot"><?= count($pending) ?></span>
    </div>
    <?php foreach ($pending as $p): ?>
    <div class="list-item">
        <div style="width:4px;height:44px;background:<?= htmlspecialchars($p['color_hex'] ?? '#2563eb') ?>;border-radius:2px;flex-shrink:0"></div>
        <div class="list-item-body">
            <div class="list-item-title"><?= htmlspecialchars($p['course_name']) ?> — <?= htmlspecialchars($p['class_name']) ?></div>
            <div class="list-item-sub">
                <?= htmlspecialchars($dayNames[(int)$p['day_of_week']] ?? '') ?> ·
                <?= date('d.m.Y', strtotime($p['session_date'])) ?> ·
                <?= date('H:i', strtotime($p['time_start'])) ?>
            </div>
        </div>
        <div class="list-item-right">
            <a href="<?= $base ?>/panel/yoklama?program_id=<?= $p['schedule_id'] ?>&tarih=<?= htmlspecialchars($p['session_date']) ?>"
               class="btn btn-warning btn-sm">Yoklama Al</a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Bugünkü / Seçili Gün Dersleri -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">
            <?= $date === date('Y-m-d') ? 'Bugünkü Dersler' : date_tr('d F Y', strtotime($date)).' Dersleri' ?>
        </h2>
    </div>
    <?php if (empty($schedules)): ?>
        <div class="empty-state">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="16" y1="2" x2="16" y2="6"/></svg>
            <h3>Bu gün ders yok</h3>
            <p>Seçili tarihte programlanmış ders bulunamadı.</p>
            <?php if (!empty($scheduledDays)): ?>
                <?php
                $dayLabels = array_values(array_filter(array_map(
                    static fn (int $d): string => (string) ($dayNames[$d] ?? ''),
                    $scheduledDays
                )));
                ?>
                <?php if (!empty($dayLabels)): ?>
                <p class="text-sm text-muted" style="margin-top:.5rem">
                    Bu dönemdeki ders günleri: <strong><?= htmlspecialchars(implode(', ', $dayLabels)) ?></strong>.
                    Yukarıdan uygun bir tarih seçebilirsiniz.
                </p>
                <?php endif; ?>
            <?php else: ?>
                <?php if (!empty($unpublishedDraftCount)): ?>
                <p class="text-sm text-muted" style="margin-top:.5rem">
                    Ders Programı modülünde henüz yayınlanmamış <strong><?= (int) $unpublishedDraftCount ?></strong> taslak ders görünüyor.
                    Yoklamaya düşmesi için programın <strong>Yedekleme / Yayınla</strong> ekranından yayınlanması gerekir.<?php if (!empty($canOpenDp)): ?>
                    <a href="<?= $base ?>/panel/ders-programi">Ders Programı'nı aç</a><?php endif; ?>
                </p>
                <?php endif; ?>
                <?php if (!empty($otherTermNames)): ?>
                <p class="text-sm text-muted" style="margin-top:.5rem">
                    Diğer dönemlerde kayıtlı ders bulunuyor: <strong><?= htmlspecialchars(implode(', ', $otherTermNames)) ?></strong>.
                    Sol alttaki dönem seçiciden geçiş yapabilirsiniz.
                </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php else: foreach ($schedules as $s):
        $done = !empty($s['session_id']);
    ?>
        <div class="list-item">
            <div style="width:4px;height:52px;background:<?= htmlspecialchars($s['color_hex'] ?? '#2563eb') ?>;border-radius:2px;flex-shrink:0"></div>
            <div class="list-item-body">
                <div class="list-item-title">
                    <?= htmlspecialchars($s['course_name']) ?>
                    <span class="badge badge-blue no-dot" style="margin-left:.375rem"><?= htmlspecialchars($s['class_name']) ?></span>
                </div>
                <div class="list-item-sub">
                    <?= date('H:i', strtotime($s['time_start'])) ?>–<?= date('H:i', strtotime($s['time_end'])) ?> ·
                    <?= htmlspecialchars($s['teacher_first'] . ' ' . $s['teacher_last']) ?> ·
                    <?= $s['student_count'] ?> öğrenci<?php if (!empty($s['taken_by'])): ?> ·
                    Yoklamayı alan: <?= htmlspecialchars($s['taken_by']) ?><?php endif; ?>
                </div>
            </div>
            <div class="list-item-right d-flex" style="gap:.375rem;align-items:center">
                <?php if ($done): ?>
                    <span class="badge badge-green no-dot">Alındı</span>
                    <a href="<?= $base ?>/panel/yoklama?program_id=<?= $s['schedule_id'] ?>&tarih=<?= htmlspecialchars($date) ?>"
                       class="btn btn-secondary btn-sm">Görüntüle</a>
                <?php else: ?>
                    <a href="<?= $base ?>/panel/yoklama?program_id=<?= $s['schedule_id'] ?>&tarih=<?= htmlspecialchars($date) ?>"
                       class="btn btn-primary btn-sm">Yoklama Al</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>
