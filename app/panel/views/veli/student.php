<?php /* Veli — Çocuğumun Bilgileri */ ?>

<!-- Çocuk seçici (birden fazla çocuk varsa) -->
<?php if (count($siblings) > 1): ?>
<div class="d-flex" style="gap:.375rem;margin-bottom:1.25rem;flex-wrap:wrap">
    <?php foreach ($siblings as $sib): ?>
    <a href="<?= $base ?>/panel/veli/ogrenci/<?= $sib['id'] ?>"
       class="btn btn-sm <?= $sib['id'] === $student['id'] ? 'btn-primary' : 'btn-secondary' ?>">
        <?= htmlspecialchars($sib['name']) ?>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Üst Bilgi -->
<div class="card mb-4">
    <div class="card-body d-flex align-center" style="gap:1.25rem;flex-wrap:wrap">
        <?php
        $initials = mb_strtoupper(mb_substr($student['first_name'],0,1).mb_substr($student['last_name'],0,1));
        ?>
        <div style="width:64px;height:64px;border-radius:50%;background:#2563eb;
                    color:#fff;display:flex;align-items:center;justify-content:center;
                    font-size:1.5rem;font-weight:700;flex-shrink:0">
            <?php if (!empty($student['photo_path']) && file_exists(APP_ROOT.'/'.ltrim($student['photo_path'], '/'))): ?>
            <img src="<?= $base ?>/<?= htmlspecialchars(ltrim($student['photo_path'], '/')) ?>" alt=""
                 style="width:64px;height:64px;border-radius:50%;object-fit:cover">
            <?php else: ?>
            <?= $initials ?>
            <?php endif; ?>
        </div>
        <div style="flex:1">
            <h1 style="font-size:1.25rem;font-weight:700;margin:0 0 .25rem">
                <?= htmlspecialchars($student['first_name'].' '.$student['last_name']) ?>
            </h1>
            <div class="text-sm text-muted d-flex" style="gap:1rem;flex-wrap:wrap">
                <?php if ($student['student_number']): ?>
                <span>No: <strong><?= htmlspecialchars($student['student_number']) ?></strong></span>
                <?php endif; ?>
                <?php if ($student['class_name']): ?>
                <span>Sınıf: <strong><?= htmlspecialchars($student['class_name']) ?></strong></span>
                <?php endif; ?>
                <?php if ($student['school_grade']): ?>
                <span><?= htmlspecialchars($student['school_grade']) ?>. Sınıf</span>
                <?php endif; ?>
                <?php if ($relationship): ?>
                <span>Yakınlık: <?= htmlspecialchars($relationship) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid">

    <!-- Sol Kolon -->
    <div style="min-width:0">
        <!-- Devamsızlık (Son 30 gün) -->
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title">Devamsızlık (Son 30 Gün)</h3></div>
            <div class="card-body">
                <?php
                $total   = (int)($attendance['total'] ?? 0);
                $absent  = (int)($attendance['absent'] ?? 0);
                $present = (int)($attendance['present'] ?? 0);
                $late    = (int)($attendance['late'] ?? 0);
                $rate    = $total > 0 ? round($present / $total * 100) : 100;
                ?>
                <?php if ($total === 0): ?>
                <div class="text-sm text-muted">Bu dönem devamsızlık kaydı yok.</div>
                <?php else: ?>
                <div class="stats-grid stats-grid-4" style="gap:.5rem;text-align:center;margin-bottom:.875rem">
                    <div><div style="font-size:1.5rem;font-weight:700;color:#10b981"><?= $present ?></div><div class="text-xs text-muted">Katıldı</div></div>
                    <div><div style="font-size:1.5rem;font-weight:700;color:#ef4444"><?= $absent ?></div><div class="text-xs text-muted">Gelmedi</div></div>
                    <div><div style="font-size:1.5rem;font-weight:700;color:#f59e0b"><?= $late ?></div><div class="text-xs text-muted">Geç</div></div>
                    <div><div style="font-size:1.5rem;font-weight:700;color:var(--primary)"><?= $rate ?>%</div><div class="text-xs text-muted">Katılım</div></div>
                </div>
                <div style="background:var(--border);border-radius:999px;height:8px;overflow:hidden">
                    <div style="height:8px;border-radius:999px;width:<?= $rate ?>%;
                                background:<?= $rate>=90?'#10b981':($rate>=75?'#f59e0b':'#ef4444') ?>"></div>
                </div>
                <?php if ($absent >= 3): ?>
                <div class="text-xs" style="color:#ef4444;margin-top:.5rem">⚠️ Devamsızlık sınırına dikkat edin.</div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bekleyen Ödevler -->
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title">Bekleyen Ödevler</h3></div>
            <?php if (empty($pendingAssignments)): ?>
            <div class="card-body text-sm text-muted">Bekleyen ödev yok. 🎉</div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Ödev</th><th>Ders</th><th>Son Tarih</th></tr></thead>
                    <tbody>
                    <?php foreach ($pendingAssignments as $a):
                        $isOverdue = date('Y-m-d') > $a['due_date'];
                    ?>
                    <tr>
                        <td style="font-size:.875rem"><?= htmlspecialchars($a['title']) ?></td>
                        <td class="text-xs text-muted"><?= htmlspecialchars($a['course_name']) ?></td>
                        <td class="text-xs nowrap" style="color:<?= $isOverdue?'#ef4444':'var(--text-muted)' ?>">
                            <?= date('d.m.Y', strtotime($a['due_date'])) ?>
                            <?= $isOverdue ? ' ⚠️' : '' ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sağ Kolon -->
    <div style="min-width:0">
        <!-- Bugünkü Ders Programı -->
        <div class="card mb-4">
            <?php $dayNames = ['','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar']; ?>
            <div class="card-header"><h3 class="card-title">Bugünkü Dersler (<?= $dayNames[(int)date('N')] ?>)</h3></div>
            <?php if (empty($todaySchedule)): ?>
            <div class="card-body text-sm text-muted">Bugün ders yok.</div>
            <?php else: ?>
            <div class="card-body" style="padding:.5rem">
                <?php foreach ($todaySchedule as $cs):
                    $bg = $cs['color_hex'] ?? '#2563eb';
                ?>
                <div style="display:flex;align-items:center;gap:.625rem;padding:.5rem .625rem;
                            border-left:3px solid <?= htmlspecialchars($bg) ?>;
                            background:<?= htmlspecialchars($bg) ?>10;
                            border-radius:.375rem;margin-bottom:.375rem">
                    <div style="font-size:.7rem;color:var(--text-muted);white-space:nowrap;min-width:72px">
                        <?= substr($cs['time_start'],0,5) ?> – <?= substr($cs['time_end'],0,5) ?>
                    </div>
                    <div>
                        <div style="font-weight:600;font-size:.875rem;color:<?= htmlspecialchars($bg) ?>"><?= htmlspecialchars($cs['course_name']) ?></div>
                        <div class="text-xs text-muted"><?= htmlspecialchars($cs['teacher_name']) ?><?= $cs['classroom'] ? ' · '.$cs['classroom'] : '' ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Son Sınav Sonuçları -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">Son Sınav Sonuçları</h3></div>
            <?php if (empty($recentResults)): ?>
            <div class="card-body text-sm text-muted">Henüz sınav sonucu yok.</div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Sınav</th><th>Net</th><th>Sıra</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentResults as $r): ?>
                    <tr>
                        <td>
                            <div style="font-weight:600;font-size:.875rem"><?= htmlspecialchars($r['exam_title']) ?></div>
                            <div class="text-xs text-muted"><?= date('d.m.Y', strtotime($r['date_start'])) ?></div>
                        </td>
                        <td style="font-weight:700;color:var(--primary)"><?= number_format((float)$r['net_score'],2) ?></td>
                        <td class="text-sm text-muted"><?= $r['overall_rank'] ?? '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
@media(min-width:641px){:where(.stats-grid-4){grid-template-columns:repeat(4,1fr)}}
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
</style>
