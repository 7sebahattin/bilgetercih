<?php
$base  = defined('APP_BASE') ? APP_BASE : '';
$money = [BurslulukController::class, 'money'];
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div class="burs-view-grid">
        <div>
            <!-- Sınav Sonuçları -->
            <div class="burs-card">
                <div class="burs-card-head">
                    <h3>Sınav Sonuçları — <?= htmlspecialchars($s['ad_soyad']) ?></h3>
                    <span class="burs-badge b-blue"><?= htmlspecialchars($s['sinif']) ?></span>
                </div>
                <div class="burs-card-body">
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:16px">
                        <div class="burs-stat-box" style="background:var(--b-light);color:var(--b-dark-text)">
                            <div class="n"><?= (int) ($s['toplam_dogru'] ?? 0) ?></div>
                            <div class="l">TOPLAM DOĞRU</div>
                        </div>
                        <div class="burs-stat-box" style="background:var(--t-red-bg);color:var(--b-red)">
                            <div class="n"><?= (int) ($s['toplam_yanlis'] ?? 0) ?></div>
                            <div class="l">TOPLAM YANLIŞ</div>
                        </div>
                        <div class="burs-stat-box" style="background:var(--t-green-bg);color:var(--b-green)">
                            <div class="n"><?= $s['toplam_net'] ?? 0 ?></div>
                            <div class="l">TOPLAM NET</div>
                        </div>
                    </div>

                    <?php if (!empty($dersler)): ?>
                    <div class="burs-tbl-wrap">
                        <table class="burs-table">
                            <thead>
                                <tr>
                                    <th>Ders</th>
                                    <th style="background:var(--t-green-bg)">Doğru</th>
                                    <th style="background:var(--t-red-bg)">Yanlış</th>
                                    <th style="background:var(--t-blue-bg)">Net</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dersler as $ders => $dv): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $ders) ?></strong></td>
                                    <td style="color:var(--b-green);font-weight:700"><?= (int) ($dv['dogru'] ?? 0) ?></td>
                                    <td style="color:var(--b-red);font-weight:700"><?= (int) ($dv['yanlis'] ?? 0) ?></td>
                                    <td style="color:var(--b-blue);font-weight:700"><?= $dv['net'] ?? 0 ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>

                    <div style="margin-top:12px;font-size:12px;color:#64748b;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                        <span>Tel: <?= htmlspecialchars(($s['telefon'] ?? '') !== '' ? Phone::display((string) $s['telefon']) : 'Yok') ?> &nbsp;|&nbsp; Sıra: #<?= (int) $s['sira'] ?></span>
                        <div class="no-print" style="display:flex;gap:8px">
                            <button type="button" onclick="window.print()" class="burs-btn burs-btn-blue burs-btn-sm">&#128424; Yazdır</button>
                            <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>" class="burs-btn burs-btn-outline burs-btn-sm">Görüşme Ekranı</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ücret & Teklif Formu -->
            <div class="burs-card no-print">
                <div class="burs-card-head">
                    <h3>Burs &amp; Ücret Düzenle</h3>
                </div>
                <div class="burs-card-body">
                    <form method="POST" action="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $s['id'] ?>/duzenle">
                        <?= CSRF::field() ?>
                        <div class="burs-form-grid" style="margin-bottom:14px">
                            <div class="burs-fg"><label>KIŞ Ücreti (TL)</label><input type="number" name="kis_ucreti" value="<?= (float) $s['kis_ucreti'] ?>" step="1000" id="ae_kis" oninput="bursAdminCalc()"></div>
                            <div class="burs-fg"><label>BURS % Oranı</label><input type="number" name="burs_orani" value="<?= (float) $s['burs_orani'] ?>" min="0" max="100" id="ae_burs" oninput="bursAdminCalc()"></div>
                            <div class="burs-fg"><label>YAZ Ücreti (TL)</label><input type="number" name="yaz_ucreti" value="<?= (float) $s['yaz_ucreti'] ?>" step="1000" id="ae_yaz" oninput="bursAdminCalc()"></div>
                            <div class="burs-fg"><label>YAYIN Ücreti (TL)</label><input type="number" name="yayin_ucreti" value="<?= (float) $s['yayin_ucreti'] ?>" step="1000" id="ae_yayin" oninput="bursAdminCalc()"></div>
                        </div>

                        <div style="background:var(--b-gray);border-radius:10px;padding:14px;display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:14px">
                            <div style="text-align:center"><div style="font-size:11px;color:#64748b;font-weight:700">KIŞ-BURS İND.</div><div style="font-size:17px;font-weight:900;color:var(--b-blue)" id="ae_uk"><?= $money($s['ucret_kis']) ?></div></div>
                            <div style="text-align:center"><div style="font-size:11px;color:#64748b;font-weight:700">KIŞ+YAYIN</div><div style="font-size:17px;font-weight:900;color:var(--b-orange)" id="ae_uyh"><?= $money($s['ucret_yaz_haric']) ?></div></div>
                            <div style="text-align:center"><div style="font-size:11px;color:#64748b;font-weight:700">GENEL TOPLAM</div><div style="font-size:17px;font-weight:900;color:var(--b-green)" id="ae_uh"><?= $money($s['ucret_hepsi']) ?></div></div>
                        </div>

                        <div class="burs-fg" style="margin-bottom:12px">
                            <label>Teklif / Not</label>
                            <input type="text" name="teklif" value="<?= htmlspecialchars((string) ($s['teklif'] ?? '')) ?>">
                        </div>

                        <div class="burs-fg" style="margin-bottom:14px">
                            <label>Detay</label>
                            <textarea name="detay" rows="3"><?= htmlspecialchars((string) ($s['detay'] ?? '')) ?></textarea>
                        </div>

                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:700;font-size:13px;margin-bottom:16px">
                            <input type="checkbox" name="goruldu" value="1" <?= !empty($s['goruldu']) ? 'checked' : '' ?>>
                            Öğrenci ile görüşüldü, fiyat verildi
                        </label>

                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <button type="submit" class="burs-btn burs-btn-dark">Kaydet</button>
                            <a href="<?= $base ?>/panel/bursluluk/ogrenciler?sinif=<?= urlencode($s['sinif']) ?>" class="burs-btn burs-btn-outline">Listeye Dön</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Sağ Özet -->
        <div class="burs-sticky">
            <div class="burs-card">
                <div style="background:var(--b-dark);padding:20px;text-align:center">
                    <div style="font-size:32px;margin-bottom:6px">&#127891;</div>
                    <h2 style="color:#fff;font-size:17px;font-weight:900;margin:0 0 6px"><?= htmlspecialchars($s['ad_soyad']) ?></h2>
                    <span style="background:rgba(255,255,255,.15);color:#fff;padding:3px 12px;border-radius:20px;font-size:12px;font-weight:700"><?= htmlspecialchars($s['sinif']) ?></span>
                </div>
                <div style="padding:16px">
                    <div class="burs-calc-row"><span>Burs Oranı</span> <strong style="color:var(--b-green)">%<?= (int) $s['burs_orani'] ?></strong></div>
                    <div class="burs-calc-row"><span>KIŞ Ücreti</span> <strong><?= $money($s['kis_ucreti']) ?></strong></div>
                    <div class="burs-calc-row"><span>KIŞ - Burs</span> <strong style="color:var(--b-blue)"><?= $money($s['ucret_kis']) ?></strong></div>
                    <div class="burs-calc-row"><span>YAZ Ücreti</span> <strong><?= $money($s['yaz_ucreti']) ?></strong></div>
                    <div class="burs-calc-row"><span>YAYIN Ücreti</span> <strong><?= $money($s['yayin_ucreti']) ?></strong></div>
                    <div class="burs-calc-row highlight blue"><span>KIŞ+YAYIN</span> <strong><?= $money($s['ucret_yaz_haric']) ?></strong></div>
                    <div class="burs-calc-row highlight green"><span>GENEL TOPLAM</span> <strong><?= $money($s['ucret_hepsi']) ?></strong></div>
                    <?php if (!empty($s['goruldu'])): ?>
                        <div style="margin-top:10px;text-align:center;background:var(--t-green-bg);padding:8px;border-radius:9px;font-size:12px;font-weight:700;color:var(--b-green)">&#9989; Görüşüldü</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function bursAdminCalc() {
    var k = parseFloat(document.getElementById('ae_kis').value) || 0;
    var b = parseFloat(document.getElementById('ae_burs').value) || 0;
    var y = parseFloat(document.getElementById('ae_yaz').value) || 0;
    var p = parseFloat(document.getElementById('ae_yayin').value) || 0;
    var uk = k - (k * b / 100);
    var uh = uk + y + p;
    var uyh = uk + p;
    var fmt = function (n) { return Math.round(n).toLocaleString('tr-TR') + ' TL'; };
    document.getElementById('ae_uk').textContent  = fmt(uk);
    document.getElementById('ae_uh').textContent  = fmt(uh);
    document.getElementById('ae_uyh').textContent = fmt(uyh);
}
</script>
