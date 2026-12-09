<?php /* Görüşme Notu Düzenle */ ?>
<?php
$catLabels  = ['akademik'=>'Akademik','psikolojik'=>'Psikolojik','kariyer'=>'Kariyer','devamsizlik'=>'Devamsızlık','diger'=>'Diğer'];
$catColors  = ['akademik'=>'blue','psikolojik'=>'purple','kariyer'=>'green','devamsizlik'=>'amber','diger'=>'gray'];
$typeLabels = ['bireysel'=>'Bireysel','grup'=>'Grup','veli_gorusmesi'=>'Veli Görüşmesi','telefon'=>'Telefon'];
?>

<div class="d-flex align-center justify-between mb-4">
    <div>
        <div class="text-sm text-muted mb-1">
            <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $note['student_id'] ?>" style="color:var(--text-muted)">← Öğrenci Sayfasına Dön</a>
        </div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Görüşme Notu Düzenle</h1>
        <div class="text-sm text-muted"><?= htmlspecialchars($note['student_name']) ?> · <?= date('d.m.Y', strtotime($note['session_date'])) ?></div>
    </div>
</div>

<form method="POST" action="<?= $base ?>/panel/rehberlik/not/<?= $note['id'] ?>/guncelle">
    <?= CSRF::field() ?>

    <div class="card mb-4">
        <div class="card-header"><h2 class="card-title">Görüşme Detayları</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Görüşme Tarihi</label>
                    <input type="date" name="session_date" class="form-control"
                           value="<?= htmlspecialchars($note['session_date']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Görüşme Türü</label>
                    <select name="session_type" class="form-control">
                        <?php foreach ($typeLabels as $tv => $tl): ?>
                        <option value="<?= $tv ?>" <?= $note['session_type'] === $tv ? 'selected' : '' ?>>
                            <?= $tl ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Kategori</label>
                <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                    <?php foreach ($catLabels as $cv => $cl):
                        $cc = $catColors[$cv];
                    ?>
                    <label style="cursor:pointer">
                        <input type="radio" name="category" value="<?= $cv ?>"
                               <?= $note['category'] === $cv ? 'checked' : '' ?>
                               style="position:absolute;opacity:0;width:0"
                               class="cat-radio">
                        <span class="badge badge-<?= $cc ?> no-dot cat-label"
                              style="cursor:pointer;opacity:<?= $note['category'] === $cv ? '1' : '.4' ?>;transition:opacity .1s;padding:.375rem .75rem">
                            <?= $cl ?>
                        </span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Görüşme Notu <span class="req">*</span></label>
                <textarea name="note" class="form-control" rows="6" required><?= htmlspecialchars($note['note']) ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Alınan Önlem / Aksiyon</label>
                <textarea name="action_taken" class="form-control" rows="3"><?= htmlspecialchars($note['action_taken'] ?? '') ?></textarea>
            </div>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Takip Tarihi</label>
                    <input type="date" name="follow_up_date" class="form-control"
                           value="<?= htmlspecialchars($note['follow_up_date'] ?? '') ?>">
                </div>
                <div class="form-group d-flex align-center" style="gap:.5rem;padding-top:1.75rem">
                    <input type="checkbox" name="is_confidential" id="isConf"
                           value="1" <?= $note['is_confidential'] ? 'checked' : '' ?>
                           style="width:18px;height:18px">
                    <label for="isConf" class="form-label" style="margin:0;cursor:pointer;font-size:.8rem">Gizli not</label>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-between">
        <a href="<?= $base ?>/panel/rehberlik/ogrenci/<?= $note['student_id'] ?>" class="btn btn-secondary">İptal</a>
        <button type="submit" class="btn btn-primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
            Değişiklikleri Kaydet
        </button>
    </div>
</form>

<script>
document.querySelectorAll('.cat-radio').forEach(r => {
    r.addEventListener('change', function() {
        document.querySelectorAll('.cat-label').forEach(l => l.style.opacity = '.4');
        this.nextElementSibling.style.opacity = '1';
    });
});
</script>
