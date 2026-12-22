<?php /* Tanımlar & Ayarlar — Öğrenci Tanımları (Referans, Kurs Tipi, Alan Bölüm Dal) */ ?>
<?php
$h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cardHeads = [
    'referans'       => 'head-navy',
    'kurs_tipi'      => 'head-teal',
    'alan_bolum_dal' => 'head-burgundy',
];
$totalCount = 0;
foreach ($grouped as $list) {
    $totalCount += count($list);
}
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Öğrenci Tanımları</h1>
        <div class="text-sm text-muted">
            Toplam <?= $totalCount ?> tanım &middot; Öğrenci kayıt ve düzenleme formlarındaki seçim listeleri buradan yönetilir.
        </div>
    </div>
    <a href="<?= $base ?>/panel/ogrenciler" class="btn btn-secondary btn-sm">Öğrencilere Dön</a>
</div>

<?php require __DIR__ . '/_grade_fees.php'; ?>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:1rem;align-items:start">
<?php foreach ($categories as $catKey => $meta):
    $items = $grouped[$catKey] ?? [];
    $headClass = $cardHeads[$catKey] ?? 'head-navy';
?>
    <div class="card card-head-color <?= $headClass ?>">
        <div class="card-header">
            <div>
                <h2 class="card-title"><?= $h($meta['label']) ?></h2>
                <div style="font-size:.75rem;opacity:.85;margin-top:.15rem"><?= $h($meta['card']) ?> &middot; <?= count($items) ?> kayıt</div>
            </div>
        </div>
        <div class="card-body">
            <p class="text-sm text-muted" style="margin:0 0 .75rem"><?= $h($meta['hint']) ?></p>

            <!-- Yeni tanım ekleme formu -->
            <form method="POST" action="<?= $base ?>/panel/admin/ogrenci-tanimlari/kaydet"
                  style="display:flex;gap:.45rem;margin-bottom:1rem">
                <?= CSRF::field() ?>
                <input type="hidden" name="category" value="<?= $h($catKey) ?>">
                <input type="text" name="name" class="form-control form-control-sm"
                       placeholder="<?= $h($meta['placeholder']) ?>" maxlength="150" required style="flex:1;min-width:0">
                <button type="submit" class="btn btn-primary btn-sm" style="flex-shrink:0">+ Ekle</button>
            </form>

            <?php if (empty($items)): ?>
                <div class="empty-state" style="padding:1.25rem .75rem">
                    <p style="margin:0">Henüz <?= $h(mb_strtolower($meta['label'], 'UTF-8')) ?> eklenmemiş.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Tanım Adı</th>
                                <th style="width:76px">Durum</th>
                                <th style="width:155px;text-align:right">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $it):
                            $isAct = (int) $it['is_active'] === 1;
                        ?>
                            <tr>
                                <td>
                                    <span style="font-weight:600;<?= $isAct ? '' : 'opacity:.6;text-decoration:line-through' ?>">
                                        <?= $h($it['name']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-<?= $isAct ? 'green' : 'gray' ?> no-dot">
                                        <?= $isAct ? 'Aktif' : 'Pasif' ?>
                                    </span>
                                </td>
                                <td style="text-align:right;white-space:nowrap">
                                    <button type="button" class="btn btn-xs btn-secondary"
                                            onclick="openEditDefModal(<?= (int) $it['id'] ?>, <?= htmlspecialchars(json_encode($it['name'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($meta['label'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                                        Düzenle
                                    </button>
                                    <form method="POST" action="<?= $base ?>/panel/admin/ogrenci-tanimlari/<?= (int) $it['id'] ?>/durum"
                                          style="display:inline">
                                        <?= CSRF::field() ?>
                                        <button type="submit" class="btn btn-xs btn-secondary"
                                                title="<?= $isAct ? 'Pasif yap' : 'Aktif yap' ?>">
                                            <?= $isAct ? 'Pasif' : 'Aktif' ?>
                                        </button>
                                    </form>
                                    <?php if (Auth::can('students_delete')): ?>
                                    <form method="POST" action="<?= $base ?>/panel/admin/ogrenci-tanimlari/<?= (int) $it['id'] ?>/sil"
                                          style="display:inline"
                                          onsubmit="return confirm('«<?= $h(addslashes($it['name'])) ?>» tanımını silmek istediğinize emin misiniz?')">
                                        <?= CSRF::field() ?>
                                        <button type="submit" class="btn btn-xs btn-danger">Sil</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>

<!-- Düzenle Modalı -->
<div id="editDefModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px">
        <div class="modal-header">
            <h3 class="modal-title" id="editDefTitle">Tanımı Düzenle</h3>
            <button type="button" class="modal-close" data-modal-close="editDefModal" aria-label="Kapat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>
        <form method="POST" id="editDefForm" action="">
            <?= CSRF::field() ?>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Tanım Adı <span class="req">*</span></label>
                    <input type="text" name="name" id="editDefName" class="form-control" maxlength="150" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="editDefModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditDefModal(id, name, catLabel) {
    var form = document.getElementById('editDefForm');
    var input = document.getElementById('editDefName');
    var title = document.getElementById('editDefTitle');
    if (!form || !input) return;
    form.action = '<?= $base ?>/panel/admin/ogrenci-tanimlari/' + id + '/guncelle';
    input.value = name || '';
    if (title) title.textContent = (catLabel ? catLabel + ' — ' : '') + 'Düzenle';
    if (window.btModal) {
        window.btModal.open('editDefModal');
    } else {
        document.getElementById('editDefModal').classList.add('open');
    }
    setTimeout(function () { input.focus(); input.select(); }, 50);
}
</script>
