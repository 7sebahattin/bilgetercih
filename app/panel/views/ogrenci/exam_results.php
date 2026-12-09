<?php /* Öğrenci — Sınav Sonuçlarım */ ?>
<?php $typeLabels = ['YKS'=>'YKS','LGS'=>'LGS','Arasınıf'=>'Arasınıf','Deneme'=>'Deneme','Kazanim'=>'Kazanım']; ?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Sınav Sonuçlarım</h1>

<?php if (empty($results)): ?>
<div class="card"><div class="empty-state">
    <h3>Henüz sınav sonucunuz yok</h3>
    <p class="text-muted">Sonuçlar girildiğinde burada görünecek.</p>
</div></div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:1rem">
<?php foreach ($results as $r):
    $subjects = $subjectMap[$r['id']] ?? [];
?>
<div class="card">
    <div class="card-body">
        <div class="d-flex align-start justify-between mb-3" style="flex-wrap:wrap;gap:.5rem">
            <div>
                <div style="font-weight:700;font-size:1rem"><?= htmlspecialchars($r['exam_title']) ?></div>
                <div class="text-sm text-muted"><?= date('d.m.Y', strtotime($r['date_start'])) ?> · <?= htmlspecialchars($typeLabels[$r['exam_type']] ?? $r['exam_type']) ?></div>
            </div>
            <div style="text-align:right">
                <div style="font-size:1.75rem;font-weight:800;color:var(--primary);line-height:1"><?= number_format((float)$r['net_score'],2) ?></div>
                <div class="text-xs text-muted">Net</div>
            </div>
        </div>

        <div class="d-flex" style="gap:1.5rem;flex-wrap:wrap;padding:.75rem;background:var(--surface-2,#f8fafc);border-radius:.5rem;margin-bottom:.75rem">
            <div style="text-align:center">
                <div style="font-weight:700;color:#10b981"><?= $r['total_correct'] ?></div>
                <div class="text-xs text-muted">Doğru</div>
            </div>
            <div style="text-align:center">
                <div style="font-weight:700;color:#ef4444"><?= $r['total_wrong'] ?></div>
                <div class="text-xs text-muted">Yanlış</div>
            </div>
            <div style="text-align:center">
                <div style="font-weight:700;color:var(--text-muted)"><?= $r['total_empty'] ?></div>
                <div class="text-xs text-muted">Boş</div>
            </div>
            <?php if ($r['overall_rank']): ?>
            <div style="text-align:center">
                <div style="font-weight:700;color:#f59e0b"><?= $r['overall_rank'] ?></div>
                <div class="text-xs text-muted">Genel Sıra</div>
            </div>
            <?php endif; ?>
            <?php if ($r['class_rank']): ?>
            <div style="text-align:center">
                <div style="font-weight:700;color:#8b5cf6"><?= $r['class_rank'] ?></div>
                <div class="text-xs text-muted">Sınıf Sırası</div>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($subjects)): ?>
        <div>
            <div class="text-xs text-muted mb-1">Ders Bazlı Netler</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:.375rem">
                <?php foreach ($subjects as $s): ?>
                <div style="padding:.5rem .625rem;background:var(--surface);border:1px solid var(--border);border-radius:.375rem;font-size:.75rem">
                    <div style="font-weight:600;margin-bottom:.125rem"><?= htmlspecialchars($s['subject_name']) ?></div>
                    <div class="d-flex justify-between">
                        <span class="text-muted"><?= $s['correct'] ?>D / <?= $s['wrong'] ?>Y</span>
                        <span style="font-weight:700;color:var(--primary)"><?= number_format((float)$s['net'],2) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
