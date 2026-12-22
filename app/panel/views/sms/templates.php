<?php /* Mesaj şablonları (v95): düğmeyle alan ekleme, örnek görünüm, yeni şablon */ ?>
<div style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;margin-bottom:1rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Mesaj Şablonları</h1>
    <?php if (Auth::can('sms_send')): ?><a href="<?= $base ?>/panel/sms/gonder" class="btn btn-secondary btn-sm">Mesaj Gönder</a><?php endif; ?>
</div>
<?php $oldNew = isset($old['id']) && (int) $old['id'] === 0 ? $old : []; ?>

<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Yeni şablon</h3></div>
    <form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/sms/sablon/kaydet" class="card-body">
        <?= CSRF::field() ?>
        <input type="hidden" name="id" value="0">
        <div class="form-group mb-3">
            <label class="form-label" for="tplNewName">Şablon adı</label>
            <input type="text" id="tplNewName" name="label" class="form-control" maxlength="100" required style="max-width:420px" value="<?= htmlspecialchars($oldNew['label'] ?? '') ?>">
        </div>
        <div class="form-group mb-3">
            <label class="form-label" for="tplNew">Mesaj</label>
            <?php $fieldTarget = 'tplNew'; $fieldVars = SmsTemplates::vars(); include __DIR__ . '/_fields.php'; ?>
            <textarea id="tplNew" name="sms_body" class="form-control" rows="4" required><?= htmlspecialchars($oldNew['sms_body'] ?? '') ?></textarea>
            <small class="text-muted">Mesajı normal yazın; öğrenci adı gibi değişen bilgiler için yukarıdaki düğmelere basın. Sistem her veliye kendi bilgisini yazar.</small>
        </div>
        <button type="submit" class="btn btn-primary">Şablonu Kaydet</button>
    </form>
</div>

<h2 style="font-size:1rem;font-weight:700;margin:0 0 .625rem">Kayıtlı şablonlar (<?= count($templates) ?>)</h2>
<?php foreach ($templates as $t): $tid = (int) $t['id']; $isSystem = isset(SmsTemplates::SYSTEM[$t['slug']]); ?>
<details class="card sms-tpl" id="s<?= $tid ?>">
    <summary>
        <span class="sms-tpl-name"><?= htmlspecialchars($t['label']) ?></span>
        <?php if (!$t['is_active']): ?><span class="badge badge-gray no-dot">Kapalı</span><?php endif; ?>
        <span class="sms-tpl-text"><?= htmlspecialchars(preg_replace_callback('/\{([^{}\s]+)\}/u',
            static fn (array $m): string => '[' . (SmsTemplates::vars($t['slug'])[$m[1]][0] ?? $m[1]) . ']', (string) $t['sms_body'])) ?></span>
    </summary>
    <form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/sms/sablon/kaydet" class="card-body">
        <?= CSRF::field() ?>
        <input type="hidden" name="id" value="<?= $tid ?>">
        <div class="form-group mb-3">
            <label class="form-label" for="tplN<?= $tid ?>">Şablon adı</label>
            <input type="text" id="tplN<?= $tid ?>" name="label" class="form-control" maxlength="100" required style="max-width:420px" value="<?= htmlspecialchars($t['label']) ?>">
        </div>
        <div class="form-group mb-3">
            <label class="form-label" for="tpl<?= $tid ?>">Mesaj</label>
            <?php $fieldTarget = 'tpl' . $tid; $fieldVars = SmsTemplates::vars($t['slug']); include __DIR__ . '/_fields.php'; ?>
            <textarea id="tpl<?= $tid ?>" name="sms_body" class="form-control" rows="4" required><?= htmlspecialchars($t['sms_body']) ?></textarea>
        </div>
        <details class="mb-3" <?= !empty($t['wp_body']) ? 'open' : '' ?>>
            <summary class="text-sm" style="cursor:pointer">WhatsApp için farklı metin</summary>
            <textarea name="wp_body" class="form-control" rows="3" style="margin-top:.5rem" aria-label="WhatsApp metni"><?= htmlspecialchars($t['wp_body'] ?? '') ?></textarea>
        </details>
        <label class="ann-check" style="padding-left:0"><input type="checkbox" name="is_active" value="1" <?= $t['is_active'] ? 'checked' : '' ?>> Kullanımda</label>
        <div class="d-flex" style="gap:.5rem;margin-top:.5rem">
            <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
            <?php if ($canDelete && !$isSystem): ?><button type="submit" form="tplDel<?= $tid ?>" class="btn btn-danger btn-sm" formnovalidate style="margin-left:auto">Sil</button><?php endif; ?>
        </div>
    </form>
    <?php if ($canDelete && !$isSystem): ?>
    <form method="post" action="<?= $base ?>/panel/sms/sablon/<?= $tid ?>/sil" id="tplDel<?= $tid ?>" onsubmit="return confirm('Bu şablon silinecek. Emin misiniz?')"><?= CSRF::field() ?></form>
    <?php endif; ?>
</details>
<?php endforeach; ?>
<script src="<?= $base ?>/assets/panel/js/sms-fields.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/sms-fields.js') ?>" defer></script>
