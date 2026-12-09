<?php /* Admin — Sınıf Yönetimi */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Sınıf Yönetimi</h1>
        <div class="text-sm text-muted"><?= count($branches) ?> sınıf tanımlı &nbsp;·&nbsp;
            Öğrenci formunda "Okul Sınıfı" alanında bu liste görünür.</div>
    </div>
    <button class="btn btn-primary" data-modal-open="addBranchModal">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
        </svg>
        Sınıf Ekle
    </button>
</div>

<?php if (empty($branches)): ?>
<div class="card">
    <div class="card-body">
        <div class="empty-state" style="padding:2rem 0">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="opacity:.3;margin-bottom:.75rem">
                <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/>
                <rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>
            </svg>
            <p style="color:var(--text-muted)">Henüz sınıf eklenmemiş. Öğrenci formunda okul sınıfı seçimi için en az bir sınıf seviyesi tanımlayın.</p>
        </div>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th style="width:40px">Sıra</th>
                    <th>Sınıf Adı</th>
                    <th>Kısa Kod</th>
                    <th>Durum</th>
                    <th style="width:160px">İşlemler</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($branches as $b): ?>
                <tr>
                    <td class="text-muted text-sm"><?= $b['sort_order'] ?></td>
                    <td><strong><?= htmlspecialchars($b['name']) ?></strong></td>
                    <td class="text-muted text-sm"><?= $b['code'] ? htmlspecialchars($b['code']) : '—' ?></td>
                    <td>
                        <?php if ($b['is_active']): ?>
                            <span class="badge badge-green no-dot">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-red no-dot">Pasif</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex" style="gap:.4rem">
                            <button class="btn btn-sm btn-secondary" onclick="openEditBranch(<?= htmlspecialchars(json_encode($b)) ?>)">
                                Düzenle
                            </button>
                            <form method="POST" action="<?= $base ?>/panel/admin/sube/<?= $b['id'] ?>/sil"
                                  onsubmit="return confirm('«<?= htmlspecialchars(addslashes($b['name'])) ?>» sınıfını silmek istediğinizden emin misiniz?')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Sınıf Ekle -->
<div id="addBranchModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px">
        <div class="modal-header">
            <h3 class="modal-title">Yeni Sınıf Ekle</h3>
            <button class="modal-close" data-modal-close="addBranchModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/admin/sube/kaydet">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
                <div class="form-group">
                    <label class="form-label">Sınıf Adı <span class="req">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="Örn: A, B, 416" required autofocus>
                </div>
                <div class="form-group">
                    <label class="form-label">Kısa Kod <span class="text-muted text-sm">(opsiyonel)</span></label>
                    <input type="text" name="code" class="form-control" placeholder="Örn: A1" maxlength="20">
                </div>
                <div class="form-group">
                    <label class="form-label">Sıra No</label>
                    <input type="number" name="sort_order" class="form-control" value="0" min="0" max="999">
                    <small class="text-muted" style="font-size:.75rem">Küçük sayı üstte görünür.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="addBranchModal">İptal</button>
                <button type="submit" class="btn btn-primary">Ekle</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Sınıf Düzenle -->
<div id="editBranchModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px">
        <div class="modal-header">
            <h3 class="modal-title">Sınıf Düzenle</h3>
            <button class="modal-close" data-modal-close="editBranchModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>
        <form method="POST" id="editBranchForm" action="">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
                <div class="form-group">
                    <label class="form-label">Sınıf Adı <span class="req">*</span></label>
                    <input type="text" name="name" id="editBranchName" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Kısa Kod</label>
                    <input type="text" name="code" id="editBranchCode" class="form-control" maxlength="20">
                </div>
                <div class="form-group">
                    <label class="form-label">Sıra No</label>
                    <input type="number" name="sort_order" id="editBranchOrder" class="form-control" min="0" max="999">
                </div>
                <div class="form-group">
                    <label class="form-label">Durum</label>
                    <select name="is_active" id="editBranchActive" class="form-control">
                        <option value="1">Aktif</option>
                        <option value="0">Pasif</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="editBranchModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
const BASE = '<?= $base ?>';

function openEditBranch(b) {
    document.getElementById('editBranchForm').action = BASE + '/panel/admin/sube/' + b.id + '/guncelle';
    document.getElementById('editBranchName').value   = b.name;
    document.getElementById('editBranchCode').value   = b.code || '';
    document.getElementById('editBranchOrder').value  = b.sort_order;
    document.getElementById('editBranchActive').value = b.is_active;
    // Open modal
    document.getElementById('editBranchModal').classList.add('open');
}

// Modal open/close logic (re-use panel's pattern if available, else inline)
document.querySelectorAll('[data-modal-open]').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById(btn.dataset.modalOpen)?.classList.add('open');
    });
});
document.querySelectorAll('[data-modal-close]').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById(btn.dataset.modalClose)?.classList.remove('open');
    });
});
document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
    backdrop.addEventListener('click', e => {
        if (e.target === backdrop) backdrop.classList.remove('open');
    });
});
</script>
