<?php /* Sınav Sonuçları */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Sonuçlar</h1>
        <div class="text-sm text-muted">
            <a href="<?= $base ?>/panel/sinavlar">Sınavlar</a> ›
            <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>"><?= htmlspecialchars($exam['title']) ?></a>
        </div>
    </div>
    <div class="d-flex" style="gap:.375rem">
        <?php if ($canManage && !empty($students)): ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="openResultModal()">+ Sonuç Gir</button>
        <?php endif; ?>
        <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>" class="btn btn-secondary btn-sm">← Sınav Detayı</a>
    </div>
</div>

<!-- Filtreler -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuclar"
              class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="flex:1;min-width:180px;margin:0">
                <label class="form-label" style="font-size:.75rem">Öğrenci Ara</label>
                <input type="text" name="ara" class="form-control" placeholder="Ad, soyad, numara..."
                       value="<?= htmlspecialchars($search) ?>">
            </div>
            <?php if (!empty($classes)): ?>
            <div class="form-group" style="min-width:130px;margin:0">
                <label class="form-label" style="font-size:.75rem">Sınıf</label>
                <select name="sinif" class="form-control">
                    <option value="">Tüm Sınıflar</option>
                    <?php foreach ($classes as $cl): ?>
                    <option value="<?= $cl['id'] ?>" <?= $classId===(int)$cl['id']?'selected':'' ?>><?= htmlspecialchars($cl['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div style="margin:0;display:flex;gap:.375rem">
                <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
                <?php if ($search || $classId): ?>
                <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuclar" class="btn btn-secondary btn-sm">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if (empty($results)): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
    </svg>
    <h3>Sonuç bulunamadı</h3>
    <?php if ($canManage && !empty($students)): ?>
    <p><button type="button" class="btn btn-primary btn-sm" onclick="openResultModal()">İlk sonucu gir</button></p>
    <?php endif; ?>
</div></div>
<?php else: ?>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th style="width:50px">#</th>
                    <th>Öğrenci</th>
                    <th>D</th>
                    <th>Y</th>
                    <th>B</th>
                    <th>Net</th>
                    <?php if (!empty($subjectNames)): ?>
                    <?php foreach ($subjectNames as $sn): ?>
                    <th class="text-xs text-muted nowrap"><?= htmlspecialchars($sn) ?></th>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($canManage): ?>
                    <th></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($results as $i => $r): ?>
            <tr>
                <td style="font-weight:700;color:<?= $i===0?'#f59e0b':($i===1?'#94a3b8':($i===2?'#cd7c3c':'inherit')) ?>">
                    <?= $r['overall_rank'] ?? ($i+1) ?>
                </td>
                <td>
                    <a href="<?= $base ?>/panel/ogrenci/<?= $r['student_id'] ?>" style="font-weight:600;color:inherit">
                        <?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?>
                    </a>
                    <?php if ($r['class_name']): ?>
                    <div class="text-xs text-muted"><?= htmlspecialchars($r['class_name']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-sm"><?= $r['total_correct'] ?></td>
                <td class="text-sm" style="color:#ef4444"><?= $r['total_wrong'] ?></td>
                <td class="text-sm text-muted"><?= $r['total_empty'] ?></td>
                <td style="font-weight:700;color:var(--primary)"><?= number_format((float)$r['net_score'],2) ?></td>
                <?php if (!empty($subjectNames)): ?>
                <?php foreach ($subjectNames as $sn): ?>
                <td class="text-sm text-muted">
                    <?= isset($subjectMap[$r['id']][$sn]) ? number_format((float)$subjectMap[$r['id']][$sn]['net'], 2) : '—' ?>
                </td>
                <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($canManage): ?>
                <td>
                    <a href="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuc/<?= $r['id'] ?>/duzenle"
                       class="btn btn-secondary btn-sm" title="Düzenle">✎</a>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sayfalama -->
<?php if ($totalPages > 1): ?>
<div class="d-flex justify-between align-center mt-4">
    <span class="text-sm text-muted">Toplam <?= $total ?> sonuç</span>
    <div class="d-flex" style="gap:.375rem">
        <?php
        $qs    = array_filter(['ara'=>$search,'sinif'=>$classId?:0]);
        $qBase = $qs ? '?'.http_build_query($qs).'&sayfa=' : '?sayfa=';
        ?>
        <?php if ($page > 1): ?>
        <a href="<?= $qBase.($page-1) ?>" class="btn btn-secondary btn-sm">‹</a>
        <?php endif; ?>
        <?php for ($i=max(1,$page-2);$i<=min($totalPages,$page+2);$i++): ?>
        <a href="<?= $qBase.$i ?>" class="btn btn-sm <?= $i===$page?'btn-primary':'btn-secondary' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
        <a href="<?= $qBase.($page+1) ?>" class="btn btn-secondary btn-sm">›</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>

<!-- Sonuç Gir Modal -->
<?php if ($canManage && !empty($students)): ?>
<div id="resultModal" class="modal-backdrop">
    <div class="modal" style="max-width:620px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Sonuç Gir</h3>
            <button type="button" class="modal-close" onclick="closeResultModal()">✕</button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sinav/<?= $exam['id'] ?>/sonuc/kaydet" id="resultForm">
            <?= CSRF::field() ?>
            <div class="modal-body">

                <!-- Öğrenci seç -->
                <div class="form-group mb-3">
                    <label class="form-label">Öğrenci <span class="req">*</span></label>
                    <select name="student_id" class="form-control" required>
                        <option value="">— Öğrenci Seçin —</option>
                        <?php foreach ($students as $st): ?>
                        <option value="<?= $st['id'] ?>">
                            <?= htmlspecialchars($st['name']) ?>
                            <?php if ($st['student_number']): ?>(<?= htmlspecialchars($st['student_number']) ?>)<?php endif; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Toplam D/Y/B/Net -->
                <div class="form-row cols-2" style="margin-bottom:.75rem">
                    <div class="form-group">
                        <label class="form-label">Doğru</label>
                        <input type="number" name="total_correct" class="form-control" value="0" min="0" id="rCorrect">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Yanlış</label>
                        <input type="number" name="total_wrong"   class="form-control" value="0" min="0" id="rWrong">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Boş</label>
                        <input type="number" name="total_empty"   class="form-control" value="0" min="0">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Net <span class="req">*</span></label>
                        <input type="number" name="net_score" class="form-control" step="0.01" required id="rNet">
                    </div>
                </div>

                <!-- Opsiyonel alanlar -->
                <div class="form-row cols-2" style="margin-bottom:.75rem">
                    <div class="form-group">
                        <label class="form-label">Ham Puan</label>
                        <input type="number" name="raw_score" class="form-control" step="0.001" min="0">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Yüzdelik Dilim</label>
                        <input type="number" name="percentile" class="form-control" step="0.01" min="0" max="100">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Sınıf Sırası</label>
                        <input type="number" name="class_rank" class="form-control" min="1">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Genel Sıra</label>
                        <input type="number" name="overall_rank" class="form-control" min="1">
                    </div>
                </div>

                <!-- Ders bazlı sonuçlar -->
                <div style="border-top:1px solid var(--border);padding-top:.75rem">
                    <div class="d-flex align-center justify-between mb-2">
                        <div class="text-sm" style="font-weight:600">Ders Bazlı Net</div>
                        <button type="button" class="btn btn-secondary btn-sm" id="addSubject">+ Ders Ekle</button>
                    </div>
                    <div id="subjectsWrap">
                        <?php
                        $defaultSubjects = ['YKS','LGS','Arasınıf','Deneme','Kazanim'];
                        $presets = [
                            'YKS'     => ['Türkçe','Sosyal Bilimler','Temel Matematik','Fen Bilimleri'],
                            'LGS'     => ['Türkçe','İnkılap Tarihi','Din','İngilizce','Matematik','Fen Bilimleri'],
                            'default' => [],
                        ];
                        $subjectList = $presets[$exam['exam_type']] ?? $presets['default'];
                        foreach ($subjectList as $sn):
                        ?>
                        <div class="subject-row d-flex" style="gap:.375rem;margin-bottom:.375rem">
                            <input type="text"   name="subject_name[]"    class="form-control" value="<?= htmlspecialchars($sn) ?>" style="flex:2">
                            <input type="number" name="subject_correct[]" class="form-control" placeholder="D" min="0" style="width:56px;flex-shrink:0">
                            <input type="number" name="subject_wrong[]"   class="form-control" placeholder="Y" min="0" style="width:56px;flex-shrink:0">
                            <input type="number" name="subject_empty[]"   class="form-control" placeholder="B" min="0" style="width:56px;flex-shrink:0">
                            <input type="number" name="subject_net[]"     class="form-control" placeholder="Net" step="0.01" style="width:72px;flex-shrink:0">
                            <button type="button" class="btn btn-secondary btn-sm remove-subject">✕</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeResultModal()">İptal</button>
                <button type="submit" class="btn btn-primary" id="resultSubmitBtn">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
function openResultModal()  { document.getElementById('resultModal').style.display='flex'; }
function closeResultModal() { document.getElementById('resultModal').style.display='none'; }

// D - Y/4 = Net otomatik hesap
function calcNet() {
    const d = parseFloat(document.getElementById('rCorrect').value) || 0;
    const y = parseFloat(document.getElementById('rWrong').value)   || 0;
    document.getElementById('rNet').value = Math.max(0, d - y / 4).toFixed(2);
}
document.getElementById('rCorrect').addEventListener('input', calcNet);
document.getElementById('rWrong').addEventListener('input',   calcNet);

// Ders satırı ekle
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

document.getElementById('resultForm').addEventListener('submit', () => {
    const btn = document.getElementById('resultSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Kaydediliyor...';
});
</script>
<?php endif; ?>
