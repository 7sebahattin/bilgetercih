<?php /* Öğrenci — Notlarım */ ?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Notlarım</h1>

<!-- Ödev notları -->
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Ödev Notları</h3></div>
    <?php if (empty($gradedAssignments)): ?>
    <div class="card-body text-sm text-muted">Henüz notlandırılmış ödev yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Ödev</th><th>Ders</th><th>Puan</th><th>Tarih</th></tr></thead>
            <tbody>
            <?php foreach ($gradedAssignments as $g): ?>
            <tr>
                <td><a href="<?= $base ?>/panel/odev/<?= $g['assignment_id'] ?>" style="color:inherit;font-weight:600"><?= htmlspecialchars($g['assignment_title']) ?></a></td>
                <td class="text-sm text-muted"><?= htmlspecialchars($g['course_name']) ?></td>
                <td>
                    <?php if ($g['score'] !== null): ?>
                    <span style="font-weight:700"><?= $g['score'] ?></span>
                    <span class="text-muted">/ <?= $g['max_score'] ?></span>
                    <?php if ($g['max_score'] > 0): ?>
                    <span class="text-xs text-muted">(<?= round($g['score']/$g['max_score']*100) ?>%)</span>
                    <?php endif; ?>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td class="text-sm text-muted nowrap"><?= date('d.m.Y', strtotime($g['submitted_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Sınav sonuçları özeti -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Sınav Sonuçları</h3></div>
    <?php if (empty($examResults)): ?>
    <div class="card-body text-sm text-muted">Henüz sınav sonucu yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Sınav</th><th>Net</th><th>Sıra</th><th>Tarih</th></tr></thead>
            <tbody>
            <?php foreach ($examResults as $r): ?>
            <tr>
                <td style="font-weight:600"><?= htmlspecialchars($r['exam_title']) ?></td>
                <td style="font-weight:700;color:var(--primary)"><?= number_format((float)$r['net_score'],2) ?></td>
                <td class="text-sm text-muted"><?= $r['overall_rank'] ?? '—' ?></td>
                <td class="text-sm text-muted nowrap"><?= date('d.m.Y', strtotime($r['date_start'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
