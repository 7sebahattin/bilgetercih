<?php /* Admin — Gider Kategorileri Yönetimi */ ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Gider Kategorileri</h1>
        <div class="text-sm text-muted"><?= count($categories) ?> kategori</div>
    </div>
    <button class="btn btn-primary" data-modal-open="addCategoryModal">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Kategori Ekle
    </button>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Kategori Adı</th>
                    <th>Üst Kategori</th>
                    <th>Gider Sayısı</th>
                    <th style="width:80px">İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($categories)): ?>
                <tr><td colspan="4">
                    <div class="empty-state"><p>Henüz kategori eklenmemiş.</p></div>
                </td></tr>
            <?php else: foreach ($categories as $cat): ?>
                <tr>
                    <td>
                        <?php if ($cat['parent_id']): ?>
                            <span style="margin-left:1.25rem;color:var(--text-muted)">↳</span>
                        <?php endif; ?>
                        <span style="font-weight:<?= $cat['parent_id'] ? '400' : '600' ?>">
                            <?= htmlspecialchars($cat['name']) ?>
                        </span>
                    </td>
                    <td class="text-muted text-sm">
                        <?= $cat['parent_name'] ? htmlspecialchars($cat['parent_name']) : '<span class="badge badge-blue no-dot">Ana Kategori</span>' ?>
                    </td>
                    <td>
                        <?php if ($cat['expense_count'] > 0): ?>
                            <span class="badge badge-purple no-dot"><?= $cat['expense_count'] ?> gider</span>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($cat['expense_count'] == 0): ?>
                        <form method="POST" action="<?= $base ?>/panel/admin/gider-kategori/<?= $cat['id'] ?>/sil"
                              onsubmit="return confirm('«<?= htmlspecialchars(addslashes($cat['name'])) ?>» kategorisini silmek istediğinize emin misiniz?')">
                            <?= CSRF::field() ?>
                            <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                        </form>
                        <?php else: ?>
                            <span class="text-muted text-sm" title="Bağlı gider var">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Kategori Ekle -->
<div id="addCategoryModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px">
        <div class="modal-header">
            <h3 class="modal-title">Yeni Kategori Ekle</h3>
            <button class="modal-close" data-modal-close="addCategoryModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/admin/gider-kategori/kaydet">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label">Kategori Adı <span class="req">*</span></label>
                    <input type="text" name="name" class="form-control" required
                           placeholder="Örn: Kira, Maaş, Kırtasiye...">
                </div>
                <div class="form-group">
                    <label class="form-label">Üst Kategori <span class="text-muted">(opsiyonel)</span></label>
                    <select name="parent_id" class="form-control">
                        <option value="">— Ana Kategori —</option>
                        <?php foreach ($parents as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="text-sm text-muted mt-1">Boş bırakırsanız ana (üst) kategori olarak eklenir.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="addCategoryModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>
