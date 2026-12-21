<?php $base = defined('APP_BASE') ? APP_BASE : ''; ?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div style="max-width:640px">
        <p style="margin:0 0 10px">
            <a href="<?= $base ?>/panel/bursluluk/excel-yukle" class="burs-btn burs-btn-outline burs-btn-sm">&larr; Excel Yükle</a>
        </p>
        <div class="burs-card">
            <div class="burs-card-head">
                <h3>Sınıf Adı Değiştir</h3>
            </div>
            <div class="burs-card-body">
                <p style="font-size:13px;color:var(--t-blue-fg);margin-bottom:15px">
                    Mevcut bir sınıf adını yenisiyle değiştirmek için aşağıdaki formu kullanın.
                    Bu işlem o sınıftaki tüm bursluluk öğrencilerini topluca günceller.
                </p>

                <form method="POST" action="<?= $base ?>/panel/bursluluk/sinif-duzenle">
                    <?= CSRF::field() ?>
                    <div class="burs-form-grid" style="margin-bottom:16px">
                        <div class="burs-fg">
                            <label>Değişecek Sınıf (Eski Ad)</label>
                            <select name="eski_ad" required>
                                <option value="">-- Seçiniz --</option>
                                <?php foreach ($siniflar as $sf): ?>
                                    <option value="<?= htmlspecialchars($sf['sinif']) ?>">
                                        <?= htmlspecialchars($sf['sinif']) ?> (<?= (int) $sf['sayi'] ?> Öğrenci)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="burs-fg">
                            <label>Yeni Sınıf Adı</label>
                            <input type="text" name="yeni_ad" placeholder="Örn: 9.SINIF" required>
                        </div>
                    </div>
                    <button type="submit" class="burs-btn burs-btn-dark" style="width:100%;padding:12px">Değişikliği Uygula</button>
                </form>
            </div>
        </div>

        <div class="burs-card">
            <div class="burs-card-head">
                <h3>Mevcut Sınıf Listesi</h3>
            </div>
            <div class="burs-tbl-wrap">
                <table class="burs-table">
                    <thead>
                        <tr>
                            <th>Sınıf Adı</th>
                            <th>Öğrenci Sayısı</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($siniflar as $sf): ?>
                        <tr>
                            <td><span class="burs-badge b-blue"><?= htmlspecialchars($sf['sinif']) ?></span></td>
                            <td><strong><?= (int) $sf['sayi'] ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($siniflar)): ?>
                        <tr><td colspan="2" style="text-align:center;padding:24px;color:#94a3b8">Henüz sınıf bulunmuyor.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
