<?php $base = defined('APP_BASE') ? APP_BASE : ''; ?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div style="max-width:740px">
        <!-- Excel Yükle -->
        <div class="burs-card">
            <div class="burs-card-head">
                <h3>Excel Dosyası Yükle</h3>
            </div>
            <div class="burs-card-body">
                <div class="burs-alert burs-a-info">
                    Ek kurulum gerektirmez. Aşağıdan şablon Excel'i indirip doldurun, ardından buradan yükleyin.
                </div>
                <form method="POST" action="<?= $base ?>/panel/bursluluk/excel-yukle" enctype="multipart/form-data">
                    <?= CSRF::field() ?>
                    <div class="burs-form-grid" style="margin-bottom:14px">
                        <div class="burs-fg">
                            <label>Sınıf Seç</label>
                            <select name="sinif" required>
                                <option value="">-- Seçin --</option>
                                <option value="8.SINIF">8. Sınıf</option>
                                <option value="9.SINIF">9. Sınıf</option>
                                <option value="10.SINIF">10. Sınıf</option>
                                <option value="11SAY">11. Sınıf Sayısal</option>
                                <option value="11TM">11. Sınıf Eşit Ağırlık</option>
                            </select>
                        </div>
                        <div class="burs-fg">
                            <label>Excel Dosyası (.xlsx)</label>
                            <input type="file" name="excel" accept=".xlsx" required>
                        </div>
                    </div>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:700;margin-bottom:16px">
                        <input type="checkbox" name="clear_first" value="1">
                        Bu sınıfın mevcut verilerini sil, yeniden yükle
                    </label>
                    <button type="submit" class="burs-btn burs-btn-dark">&#128228; Yükle</button>
                </form>
            </div>
        </div>

        <!-- Şablon İndir -->
        <div class="burs-card">
            <div class="burs-card-head">
                <h3>Şablon Excel'i İndir</h3>
            </div>
            <div class="burs-card-body">
                <p style="font-size:13px;color:var(--t-blue-fg);margin-bottom:14px;line-height:1.65">
                    Aşağıdaki şablon dosyayı indirin. İlgili ders sütunlarına <strong>doğru</strong> ve
                    <strong>yanlış</strong> sayılarını girin. Net, Toplam ve Ücret sütunları otomatik hesaplanır.
                </p>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <a href="<?= $base ?>/panel/bursluluk/sablon-indir?sinif=8.SINIF" class="burs-btn burs-btn-blue burs-btn-sm">8. Sınıf Şablonu</a>
                    <a href="<?= $base ?>/panel/bursluluk/sablon-indir?sinif=9.SINIF" class="burs-btn burs-btn-blue burs-btn-sm">9. Sınıf Şablonu</a>
                    <a href="<?= $base ?>/panel/bursluluk/sablon-indir?sinif=10.SINIF" class="burs-btn burs-btn-blue burs-btn-sm">10. Sınıf Şablonu</a>
                    <a href="<?= $base ?>/panel/bursluluk/sablon-indir?sinif=11SAY" class="burs-btn burs-btn-blue burs-btn-sm">11 Sayısal Şablonu</a>
                    <a href="<?= $base ?>/panel/bursluluk/sablon-indir?sinif=11TM" class="burs-btn burs-btn-blue burs-btn-sm">11 TM Şablonu</a>
                </div>
            </div>
        </div>

        <!-- Sütun Rehberi -->
        <div class="burs-card">
            <div class="burs-card-head">
                <h3>Excel Sütun Yapısı</h3>
            </div>
            <div class="burs-card-body" style="font-size:13px;color:var(--t-blue-fg);line-height:1.9">
                <p>&#9989; <strong>1. satır başlık</strong>, 2. satırdan itibaren veri</p>
                <p>&#9989; Her ders için: <strong>DERS DOĞRU</strong> | <strong>DERS YANLIŞ</strong> | <strong>DERS Net</strong></p>
                <p>&#9989; Toplam sütunları: <strong>Toplam DOĞRU</strong> | <strong>Toplam YANLIŞ</strong> | <strong>Toplam Net</strong></p>
                <p>&#9989; Ücret sütunları: <strong>KIŞ</strong> | <strong>BURS%</strong> | <strong>YAZ</strong> | <strong>YAYIN</strong></p>
            </div>
        </div>
    </div>
</div>
