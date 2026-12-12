<?php /* Admin — Sistem Ayarları */ ?>
<?php $sa_tab = 'settings'; include APP_ROOT . '/app/panel/views/super_admin/_nav.php'; ?>
<div style="height:1.25rem"></div>
<div class="alert alert-info" style="margin-bottom:1rem">
    Bakım modu, önbellek (OPcache) ve sunucu bilgileri için
    <a href="<?= $base ?>/panel/super-admin/saglik">Sistem Sağlığı &amp; Bakım</a> sayfasını kullanın.
</div>
<?php
$groupLabels = [
    'general'       => 'Genel',
    'genel'         => 'Genel',
    'yoklama'       => 'Yoklama & Otomatik SMS',
    'sms'           => 'SMS',
    'finance'       => 'Finans',
    'finans'        => 'Finans',
    'academic'      => 'Akademik',
    'akademik'      => 'Akademik',
    'notifications' => 'Bildirimler',
    'bildirim'      => 'Bildirimler',
    'system'        => 'Sistem',
];
?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Sistem Ayarları</h1>

<?php if (empty($grouped)): ?>
<div class="card"><div class="card-body text-sm text-muted">Düzenlenebilir ayar bulunamadı.</div></div>
<?php else: ?>

<form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/super-admin/ayarlar">
    <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">

    <?php $groupKeys = array_keys($grouped); $chunks = array_chunk($groupKeys, 2); ?>
    <?php foreach ($chunks as $pair): ?>
    <div class="card-row">
    <?php foreach ($pair as $group): $settings = $grouped[$group]; ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?= htmlspecialchars($groupLabels[strtolower((string) $group)] ?? ucfirst($group ?: 'Genel')) ?></h3>
        </div>
        <div class="card-body">
            <?php foreach ($settings as $s): ?>
            <div class="form-group" style="margin-bottom:1rem">
                <label class="form-label" for="s_<?= htmlspecialchars($s['setting_key']) ?>">
                    <?= htmlspecialchars($s['label'] ?? $s['setting_key']) ?>
                    <?php if (!empty($s['description'])): ?>
                    <span class="text-xs text-muted" style="font-weight:400;display:block;margin-top:.125rem">
                        <?= htmlspecialchars($s['description']) ?>
                    </span>
                    <?php endif; ?>
                </label>
                <?php $inputType = ($s['setting_key'] === 'attendance_auto_sms') ? 'checkbox' : ($s['input_type'] ?? 'text'); ?>
                <?php if ($inputType === 'textarea'): ?>
                <textarea id="s_<?= htmlspecialchars($s['setting_key']) ?>"
                          name="<?= htmlspecialchars($s['setting_key']) ?>"
                          class="form-control" rows="3"><?= htmlspecialchars($s['setting_value'] ?? '') ?></textarea>
                <?php elseif ($inputType === 'select' && !empty($s['options'])): ?>
                <select id="s_<?= htmlspecialchars($s['setting_key']) ?>"
                        name="<?= htmlspecialchars($s['setting_key']) ?>" class="form-control">
                    <?php foreach (json_decode($s['options'], true) ?? [] as $val => $lbl): ?>
                    <option value="<?= htmlspecialchars($val) ?>" <?= $s['setting_value'] === $val ? 'selected' : '' ?>>
                        <?= htmlspecialchars($lbl) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php elseif ($inputType === 'checkbox'): ?>
                <div class="form-check d-flex align-center" style="gap:.5rem">
                    <input type="hidden" name="<?= htmlspecialchars($s['setting_key']) ?>" value="0">
                    <input type="checkbox" id="s_<?= htmlspecialchars($s['setting_key']) ?>"
                           name="<?= htmlspecialchars($s['setting_key']) ?>" value="1"
                           style="width:18px;height:18px;cursor:pointer"
                           <?= (string) ($s['setting_value'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <label for="s_<?= htmlspecialchars($s['setting_key']) ?>" style="margin:0;cursor:pointer">
                        <?= $s['setting_key'] === 'attendance_auto_sms'
                            ? 'Etkin (Devamsız öğrenci velisine otomatik SMS gönderilsin)'
                            : 'Etkin' ?>
                    </label>
                </div>
                <?php else: ?>
                <input type="<?= htmlspecialchars($inputType) ?>"
                       id="s_<?= htmlspecialchars($s['setting_key']) ?>"
                       name="<?= htmlspecialchars($s['setting_key']) ?>"
                       value="<?= htmlspecialchars($s['setting_value'] ?? '') ?>"
                       class="form-control">
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
    </div><!-- /card-row -->
    <?php endforeach; ?>

    <div style="display:flex;justify-content:flex-end;gap:.5rem">
        <button type="submit" class="btn btn-primary">Ayarları Kaydet</button>
    </div>
</form>
<?php endif; ?>
