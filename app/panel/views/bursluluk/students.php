<?php
$base  = defined('APP_BASE') ? APP_BASE : '';
$money = [BurslulukController::class, 'money'];
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <!-- Filtre -->
    <div class="burs-card">
        <div class="burs-card-body">
            <form method="GET" action="<?= $base ?>/panel/bursluluk/ogrenciler" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
                <div class="burs-fg" style="min-width:170px">
                    <label>Sınıf</label>
                    <select name="sinif" onchange="this.form.submit()">
                        <option value="">Tüm Sınıflar</option>
                        <?php foreach ($sinifler as $sf): ?>
                            <option value="<?= htmlspecialchars($sf) ?>" <?= $sinif === $sf ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sf) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="burs-fg" style="flex:1;min-width:200px">
                    <label>Öğrenci Ara</label>
                    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Ad soyad...">
                </div>
                <button type="submit" class="burs-btn burs-btn-dark">Filtrele</button>
            </form>
        </div>
    </div>

    <!-- Toplu Fiyat -->
    <div class="burs-card">
        <div class="burs-card-head" onclick="var el=document.getElementById('bursBulkBox');el.style.display=el.style.display==='none'?'block':'none'" style="cursor:pointer">
            <h3>Seçili Öğrencilere Toplu Fiyat Ata</h3>
            <span style="color:#64748b">&#9660;</span>
        </div>
        <div id="bursBulkBox" style="display:none;padding:18px">
            <form method="POST" action="<?= $base ?>/panel/bursluluk/ogrenciler/toplu-fiyat" id="bursBulkForm">
                <?= CSRF::field() ?>
                <input type="hidden" name="sinif" value="<?= htmlspecialchars($sinif) ?>">
                <div id="bursSelIds"></div>
                <div class="burs-form-grid" style="margin-bottom:12px">
                    <div class="burs-fg"><label>KIŞ Ücreti (TL)</label><input type="number" name="kis_ucreti" placeholder="60000" step="1000" id="bp_kis" oninput="bursBulkCalc()"></div>
                    <div class="burs-fg"><label>BURS % Oranı</label><input type="number" name="burs_orani" placeholder="50" min="0" max="100" id="bp_burs" oninput="bursBulkCalc()"></div>
                    <div class="burs-fg"><label>YAZ Ücreti (TL)</label><input type="number" name="yaz_ucreti" placeholder="30000" step="1000" id="bp_yaz" oninput="bursBulkCalc()"></div>
                    <div class="burs-fg"><label>YAYIN Ücreti (TL)</label><input type="number" name="yayin_ucreti" placeholder="20000" step="1000" id="bp_yayin" oninput="bursBulkCalc()"></div>
                </div>
                <div style="background:var(--b-gray);padding:12px;border-radius:9px;font-size:13px;margin-bottom:12px" id="bursBulkCalcOut">
                    Ücretleri girin, önizleme burada görünür.
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button type="submit" class="burs-btn burs-btn-blue" onclick="return bursFillIds()">Seçili Öğrencilere Uygula</button>
                    <button type="button" class="burs-btn burs-btn-outline" onclick="bursSelectAll()">Tümünü Seç</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Öğrenci Tablosu -->
    <div class="burs-card">
        <div class="burs-card-head">
            <h3>Öğrenciler <small style="font-weight:500;color:#64748b">(<?= count($students) ?> kayıt)</small></h3>
            <a href="<?= $base ?>/panel/bursluluk/excel-yukle" class="burs-btn burs-btn-dark burs-btn-sm">&#128228; Excel Yükle</a>
        </div>
        <div class="burs-tbl-wrap">
            <table class="burs-table bt-responsive-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="bursChkAll" onclick="bursToggleAll(this)"></th>
                        <th>Sıra</th>
                        <th>Ad Soyad</th>
                        <th>Sınıf</th>
                        <th>Top. Net</th>
                        <th>KIŞ</th>
                        <th>BURS%</th>
                        <th>KIŞ-Burs</th>
                        <th>YAZ</th>
                        <th>YAYIN</th>
                        <th>KIŞ+YAYIN</th>
                        <th>GENEL TOP.</th>
                        <th>Durum</th>
                        <th>İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($students as $st): ?>
                    <tr>
                        <td data-label="Seç"><input type="checkbox" class="burs-rc" value="<?= (int) $st['id'] ?>"></td>
                        <td data-label="Sıra"><?= (int) $st['sira'] ?></td>
                        <td data-label="Ad Soyad"><strong><?= htmlspecialchars($st['ad_soyad']) ?></strong></td>
                        <td data-label="Sınıf"><span class="burs-badge b-blue"><?= htmlspecialchars($st['sinif']) ?></span></td>
                        <td data-label="Top. Net"><?= $st['toplam_net'] ?></td>
                        <td data-label="KIŞ"><?= $money($st['kis_ucreti']) ?></td>
                        <td data-label="BURS%"><span class="burs-badge b-green">%<?= (int) $st['burs_orani'] ?></span></td>
                        <td data-label="KIŞ-Burs"><strong><?= $money($st['ucret_kis']) ?></strong></td>
                        <td data-label="YAZ"><?= $money($st['yaz_ucreti']) ?></td>
                        <td data-label="YAYIN"><?= $money($st['yayin_ucreti']) ?></td>
                        <td data-label="KIŞ+YAYIN"><?= $money($st['ucret_yaz_haric']) ?></td>
                        <td data-label="GENEL TOP."><strong style="color:var(--b-green)"><?= $money($st['ucret_hepsi']) ?></strong></td>
                        <td data-label="Durum">
                            <?php if (!empty($st['kayit_durumu']) && (int) $st['kayit_durumu'] === 1): ?>
                                <span class="burs-badge b-reg">Kayıtlı</span>
                            <?php elseif (!empty($st['goruldu'])): ?>
                                <span class="burs-badge b-green">Görüşüldü</span>
                            <?php else: ?>
                                <span class="burs-badge b-gray">Bekliyor</span>
                            <?php endif; ?>
                        </td>
                        <td class="td-actions" data-label="İşlem">
                            <div style="display:flex;gap:5px;flex-wrap:wrap">
                            <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $st['id'] ?>" class="burs-btn burs-btn-blue burs-btn-sm" title="Görüşme / CRM">Detay</a>
                            <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $st['id'] ?>/duzenle" class="burs-btn burs-btn-outline burs-btn-sm" title="Admin Düzenle">&#9998;</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($students)): ?>
                    <tr><td colspan="14" class="td-empty" style="text-align:center;padding:32px;color:#94a3b8">Öğrenci bulunamadı.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function bursToggleAll(cb) {
    document.querySelectorAll('.burs-rc').forEach(function (c) { c.checked = cb.checked; });
}
function bursSelectAll() {
    document.querySelectorAll('.burs-rc').forEach(function (c) { c.checked = true; });
    var ca = document.getElementById('bursChkAll');
    if (ca) ca.checked = true;
}
function bursFillIds() {
    var checked = Array.prototype.slice.call(document.querySelectorAll('.burs-rc:checked'));
    if (!checked.length) {
        alert('Lütfen en az bir öğrenci seçin!');
        return false;
    }
    var d = document.getElementById('bursSelIds');
    d.innerHTML = '';
    checked.forEach(function (c) {
        var i = document.createElement('input');
        i.type = 'hidden';
        i.name = 'ids[]';
        i.value = c.value;
        d.appendChild(i);
    });
    return true;
}
function bursBulkCalc() {
    var k = parseFloat(document.getElementById('bp_kis').value) || 0;
    var b = parseFloat(document.getElementById('bp_burs').value) || 0;
    var y = parseFloat(document.getElementById('bp_yaz').value) || 0;
    var p = parseFloat(document.getElementById('bp_yayin').value) || 0;
    var uk = k - (k * b / 100);
    var uh = uk + y + p;
    var uyh = uk + p;
    var fmt = function (n) { return Math.round(n).toLocaleString('tr-TR') + ' TL'; };
    document.getElementById('bursBulkCalcOut').innerHTML =
        'KIŞ-Burs: <strong>' + fmt(uk) + '</strong> | KIŞ+YAYIN: <strong>' + fmt(uyh) + '</strong> | GENEL TOPLAM: <strong>' + fmt(uh) + '</strong>';
}
</script>
