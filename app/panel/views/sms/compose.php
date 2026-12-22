<?php
/* SMS / WhatsApp Gönder (v96): solda kime, sağda mesaj; göndermeden önce özet penceresi */
$h       = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$oldText = static fn (string $k): string => is_string($old[$k] ?? null) ? $old[$k] : '';
$whoList = ['classes' => 'Sınıflar', 'students' => 'Öğrenci seç', 'all' => 'Herkes', 'manual' => 'Numara yaz'];
if ($ownClasses) { unset($whoList['all']); }
?>
<div class="d-flex align-center justify-between mb-4">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">SMS / WhatsApp Gönder</h1>
    <?php if (Auth::can('sms_read')): ?><a href="<?= $base ?>/panel/sms/loglar" class="btn btn-secondary btn-sm">Gönderim Geçmişi</a><?php endif; ?>
</div>

<form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/sms/gonder" id="smsForm" class="ann-layout sms-layout" data-base="<?= $h($base) ?>">
    <?= CSRF::field() ?>
    <input type="hidden" name="preview_key" value="">
    <input type="hidden" name="template_label" value="">
    <input type="hidden" name="students" value="">

    <div class="card">
        <div class="card-header"><h3 class="card-title">Kime gidecek?</h3></div>
        <div class="card-body">
            <div class="sms-who" role="radiogroup" aria-label="Alıcı seçimi">
                <?php foreach ($whoList as $k => $label): ?>
                <label><input type="radio" name="who" value="<?= $k ?>" <?= $sel['who'] === $k ? 'checked' : '' ?>><span><?= $label ?></span></label>
                <?php endforeach; ?>
            </div>

            <fieldset class="ann-set" data-who="classes students all">
                <legend>Kim alacak?</legend>
                <?php foreach (AnnouncementTargets::ROLES as $rk => $rl): ?>
                <label class="ann-check" <?= $rk === 'ogretmen' ? 'data-who="classes all"' : '' ?>><input type="checkbox" name="roles[]" value="<?= $rk ?>" <?= in_array($rk, $sel['roles'], true) ? 'checked' : '' ?>> <?= $rl ?></label>
                <?php endforeach; ?>
                <label class="ann-check" id="smsPrimary"><input type="checkbox" name="primary_only" value="1" <?= $sel['primary'] ? 'checked' : '' ?>> Öğrenci başına yalnız öncelikli veli</label>
            </fieldset>

            <fieldset class="ann-set" data-who="classes">
                <legend>Sınıflar</legend>
                <?php if (!$classes): ?>
                <p class="text-sm text-muted" style="margin:0">Bu dönemde sınıf yok.</p>
                <?php else: ?>
                <label class="ann-check ann-all"><input type="checkbox" id="smsAllClasses"> Tümünü seç</label>
                <div class="ann-classes">
                    <?php foreach ($classes as $cl): ?>
                    <label class="ann-check"><input type="checkbox" name="classes[]" value="<?= (int) $cl['id'] ?>" <?= in_array((int) $cl['id'], $sel['classes'], true) ? 'checked' : '' ?>> <?= $h($cl['name']) ?></label>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </fieldset>

            <div data-who="students">
                <?php if ($lists): ?>
                <p class="ann-set-title">Hazır liste ekle</p>
                <div class="sms-lists">
                    <?php foreach ($lists as $lk => $ll): ?>
                    <button type="button" class="sms-chip" data-list="<?= $lk ?>">+ <?= $h($ll) ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <label class="ann-set-title" for="smsFind">Öğrenci ara</label>
                <div class="sms-find">
                    <input type="search" id="smsFind" class="form-control" autocomplete="off" aria-controls="smsFound">
                    <div id="smsFound" hidden></div>
                </div>
                <div class="sms-picked-head"><span id="smsPickedCount" aria-live="polite"></span><button type="button" class="btn btn-ghost btn-sm" id="smsClear" hidden>Tümünü çıkar</button></div>
                <ul class="sms-picked" id="smsPicked" data-students="<?= $h(json_encode($picked, JSON_UNESCAPED_UNICODE)) ?>"></ul>
            </div>

            <div data-who="manual">
                <label class="ann-set-title" for="smsManual">Telefon numaraları</label>
                <textarea name="manual_phones" id="smsManual" class="form-control" rows="6" placeholder="5xx xxx xx xx"><?= $h($oldText('manual_phones')) ?></textarea>
                <small class="text-muted">Her satıra bir numara yazın.</small>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Mesaj</h3></div>
        <div class="card-body">
            <div class="sms-who sms-channel" role="radiogroup" aria-label="Kanal">
                <label><input type="radio" name="channel" value="sms" <?= $oldText('channel') === 'whatsapp' ? '' : 'checked' ?>><span>SMS</span></label>
                <label><input type="radio" name="channel" value="whatsapp" <?= $oldText('channel') === 'whatsapp' ? 'checked' : '' ?>><span>WhatsApp</span></label>
            </div>

            <?php if ($templates): ?>
            <div class="form-group mb-3">
                <label class="form-label" for="templateSelect">Hazır şablon</label>
                <select class="form-control" id="templateSelect">
                    <option value="">Seçin (isteğe bağlı)</option>
                    <?php foreach ($templates as $t): ?>
                    <option value="<?= $h($t['sms_body']) ?>"><?= $h($t['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-group mb-3">
                <label class="form-label" for="messageArea">Mesaj metni</label>
                <?php $fieldTarget = 'messageArea'; $fieldVars = array_map(static fn (string $k, array $v): array => [$v[0], $autoValues[$k] ?? $v[1]], array_keys(SmsTemplates::VARS), SmsTemplates::VARS);
                $fieldVars = array_combine(array_keys(SmsTemplates::VARS), $fieldVars); $fieldLive = true; include __DIR__ . '/_fields.php'; ?>
                <textarea name="message" id="messageArea" class="form-control" rows="6" maxlength="900" required><?= $h($oldText('message')) ?></textarea>
            </div>

            <div id="smsVars" class="sms-vars" hidden data-area="messageArea"
                 data-labels="<?= $h(json_encode(array_map(static fn (array $v): string => $v[0], SmsTemplates::VARS), JSON_UNESCAPED_UNICODE)) ?>"
                 data-auto="<?= $h(json_encode(array_keys(array_filter(SmsTemplates::VARS, static fn (array $v): bool => $v[2])))) ?>"
                 data-old="<?= $h(json_encode((object) (is_array($old['vars'] ?? null) ? $old['vars'] : []), JSON_UNESCAPED_UNICODE)) ?>">
                <strong class="text-sm">Bu bilgileri siz yazın</strong>
                <div class="sms-vars-list"></div>
            </div>

            <p class="sms-error" id="smsError" role="alert" hidden></p>
            <button type="submit" class="btn btn-primary" id="smsPreviewBtn">Önizle ve gönder</button>
        </div>
    </div>
</form>

<div id="smsModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="smsModalTitle" style="max-width:560px">
        <div class="modal-header">
            <h3 class="modal-title" id="smsModalTitle">Göndermeden önce kontrol edin</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body" id="smsModalBody"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
            <button type="button" class="btn btn-primary" id="smsConfirm">Gönder</button>
        </div>
    </div>
</div>
<script src="<?= $base ?>/assets/panel/js/sms-fields.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/sms-fields.js') ?>" defer></script>
<script src="<?= $base ?>/assets/panel/js/sms-compose.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/sms-compose.js') ?>" defer></script>
