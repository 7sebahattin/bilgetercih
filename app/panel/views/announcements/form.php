<?php
/* Duyuru Oluştur / Düzenle (v95): solda kime gideceği (roller + sınıflar, işaretlemeli), sağda duyuru */
$isEdit = !empty($announcement);
$val  = static fn (string $k): string => htmlspecialchars((string) ($old[$k] ?? $announcement[$k] ?? ''), ENT_QUOTES, 'UTF-8');
$when = static function (string $k) use ($old, $announcement): string {
    $v = $old[$k] ?? $announcement[$k] ?? '';
    $ts = is_string($v) && $v !== '' ? strtotime($v) : false;
    return $ts ? date('Y-m-d\TH:i', $ts) : '';
};
$tick    = static fn (string $k, bool $default): bool => $old !== null ? !empty($old[$k]) : $default;
$backUrl = $isEdit ? $base . '/panel/duyuru/' . (int) $announcement['id'] : $base . '/panel/duyurular';
?>

<div class="d-flex align-center justify-between mb-4">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= htmlspecialchars($page_title) ?></h1>
    <a href="<?= $backUrl ?>" class="btn btn-secondary btn-sm">← Geri</a>
</div>

<form data-buyuk-harf="hayir" method="POST"
      action="<?= $isEdit ? $base . '/panel/duyuru/' . (int) $announcement['id'] . '/guncelle' : $base . '/panel/duyuru/kaydet' ?>"
      id="annForm" class="ann-layout">
    <?= CSRF::field() ?>

    <div class="card ann-targets">
        <div class="card-header"><h3 class="card-title">Kime gidecek?</h3></div>
        <div class="card-body">
            <?php if ($legacyLabel !== '' && !$target['roles']): ?>
            <p class="text-sm text-muted" style="margin:0 0 .5rem">Bu duyuru eskiden yalnız «<?= htmlspecialchars($legacyLabel) ?>» rolüne gönderilmiş. Kaydetmek için aşağıdan işaretleyin.</p>
            <?php endif; ?>
            <fieldset class="ann-set">
                <legend>Roller</legend>
                <?php foreach (AnnouncementTargets::ROLES as $rk => $rl): ?>
                <label class="ann-check"><input type="checkbox" name="roles[]" value="<?= $rk ?>" <?= in_array($rk, $target['roles'], true) ? 'checked' : '' ?>> <?= $rl ?></label>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="ann-set">
                <legend>Sınıflar</legend>
                <?php if (!$classes): ?>
                <p class="text-sm text-muted" style="margin:0"><?= $ownClasses ? 'Ders programında dersine girdiğiniz sınıf yok.' : 'Bu dönemde sınıf yok; duyuru işaretli rollerin hepsine gider.' ?></p>
                <?php else: ?>
                <label class="ann-check ann-all"><input type="checkbox" id="annAllClasses"> Tümünü seç</label>
                <div class="ann-classes" id="annClasses">
                    <?php foreach ($classes as $cl): ?>
                    <label class="ann-check"><input type="checkbox" name="classes[]" value="<?= (int) $cl['id'] ?>" <?= in_array((int) $cl['id'], $target['classes'], true) ? 'checked' : '' ?>> <?= htmlspecialchars($cl['name']) ?></label>
                    <?php endforeach; ?>
                </div>
                <p class="text-xs text-muted" style="margin:.5rem 0 0"><?= $ownClasses ? 'En az bir sınıf işaretleyin.' : 'Hiç sınıf işaretlemezseniz bütün sınıflara gider.' ?></p>
                <?php endif; ?>
            </fieldset>
            <p class="ann-summary" id="annSummary" aria-live="polite"></p>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="form-group mb-3">
                <label class="form-label" for="annTitle">Başlık <span class="req">*</span></label>
                <input type="text" id="annTitle" name="title" class="form-control" required maxlength="300" value="<?= $val('title') ?>">
            </div>
            <div class="form-group mb-3">
                <label class="form-label" for="annContent">İçerik <span class="req">*</span></label>
                <textarea id="annContent" name="content" class="form-control" rows="9" required style="resize:vertical"><?= $val('content') ?></textarea>
            </div>
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label" for="annPublish">Yayın tarihi <span class="text-muted text-xs">(ileri bir tarih için)</span></label>
                    <input type="datetime-local" id="annPublish" name="published_at" class="form-control" value="<?= $when('published_at') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="annExpires">Bitiş tarihi <span class="text-muted text-xs">(isteğe bağlı)</span></label>
                    <input type="datetime-local" id="annExpires" name="expires_at" class="form-control" value="<?= $when('expires_at') ?>">
                </div>
            </div>
            <div class="ann-options">
                <?php if (!$isLive): ?>
                <label class="ann-check"><input type="checkbox" name="publish_now" value="1" <?= $tick('publish_now', !$isEdit) ? 'checked' : '' ?>> Hemen yayınla</label>
                <?php endif; ?>
                <label class="ann-check"><input type="checkbox" name="is_pinned" value="1" <?= $tick('is_pinned', !empty($announcement['is_pinned'])) ? 'checked' : '' ?>> Sayfanın üstüne sabitle</label>
                <?php if ($smsReady): ?>
                <label class="ann-check" id="annSmsBox"><input type="checkbox" name="send_sms" value="1" <?= $tick('send_sms', true) ? 'checked' : '' ?>> Velilere SMS de gönder</label>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body ann-actions">
            <?php if ($canDelete): ?>
            <button type="submit" form="deleteAnnForm" class="btn btn-danger" formnovalidate>Sil</button>
            <?php endif; ?>
            <a href="<?= $backUrl ?>" class="btn btn-secondary" style="margin-left:auto">Vazgeç</a>
            <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Kaydet' : 'Duyuruyu Kaydet' ?></button>
        </div>
    </div>
