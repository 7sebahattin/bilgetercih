<?php
/**
 * Ders Programı — Ayarlar penceresi (v46)
 * Şimdilik yalnız görünüm: alanlar kaydedilmez. Kaydetme, Ayarlar
 * bölümünün çalışma mantığı eklendiğinde (tablo + migrasyon kartı) gelir.
 */
?>
<div id="dpAyarlarModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="dpAyarlarTitle">
    <div class="modal dp-settings-modal">
        <div class="modal-header">
            <h3 class="modal-title" id="dpAyarlarTitle">Ayarlar</h3>
            <button type="button" class="modal-close" data-modal-close="dpAyarlarModal" aria-label="Kapat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form id="dpAyarlarForm" onsubmit="return false;" novalidate>
            <div class="modal-body">
                <div class="dp-note">Bu pencere şimdilik görünüm içindir; yazdıklarınız henüz kaydedilmez.</div>

                <div class="dp-set-grid">
                    <div class="dp-set-col">
                        <div class="form-group">
                            <label class="form-label" for="dpKurumKodu">Kurum Kodu</label>
                            <input type="text" id="dpKurumKodu" name="kurum_kodu" class="form-control dp-short" inputmode="numeric" maxlength="12" autocomplete="off">
                        </div>

                        <fieldset class="dp-fieldset">
                            <legend>Okul Adı</legend>
                            <input type="text" name="okul_adi[]" class="form-control" maxlength="80" autocomplete="off" aria-label="Okul adı 1. satır">
                            <input type="text" name="okul_adi[]" class="form-control" maxlength="80" autocomplete="off" aria-label="Okul adı 2. satır">
                            <input type="text" name="okul_adi[]" class="form-control" maxlength="80" autocomplete="off" aria-label="Okul adı 3. satır">
                        </fieldset>

                        <fieldset class="dp-fieldset">
                            <legend>Ünvan (1)</legend>
                            <input type="text" name="unvan1_ad" class="form-control" maxlength="60" autocomplete="off" aria-label="Ünvan 1 ad soyad">
                            <input type="text" name="unvan1_gorev" class="form-control" maxlength="60" autocomplete="off" aria-label="Ünvan 1 görev">
                        </fieldset>

                        <fieldset class="dp-fieldset">
                            <legend>Ünvan (2)</legend>
                            <input type="text" name="unvan2_ad" class="form-control" maxlength="60" autocomplete="off" aria-label="Ünvan 2 ad soyad">
                            <input type="text" name="unvan2_gorev" class="form-control" maxlength="60" autocomplete="off" aria-label="Ünvan 2 görev">
                        </fieldset>
                    </div>

                    <div class="dp-set-col">
                        <div class="dp-numbers">
                            <label class="dp-num-row">
                                <span>Bir Haftadaki Gün Sayısı</span>
                                <input type="number" name="gun_sayisi" class="form-control dp-num" min="1" max="7" value="6">
                            </label>
                            <label class="dp-num-row">
                                <span>Bir Gündeki Saat Sayısı</span>
                                <input type="number" name="saat_sayisi" class="form-control dp-num" min="1" max="16" value="11">
                            </label>
                            <label class="dp-num-row">
                                <span>Kısa Kod Karakter Sayısı</span>
                                <input type="number" name="kisa_kod" class="form-control dp-num" min="1" max="12" value="6">
                            </label>
                        </div>

                        <fieldset class="dp-fieldset dp-radio-box">
                            <legend>Öğretmenlere Ders Atanması</legend>
                            <label class="dp-radio"><input type="radio" name="atama_turu" value="ders" checked> Derslere Göre</label>
                            <label class="dp-radio"><input type="radio" name="atama_turu" value="sinif"> Sınıflara Göre</label>
                        </fieldset>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="dpAyarlarModal">İptal</button>
                <button type="button" class="btn btn-primary" data-modal-close="dpAyarlarModal">Tamam</button>
            </div>
        </form>
    </div>
</div>
