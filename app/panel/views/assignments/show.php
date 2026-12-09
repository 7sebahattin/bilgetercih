<?php /* Ödev Detayı */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= htmlspecialchars($assignment['title']) ?></h1>
        <div class="text-sm text-muted">
            <?= htmlspecialchars($assignment['course_name']) ?> · <?= htmlspecialchars($assignment['class_name']) ?>
            · Son: <?= date('d.m.Y', strtotime($assignment['due_date'])) ?>
        </div>
    </div>
    <a href="<?= $base ?>/panel/odevler" class="btn btn-secondary btn-sm">← Geri</a>
</div>

<?php if ($assignment['description']): ?>
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Açıklama</h3></div>
    <div class="card-body" style="line-height:1.7;white-space:pre-wrap">
        <?= nl2br(htmlspecialchars($assignment['description'])) ?>
    </div>
</div>
<?php endif; ?>

<?php if ($isTeacher): ?>
<!-- Öğretmen: Teslimler Listesi -->
<div class="card">
    <div class="card-header d-flex align-center justify-between">
        <h3 class="card-title">Teslimler</h3>
        <span class="text-sm text-muted"><?= count($submissions) ?> teslim</span>
    </div>
    <?php if (empty($submissions)): ?>
    <div class="card-body text-sm text-muted">Henüz teslim yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Öğrenci</th><th>Durum</th><th>Yanıt / Not</th><th>Puan</th><th>Tarih</th></tr></thead>
            <tbody>
            <?php
            $sMap = ['submitted'=>['Teslim Edildi','green'],'graded'=>['Notlandı','blue'],'late'=>['Geç','amber'],'not_submitted'=>['Teslim Edilmedi','gray']];
            foreach ($submissions as $s):
                [$sl,$sc] = $sMap[$s['status']] ?? [$s['status'],'gray'];
                $subText = $s['content'] ?? $s['submission_text'] ?? null;
            ?>
            <tr>
                <td><?= htmlspecialchars($s['student_name']) ?>
                    <?php if ($s['student_number']): ?><div class="text-xs text-muted"><?= htmlspecialchars($s['student_number']) ?></div><?php endif; ?>
                </td>
                <td><span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span></td>
                <td class="text-sm" style="max-width:320px;white-space:pre-wrap"><?= $subText !== null && $subText !== '' ? nl2br(htmlspecialchars($subText)) : '<span class="text-muted">—</span>' ?></td>
                <td class="text-sm"><?= $s['score'] !== null ? $s['score'].' / '.$assignment['max_score'] : '—' ?></td>
                <td class="text-sm text-muted nowrap"><?= $s['submitted_at'] ? date('d.m.Y H:i', strtotime($s['submitted_at'])) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php else: ?>
<!-- Öğrenci: Teslim Formu -->
<?php
$ms = $mySubmission['status'] ?? 'not_submitted';
$isSubmitted = in_array($ms, ['submitted','graded','late']);
?>
<div class="card">
    <div class="card-header"><h3 class="card-title">Teslim Durumum</h3></div>
    <div class="card-body">
        <?php if ($isSubmitted): ?>
        <div class="d-flex align-center" style="gap:.625rem;margin-bottom:.75rem">
            <?php $sMap = ['submitted'=>['Teslim Edildi','green'],'graded'=>['Notlandı','blue'],'late'=>['Geç Teslim','amber']]; ?>
            <?php [$sl,$sc] = $sMap[$ms] ?? [$ms,'gray']; ?>
            <span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span>
            <?php if (isset($mySubmission['score']) && $mySubmission['score'] !== null): ?>
            <span style="font-weight:700;font-size:1.125rem"><?= $mySubmission['score'] ?> / <?= $assignment['max_score'] ?></span>
            <?php endif; ?>
        </div>
        <?php $submittedText = $mySubmission['content'] ?? $mySubmission['submission_text'] ?? null; ?>
        <?php if (!empty($submittedText)): ?>
        <div class="text-sm" style="border-top:1px solid var(--border);padding-top:.75rem;margin-bottom:.75rem;line-height:1.6">
            <strong>Teslim Metnim:</strong><br>
            <?= nl2br(htmlspecialchars($submittedText)) ?>
        </div>
        <?php endif; ?>
        <?php if (!empty($mySubmission['feedback'])): ?>
        <div class="text-sm" style="border-top:1px solid var(--border);padding-top:.75rem;line-height:1.6">
            <strong>Öğretmen Geri Bildirimi:</strong><br>
            <?= nl2br(htmlspecialchars($mySubmission['feedback'])) ?>
        </div>
        <?php endif; ?>
        <?php else: ?>
        <?php $isOverdue = date('Y-m-d') > $assignment['due_date']; ?>
        <?php if ($isOverdue): ?>
        <div class="text-sm" style="color:#ef4444;margin-bottom:.75rem">⚠️ Son teslim tarihi geçti. Geç teslim olarak kaydedilecek.</div>
        <?php endif; ?>
        <form method="POST" action="<?= $base ?>/panel/odev/<?= $assignment['id'] ?>/teslim">
            <?= CSRF::field() ?>
            <div class="form-group mb-3">
                <label class="form-label" for="submissionContent">Teslim Notu / Yanıt</label>
                <textarea id="submissionContent" name="content" class="form-control" rows="4"
                          placeholder="Ödev yanıtınızı veya açıklamanızı yazabilirsiniz..."></textarea>
            </div>
            <div class="d-flex justify-end">
                <button type="submit" class="btn btn-primary"
                        onclick="return confirm('Ödevi teslim etmek istediğinize emin misiniz?')">
                    Teslim Et
                </button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
