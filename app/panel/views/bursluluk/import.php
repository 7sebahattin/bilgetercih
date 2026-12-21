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
                    Aşağıdaki «Şablonu indir» düğmesiyle şablonu indirin. Dosyada her sınıf ayrı sayfadır:
                    ilgili sınıfın sayfasını doldurun, burada aynı sınıfı seçip yükleyin.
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

        <!-- Sütun Rehberi -->
        <div class="burs-card">
            <div class="burs-card-head" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
                <h3>Excel Sütun Yapısı</h3>
                <a href="<?= $base ?>/panel/bursluluk/sablon-indir" class="burs-btn burs-btn-blue burs-btn-sm">&#128229; Şablonu indir</a>
            </div>
            <div class="burs-card-body" style="font-size:13px;color:var(--t-blue-fg);line-height:1.9">
                <p>&#9989; <strong>1. satır başlık</strong>, 2. satırdan itibaren veri</p>
                <p>&#9989; Her ders için: <strong>DERS DOĞRU</strong> | <strong>DERS YANLIŞ</strong> | <strong>DERS Net</strong></p>
                <p>&#9989; Toplam sütunları: <strong>Toplam DOĞRU</strong> | <strong>Toplam YANLIŞ</strong> | <strong>Toplam Net</strong></p>
                <p>&#9989; Ücret sütunları: <strong>KIŞ</strong> | <strong>BURS%</strong> | <strong>YAZ</strong> | <strong>YAYIN</strong></p>
                <p>&#9989; Şablonda her sınıf ayrı sayfadır (8.SINIF, 9.SINIF, 10.SINIF, 11SAY, 11TM); yüklerken seçtiğiniz sınıfın sayfası okunur</p>
                <p>&#9989; <strong>TELEFON</strong> sütununa velinin telefonu yazılır</p>
            </div>
        </div>
        <?php if (Auth::can('bursluluk_update')): ?>
        <p style="font-size:12.5px;color:var(--text-muted);margin:4px 2px 0">
            Yüklenmiş sınıfların adını değiştirmek için
            <a href="<?= $base ?>/panel/bursluluk/sinif-duzenle" style="color:var(--brand-navy-text);font-weight:700">Sınıf Adı Düzenle</a>.
        </p>
        <?php endif; ?>
    </div>
</div>
