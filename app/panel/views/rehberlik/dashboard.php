<?php /* Rehberlik Dashboard */ ?>

<!-- İstatistik Kartlar -->
<div class="stats-grid stats-grid-3">
    <div class="stat-card green">
        <div class="stat-card-label">Toplam Görüşme</div>
        <div class="stat-card-value"><?= $totalNotes ?></div>
        <div class="stat-card-sub">Tüm zamanlar</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-card-label">Bu Ay</div>
        <div class="stat-card-value"><?= $monthNotes ?></div>
        <div class="stat-card-sub"><?= date_tr('F Y') ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Takip Bekliyor</div>
        <div class="stat-card-value"><?= $pendingFollowup ?></div>
        <div class="stat-card-sub">Planlanmış takip</div>
    </div>
</div>

<div class="grid-2" style="gap:1rem;margin-top:1rem">

    <!-- Bugünkü Takipler -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Bugünkü Görüşme Planı</h2>
            <?php if (!empty($todayFollowups)): ?>
            <span class="badge badge-red no-dot"><?= count($todayFollowups) ?></span>
            <?php endif; ?>
        </div>
        <?php if (empty($todayFollowups)): ?>
            <div class="empty-state"><p>Bugün için planlanmış görüşme yok.</p></div>
        <?php else: foreach ($todayFollowups as $f):
            $catColors = ['akademik'=>'blue','psikolojik'=>'purple','kariyer'=>'green','devamsizlik'=>'amber','diger'=>'gray'];
            $cc = $catColors[$f['category']] ?? 'gray';
        ?>
            <div class="list-item">
                <div class="avatar avatar-sm avatar-<?= $cc ?>"><?= strtoupper(mb_substr($f['student_name'],0,1)) ?></div>
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($f['student_name']) ?></div>
                    <div class="list-item-sub">
                        <?= $f['class_name'] ? htmlspecialchars($f['class_name']).' · ' : '' ?>
                        <span class="badge badge-<?= $cc ?> no-dot"><?= htmlspecialchars($f['category']) ?></span>
                    </div>
                </div>
                <div class="list-item-right">
                    <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $f['student_id'] ?>" class="btn btn-primary btn-sm">Git</a>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Devamsızlık Risk Grubu -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Devamsızlık Risk Grubu</h2>
            <span class="badge badge-amber no-dot">Son 30 gün</span>
        </div>
        <?php if (empty($atRisk)): ?>
            <div class="empty-state">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="20 6 9 17 4 12"/></svg>
                <h3>Risk grubu yok</h3>
            </div>
        <?php else: foreach ($atRisk as $r): ?>
            <div class="list-item">
                <div class="avatar avatar-sm avatar-amber"><?= strtoupper(mb_substr($r['student_name'],0,1)) ?></div>
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($r['student_name']) ?></div>
                    <div class="list-item-sub">
                        <?= $r['class_name'] ? htmlspecialchars($r['class_name']).' · ' : '' ?>
                        <strong class="text-danger"><?= (int) $r['absent_days'] ?> gün (<?= (int) $r['absent_count'] ?> ders)</strong>
                    </div>
                </div>
                <div class="list-item-right">
                    <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $r['student_id'] ?>" class="btn btn-secondary btn-sm">Profil</a>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Yaklaşan Takipler -->
    <?php if (!empty($upcomingFollowups)): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Yaklaşan Takipler</h2>
            <span class="text-sm text-muted">Önümüzdeki 7 gün</span>
        </div>
        <?php foreach ($upcomingFollowups as $f):
            $daysLeft = (int) ceil((strtotime($f['follow_up_date']) - time()) / 86400);
        ?>
        <div class="list-item">
            <div class="avatar avatar-sm avatar-blue"><?= strtoupper(mb_substr($f['student_name'],0,1)) ?></div>
            <div class="list-item-body">
                <div class="list-item-title"><?= htmlspecialchars($f['student_name']) ?></div>
                <div class="list-item-sub"><?= $f['class_name'] ? htmlspecialchars($f['class_name']).' · ' : '' ?><?= date('d.m.Y', strtotime($f['follow_up_date'])) ?></div>
            </div>
            <div class="list-item-right">
                <span class="badge badge-<?= $daysLeft <= 2 ? 'red' : 'blue' ?> no-dot"><?= $daysLeft ?> gün</span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Son Görüşme Notları -->
    <div class="card" style="grid-column:1/-1;min-width:0">
        <div class="card-header">
            <h2 class="card-title">Son Görüşme Notları</h2>
            <a href="<?= $base ?>/panel/rehberlik/notlar" class="btn btn-secondary btn-sm">Tümünü Gör</a>
        </div>
        <?php if (empty($recentNotes)): ?>
            <div class="empty-state"><p>Henüz görüşme notu yok.</p></div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Öğrenci</th><th>Kategori</th><th>Tür</th><th>Tarih</th><th>Danışman</th><th>Takip</th></tr>
                </thead>
                <tbody>
                <?php
                $catColors = ['akademik'=>'blue','psikolojik'=>'purple','kariyer'=>'green','devamsizlik'=>'amber','diger'=>'gray'];
                foreach ($recentNotes as $n):
                    $cc = $catColors[$n['category']] ?? 'gray';
                ?>
                    <tr>
                        <td>
                            <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $n['student_id'] ?>" class="fw-600" style="color:inherit">
                                <?= htmlspecialchars($n['student_name']) ?>
                            </a>
                        </td>
                        <td><span class="badge badge-<?= $cc ?> no-dot"><?= htmlspecialchars($n['category']) ?></span></td>
                        <td class="text-muted text-sm"><?= htmlspecialchars($n['session_type']) ?></td>
                        <td class="text-muted nowrap"><?= date('d.m.Y', strtotime($n['session_date'])) ?></td>
                        <td class="text-muted text-sm"><?= htmlspecialchars($n['counselor_name']) ?></td>
                        <td>
                            <?= $n['follow_up_date']
                                ? '<span class="badge badge-amber no-dot">'.date('d.m', strtotime($n['follow_up_date'])).'</span>'
                                : '<span class="text-muted">—</span>' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div>