</form>

<?php if ($canDelete): ?>
<form method="POST" action="<?= $base ?>/panel/duyuru/<?= (int) $announcement['id'] ?>/sil" id="deleteAnnForm" style="margin:0"
      onsubmit="return confirm('Bu duyuruyu silmek istediğinize emin misiniz?')">
    <?= CSRF::field() ?>
</form>
<?php endif; ?>

<script>
(function () {
    var form = document.getElementById('annForm');
    var all = document.getElementById('annAllClasses');
    var out = document.getElementById('annSummary');
    var sms = document.getElementById('annSmsBox');
    var ownOnly = <?= $ownClasses ? 'true' : 'false' ?>;
    var roles = form.querySelectorAll('input[name="roles[]"]');
    var classes = form.querySelectorAll('input[name="classes[]"]');
    function picked(list) { return Array.prototype.filter.call(list, function (i) { return i.checked; }); }
    function text(i) { return i.parentNode.textContent.trim(); }
    function paint() {
        var r = picked(roles), c = picked(classes);
        if (all) { all.checked = c.length > 0 && c.length === classes.length; all.indeterminate = c.length > 0 && c.length < classes.length; }
        if (sms) sms.hidden = !r.some(function (i) { return i.value === 'veli'; });
        roles[0].setCustomValidity(r.length ? '' : 'En az bir rol işaretleyin.');
        out.textContent = !r.length ? 'En az bir rol işaretleyin.'
            : (!c.length && ownOnly) ? 'En az bir sınıf işaretleyin.'
            : 'Gidecek: ' + r.map(text).join(', ') + ' · ' + (!c.length ? 'bütün sınıflar' : c.length > 4 ? c.length + ' sınıf' : c.map(text).join(', '));
    }
    if (all) all.addEventListener('change', function () { Array.prototype.forEach.call(classes, function (i) { i.checked = all.checked; }); });
    form.addEventListener('change', paint);
    paint();
})();
</script>
