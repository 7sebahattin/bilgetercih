<?php $base = defined('APP_BASE') ? APP_BASE : ''; ?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div class="burs-stat-grid">
        <div class="burs-stat-card">
            <div class="burs-stat-ic ic-blue">&#127891;</div>
            <div>
                <div class="burs-stat-n"><?= (int) $totalStudents ?></div>
                <div class="burs-stat-l">Toplam Öğrenci</div>
            </div>
        </div>

        <div class="burs-stat-card">
            <div class="burs-stat-ic ic-green">&#128172;</div>
            <div>
                <div class="burs-stat-n"><?= (int) $totalInteractions ?></div>
                <div class="burs-stat-l">Görüşülen (Genel)</div>
            </div>
        </div>

        <div class="burs-stat-card">
            <div class="burs-stat-ic ic-purple">&#128100;</div>
            <div>
                <div class="burs-stat-n"><?= (int) $myInteractions ?></div>
                <div class="burs-stat-l">Görüşülen (Kendi)</div>
            </div>
        </div>

        <div class="burs-stat-card">
            <div class="burs-stat-ic ic-orange">&#9989;</div>
            <div>
                <div class="burs-stat-n"><?= (int) $registeredStudents ?></div>
                <div class="burs-stat-l">Kayıt Olan Öğrenci</div>
            </div>
        </div>
    </div>

    <?php if (!empty($is_burs_admin)): ?>
    <div class="burs-card">
        <div class="burs-card-head">
            <h3>Sınıf Bazlı Dağılım (<?= count($sinifler) ?> Grup)</h3>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="<?= $base ?>/panel/bursluluk/excel-yukle" class="burs-btn burs-btn-dark burs-btn-sm">&#128228; Excel Yükle</a>
                <a href="<?= $base ?>/panel/bursluluk/ogrenciler" class="burs-btn burs-btn-outline burs-btn-sm">Tüm Öğrenciler</a>
            </div>
        </div>
        <div class="burs-tbl-wrap">
            <table class="burs-table">
                <thead>
                    <tr>
                        <th>Sınıf</th>
                        <th>Öğrenci Sayısı</th>
                        <th style="width:180px">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($sinifler as $sf): ?>
                    <tr>
                        <td><span class="burs-badge b-blue"><?= htmlspecialchars($sf['sinif']) ?></span></td>
                        <td><strong><?= (int) $sf['cnt'] ?></strong> öğrenci</td>
                        <td style="display:flex;gap:6px">
                            <a href="<?= $base ?>/panel/bursluluk/ogrenciler?sinif=<?= urlencode($sf['sinif']) ?>" class="burs-btn burs-btn-outline burs-btn-sm">Liste</a>
                            <a href="<?= $base ?>/panel/bursluluk/ara?sinif=<?= urlencode($sf['sinif']) ?>" class="burs-btn burs-btn-blue burs-btn-sm">Görüşme</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($sinifler)): ?>
                    <tr>
                        <td colspan="3" style="text-align:center;padding:28px;color:#94a3b8">
                            Henüz öğrenci yok. <a href="<?= $base ?>/panel/bursluluk/excel-yukle">Excel yükleyin.</a>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="burs-card" id="burs-interview-list-card">
        <div class="burs-card-head">
            <h3>Son İşlem Gören Öğrenciler</h3>
            <button type="button" onclick="bursPrintDiv('burs-interview-list-card', 'Bursluluk Görüşme Listesi')" class="burs-btn burs-btn-blue burs-btn-sm no-print">
                &#128424; Listeyi Yazdır
            </button>
        </div>

        <div class="burs-tbl-wrap">
            <table class="burs-table">
                <thead>
                    <tr>
                        <th>Son Görüşme</th>
                        <th>Öğrenci Adı</th>
                        <th>Sınıf</th>
                        <th>Net</th>
                        <th>Burs</th>
                        <th>Talep / Durum</th>
                        <th style="text-align:right">Genel Toplam</th>
                        <th class="no-print" style="width:85px">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($gorusmeler as $g): ?>
                    <tr>
                        <td style="font-size:12px;color:#64748b;white-space:nowrap">
                            <?= $g['last_contact'] ? date('d.m.Y H:i', strtotime($g['last_contact'])) : '-' ?>
                        </td>
                        <td><strong><?= htmlspecialchars($g['ad_soyad']) ?></strong></td>
                        <td><span class="burs-badge b-blue"><?= htmlspecialchars($g['sinif']) ?></span></td>
                        <td><strong style="color:var(--b-dark)"><?= $g['toplam_net'] ?></strong></td>
                        <td>
                            <?php if ((float) $g['burs_orani'] > 0): ?>
                                <span class="burs-badge b-green">%<?= (int) $g['burs_orani'] ?></span>
                            <?php else: ?>
                                <span style="color:#cbd5e1">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($g['kayit_durumu']) && (int) $g['kayit_durumu'] === 1): ?>
                                <span class="burs-badge b-reg">&#9989; KAYITLI (<?= htmlspecialchars((string) $g['kayit_turu']) ?>)</span>
                            <?php elseif (!empty($g['talep_turu'])): ?>
                                <span class="burs-badge b-orange"><?= htmlspecialchars((string) $g['talep_turu']) ?></span>
                            <?php else: ?>
                                <span style="color:#cbd5e1">-</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;font-weight:800;color:var(--b-green)">
                            <?= number_format((float) $g['ucret_hepsi'], 0, '', '.') ?> TL
                        </td>
                        <td class="no-print">
                            <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $g['id'] ?>" class="burs-btn burs-btn-outline burs-btn-sm">Detay</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($gorusmeler)): ?>
                    <tr>
                        <td colspan="8" style="text-align:center;padding:30px;color:#94a3b8">Henüz görüşme kaydı yok.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function bursPrintDiv(divId, title) {
    var content = document.getElementById(divId).innerHTML;
    content = content.replace(/<button[\s\S]*?<\/button>/gi, '');
    var win = window.open('', '', 'width=900,height=700');
    win.document.write('<html><head><title>' + title + '</title>');
    win.document.write('<style>body{font-family:"Segoe UI",Arial,sans-serif;padding:30px;color:#000;}table{width:100%;border-collapse:collapse;margin-top:20px;font-size:12px;}th{background:#eee;text-align:left;padding:8px;border-bottom:2px solid #000;}td{padding:8px;border-bottom:1px solid #ccc;}.burs-badge{padding:2px 6px;border:1px solid #000;border-radius:4px;font-weight:bold;}.no-print{display:none!important;}h3{border-bottom:2px solid #000;padding-bottom:10px;text-transform:uppercase;}</style></head><body>');
    win.document.write('<h3>' + title + '</h3><div style="margin-bottom:16px;font-size:12px;color:#555;">Rapor Tarihi: ' + new Date().toLocaleString('tr-TR') + '</div>');
    win.document.write(content);
    win.document.write('</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function () { win.print(); }, 400);
}
</script>
