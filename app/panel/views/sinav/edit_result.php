<?php /* Sınav Sonucu Düzenle */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Sonuç Düzenle</h1>
        <div class="text-sm text-muted">
            <a href="<?= $base ?>/panel/sinavlar">Sınavlar</a> ›
            <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>"><?= htmlspecialchars($exam['title']) ?></a> ›
            <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuclar">Sonuçlar</a>
        </div>
    </div>
    <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuclar" class="btn btn-secondary btn-sm">← Geri</a>
</div>

<div class="card" style="max-width:680px">
    <div class="card-header">
        <h3 class="card-title">
            <?= htmlspecialchars($result['first_name'].' '.$result['last_name']) ?>
            <?php if ($result['student_number']): ?>
            <span class="text-muted text-sm">(<?= htmlspecialchars($result['student_number']) ?>)</span>
            <?php endif; ?>
        </h3>
    </div>
    <div class="card-body">
        <form method="POST"
              action="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuc/<?= $result['id'] ?>/guncelle"
              id="editResultForm">
            <?= CSRF::field() ?>

            <div class="form-row cols-2 mb-3">
                <div class="form-group">
                    <label class="form-label">Doğru</label>
                    <input type="number" name="total_correct" class="form-control" min="0"
                           value="<?= $result['total_correct'] ?>" id="rCorrect">
                </div>
                <div class="form-group">
                    <label class="form-label">Yanlış</label>
                    <input type="number" name="total_wrong" class="form-control" min="0"
                           value="<?= $result['total_wrong'] ?>" id="rWrong">
                </div>
                <div class="form-group">
                    <label class="form-label">Boş</label>
                    <input type="number" name="total_empty" class="form-control" min="0"
                           value="<?= $result['total_empty'] ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Net <span class="req">*</span></label>
                    <input type="number" name="net_score" class="form-control" step="0.01" required
                           value="<?= $result['net_score'] ?>" id="rNet">
                </div>
                <div class="form-group">
                    <label class="form-label">Ham Puan</label>
                    <input type="number" name="raw_score" class="form-control" step="0.001" min="0"
                           value="<?= $result['raw_score'] ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Yüzdelik Dilim</label>
                    <input type="number" name="percentile" class="form-control" step="0.01" min="0" max="100"
                           value="<?= $result['percentile'] ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Sınıf Sırası</label>
                    <input type="number" name="class_rank" class="form-control" min="1"
                           value="<?= $result['class_rank'] ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Genel Sıra</label>
                    <input type="number" name="overall_rank" class="form-control" min="1"
                           value="<?= $result['overall_rank'] ?>">
                </div>
            </div>

            <!-- Ders bazlı sonuçlar -->
            <div style="border-top:1px solid var(--border);padding-top:.75rem;margin-bottom:1rem">
                <div class="d-flex align-center justify-between mb-2">
                    <div class="text-sm" style="font-weight:600">Ders Bazlı Net</div>
                    <button type="button" class="btn btn-secondary btn-sm" id="addSubject">+ Ders Ekle</button>
                </div>
                <div id="subjectsWrap">
                    <?php foreach ($subjectResults as $sr): ?>
                    <div class="subject-row d-flex" style="gap:.375rem;margin-bottom:.375rem">
                        <input type="text"   name="subject_name[]"    class="form-control" value="<?= htmlspecialchars($sr['subject_name']) ?>" style="flex:2">
                        <input type="number" name="subject_correct[]" class="form-control" value="<?= $sr['correct'] ?>" placeholder="D" min="0" style="width:56px;flex-shrink:0">
                        <input type="number" name="subject_wrong[]"   class="form-control" value="<?= $sr['wrong'] ?>"   placeholder="Y" min="0" style="width:56px;flex-shrink:0">
                        <input type="number" name="subject_empty[]"   class="form-control" value="<?= $sr['empty'] ?>"   placeholder="B" min="0" style="width:56px;flex-shrink:0">
                        <input type="number" name="subject_net[]"     class="form-control" value="<?= $sr['net'] ?>"     placeholder="Net" step="0.01" style="width:72px;flex-shrink:0">
                        <button type="button" class="btn btn-secondary btn-sm remove-subject">✕</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="d-flex justify-end" style="gap:.5rem">
                <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuclar" class="btn btn-secondary">İptal</a>
                <button type="submit" class="btn btn-primary" id="submitBtn">Güncelle</button>
            </div>
        </form>
    </div>
</div>

<script>
function calcNet() {
    const d = parseFloat(document.getElementById('rCorrect').value) || 0;
    const y = parseFloat(document.getElementById('rWrong').value)   || 0;
    document.getElementById('rNet').value = Math.max(0, d - y / 4).toFixed(2);
}
document.getElementById('rCorrect').addEventListener('input', calcNet);
document.getElementById('rWrong').addEventListener('input',   calcNet);

const subjTpl = () => `
<div class="subject-row d-flex" style="gap:.375rem;margin-bottom:.375rem">
    <input type="text"   name="subject_name[]"    class="form-control" placeholder="Ders adı" style="flex:2">
    <input type="number" name="subject_correct[]" class="form-control" placeholder="D" min="0" style="width:56px;flex-shrink:0">
    <input type="number" name="subject_wrong[]"   class="form-control" placeholder="Y" min="0" style="width:56px;flex-shrink:0">
    <input type="number" name="subject_empty[]"   class="form-control" placeholder="B" min="0" style="width:56px;flex-shrink:0">
    <input type="number" name="subject_net[]"     class="form-control" placeholder="Net" step="0.01" style="width:72px;flex-shrink:0">
    <button type="button" class="btn btn-secondary btn-sm remove-subject">✕</button>
</div>`;

document.getElementById('addSubject').addEventListener('click', () => {
    document.getElementById('subjectsWrap').insertAdjacentHTML('beforeend', subjTpl());
});
document.addEventListener('click', e => {
    if (e.target.classList.contains('remove-subject'))
        e.target.closest('.subject-row').remove();
});

document.getElementById('editResultForm').addEventListener('submit', () => {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.textContent = 'Güncelleniyor...';
});
</script>
