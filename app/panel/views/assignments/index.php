<?php /* Ödevler Listesi */ ?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Ödevler</h1>
        <div class="text-sm text-muted"><?= $total ?> ödev</div>
    </div>
    <?php if (!empty($canCreate)): ?>
    <button type="button" class="btn btn-primary btn-sm" onclick="openAddModal()">+ Ödev Ekle</button>
    <?php endif; ?>
</div>

<!-- Filtreler -->
<?php if ($isTeacher || !$isTeacher): ?>
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $base ?>/panel/odevler" class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <?php if ($isTeacher && !empty($classes)): ?>
            <div class="form-group" style="min-width:150px;margin:0">
                <label class="form-label" style="font-size:.75rem">Sınıf</label>
                <select name="sinif" class="form-control">
                    <option value="">Tüm Sınıflar</option>
                    <?php foreach ($classes as $cl): ?>
                    <option value="<?= $cl['id'] ?>" <?= $classId===(int)$cl['id']?'selected':'' ?>><?= htmlspecialchars($cl['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if (!$isTeacher): ?>
            <div class="form-group" style="min-width:140px;margin:0">
                <label class="form-label" style="font-size:.75rem">Durum</label>
                <select name="durum" class="form-control">
                    <option value="">Tümü</option>
                    <option value="bekleyen" <?= $status==='bekleyen'?'selected':'' ?>>Bekleyen</option>
                </select>
            </div>
            <?php endif; ?>
            <div style="margin:0">
                <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (empty($assignments)): ?>
<div class="card"><div class="empty-state">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
        <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/>
        <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>
    </svg>
    <h3>Ödev yok</h3>
</div></div>
<?php else: ?>
<div class="card">
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Başlık</th>
                    <th>Ders</th>
                    <th>Sınıf</th>
                    <?php if (!empty($canSeeAll)): ?><th>Öğretmen</th><?php endif; ?>
                    <th>Son Tarih</th>
                    <?php if ($isTeacher): ?><th>Teslim / Not</th><?php else: ?><th>Durum</th><?php endif; ?>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php
            $statusMap = ['not_submitted'=>['Teslim Edilmedi','gray'],'submitted'=>['Teslim Edildi','green'],'graded'=>['Notlandı','blue'],'late'=>['Geç Teslim','amber']];
            foreach ($assignments as $a):
                $isOverdue = !$isTeacher && date('Y-m-d') > $a['due_date'] && (!isset($a['my_status']) || !$a['my_status'] || $a['my_status'] === 'not_submitted');
            ?>
            <tr style="<?= $isOverdue ? 'background:var(--t-red-bg)' : '' ?>">
                <td data-label="Başlık" style="font-weight:600">
                    <a href="<?= $base ?>/panel/odev/<?= $a['id'] ?>" style="color:inherit;text-decoration:none">
                        <?= htmlspecialchars($a['title']) ?>
                    </a>
                </td>
                <td data-label="Ders" class="text-sm text-muted"><?= htmlspecialchars($a['course_name']) ?></td>
                <td data-label="Sınıf" class="text-sm text-muted"><?= htmlspecialchars($a['class_name']) ?></td>
                <?php if (!empty($canSeeAll)): ?>
                <td data-label="Öğretmen" class="text-sm text-muted"><?= htmlspecialchars($a['teacher_name'] ?? '—') ?></td>
                <?php endif; ?>
                <td data-label="Son Tarih" class="text-sm nowrap <?= $isOverdue?'':'text-muted' ?>" style="<?= $isOverdue?'color:#ef4444':'' ?>">
                    <?= date('d.m.Y', strtotime($a['due_date'])) ?>
                </td>
                <?php if ($isTeacher): ?>
                <td data-label="Teslim / Not" class="text-sm">
                    <span style="font-weight:600"><?= (int)($a['submitted_count']??0) ?></span>
                    <span class="text-muted">/ <?= (int)($a['total_students']??0) ?></span>
                    <?php if (!empty($a['graded_count'])): ?>
                    <span class="badge badge-blue no-dot" style="margin-left:.25rem;font-size:.7rem"><?= (int)$a['graded_count'] ?> not</span>
                    <?php endif; ?>
                </td>
                <?php else: ?>
                <td data-label="Durum">
                    <?php
                    $ms = $a['my_status'] ?? 'not_submitted';
                    [$sl,$sc] = $statusMap[$ms] ?? [$ms,'gray'];
                    ?>
                    <span class="badge badge-<?= $sc ?> no-dot"><?= $sl ?></span>
                </td>
                <?php endif; ?>
                <td data-label=""><a href="<?= $base ?>/panel/odev/<?= $a['id'] ?>" class="btn btn-secondary btn-sm">Detay</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sayfalama -->
<?php if ($totalPages > 1): ?>
<div class="d-flex justify-between align-center mt-4">
    <span class="text-sm text-muted">Toplam <?= $total ?> ödev</span>
    <div class="d-flex" style="gap:.375rem">
        <?php
        $qParams = [];
        if (!empty($classId)) $qParams['sinif'] = $classId;
        if (!empty($status))  $qParams['durum'] = $status;
        $qBase = '?' . ($qParams ? http_build_query($qParams) . '&' : '') . 'sayfa=';
        ?>
        <?php if ($page > 1): ?><a href="<?= $qBase.($page-1) ?>" class="btn btn-secondary btn-sm">‹</a><?php endif; ?>
        <?php for ($i=max(1,$page-2);$i<=min($totalPages,$page+2);$i++): ?>
        <a href="<?= $qBase.$i ?>" class="btn btn-sm <?= $i===$page?'btn-primary':'btn-secondary' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?><a href="<?= $qBase.($page+1) ?>" class="btn btn-secondary btn-sm">›</a><?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Öğretmen: Ödev Ekle Modal -->
<?php if (!empty($canCreate)): ?>
<div id="addModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Ödev Ekle</h3>
            <button type="button" class="modal-close" onclick="closeAddModal()" aria-label="Kapat">✕</button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/odev/kaydet">
            <?= CSRF::field() ?>
            <div class="modal-body">
                <div class="form-group mb-3">
                    <label class="form-label">Başlık <span class="req">*</span></label>
                    <input type="text" name="title" class="form-control" required maxlength="300">
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Sınıf <span class="req">*</span></label>
                        <select name="class_id" class="form-control" required>
                            <option value="">— Seçin —</option>
                            <?php foreach ($classes as $cl): ?>
                            <option value="<?= $cl['id'] ?>"><?= htmlspecialchars($cl['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ders <span class="req">*</span></label>
                        <select name="course_id" class="form-control" required>
                            <option value="">— Seçin —</option>
                            <?php foreach ($courses as $co): ?>
                            <option value="<?= $co['id'] ?>"><?= htmlspecialchars($co['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Son Tarih <span class="req">*</span></label>
                        <input type="date" name="due_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Maks. Puan</label>
                        <input type="number" name="max_score" class="form-control" value="100" min="1">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Açıklama</label>
                    <textarea name="description" class="form-control" rows="3" style="resize:vertical"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeAddModal()">İptal</button>
                <button type="submit" class="btn btn-primary">Oluştur</button>
            </div>
        </form>
    </div>
</div>
<script>
function openAddModal() {
    var el = document.getElementById('addModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.open === 'function') {
        window.btModal.open('addModal');
    } else if (typeof openModal === 'function') {
        openModal('addModal');
    } else {
        el.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}
function closeAddModal() {
    var el = document.getElementById('addModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.close === 'function') {
        window.btModal.close('addModal');
    } else if (typeof closeModal === 'function') {
        closeModal('addModal');
    } else {
        el.classList.remove('open');
        document.body.style.overflow = '';
    }
}
</script>
<?php endif; ?>
