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

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= htmlspecialchars($assignment['title']) ?></h1>
        <div class="text-sm text-muted">
            <?= htmlspecialchars($assignment['course_name']) ?> · <?= htmlspecialchars($assignment['class_name']) ?>
            <?php if (!empty($assignment['teacher_name'])): ?> · <?= htmlspecialchars($assignment['teacher_name']) ?><?php endif; ?>
            · Son: <?= date('d.m.Y', strtotime($assignment['due_date'])) ?>
            · Maks. <?= (int) ($assignment['max_score'] ?? 100) ?> puan
        </div>
    </div>
    <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
        <?php if (!empty($canUpdate)): ?>
        <button type="button" class="btn btn-secondary btn-sm" onclick="openEditAssignmentModal()">Düzenle</button>
        <?php endif; ?>
        <?php if (!empty($canDelete)): ?>
        <form method="POST" action="<?= $base ?>/panel/odev/<?= (int) $assignment['id'] ?>/sil" style="margin:0"
              onsubmit="return confirm('Bu ödevi ve tüm öğrenci teslim/not kayıtlarını kalıcı olarak silmek istediğinize emin misiniz?')">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-danger btn-sm">Sil</button>
        </form>
        <?php endif; ?>
        <a href="<?= $base ?>/panel/odevler" class="btn btn-secondary btn-sm">← Geri</a>
    </div>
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
<?php
$maxScore  = max(1, (int) ($assignment['max_score'] ?? 100));
$halfScore = (int) round($maxScore / 2);
$gradedCnt = count(array_filter($submissions, fn($r) => ($r['status'] ?? '') === 'graded'));
$submitCnt = count(array_filter($submissions, fn($r) => in_array($r['status'] ?? '', ['submitted', 'graded', 'late'], true)));
?>
<!-- Öğretmen / Yönetici: Öğrenci Teslimleri ve Hızlı Notlandırma -->
<div class="card">
    <div class="card-header d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
        <h3 class="card-title">Öğrenciler &amp; Değerlendirme</h3>
        <span class="text-sm text-muted">
            <?= count($submissions) ?> öğrenci · <?= $submitCnt ?> teslim · <?= $gradedCnt ?> notlandı
        </span>
    </div>
    <?php if (empty($submissions)): ?>
    <div class="card-body text-sm text-muted">Bu sınıfa kayıtlı öğrenci veya teslim kaydı bulunmuyor.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>Durum</th>
                    <th>Yanıt / Ek</th>
                    <th>Tarih</th>
                    <th style="min-width:300px">Notlandırma / Geri Bildirim</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $sMap = [
                'submitted'     => ['Teslim Edildi', 'green'],
                'graded'        => ['Notlandı', 'blue'],
                'late'          => ['Geç', 'amber'],
                'not_submitted' => ['Teslim Edilmedi', 'gray'],
            ];
            foreach ($submissions as $s):
                $stKey = $s['status'] ?? 'not_submitted';
                [$sl, $sc] = $sMap[$stKey] ?? [$stKey, 'gray'];
                $subText = $s['clean_text'] ?? $s['content'] ?? $s['submission_text'] ?? null;
                $attPath = $validateAttachment($s['attachment_path_clean'] ?? $s['file_path'] ?? $s['attachment_path'] ?? null);
                $attUrl  = $attPath ? ($base . '/' . htmlspecialchars($attPath)) : null;
                $attExt  = $attPath ? strtolower(pathinfo($attPath, PATHINFO_EXTENSION)) : '';
                $isImg   = in_array($attExt, ['jpg', 'jpeg', 'png', 'webp'], true);
                $sid     = (int) $s['student_id'];
            ?>
            <tr>
                <td data-label="Öğrenci">
                    <div class="fw-600 text-sm"><?= htmlspecialchars($s['student_name']) ?></div>
                    <?php if (!empty($s['student_number'])): ?>
                    <div class="text-xs text-muted"><?= htmlspecialchars($s['student_number']) ?></div>
                    <?php endif; ?>
                </td>
                <td data-label="Durum">
                    <span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span>
                    <?php if (isset($s['score']) && $s['score'] !== null): ?>
                    <div class="text-xs fw-700" style="margin-top:.25rem;color:var(--primary)">
                        <?= (int) $s['score'] ?> / <?= $maxScore ?>
                    </div>
                    <?php endif; ?>
                </td>
                <td data-label="Yanıt / Ek" class="text-sm" style="max-width:260px">
                    <?php if ($subText !== null && $subText !== ''): ?>
                        <div style="white-space:pre-wrap;margin-bottom:<?= $attUrl ? '.375rem' : '0' ?>"><?= nl2br(htmlspecialchars($subText)) ?></div>
                    <?php endif; ?>
                    <?php if ($attUrl): ?>
                        <?php if ($isImg): ?>
                        <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
                            <a href="<?= $attUrl ?>" target="_blank" rel="noopener noreferrer" title="Önizle">
                                <img src="<?= $attUrl ?>" alt="Ödev eki"
                                     style="width:40px;height:40px;object-fit:cover;border-radius:6px;border:1px solid var(--border)">
                            </a>
                            <a href="<?= $attUrl ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-xs">Aç</a>
                        </div>
                        <?php else: ?>
                        <a href="<?= $attUrl ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-xs">PDF Aç</a>
                        <?php endif; ?>
                    <?php elseif ($subText === null || $subText === ''): ?>
                        <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td data-label="Tarih" class="text-sm text-muted nowrap">
                    <?= !empty($s['submitted_at']) ? date('d.m.Y H:i', strtotime($s['submitted_at'])) : '—' ?>
                </td>
                <td data-label="Notlandırma / Geri Bildirim">
                    <?php if (!empty($canManage)): ?>
                    <form method="POST" action="<?= $base ?>/panel/odev/<?= (int) $assignment['id'] ?>/notla"
                          id="gradeForm-<?= $sid ?>" style="display:flex;flex-direction:column;gap:.375rem;margin:0">
                        <?= CSRF::field() ?>
                        <input type="hidden" name="student_id" value="<?= $sid ?>">
                        <div class="d-flex" style="gap:.25rem;flex-wrap:wrap">
                            <button type="button" class="btn btn-xs btn-secondary"
                                    style="border-color:var(--success);color:var(--success)"
                                    onclick="quickGrade(<?= $sid ?>, <?= $maxScore ?>)">
                                Yaptı (<?= $maxScore ?>)
                            </button>
                            <button type="button" class="btn btn-xs btn-secondary"
                                    style="border-color:var(--warning);color:var(--warning)"
                                    onclick="quickGrade(<?= $sid ?>, <?= $halfScore ?>)">
                                Eksik (<?= $halfScore ?>)
                            </button>
                            <button type="button" class="btn btn-xs btn-secondary"
                                    style="border-color:var(--danger);color:var(--danger)"
                                    onclick="quickGrade(<?= $sid ?>, 0)">
                                Yapmadı (0)
                            </button>
                        </div>
                        <div class="d-flex align-center" style="gap:.375rem;flex-wrap:wrap">
                            <input type="number" name="score" id="gradeScore-<?= $sid ?>"
                                   class="form-control" min="0" max="<?= $maxScore ?>"
                                   value="<?= isset($s['score']) && $s['score'] !== null ? (int) $s['score'] : '' ?>"
                                   placeholder="0-<?= $maxScore ?>" required
                                   style="width:82px;min-height:34px;padding:.25rem .5rem;font-size:.8125rem">
                            <input type="text" name="feedback"
                                   class="form-control"
                                   value="<?= htmlspecialchars((string) ($s['feedback'] ?? '')) ?>"
                                   placeholder="Geri bildirim..."
                                   style="flex:1;min-width:130px;min-height:34px;padding:.25rem .5rem;font-size:.8125rem">
                            <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
                        </div>
                    </form>
                    <?php else: ?>
                        <span class="text-sm"><?= isset($s['score']) && $s['score'] !== null ? (int) $s['score'] . ' / ' . $maxScore : '—' ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($canManage)): ?>
