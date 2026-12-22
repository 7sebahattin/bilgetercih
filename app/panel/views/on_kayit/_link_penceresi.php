<?php
/**
 * «Link Paylaş» penceresi: süreli, tek kullanımlık form linki üretir; kopyalama ve WhatsApp.
 * Link yalnız bu pencerede durur, kapatınca sayfadan silinir. Davranış: assets/panel/js/on-kayit.js
 */
require_once APP_ROOT . '/core/OnKayit.php';
?>
<div id="okShareModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal ok-share" role="dialog" aria-modal="true" aria-labelledby="okShareTitle">
        <div class="modal-header">
            <h3 class="modal-title" id="okShareTitle">Ön kayıt linki paylaş</h3>
            <button type="button" class="modal-close" data-ok-share-close aria-label="Kapat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p class="ok-share-loading" data-ok-loading role="status"><span class="ok-spin" aria-hidden="true"></span> Link hazırlanıyor…</p>
            <div class="alert alert-danger" data-ok-error role="alert" hidden></div>

            <div data-ok-ready hidden>
                <label class="form-label" for="okLink">Form linki</label>
                <div class="ok-link-row">
                    <input type="text" id="okLink" class="form-control" readonly data-buyuk-harf="hayir" spellcheck="false">
                    <button type="button" class="btn btn-secondary" data-ok-copy>Linki kopyala</button>
                </div>
                <p class="ok-share-hint">Tek kullanımlık. Form gönderilince ya da süre dolunca kapanır.</p>

                <fieldset class="ok-dur">
                    <legend class="form-label">Geçerlilik süresi</legend>
                    <div class="ok-dur-row">
                        <?php foreach (OnKayit::LINK_HOURS as $hours => $label): ?>
                        <label>
                            <input type="radio" name="ok_saat" value="<?= (int) $hours ?>" <?= (int) $hours === OnKayit::DEFAULT_LINK_HOURS ? 'checked' : '' ?>>
                            <span><?= htmlspecialchars((string) $label) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="ok-share-hint" data-ok-expires aria-live="polite"></p>
                </fieldset>

                <label class="form-label" for="okPhone">Telefon no gir</label>
                <input type="tel" id="okPhone" class="form-control" autocomplete="off" placeholder="5xx xxx xx xx">

                <details class="ok-msg">
                    <summary>Mesajı gör / düzenle</summary>
                    <textarea id="okMsg" class="form-control" rows="6" data-buyuk-harf="hayir" aria-label="WhatsApp mesajı"></textarea>
                </details>
                <p class="ok-share-status" data-ok-status role="status"></p>
            </div>
        </div>
        <div class="modal-footer ok-share-foot">
            <button type="button" class="btn btn-secondary" data-ok-new hidden>Yeni link</button>
            <button type="button" class="btn btn-secondary" data-ok-retry hidden>Tekrar dene</button>
            <button type="button" class="btn btn-success" data-ok-send disabled>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                Paylaş
            </button>
        </div>
    </div>
</div>
