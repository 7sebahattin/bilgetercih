<?php
/**
 * «Şifre paylaş» penceresi (v23) — kullanıcılar ve öğretmenler ekranlarında ortak.
 *
 * Tetikleyici: <button data-share-user="ID" data-share-name="Ad Soyad">Şifre paylaş</button>
 * Sunucu: POST /panel/kullanici/{id}/sifre-paylas → yeni tek seferlik geçici şifre (JSON).
 * Şifre yalnızca bu pencerede gösterilir; kapatınca sayfadan silinir. Hiçbir yere kaydedilmez.
 */
$base = $base ?? (defined('APP_BASE') ? APP_BASE : '');
?>
<div id="pwShareModal" class="modal-backdrop" data-static-backdrop="1"
     data-endpoint="<?= htmlspecialchars($base . '/panel/kullanici/', ENT_QUOTES, 'UTF-8') ?>">
    <div class="modal" style="max-width:520px">
        <div class="modal-header">
            <h3 class="modal-title">Şifre paylaş</h3>
            <button type="button" class="modal-close" data-pw-share-close aria-label="Kapat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <!-- 1. Onay -->
            <div data-pw-step="confirm">
                <p style="margin:0 0 .75rem"><strong data-pw-name></strong> için yeni bir tek seferlik giriş şifresi oluşturulacak.</p>
                <ul class="pw-share-notes">
                    <li>Eski şifresi geçersiz olur ve açık oturumları kapanır.</li>
                    <li>İlk girişte kendi şifresini belirlemesi istenir.</li>
                    <li>Geçici şifre 24 saat geçerlidir.</li>
                </ul>
            </div>
            <!-- 2. Bekleniyor -->
            <div data-pw-step="loading" hidden>
                <p class="text-muted" style="margin:0">Şifre oluşturuluyor…</p>
            </div>
            <!-- 3. Sonuç -->
            <div data-pw-step="result" hidden>
                <div class="pw-share-cred">
                    <div><span class="pw-share-label">Kullanıcı adı</span><code data-pw-username></code></div>
                    <div><span class="pw-share-label">Geçici şifre</span><code data-pw-password class="pw-share-pass"></code></div>
                    <div data-pw-expires-row><span class="pw-share-label">Son geçerlilik</span><span data-pw-expires></span></div>
                </div>
                <label class="form-label" for="pwShareMsg" style="margin-top:.875rem">WhatsApp mesajı</label>
                <textarea id="pwShareMsg" class="form-control" rows="6" readonly data-pw-message></textarea>
                <p class="text-sm text-muted" data-pw-phone-line style="margin:.5rem 0 0"></p>
                <p class="text-sm" data-pw-nophone hidden style="margin:.5rem 0 0;color:var(--danger, #dc2626)">
                    Bu kullanıcının kayıtlı geçerli bir cep telefonu yok. Mesajı kopyalayıp kendiniz iletin veya kullanıcının telefonunu güncelleyin.
                </p>
            </div>
            <!-- Hata -->
            <div data-pw-step="error" hidden>
                <p style="margin:0;color:var(--danger, #dc2626)" data-pw-error></p>
            </div>
        </div>
        <div class="modal-footer pw-share-actions">
            <button type="button" class="btn btn-secondary" data-pw-share-close>Kapat</button>
            <button type="button" class="btn btn-primary" data-pw-generate>Şifre oluştur</button>
            <button type="button" class="btn btn-secondary" data-pw-copy hidden>Mesajı kopyala</button>
            <a class="btn btn-secondary" data-pw-web target="_blank" rel="noopener noreferrer" hidden>WhatsApp Web</a>
            <a class="btn btn-success pw-share-wa" data-pw-wa target="_blank" rel="noopener noreferrer" hidden>WhatsApp'ta gönder</a>
        </div>
    </div>
</div>
<script src="<?= $base ?>/assets/panel/js/password-share.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/password-share.js') ?>" defer></script>
