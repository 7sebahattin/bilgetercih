<?php /* Ödev Detayı */ ?>
<?php
$validateAttachment = static function (?string $raw): ?string {
    if ($raw === null) return null;
    $norm = str_replace('\\', '/', ltrim(trim($raw), '/'));
    if ($norm === '' || str_contains($norm, '..')) return null;
    if (!preg_match('#^uploads/assignments/[A-Za-z0-9_.\-]+\.(jpg|jpeg|png|webp|pdf)$#i', $norm)) {
        return null;
    }
    return $norm;
};
?>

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
        <table class="table bt-responsive-table">
            <thead><tr><th>Öğrenci</th><th>Durum</th><th>Yanıt / Not</th><th>Ek Dosya</th><th>Puan</th><th>Tarih</th></tr></thead>
            <tbody>
            <?php
            $sMap = ['submitted'=>['Teslim Edildi','green'],'graded'=>['Notlandı','blue'],'late'=>['Geç','amber'],'not_submitted'=>['Teslim Edilmedi','gray']];
            foreach ($submissions as $s):
                [$sl,$sc] = $sMap[$s['status']] ?? [$s['status'],'gray'];
                $subText = $s['clean_text'] ?? $s['content'] ?? $s['submission_text'] ?? null;
                $attPath = $validateAttachment($s['attachment_path_clean'] ?? $s['file_path'] ?? $s['attachment_path'] ?? null);
                $attUrl  = $attPath ? ($base . '/' . htmlspecialchars($attPath)) : null;
                $attExt  = $attPath ? strtolower(pathinfo($attPath, PATHINFO_EXTENSION)) : '';
                $isImg   = in_array($attExt, ['jpg', 'jpeg', 'png', 'webp'], true);
            ?>
            <tr>
                <td data-label="Öğrenci"><?= htmlspecialchars($s['student_name']) ?>
                    <?php if ($s['student_number']): ?><div class="text-xs text-muted"><?= htmlspecialchars($s['student_number']) ?></div><?php endif; ?>
                </td>
                <td data-label="Durum"><span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span></td>
                <td data-label="Yanıt / Not" class="text-sm" style="max-width:320px;white-space:pre-wrap"><?= $subText !== null && $subText !== '' ? nl2br(htmlspecialchars($subText)) : '<span class="text-muted">—</span>' ?></td>
                <td data-label="Ek Dosya" class="text-sm">
                    <?php if ($attUrl): ?>
                        <?php if ($isImg): ?>
                        <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap;justify-content:flex-end">
                            <a href="<?= $attUrl ?>" target="_blank" rel="noopener noreferrer" title="Önizle">
                                <img src="<?= $attUrl ?>" alt="Ödev eki"
                                     style="width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid var(--border)">
                            </a>
                            <a href="<?= $attUrl ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-xs">Aç / İndir</a>
                        </div>
                        <?php else: ?>
                        <a href="<?= $attUrl ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-xs">PDF Aç / İndir</a>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td data-label="Puan" class="text-sm"><?= $s['score'] !== null ? $s['score'].' / '.$assignment['max_score'] : '—' ?></td>
                <td data-label="Tarih" class="text-sm text-muted nowrap"><?= $s['submitted_at'] ? date('d.m.Y H:i', strtotime($s['submitted_at'])) : '—' ?></td>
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
        <?php
        $submittedText = $mySubmission['clean_text'] ?? $mySubmission['content'] ?? $mySubmission['submission_text'] ?? null;
        $myAttPath     = $validateAttachment($mySubmission['attachment_path_clean'] ?? $mySubmission['file_path'] ?? $mySubmission['attachment_path'] ?? null);
        $myAttUrl      = $myAttPath ? ($base . '/' . htmlspecialchars($myAttPath)) : null;
        $myAttExt      = $myAttPath ? strtolower(pathinfo($myAttPath, PATHINFO_EXTENSION)) : '';
        $myAttIsImg    = in_array($myAttExt, ['jpg', 'jpeg', 'png', 'webp'], true);
        ?>
        <?php if (!empty($submittedText)): ?>
        <div class="text-sm" style="border-top:1px solid var(--border);padding-top:.75rem;margin-bottom:.75rem;line-height:1.6">
            <strong>Teslim Metnim:</strong><br>
            <?= nl2br(htmlspecialchars($submittedText)) ?>
        </div>
        <?php endif; ?>
        <?php if ($myAttUrl): ?>
        <div class="text-sm" style="border-top:1px solid var(--border);padding-top:.75rem;margin-bottom:.75rem">
            <strong>Eklenen Dosya / Fotoğraf:</strong>
            <div style="margin-top:.5rem">
                <?php if ($myAttIsImg): ?>
                <div style="margin-bottom:.5rem">
                    <a href="<?= $myAttUrl ?>" target="_blank" rel="noopener noreferrer">
                        <img src="<?= $myAttUrl ?>" alt="Teslim edilen görsel"
                             style="max-width:280px;max-height:220px;border-radius:8px;border:1px solid var(--border);object-fit:cover">
                    </a>
                </div>
                <?php endif; ?>
                <a href="<?= $myAttUrl ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                    <?= $myAttIsImg ? 'Görseli Tam Boyut Aç / İndir' : 'PDF Dosyasını Görüntüle / İndir' ?>
                </a>
            </div>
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
        <form method="POST"
              action="<?= $base ?>/panel/odev/<?= $assignment['id'] ?>/teslim"
              enctype="multipart/form-data"
              id="assignmentSubmitForm">
            <?= CSRF::field() ?>
            <div class="form-group mb-3">
                <label class="form-label" for="submissionContent">Teslim Notu / Yanıt</label>
                <textarea id="submissionContent" name="content" class="form-control" rows="4"
                          placeholder="Ödev yanıtınızı veya açıklamanızı yazabilirsiniz..."></textarea>
            </div>
            <div class="form-group mb-3">
                <label class="form-label" for="submissionAttachment">
                    Dosya / Fotoğraf Ekle <span class="text-xs text-muted">(İsteğe bağlı)</span>
                </label>
                <input type="file" id="submissionAttachment" name="attachment" class="form-control"
                       accept=".jpg,.jpeg,.png,.webp,.pdf">
                <div class="form-hint">İzin verilen türler: JPG, JPEG, PNG, WebP, PDF (maks. 5 MB)</div>
            </div>
            <div class="d-flex justify-end">
                <button type="submit" class="btn btn-primary" id="assignmentSubmitBtn">
                    Teslim Et
                </button>
            </div>
        </form>
        <script>
        (function() {
            var form = document.getElementById('assignmentSubmitForm');
            var fileInput = document.getElementById('submissionAttachment');
            var btn = document.getElementById('assignmentSubmitBtn');
            if (!form) return;
            form.addEventListener('submit', function(e) {
                if (fileInput && fileInput.files && fileInput.files[0]) {
                    var f = fileInput.files[0];
                    if (f.size > 5 * 1024 * 1024) {
                        e.preventDefault();
                        alert('Ek dosya boyutu en fazla 5 MB olabilir.');
                        return;
                    }
                    var ext = (f.name.split('.').pop() || '').toLowerCase();
                    if (['jpg', 'jpeg', 'png', 'webp', 'pdf'].indexOf(ext) === -1) {
                        e.preventDefault();
                        alert('Sadece JPG, JPEG, PNG, WebP veya PDF dosyaları yüklenebilir.');
                        return;
                    }
                }
                if (!confirm('Ödevi teslim etmek istediğinize emin misiniz?')) {
                    e.preventDefault();
                    return;
                }
                if (btn) {
                    btn.disabled = true;
                    btn.textContent = 'Gönderiliyor...';
                }
            });
        })();
        </script>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
