<?php /* Dönem Yönetimi */ ?>

<div class="d-flex justify-between align-center mb-4" style="flex-wrap:wrap;gap:.75rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Dönem Yönetimi</h1>
</div>

<!-- Yeni Dönem Formu -->
<div class="card mb-4">
    <div class="card-header"><h2 class="card-title">Yeni Dönem Oluştur</h2></div>
    <div class="card-body">
        <form method="POST" action="<?= $base ?>/panel/admin/donem/kaydet" class="d-flex align-center" style="gap:.75rem;flex-wrap:wrap">
            <?= CSRF::field() ?>
            <div class="form-group" style="flex:1;min-width:200px;margin:0">
                <input type="text" name="name" class="form-control" placeholder="Dönem adı (ör: 2025-2026 Bahar)" required>
            </div>
            <div class="form-group" style="margin:0">
                <input type="date" name="start_date" class="form-control" required>
            </div>
            <div class="form-group" style="margin:0">
                <input type="date" name="end_date" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary">Oluştur</button>
        </form>
    </div>
</div>

<!-- Dönem Listesi -->
<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Dönem Adı</th>
                    <th>Başlangıç</th>
                    <th>Bitiş</th>
                    <th>Öğrenci</th>
                    <th>Durum</th>
                    <th style="width:260px"></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($terms)): ?>
                <tr><td colspan="6" style="text-align:center;color:var(--text-muted)">Henüz dönem oluşturulmamış.</td></tr>
            <?php else: ?>
                <?php
                $today = time();
                foreach ($terms as $t):
                    $daysLeft = (int) ceil((strtotime($t['end_date']) - $today) / 86400);
                    $ending   = $t['is_active'] && $daysLeft >= 0 && $daysLeft <= 30;
                ?>
                <tr>
                    <td style="font-weight:600">
                        <?= htmlspecialchars($t['name']) ?>
                        <?php if ($ending): ?>
                        <span class="badge badge-amber no-dot" style="margin-left:.375rem">⚠ <?= $daysLeft ?> gün kaldı</span>
                        <?php endif; ?>
                    </td>
                    <td><?= date('d.m.Y', strtotime($t['start_date'])) ?></td>
                    <td><?= date('d.m.Y', strtotime($t['end_date'])) ?></td>
                    <td><span class="badge badge-secondary no-dot"><?= (int)($t['student_count'] ?? 0) ?> öğrenci</span></td>
                    <td>
                        <?php if ($t['is_active']): ?>
                        <span class="badge badge-green no-dot">✓ Aktif Dönem</span>
                        <?php else: ?>
                        <span class="badge badge-secondary no-dot">Pasif</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex" style="gap:.375rem;flex-wrap:wrap">
                            <!-- Düzenle -->
                            <button type="button" class="btn btn-secondary btn-xs"
                                    onclick="openEditModal(<?= $t['id'] ?>, '<?= htmlspecialchars(addslashes($t['name'])) ?>', '<?= $t['start_date'] ?>', '<?= $t['end_date'] ?>')">
                                Düzenle
                            </button>
                            <!-- Dönem Geçiş Sihirbazı (devir) -->
                            <?php if (PermissionCatalog::allows('settings_rollover')): ?>
                            <a href="<?= $base ?>/panel/admin/donem/<?= $t['id'] ?>/devir" class="btn btn-primary btn-xs"
                               title="Önceki dönemin şube ve öğrencilerini bu döneme taşı">Devir Sihirbazı</a>
                            <?php endif; ?>
                            <!-- Öğrenci Aktar -->
                            <button type="button" class="btn btn-secondary btn-xs"
                                    onclick="migrateStudents(<?= $t['id'] ?>, '<?= htmlspecialchars(addslashes($t['name'])) ?>')">
                                Dönemsiz Kayıtları Bağla
                            </button>
                            <?php if (!$t['is_active']): ?>
                            <!-- Aktif Yap -->
                            <form method="POST" action="<?= $base ?>/panel/admin/donem/<?= $t['id'] ?>/aktif" style="display:inline"
                                  onsubmit="return confirm('Bu dönemi aktif yapmak istediğinize emin misiniz?')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-primary btn-xs">Aktif Yap</button>
                            </form>
                            <!-- Sil -->
                            <form method="POST" action="<?= $base ?>/panel/admin/donem/<?= $t['id'] ?>/sil" style="display:inline"
                                  onsubmit="return confirm('\"<?= htmlspecialchars(addslashes($t['name'])) ?>\" dönemini silmek istediğinize emin misiniz?')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-danger btn-xs">Sil</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── Dönem Düzenleme Modali ────────────────────────────────── -->
<div id="editTermModal" class="modal-backdrop">
<div class="modal" style="max-width:500px;width:100%">
    <div class="modal-header">
        <h3 class="modal-title">Dönem Düzenle</h3>
        <button type="button" class="modal-close" data-modal-close="editTermModal">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
        </button>
    </div>
    <form id="editTermForm" method="POST">
        <?= CSRF::field() ?>
        <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
            <div class="form-group">
                <label class="form-label">Dönem Adı <span class="req">*</span></label>
                <input type="text" name="name" id="editTermName" class="form-control" required>
            </div>
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Başlangıç Tarihi <span class="req">*</span></label>
                    <input type="date" name="start_date" id="editTermStart" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Bitiş Tarihi <span class="req">*</span></label>
                    <input type="date" name="end_date" id="editTermEnd" class="form-control" required>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close="editTermModal">İptal</button>
            <button type="submit" class="btn btn-primary">Değişiklikleri Kaydet</button>
        </div>
    </form>
</div>
</div>

<script>
function openEditModal(id, name, start, end) {
    document.getElementById('editTermForm').action = '<?= $base ?>/panel/admin/donem/' + id + '/guncelle';
    document.getElementById('editTermName').value  = name;
    document.getElementById('editTermStart').value = start;
    document.getElementById('editTermEnd').value   = end;
    openModal('editTermModal');
}

function migrateStudents(id, name) {
    if (!confirm('"' + name + '" dönemine dönemi olmayan öğrenci kayıtları aktarılacak.\nDevam edilsin mi?')) return;

    const btn = event.target;
    btn.disabled = true;
    btn.textContent = 'Aktarılıyor...';

    const csrf = '<?= CSRF::token() ?>';
    fetch('<?= $base ?>/panel/admin/donem/' + id + '/ogrenci-ekle', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: '_csrf_token=' + encodeURIComponent(csrf)
    })
    .then(r => r.json())
    .then(d => {
        btn.disabled    = false;
        btn.textContent = 'Dönemsiz Kayıtları Bağla';
        if (d.success) {
            alert('✅ ' + d.message);
            if (d.updated > 0) location.reload();
        } else {
            alert('❌ ' + (d.message || 'Hata oluştu.'));
        }
    })
    .catch(() => {
        btn.disabled    = false;
        btn.textContent = 'Dönemsiz Kayıtları Bağla';
        alert('❌ Sunucu hatası.');
    });
}
</script>
