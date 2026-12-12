<?php /* SMS / WhatsApp Toplu Gönderim */ ?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">SMS / WhatsApp Gönder</h1>
    <a href="<?= $base ?>/panel/sms/loglar" class="btn btn-secondary btn-sm">Loglar</a>
</div>

<form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/sms/gonder" id="smsForm">
    <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">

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
                        <option value="class_<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?> Velileri</option>
                        <?php endforeach; ?>
                        <option value="manual">Manuel Numara Girişi</option>
                    </select>
                </div>

                <div id="manualArea" style="display:none">
                    <div class="form-group">
                        <label class="form-label">Telefon Numaraları</label>
                        <textarea name="manual_phones" class="form-control" rows="6"
                                  placeholder="Her satıra bir numara:&#10;5xx xxx xx xx&#10;5yy yyy yy yy"></textarea>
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
                            <input type="radio" name="channel" value="sms" checked> SMS
                        </label>
                        <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer">
                            <input type="radio" name="channel" value="whatsapp"> WhatsApp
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
                    <label class="form-label">Mesaj Metni</label>
                    <textarea name="message" id="messageArea" class="form-control" rows="5" required
                              oninput="updateCharCount()"
                              placeholder="Mesajınızı yazın..."></textarea>
                    <small class="text-muted">
                        <span id="charCount">0</span> karakter |
                        <span id="smsCount">0</span> SMS
                    </small>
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
        document.getElementById('messageArea').value = sel.value;
        updateCharCount();
    }
}

function updateCharCount() {
    const len = document.getElementById('messageArea').value.length;
    document.getElementById('charCount').textContent = len;
    const perSms = /[çğıöşüÇĞİÖŞÜ]/.test(document.getElementById('messageArea').value) ? 155 : 160;
    document.getElementById('smsCount').textContent = Math.ceil(len / perSms) || 0;
}
</script>
