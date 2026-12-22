<?php
/* SMS / WhatsApp Toplu Gönderim */
$oldText = static fn (string $k): string => is_string($old[$k] ?? null) ? $old[$k] : '';
$sel     = static fn (string $v): string => $oldText('target') === $v ? 'selected' : '';
?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">SMS / WhatsApp Gönder</h1>
    <a href="<?= $base ?>/panel/sms/loglar" class="btn btn-secondary btn-sm">Loglar</a>
</div>

<form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/sms/gonder" id="smsForm">
    <?= CSRF::field() ?>

    <div class="card-row">
        <!-- Sol: Alıcı Seçimi -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">Alıcılar</h3></div>
            <div class="card-body">
                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label">Hedef Grup</label>
                    <select name="target" class="form-control" id="targetSelect" onchange="toggleManual()">
                        <option value="all_parents">Tüm Veliler</option>
                        <?php foreach ($classes as $c): ?>
                        <option value="class_<?= $c['id'] ?>" <?= $sel('class_' . $c['id']) ?>><?= htmlspecialchars($c['name']) ?> Velileri</option>
                        <?php endforeach; ?>
                        <option value="manual" <?= $sel('manual') ?>>Manuel Numara Girişi</option>
                    </select>
                </div>

                <div id="manualArea" style="display:none">
                    <div class="form-group">
                        <label class="form-label">Telefon Numaraları</label>
                        <textarea name="manual_phones" class="form-control" rows="6"
                                  placeholder="Her satıra bir numara:&#10;5xx xxx xx xx&#10;5yy yyy yy yy"><?= htmlspecialchars($oldText('manual_phones')) ?></textarea>
                        <small class="text-muted">Her satıra bir numara yazın. Virgül ile de ayırabilirsiniz.</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sağ: Mesaj -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">Mesaj</h3></div>
            <div class="card-body">
                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label">Kanal</label>
                    <div style="display:flex;gap:1rem">
                        <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                            <input type="radio" name="channel" value="sms" <?= $oldText('channel') === 'whatsapp' ? '' : 'checked' ?>> SMS
                        </label>
                        <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                            <input type="radio" name="channel" value="whatsapp" <?= $oldText('channel') === 'whatsapp' ? 'checked' : '' ?>> WhatsApp
                        </label>
                    </div>
                </div>

                <?php if (!empty($templates)): ?>
                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label">Şablon</label>
                    <select class="form-control" id="templateSelect" onchange="applyTemplate()">
                        <option value="">Şablon seç (opsiyonel)...</option>
                        <?php foreach ($templates as $t): ?>
                        <option value="<?= htmlspecialchars($t['sms_body']) ?>"><?= htmlspecialchars($t['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label" for="messageArea">Mesaj Metni</label>
                    <?php $fieldTarget = 'messageArea'; $fieldVars = array_map(static fn (string $k, array $v): array => [$v[0], $autoValues[$k] ?? $v[1]], array_keys(SmsTemplates::VARS), SmsTemplates::VARS);
                    $fieldVars = array_combine(array_keys(SmsTemplates::VARS), $fieldVars); $fieldLive = true; include __DIR__ . '/_fields.php'; ?>
                    <textarea name="message" id="messageArea" class="form-control" rows="5" required
                              oninput="updateCharCount()"
                              placeholder="Mesajınızı yazın..."><?= htmlspecialchars($oldText('message')) ?></textarea>
                    <small class="text-muted">
                        <span id="charCount">0</span> karakter |
                        <span id="smsCount">0</span> SMS
                    </small>
                </div>

                <div id="smsVars" class="sms-vars" hidden data-area="messageArea"
                     data-labels="<?= htmlspecialchars(json_encode(array_map(static fn (array $v): string => $v[0], SmsTemplates::VARS), JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>"
                     data-auto="<?= htmlspecialchars(json_encode(array_keys(array_filter(SmsTemplates::VARS, static fn (array $v): bool => $v[2]))), ENT_QUOTES) ?>"
                     data-old="<?= htmlspecialchars(json_encode((object) (is_array($old['vars'] ?? null) ? $old['vars'] : []), JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>">
                    <strong class="text-sm">Bu bilgileri siz yazın</strong>
                    <div class="sms-vars-list"></div>
                </div>

                <button type="submit" class="btn btn-primary" onclick="return confirm('Mesaj gönderilecek. Onaylıyor musunuz?')">
                    Gönder
                </button>
            </div>
        </div>
    </div>
</form>

<script>
function toggleManual() {
    document.getElementById('manualArea').style.display =
        document.getElementById('targetSelect').value === 'manual' ? 'block' : 'none';
}

function applyTemplate() {
    const sel = document.getElementById('templateSelect');
    if (sel.value) {
        const area = document.getElementById('messageArea');
        area.value = sel.value;
        area.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

function updateCharCount() {
    const len = document.getElementById('messageArea').value.length;
    document.getElementById('charCount').textContent = len;
    const perSms = /[çğıöşüÇĞİÖŞÜ]/.test(document.getElementById('messageArea').value) ? 155 : 160;
    document.getElementById('smsCount').textContent = Math.ceil(len / perSms) || 0;
}

toggleManual();
updateCharCount();
</script>
<script src="<?= $base ?>/assets/panel/js/sms-fields.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/sms-fields.js') ?>" defer></script>
