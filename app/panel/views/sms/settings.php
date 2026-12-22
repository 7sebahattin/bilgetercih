<?php /* SMS & WhatsApp Ayarları */ ?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">SMS & WhatsApp Ayarları</h1>
    <div style="display:flex;gap:.5rem">
        <a href="<?= $base ?>/panel/sms/loglar" class="btn btn-secondary btn-sm">Gönderim Geçmişi</a>
        <a href="<?= $base ?>/panel/sms/sablonlar" class="btn btn-secondary btn-sm">Şablonlar</a>
        <a href="<?= $base ?>/panel/sms/gonder" class="btn btn-primary btn-sm">Mesaj Gönder</a>
    </div>
</div>

<form data-buyuk-harf="hayir" method="post" action="<?= $base ?>/panel/sms/ayarlar">
    <input type="hidden" name="_csrf_token" value="<?= CSRF::token() ?>">

    <div class="card-row">
        <!-- API Bilgileri -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">API Bağlantısı (ilksms.com)</h3></div>
            <div class="card-body">
                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label">API Kullanıcı Adı</label>
                    <input type="text" name="sms_api_username" class="form-control"
                           value="<?= htmlspecialchars($settings['sms_api_username']['setting_value'] ?? '') ?>"
                           placeholder="ilksms API kullanıcı adınız">
                </div>
                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label">API Şifre</label>
                    <input type="password" name="sms_api_password" class="form-control"
                           autocomplete="new-password"
                           placeholder="<?= ($settings['sms_api_password']['setting_value'] ?? '') !== '' ? 'Kayıtlı. Değiştirmek için yenisini yazın' : 'ilksms API şifreniz' ?>">
                </div>
                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label">Onaylı Gönderici Başlığı</label>
                    <input type="text" name="sms_sender_title" class="form-control"
                           value="<?= htmlspecialchars($settings['sms_sender_title']['setting_value'] ?? '') ?>"
                           placeholder="Örn: BILGETERCIH">
                    <small class="text-muted">ilksms panelinden onaylanmış başlık adı</small>
                </div>

                <button type="button" id="checkBalanceBtn" class="btn btn-secondary btn-sm" onclick="checkBalance()" style="margin-top:.5rem">
                    Bakiye Sorgula
                </button>
                <span id="balanceResult" style="margin-left:.75rem;font-size:.875rem"></span>
            </div>
        </div>

        <!-- Aktiflik & Kanal -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">Gönderim Ayarları</h3></div>
            <div class="card-body">
                <div class="form-group" style="margin-bottom:1.25rem">
                    <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
                        <input type="checkbox" name="sms_enabled" value="1"
                            <?= ($settings['sms_enabled']['setting_value'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <strong>SMS Gönderimi Aktif</strong>
                    </label>
                    <small class="text-muted">Kapalıyken hiçbir SMS gönderilmez</small>
                </div>

                <div class="form-group" style="margin-bottom:1.25rem">
                    <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
                        <input type="checkbox" name="whatsapp_enabled" value="1"
                            <?= ($settings['whatsapp_enabled']['setting_value'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <strong>WhatsApp Gönderimi Aktif</strong>
                    </label>
                    <small class="text-muted">Kapalıyken otomatik WhatsApp mesajları gönderilmez. Not: İlkSMS API dokümanında yalnızca SMS uç noktaları yer alır; elle WhatsApp paylaşımı (makbuz, şifre) bundan bağımsız çalışır.</small>
                </div>

                <div class="form-group" style="margin-bottom:1rem">
                    <label class="form-label">Varsayılan Kanal</label>
                    <select name="sms_default_channel" class="form-control">
                        <option value="sms" <?= ($settings['sms_default_channel']['setting_value'] ?? 'sms') === 'sms' ? 'selected' : '' ?>>SMS</option>
                        <option value="whatsapp" <?= ($settings['sms_default_channel']['setting_value'] ?? '') === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
                    </select>
                </div>

                <hr style="margin:1.5rem 0">
                <h4 style="font-size:1rem;font-weight:600;margin-bottom:1rem">Test Gönderimi</h4>
                <div class="form-group" style="margin-bottom:.75rem">
                    <input type="tel" id="testPhone" class="form-control" placeholder="5xx xxx xx xx" autocomplete="tel">
                </div>
                <div class="form-group" style="margin-bottom:.75rem">
                    <input type="text" id="testMsg" class="form-control" placeholder="Test mesajı..." value="Bilge Tercih SMS test mesajıdır.">
                </div>
                <div style="display:flex;gap:.5rem">
                    <button type="button" class="btn btn-sm" style="background:#25D366;color:var(--on-accent)" onclick="sendTest('whatsapp')">WhatsApp Test</button>
                    <button type="button" class="btn btn-primary btn-sm" onclick="sendTest('sms')">SMS Test</button>
                </div>
                <div id="testResult" style="margin-top:.5rem;font-size:.875rem"></div>
            </div>
        </div>
    </div>

    <div style="margin-top:1rem">
        <button type="submit" class="btn btn-primary">Ayarları Kaydet</button>
    </div>
</form>

<script>
const BASE = '<?= $base ?>';
const CSRF = '<?= CSRF::token() ?>';

function setStatusText(el, text, colorVar, bold) {
    el.textContent = '';
    const node = document.createElement(bold ? 'strong' : 'span');
    node.style.color = colorVar;
    node.textContent = text;
    el.appendChild(node);
}

async function checkBalance() {
    const el = document.getElementById('balanceResult');
    el.textContent = 'Sorgulanıyor...';
    try {
        const r = await fetch(BASE + '/panel/sms/bakiye', {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const d = await r.json().catch(() => ({ success: false, message: 'Sunucu geçerli yanıt dönmedi (HTTP ' + r.status + ').' }));
        if (d.success) {
            const parts = ['SMS: ' + d.sms_credit + ' kredi'];
            if (d.wp_credit_known) parts.push('WP: ' + d.wp_credit + ' kredi');
            if (Array.isArray(d.titles) && d.titles.length) parts.push('Başlıklar: ' + d.titles.join(', '));
            setStatusText(el, parts.join(' | '), 'var(--success)', true);
        } else {
            setStatusText(el, d.message || d.error || 'Bakiye sorgulanamadı.', 'var(--danger)', false);
        }
    } catch (e) {
        setStatusText(el, 'Bağlantı hatası', 'var(--danger)', false);
    }
}

async function sendTest(channel) {
    const el = document.getElementById('testResult');
    const phone = document.getElementById('testPhone').value.trim();
    const msg   = document.getElementById('testMsg').value.trim();
    if (!phone || !msg) {
        setStatusText(el, 'Telefon ve mesaj girin.', 'var(--danger)', false);
        return;
    }

    el.textContent = 'Gönderiliyor...';
    try {
        const r = await fetch(BASE + '/panel/sms/test', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: `phone=${encodeURIComponent(phone)}&message=${encodeURIComponent(msg)}&channel=${encodeURIComponent(channel)}&_csrf_token=${encodeURIComponent(CSRF)}`
        });
        const d = await r.json().catch(() => ({ success: false, message: 'Sunucu geçerli yanıt dönmedi (HTTP ' + r.status + ').' }));
        setStatusText(
            el,
            d.message || d.error || (d.success ? 'Gönderildi.' : 'Gönderim başarısız.'),
            d.success ? 'var(--success)' : 'var(--danger)',
            false
        );
    } catch (e) {
        setStatusText(el, 'Bağlantı hatası', 'var(--danger)', false);
    }
}
</script>
