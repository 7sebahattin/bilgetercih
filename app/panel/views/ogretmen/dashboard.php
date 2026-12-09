<?php /* Öğretmen Dashboard */ ?>

<div class="card mb-4" style="background:linear-gradient(135deg,#1e40af,#0891b2);border:none;color:#fff">
    <div class="card-body d-flex align-center" style="gap:1rem">
        <div style="font-size:2.5rem">📚</div>
        <div>
            <div style="font-size:1.125rem;font-weight:700">Merhaba, <?= htmlspecialchars(Auth::user()['first_name'] ?? '') ?>!</div>
            <div style="opacity:.8;font-size:.875rem">Bugün <?= $dayName ?> — <?= date_tr('d F Y') ?></div>
        </div>
    </div>
</div>

<div class="grid-2" style="gap:1rem">

    <!-- Bugünkü Dersler -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Bugünkü Derslerim</h2><a href="<?= $base ?>/panel/program" class="btn btn-secondary btn-sm">Tüm Program</a></div>
        <?php if (empty($todaySchedule)): ?>
            <div class="empty-state"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/></svg><h3>Bugün ders yok</h3></div>
        <?php else: foreach ($todaySchedule as $cls): ?>
            <div class="list-item">
                <div style="width:4px;height:44px;background:<?= htmlspecialchars($cls['color_hex'] ?? '#2563eb') ?>;border-radius:2px;flex-shrink:0"></div>
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($cls['course_name']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($cls['class_name']) ?><?= $cls['classroom'] ? ' · ' . htmlspecialchars($cls['classroom']) : '' ?></div>
                </div>
                <div class="list-item-right d-flex" style="gap:.5rem;flex-direction:column;align-items:flex-end">
                    <span class="badge badge-blue no-dot"><?= date('H:i', strtotime($cls['time_start'])) ?> – <?= date('H:i', strtotime($cls['time_end'])) ?></span>
                    <a href="<?= $base ?>/panel/yoklama?program_id=<?= $cls['id'] ?>" class="btn btn-primary btn-sm">Yoklama Al</a>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Alınmamış Yoklamalar -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Alınmamış Yoklamalar</h2><a href="<?= $base ?>/panel/yoklama" class="btn btn-secondary btn-sm">Tümü</a></div>
        <?php if (empty($pendingAttendance)): ?>
            <div class="empty-state"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg><h3>Tüm yoklamalar alındı</h3></div>
        <?php else: foreach ($pendingAttendance as $pa): ?>
            <div class="list-item">
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($pa['class_name']) ?> — <?= htmlspecialchars($pa['course_name']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($pa['session_date_str']) ?></div>
                </div>
                <div class="list-item-right">
                    <a href="<?= $base ?>/panel/yoklama?program_id=<?= $pa['schedule_id'] ?>&tarih=<?= $pa['d'] ?>" class="btn btn-warning btn-sm">Yoklama Al</a>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Ödevlerim -->
    <div class="card" style="grid-column:1/-1">
        <div class="card-header"><h2 class="card-title">Yaklaşan Ödev Teslim Tarihleri</h2><a href="<?= $base ?>/panel/odevler" class="btn btn-secondary btn-sm">Tüm Ödevler</a></div>
        <?php if (empty($myAssignments)): ?>
            <div class="empty-state"><p>Yaklaşan ödev yok.</p></div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Ödev Başlığı</th><th>Sınıf</th><th>Ders</th><th>Son Tarih</th><th>Teslim</th></tr></thead>
                <tbody>
                <?php foreach ($myAssignments as $a):
                    $pct = $a['total_students'] > 0 ? round($a['submitted_count']/$a['total_students']*100) : 0;
                ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($a['title']) ?></strong></td>
                        <td><?= htmlspecialchars($a['class_name']) ?></td>
                        <td><?= htmlspecialchars($a['course_name']) ?></td>
                        <td class="nowrap"><?= date('d.m.Y H:i', strtotime($a['due_date'])) ?></td>
                        <td>
                            <div class="d-flex align-center" style="gap:.5rem">
                                <div class="progress" style="width:60px"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                                <span class="text-xs text-muted"><?= $a['submitted_count'] ?>/<?= $a['total_students'] ?></span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <div class="card-footer"><a href="<?= $base ?>/panel/odev/kaydet" class="btn btn-primary btn-sm">+ Yeni Ödev Ver</a></div>
    </div>

</div>
