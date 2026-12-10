<?php
$base       = defined('APP_BASE') ? APP_BASE : '';
$sinifParam = $selectedSinif !== '' ? '&sinif=' . urlencode($selectedSinif) : '';
$repBase    = $base . '/panel/bursluluk/raporlar';
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div class="burs-tabs no-print">
        <a href="<?= $repBase ?>?tab=all<?= $sinifParam ?>" class="burs-tab-btn <?= $tab === 'all' ? 'active' : '' ?>">
            &#128203; Tümü
        </a>
        <a href="<?= $repBase ?>?tab=contacted<?= $sinifParam ?>" class="burs-tab-btn <?= $tab === 'contacted' ? 'active' : '' ?>">
            &#128172; Görüşülenler
        </a>
        <a href="<?= $repBase ?>?tab=uncontacted<?= $sinifParam ?>" class="burs-tab-btn <?= $tab === 'uncontacted' ? 'active' : '' ?>">
            &#9203; Görüşülmeyenler
        </a>
        <a href="<?= $repBase ?>?tab=my_contacts<?= $sinifParam ?>" class="burs-tab-btn <?= $tab === 'my_contacts' ? 'active' : '' ?>">
            &#128100; Kendi Görüştüklerim
        </a>
        <a href="<?= $repBase ?>?tab=registered<?= $sinifParam ?>" class="burs-tab-btn <?= $tab === 'registered' ? 'active' : '' ?>">
            &#9989; Kayıt Olanlar
        </a>
        <a href="<?= $repBase ?>?tab=teachers<?= $sinifParam ?>" class="burs-tab-btn <?= ($tab === 'teachers' || $tab === 'teacher_detail') ? 'active' : '' ?>">
            &#128202; Öğretmen Analizi
        </a>
    </div>

    <div class="burs-card" id="burs-report-card">
        <div class="burs-card-head">
            <h3 style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <?php if ($tab === 'teacher_detail'): ?>
                    <a href="<?= $repBase ?>?tab=teachers<?= $sinifParam ?>" class="burs-btn burs-btn-outline burs-btn-sm no-print">&#8592; Geri</a>
                <?php endif; ?>
                <span><?= htmlspecialchars($reportTitle) ?></span>
                <span style="color:#64748b;font-size:12px;font-weight:600">
                    (<?= $tab === 'teachers' ? count($teachers) : count($students) ?> Kayıt)
                </span>
            </h3>

            <div class="no-print" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                <form method="GET" action="<?= $repBase ?>" style="margin:0">
                    <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
                    <?php if ($tname !== ''): ?>
                        <input type="hidden" name="tname" value="<?= htmlspecialchars($tname) ?>">
                    <?php endif; ?>
                    <select name="sinif" onchange="this.form.submit()"
                            style="padding:7px 12px;border-radius:8px;border:1.5px solid var(--b-border);font-size:13px;font-weight:700;color:var(--b-dark);background:#fff;cursor:pointer">
                        <option value="">-- Tüm Sınıflar --</option>
                        <?php foreach ($sinifler as $sf): ?>
                            <option value="<?= htmlspecialchars($sf) ?>" <?= $selectedSinif === $sf ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sf) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <button type="button" onclick="bursPrintReport('burs-report-card', <?= htmlspecialchars(json_encode($reportTitle, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)"
                        class="burs-btn burs-btn-blue burs-btn-sm">
                    &#128424; Listeyi Yazdır
                </button>
            </div>
        </div>

        <div class="burs-tbl-wrap">
            <?php if ($tab === 'teachers'): ?>
                <table class="burs-table bt-responsive-table">
                    <thead>
                        <tr>
                            <th>Öğretmen Adı</th>
                            <th>Görüştüğü Farklı Öğrenci Sayısı</th>
                            <th class="no-print" style="width:120px">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($teachers as $t): ?>
                        <tr>
                            <td data-label="Öğretmen Adı"><strong><?= htmlspecialchars((string) ($t['teacher_name'] ?: 'Sistem/İsimsiz')) ?></strong></td>
                            <td data-label="Görüştüğü Farklı Öğrenci Sayısı"><span class="burs-badge b-blue"><?= (int) $t['total_contact'] ?> Öğrenci</span></td>
                            <td class="no-print td-actions" data-label="İşlem">
                                <a href="<?= $repBase ?>?tab=teacher_detail&tname=<?= urlencode((string) $t['teacher_name']) ?><?= $sinifParam ?>"
                                   class="burs-btn burs-btn-dark burs-btn-sm">Listeyi Gör</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($teachers)): ?>
                        <tr><td colspan="3" class="td-empty" style="text-align:center;padding:30px;color:#94a3b8">Henüz veri yok.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <table class="burs-table bt-responsive-table">
                    <thead>
                        <tr>
                            <th>Öğrenci Adı</th>
                            <th>Sınıf</th>
                            <th>Net</th>
                            <th>Burs</th>
                            <th>Durum</th>
                            <th class="no-print" style="width:90px">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($students as $st): ?>
                        <tr>
                            <td data-label="Öğrenci Adı"><strong><?= htmlspecialchars($st['ad_soyad']) ?></strong></td>
                            <td data-label="Sınıf"><span class="burs-badge b-blue"><?= htmlspecialchars($st['sinif']) ?></span></td>
                            <td data-label="Net"><strong style="color:var(--b-dark)"><?= $st['toplam_net'] ?></strong></td>
                            <td data-label="Burs">
                                <?php if ((float) $st['burs_orani'] > 0): ?>
                                    <span class="burs-badge b-green">%<?= (int) $st['burs_orani'] ?></span>
                                <?php else: ?>
                                    <span style="color:#cbd5e1">-</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Durum">
                                <?php if (!empty($st['kayit_durumu']) && (int) $st['kayit_durumu'] === 1): ?>
                                    <span class="burs-badge b-reg">&#9989; KAYITLI (<?= htmlspecialchars((string) $st['kayit_turu']) ?>)</span>
                                <?php elseif (!empty($st['goruldu'])): ?>
                                    <span class="burs-badge b-orange">&#128172; Görüşüldü</span>
                                <?php else: ?>
                                    <span class="burs-badge b-gray">Bekliyor</span>
                                <?php endif; ?>
                            </td>
                            <td class="no-print td-actions" data-label="İşlem">
                                <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $st['id'] ?>" class="burs-btn burs-btn-outline burs-btn-sm">Detay</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="6" class="td-empty" style="text-align:center;padding:30px;color:#94a3b8">Bu kritere uygun kayıt bulunamadı.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function bursPrintReport(divId, title) {
    var content = document.getElementById(divId).innerHTML;
    content = content.replace(/<button[\s\S]*?<\/button>/gi, '');
    content = content.replace(/<form[\s\S]*?<\/form>/gi, '');
    var win = window.open('', '', 'width=900,height=700');
    win.document.write('<html><head><title>' + title + '</title>');
    win.document.write('<style>body{font-family:"Segoe UI",Arial,sans-serif;padding:30px;color:#000;}table{width:100%;border-collapse:collapse;margin-top:20px;font-size:13px;}th{background:#eee;text-align:left;padding:9px;border-bottom:2px solid #000;}td{padding:9px;border-bottom:1px solid #ccc;}.burs-badge{padding:2px 6px;border:1px solid #000;border-radius:4px;font-weight:bold;}.no-print{display:none!important;}h3{border-bottom:2px solid #000;padding-bottom:10px;text-transform:uppercase;}a{text-decoration:none;color:#000;}</style></head><body>');
    win.document.write('<h3>' + title + '</h3><div style="margin-bottom:16px;font-size:12px;color:#555;">Oluşturulma: ' + new Date().toLocaleString('tr-TR') + '</div>');
    win.document.write(content);
    win.document.write('</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function () { win.print(); }, 400);
}
</script>