<!-- Ödev Düzenle Modal (btModal) -->
<div id="editAssignmentModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Ödevi Düzenle</h3>
            <button type="button" class="modal-close" onclick="closeEditAssignmentModal()" aria-label="Kapat">✕</button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/odev/<?= (int) $assignment['id'] ?>/guncelle">
            <?= CSRF::field() ?>
            <div class="modal-body">
                <div class="form-group mb-3">
                    <label class="form-label">Başlık <span class="req">*</span></label>
                    <input type="text" name="title" class="form-control" required maxlength="300"
                           value="<?= htmlspecialchars($assignment['title']) ?>">
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Sınıf <span class="req">*</span></label>
                        <select name="class_id" class="form-control" required>
                            <?php foreach ($classes ?? [] as $cl): ?>
                            <option value="<?= (int) $cl['id'] ?>" <?= (int) $assignment['class_id'] === (int) $cl['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cl['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ders <span class="req">*</span></label>
                        <select name="course_id" class="form-control" required>
                            <?php foreach ($courses ?? [] as $co): ?>
                            <option value="<?= (int) $co['id'] ?>" <?= (int) $assignment['course_id'] === (int) $co['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($co['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Son Tarih <span class="req">*</span></label>
                        <input type="date" name="due_date" class="form-control" required
                               value="<?= htmlspecialchars(substr((string) $assignment['due_date'], 0, 10)) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Maks. Puan</label>
                        <input type="number" name="max_score" class="form-control" min="1"
                               value="<?= (int) ($assignment['max_score'] ?? 100) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Açıklama</label>
                    <textarea name="description" class="form-control" rows="4" style="resize:vertical"><?= htmlspecialchars((string) ($assignment['description'] ?? '')) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEditAssignmentModal()">İptal</button>
                <button type="submit" class="btn btn-primary">Değişiklikleri Kaydet</button>
            </div>
        </form>
    </div>
</div>
<script>
function quickGrade(studentId, score) {
    var form  = document.getElementById('gradeForm-' + studentId);
    var input = document.getElementById('gradeScore-' + studentId);
    if (!form || !input) return;
    input.value = score;
    form.submit();
}
function openEditAssignmentModal() {
    var el = document.getElementById('editAssignmentModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.open === 'function') {
        window.btModal.open('editAssignmentModal');
    } else if (typeof openModal === 'function') {
        openModal('editAssignmentModal');
    } else {
        el.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}
function closeEditAssignmentModal() {
    var el = document.getElementById('editAssignmentModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.close === 'function') {
        window.btModal.close('editAssignmentModal');
    } else if (typeof closeModal === 'function') {
        closeModal('editAssignmentModal');
    } else {
        el.classList.remove('open');
        document.body.style.overflow = '';
    }
}
</script>
<?php endif; ?>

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
