<?php /* Duyuru Oluştur / Düzenle */ ?>
<?php $isEdit = !empty($announcement); ?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= $page_title ?></h1>
        <?php if ($isEdit): ?>
        <div class="text-sm text-muted"><a href="<?= $base ?>/panel/duyurular">Duyurular</a> › <?= htmlspecialchars($announcement['title']) ?></div>
        <?php endif; ?>
    </div>
    <a href="<?= $isEdit ? $base.'/panel/duyuru/'.$announcement['id'] : $base.'/panel/duyurular' ?>" class="btn btn-secondary btn-sm">← Geri</a>
</div>

<form data-buyuk-harf="hayir" method="POST"
      action="<?= $isEdit ? $base.'/panel/duyuru/'.$announcement['id'].'/guncelle' : $base.'/panel/duyuru/kaydet' ?>"
      id="annForm" style="max-width:760px">
    <?= CSRF::field() ?>

    <div class="card mb-4">
        <div class="card-body">
            <div class="form-group mb-3">
                <label class="form-label">Başlık <span class="req">*</span></label>
                <input type="text" name="title" class="form-control" required maxlength="300"
                       value="<?= htmlspecialchars($announcement['title'] ?? '') ?>">
            </div>

            <div class="form-group mb-3">
                <label class="form-label">İçerik <span class="req">*</span></label>
                <textarea name="content" class="form-control" rows="8" required
                          style="resize:vertical"><?= htmlspecialchars($announcement['content'] ?? '') ?></textarea>
            </div>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Hedef Rol <span class="text-muted text-xs">(boş = herkese)</span></label>
                    <select name="target_role_id" class="form-control">
                        <option value="">Tüm Roller</option>
                        <?php foreach ($roles as $r): ?>
                        <option value="<?= $r['id'] ?>" <?= ($announcement['target_role_id'] ?? null)==$r['id']?'selected':'' ?>>
                            <?= htmlspecialchars($r['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Hedef Sınıf <span class="text-muted text-xs">(opsiyonel)</span></label>
                    <select name="target_class_id" class="form-control">
                        <option value="">Tüm Sınıflar</option>
                        <?php foreach ($classes as $cl): ?>
                        <option value="<?= $cl['id'] ?>" <?= ($announcement['target_class_id'] ?? null)==$cl['id']?'selected':'' ?>>
                            <?= htmlspecialchars($cl['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Yayın Tarihi</label>
                    <input type="datetime-local" name="published_at" class="form-control"
                           value="<?= htmlspecialchars(isset($announcement['published_at']) && $announcement['published_at'] ? date('Y-m-d\TH:i', strtotime($announcement['published_at'])) : '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Son Tarihi</label>
                    <input type="datetime-local" name="expires_at" class="form-control"
                           value="<?= htmlspecialchars(isset($announcement['expires_at']) && $announcement['expires_at'] ? date('Y-m-d\TH:i', strtotime($announcement['expires_at'])) : '') ?>">
                </div>
            </div>

            <div class="d-flex" style="gap:1.5rem;margin-top:.75rem;flex-wrap:wrap">
                <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.875rem">
                    <input type="checkbox" name="is_pinned" value="1"
                           <?= !empty($announcement['is_pinned']) ? 'checked' : '' ?>>
                    Sayfanın üstüne sabitle
                </label>
                <?php if (!$isEdit || !($announcement['published_at'] ?? null)): ?>
                <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.875rem">
                    <input type="checkbox" name="publish_now" value="1" id="publishNow">
                    Hemen yayınla
                </label>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="d-flex justify-between" style="gap:.5rem;flex-wrap:wrap">
        <?php if ($isEdit): ?>
        <button type="submit" form="deleteAnnForm" class="btn btn-secondary" style="color:#ef4444">Sil</button>
        <?php else: ?>
        <div></div>
        <?php endif; ?>
        <div class="d-flex" style="gap:.5rem">
            <a href="<?= $isEdit ? $base.'/panel/duyuru/'.$announcement['id'] : $base.'/panel/duyurular' ?>" class="btn btn-secondary">İptal</a>
            <button type="submit" class="btn btn-primary" id="submitBtn"><?= $isEdit ? 'Güncelle' : 'Oluştur' ?></button>
        </div>
    </div>
</form>

<?php if ($isEdit): ?>
<form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/duyuru/<?= $announcement['id'] ?>/sil" id="deleteAnnForm" style="margin:0"
      onsubmit="return confirm('Bu duyuruyu silmek istediğinize emin misiniz?')">
    <?= CSRF::field() ?>
</form>
<?php endif; ?>

<script>
document.getElementById('annForm').addEventListener('submit', () => {
    document.getElementById('submitBtn').disabled = true;
    document.getElementById('submitBtn').textContent = 'Kaydediliyor...';
});
</script>
