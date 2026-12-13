<?php $base = defined('APP_BASE') ? APP_BASE : ''; ?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div class="burs-card">
        <div class="burs-card-body">
            <form method="GET" action="<?= $base ?>/panel/bursluluk/ara" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
                <div class="burs-fg" style="min-width:170px">
                    <label>Sınıf Seç</label>
                    <select name="sinif" onchange="this.form.submit()">
                        <option value="">Tümü</option>
                        <?php foreach ($sinifler as $sf): ?>
                            <option value="<?= htmlspecialchars($sf) ?>" <?= $sinif === $sf ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sf) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="burs-fg" style="flex:1;min-width:220px">
                    <label>Öğrenci Adı ile Ara</label>
                    <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="İsim veya soyisim yazın...">
                </div>
                <button type="submit" class="burs-btn burs-btn-dark" style="padding:10px 22px">Ara</button>
            </form>
        </div>
    </div>

    <?php if (!empty($students)): ?>
    <div class="burs-card">
        <div class="burs-card-head">
            <h3>Sonuçlar (<?= count($students) ?>)</h3>
        </div>
        <div class="burs-tbl-wrap">
            <table class="burs-table bt-responsive-table">
                <thead>
                    <tr>
                        <th>Sıra</th>
                        <th>Ad Soyad</th>
                        <th>Sınıf</th>
                        <th>Net</th>
                        <th>Burs</th>
                        <th>Durum</th>
                        <th style="width:90px">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($students as $st): ?>
                    <tr>
                        <td data-label="Sıra"><strong>#<?= (int) $st['sira'] ?></strong></td>
                        <td data-label="Ad Soyad"><strong><?= htmlspecialchars($st['ad_soyad']) ?></strong></td>
                        <td data-label="Sınıf"><span class="burs-badge b-blue"><?= htmlspecialchars($st['sinif']) ?></span></td>
                        <td data-label="Net"><strong style="color:var(--b-dark-text)"><?= $st['toplam_net'] ?></strong></td>
                        <td data-label="Burs">
                            <?php if ((float) $st['burs_orani'] > 0): ?>
                                <span class="burs-badge b-green">%<?= (int) $st['burs_orani'] ?></span>
                            <?php else: ?>
                                <span style="color:#cbd5e1">-</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Durum">
                            <?php if (!empty($st['kayit_durumu']) && (int) $st['kayit_durumu'] === 1): ?>
                                <span class="burs-badge b-reg">&#9989; KAYDOLDU</span>
                            <?php elseif (!empty($st['goruldu'])): ?>
                                <span class="burs-badge b-orange">&#128172; Görüşüldü</span>
                            <?php else: ?>
                                <span class="burs-badge b-gray">Bekliyor</span>
                            <?php endif; ?>
                        </td>
                        <td class="td-actions" data-label="İşlem">
                            <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= (int) $st['id'] ?>" class="burs-btn burs-btn-dark burs-btn-sm">Detay</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php elseif ($sinif !== '' || $q !== ''): ?>
    <div class="burs-card">
        <div style="text-align:center;padding:40px;color:#94a3b8">
            <div style="font-size:36px;margin-bottom:8px">&#128269;</div>
            <p>Aradığınız kriterlere uygun öğrenci bulunamadı.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="burs-card">
        <div style="text-align:center;padding:40px;color:#64748b">
            <div style="font-size:36px;margin-bottom:8px">&#128070;</div>
            <p>Arama yapmak için yukarıdan sınıf seçin veya öğrenci adı yazın.</p>
        </div>
    </div>
    <?php endif; ?>
</div>
