<?php
/**
 * Bursluluk — Kurum İçi Öğrenci Ekle/Düzenle
 * Bilge Tercih'e kayıtlı öğrenciler bursluluk sınavına girmek zorundadır; online form yoğunluğu oluşmasın ve
 * boş seanslar kurum öğrencisiyle dolsun diye bu öğrencilerin seansını kurum atar (şube/sınıfa göre veya rastgele).
 */
$base         = defined('APP_BASE') ? APP_BASE : '';
$ready        = !empty($ready);
$tableReady   = !empty($tableReady);
$roomsReady   = !empty($roomsReady);
$sessions     = $sessions ?? [];
$sessionTotals = $sessionTotals ?? [];
$rows         = $rows ?? [];
$stats        = $stats ?? ['total' => 0, 'atanmis' => 0, 'atanmamis' => 0];
$filters      = $filters ?? ['q' => '', 'sinif' => '', 'sube' => '', 'durum' => '', 'seans' => ''];
$subeList     = $subeList ?? [];
$sinifOptions = $sinifOptions ?? [];
$importErrors = $importErrors ?? [];
$canDelete    = !empty($canDelete);
$canImport    = !empty($canImport);
$termName     = (string) ($burs_term_name ?? '');
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// "1. Gün — Cumartesi 14:00 (2. Seans)" → kısa 2 satır
$seansLines = static function (string $label): array {
    if (preg_match('/^(.*?)[\s—–-]*(\d{1,2}:\d{2}.*)$/u', $label, $m) && trim($m[1]) !== '') {
        return [trim($m[1]), trim($m[2])];
    }
    return [$label, ''];
};
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <div class="burs-card no-print" style="margin-bottom:18px;background:linear-gradient(135deg,#1A2B4C 0%,#2b4270 60%,#8B1538 100%);color:#fff;border:none">
        <div class="burs-card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div style="max-width:760px">
                <div style="font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#F4C430">Kurum İçi Bursluluk Atama</div>
                <h2 style="margin:4px 0 6px;font-size:22px;font-weight:900;color:#fff">Kurum İçi Öğrenci Ekle / Düzenle</h2>
                <div style="font-size:13px;opacity:.92;line-height:1.55">
                    Kuruma kayıtlı öğrenciler bursluluk sınavına girmek zorundadır. Burada eklediğiniz öğrenciler online formdan seans <strong>seçemez</strong>;
                    kendi TC'leriyle başvurmaya çalışırsa «Başvuru Sorgula» ekranına yönlendirilir ve seansları atandığında giriş kartlarını oradan alır.
                    Böylece online başvuru sonrası boş kalan seansları kendi öğrencilerinizle doldurabilirsiniz.
                    <?php if ($termName !== ''): ?>Kayıtlar <strong><?= $h($termName) ?></strong> dönemine eklenir.<?php endif; ?>
                </div>
            </div>
            <?php if ($ready): ?>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <?php foreach ([['Toplam', $stats['total'], '#fff'], ['Seansı Atanan', $stats['atanmis'], '#86efac'], ['Seans Bekleyen', $stats['atanmamis'], '#fde68a']] /*sabit: koyu bant üstünde*/ as [$lbl, $val, $col]): ?>
                    <div style="background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25);border-radius:12px;padding:8px 16px;text-align:center;min-width:92px">
                        <div style="font-size:22px;font-weight:900;color:<?= $col ?>"><?= (int) $val ?></div>
                        <div style="font-size:11px;font-weight:700;opacity:.9"><?= $h($lbl) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$tableReady): ?>
        <div class="burs-alert burs-a-err">bursluluk_applications tablosu henüz oluşturulmamış. Süper Admin → Migrasyon Merkezi → «Online Bursluluk Başvuru Sistemi» kartını çalıştırın.</div>
    <?php elseif (!$ready): ?>
        <div class="burs-alert burs-a-err">
            Bu sayfa için bir kerelik veritabanı hazırlığı gerekiyor: <strong>Süper Admin → Migrasyon Merkezi → «Bursluluk Kurum İçi Öğrenci Atama (is_internal + şube)»</strong>
            kartını çalıştırın. Çalıştırılana kadar kurum öğrencisi eklenemez ve online başvuru davranışı eskisi gibi kalır.
        </div>
    <?php else: ?>

    <?php if (!empty($importErrors)): ?>
        <div class="burs-alert burs-a-err no-print">
            <strong>Atlanan satırlar:</strong>
            <ul style="margin:6px 0 0 18px;padding:0;font-size:13px">
                <?php foreach ($importErrors as $ie): ?><li><?= $h($ie) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Seans doluluğu (online + kurum) -->
    <?php if (!empty($sessions)): ?>
    <div class="burs-card no-print" style="margin-bottom:18px">
        <div class="burs-card-head"><h3>&#128197; Seans Doluluğu <span style="font-weight:600;color:#64748b;font-size:12px">(online başvuru + kurum öğrencisi)</span></h3></div>
        <div class="burs-card-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px">
                <?php foreach ($sessions as $sn): ?>
                    <?php [$l1, $l2] = $seansLines((string) $sn); $t = $sessionTotals[$sn] ?? ['total' => 0, 'kurum' => 0]; ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 14px;border-radius:12px;border:2px solid var(--border);background:var(--surface-2)">
                        <span style="font-size:12.5px;font-weight:700;line-height:1.35">
                            <span style="display:block"><?= $h($l1) ?></span>
                            <?php if ($l2 !== ''): ?><span style="display:block;color:var(--t-blue-fg)"><?= $h($l2) ?></span><?php endif; ?>
                        </span>
                        <span style="text-align:right;flex-shrink:0">
                            <span style="display:inline-block;background:#1A2B4C;color:#fff;padding:3px 10px;border-radius:999px;font-size:13px;font-weight:900"><?= (int) $t['total'] ?></span>
                            <span style="display:block;font-size:10.5px;color:#64748b;margin-top:2px">kurum: <?= (int) $t['kurum'] ?></span>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="no-print" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%, 340px),1fr));gap:18px;margin-bottom:18px;align-items:start">
        <!-- Tek tek ekle -->
        <div class="burs-card">
            <div class="burs-card-head"><h3>&#10133; Öğrenci Ekle (Tek Tek)</h3></div>
            <div class="burs-card-body">
                <form method="POST" action="<?= $base ?>/panel/bursluluk/kurum-ogrencileri/ekle">
                    <?= CSRF::field() ?>
                    <div class="burs-form-grid" style="margin-bottom:12px">
                        <div class="burs-fg"><label>Ad Soyad *</label><input type="text" name="ad_soyad" required minlength="3" maxlength="150"></div>
                        <div class="burs-fg"><label>TC Kimlik No *</label><input type="text" name="tc_no" required inputmode="numeric" maxlength="11" pattern="\d{11}"></div>
                        <div class="burs-fg">
                            <label>Sınıf *</label>
                            <select name="sinif" required>
                                <option value="">-- Seçin --</option>
                                <?php foreach ($sinifOptions as $k => $lbl): ?><option value="<?= $h($k) ?>"><?= $h($lbl) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="burs-fg"><label>Şube (örn. 11SAY1)</label><input type="text" name="sube" maxlength="80" list="subeDatalist"></div>
                        <div class="burs-fg"><label>Okul</label><input type="text" name="okul_adi" maxlength="150" placeholder="Boşsa: Bilge Tercih Eğitim Kurumu" data-okul-sec autocomplete="off"></div>
                        <div class="burs-fg"><label>Öğrenci Cep Tel</label><input type="tel" name="ogrenci_telefon" maxlength="18" placeholder="5XX XXX XX XX"></div>
                        <div class="burs-fg"><label>Veli Ad Soyad</label><input type="text" name="veli_ad_soyad" maxlength="150"></div>
                        <div class="burs-fg"><label>Veli Cep Tel</label><input type="tel" name="veli_telefon" maxlength="18" placeholder="5XX XXX XX XX"></div>
                    </div>
                    <p style="font-size:12px;color:#64748b;margin:0 0 12px">En az bir telefon (öğrenci veya veli) zorunludur; öğrenci giriş kartını bu telefonla doğrular. Seans daha sonra atanır.</p>
                    <button type="submit" class="burs-btn burs-btn-dark">Kurum Öğrencisi Olarak Ekle</button>
                </form>
            </div>
        </div>

        <!-- Excel ile toplu yükle -->
        <div class="burs-card">
            <div class="burs-card-head"><h3>&#128228; Excel ile Toplu Yükle</h3></div>
            <div class="burs-card-body">
                <?php if ($canImport): ?>
                <p style="font-size:13px;color:var(--t-blue-fg);line-height:1.6;margin:0 0 12px">
                    Sütunlar: <strong>Ad Soyad, TC Kimlik No, Sınıf, Şube, Okul, Öğrenci Telefon, Veli Ad Soyad, Veli Telefon</strong>.
                    Sınıf için <em>8, 9, 10, 11 Sayısal, 11 TM</em> yazabilirsiniz (12. sınıflar bursluluğa girmez). Aynı TC varsa kayıt <strong>güncellenir</strong>;
                    online başvurusu olan öğrenci kurum öğrencisi olarak işaretlenir (seansı korunur). Seans bu dosyadan atanmaz.
                </p>
                <form method="POST" action="<?= $base ?>/panel/bursluluk/kurum-ogrencileri/excel-yukle" enctype="multipart/form-data">
                    <?= CSRF::field() ?>
                    <div class="burs-fg" style="margin-bottom:12px">
                        <label>Excel Dosyası (.xlsx)</label>
                        <input type="file" name="excel" accept=".xlsx" required>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button type="submit" class="burs-btn burs-btn-dark">&#128228; Yükle</button>
                        <a href="<?= $base ?>/panel/bursluluk/kurum-ogrencileri/sablon" class="burs-btn burs-btn-blue burs-btn-sm" style="align-self:center">&#128229; Excel Şablonunu İndir</a>
                    </div>
                </form>
                <?php else: ?>
                    <p style="font-size:13px;color:#64748b;margin:0">Toplu içe aktarma yetkiniz bulunmuyor.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Seans atama -->
    <form id="assignForm" method="POST" action="<?= $base ?>/panel/bursluluk/kurum-ogrencileri/seans-ata" class="burs-card no-print" style="margin-bottom:18px"
          onsubmit="return btbInternalConfirm(this)">
        <?= CSRF::field() ?>
        <div class="burs-card-head"><h3>&#127919; Seans Ata</h3><span id="selCount" style="font-size:12px;color:#64748b;font-weight:700">0 öğrenci seçili</span></div>
        <div class="burs-card-body">
            <?php if (empty($sessions)): ?>
                <div class="burs-alert burs-a-info" style="margin:0">Önce «Online Başvurular» sayfasındaki ayarlardan sınav gün/seanslarını tanımlayın.</div>
            <?php else: ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%, 300px),1fr));gap:18px">
                <div>
                    <div style="font-size:12px;font-weight:800;color:var(--t-blue-fg);text-transform:uppercase;margin-bottom:6px">1) Kimlere?</div>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px;margin-bottom:8px"><input type="radio" name="scope" value="selected" checked> Tabloda işaretlediğim öğrenciler</label>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px;margin-bottom:8px"><input type="radio" name="scope" value="filter"> Şu şube / sınıftaki tüm öğrenciler:</label>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-left:24px">
                        <select name="f_sube" style="padding:6px 8px;border:1px solid var(--border);border-radius:8px">
                            <option value="">Tüm şubeler</option>
                            <?php foreach ($subeList as $sb): ?><option value="<?= $h($sb) ?>"><?= $h($sb) ?></option><?php endforeach; ?>
                        </select>
                        <select name="f_sinif" style="padding:6px 8px;border:1px solid var(--border);border-radius:8px">
                            <option value="">Tüm sınıflar</option>
                            <?php foreach ($sinifOptions as $k => $lbl): ?><option value="<?= $h($k) ?>"><?= $h($lbl) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px;margin-top:12px"><input type="checkbox" name="only_empty" value="1" checked> Yalnızca seansı henüz atanmamış olanlara uygula</label>
                </div>
                <div>
                    <div style="font-size:12px;font-weight:800;color:var(--t-blue-fg);text-transform:uppercase;margin-bottom:6px">2) Nasıl?</div>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px;margin-bottom:6px"><input type="radio" name="mode" value="single" checked> Tek bir seans ata:</label>
                    <select name="seans" style="margin:0 0 12px 24px;padding:6px 8px;border:1px solid var(--border);border-radius:8px;max-width:92%">
                        <?php foreach ($sessions as $sn): ?><option value="<?= $h($sn) ?>"><?= $h($sn) ?></option><?php endforeach; ?>
                    </select>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px;margin-bottom:6px"><input type="radio" name="mode" value="random"> Rastgele &amp; dengeli dağıt (en boş seansa öncelik):</label>
                    <div style="margin-left:24px;display:grid;gap:4px;margin-bottom:12px">
                        <?php foreach ($sessions as $sn): ?>
                            <label style="display:flex;gap:8px;align-items:center;font-size:12.5px"><input type="checkbox" name="seanslar[]" value="<?= $h($sn) ?>" checked> <?= $h($sn) ?></label>
                        <?php endforeach; ?>
                    </div>
                    <label style="display:flex;gap:8px;align-items:center;font-size:13px"><input type="radio" name="mode" value="clear"> Seans atamasını kaldır</label>
                </div>
            </div>
            <?php if ($roomsReady): ?>
                <p style="font-size:12px;color:var(--t-amber-fg);margin:12px 0 0">Seansı değişen öğrencinin salon/sıra ataması sıfırlanır; salonları seans atamasından sonra yeniden dağıtın.</p>
            <?php endif; ?>
            <div style="margin-top:14px"><button type="submit" class="burs-btn burs-btn-orange">Seansı Uygula</button></div>
            <?php endif; ?>
        </div>
    </form>

    <!-- Filtre -->
    <div class="burs-card no-print" style="margin-bottom:18px">
        <div class="burs-card-body">
            <form method="GET" action="<?= $base ?>/panel/bursluluk/kurum-ogrencileri" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;align-items:end">
                <div class="burs-fg" style="margin:0"><label>Arama</label><input type="text" name="q" placeholder="Ad, TC, veli, tel, no..." value="<?= $h($filters['q']) ?>"></div>
                <div class="burs-fg" style="margin:0"><label>Sınıf</label>
                    <select name="sinif"><option value="">Tümü</option>
                        <?php foreach ($sinifOptions as $k => $lbl): ?><option value="<?= $h($k) ?>" <?= $filters['sinif'] === $k ? 'selected' : '' ?>><?= $h($lbl) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="burs-fg" style="margin:0"><label>Şube</label>
                    <select name="sube"><option value="">Tümü</option>
                        <?php foreach ($subeList as $sb): ?><option value="<?= $h($sb) ?>" <?= $filters['sube'] === $sb ? 'selected' : '' ?>><?= $h($sb) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="burs-fg" style="margin:0"><label>Seans Durumu</label>
                    <select name="durum">
                        <option value="">Tümü</option>
                        <option value="atanmis" <?= $filters['durum'] === 'atanmis' ? 'selected' : '' ?>>Seansı atanmış</option>
                        <option value="atanmamis" <?= $filters['durum'] === 'atanmamis' ? 'selected' : '' ?>>Seansı atanmamış</option>
                    </select></div>
                <div class="burs-fg" style="margin:0"><label>Seans</label>
                    <select name="seans"><option value="">Tümü</option>
                        <?php foreach ($sessions as $sn): ?><option value="<?= $h($sn) ?>" <?= $filters['seans'] === $sn ? 'selected' : '' ?>><?= $h($sn) ?></option><?php endforeach; ?>
                    </select></div>
                <div style="display:flex;gap:6px">
                    <button type="submit" class="burs-btn burs-btn-blue burs-btn-sm" style="flex:1">Filtrele</button>
                    <a href="<?= $base ?>/panel/bursluluk/kurum-ogrencileri" class="burs-btn burs-btn-outline burs-btn-sm">Temizle</a>
                </div>
            </form>
        </div>
    </div>

    <datalist id="subeDatalist"><?php foreach ($subeList as $sb): ?><option value="<?= $h($sb) ?>"><?php endforeach; ?></datalist>

    <!-- Liste -->
    <div class="burs-card">
        <div class="burs-card-head">
            <h3>Kurum Öğrencileri (<?= count($rows) ?> kayıt)</h3>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center" class="no-print">
                <button type="button" class="burs-btn burs-btn-sm burs-btn-green" onclick="btbInternalSyncOpen()">
                    &#128260; Kurum Öğrencileriyle Eşitle
                </button>
                <?php if (!empty($rows)): ?>
                <button type="button" class="burs-btn burs-btn-sm burs-btn-outline"
                        onclick="bursPrintTable('internalTable', {title:'Kurum İçi Öğrenci Bursluluk Listesi', meta:[['Dönem', <?= json_encode($termName, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>], ['Sınıf', <?= json_encode($filters['sinif'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>], ['Şube', <?= json_encode($filters['sube'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>]]})">
                    &#128424; Yazdır
                </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="burs-card-body" style="padding:0">
            <?php if ($limited): ?>
                <div class="burs-alert burs-a-info no-print" style="margin:12px">İlk 1000 kayıt gösteriliyor; listeyi filtreyle daraltın.</div>
            <?php endif; ?>
            <?php if (empty($rows)): ?>
                <div style="padding:36px 20px;text-align:center;color:#64748b">Henüz kurum öğrencisi eklenmemiş veya filtreye uyan kayıt yok.</div>
            <?php else: ?>
            <div class="burs-tbl-wrap">
                <table id="internalTable" class="burs-table bt-responsive-table">
                    <thead>
                        <tr>
                            <th class="no-print" style="width:34px"><input type="checkbox" id="chkAll" title="Tümünü seç"></th>
                            <th>Öğrenci</th>
                            <th>TC Kimlik No</th>
                            <th>Sınıf</th>
                            <th>Şube</th>
                            <th>Öğrenci Tel</th>
                            <th>Veli</th>
                            <th>Veli Tel</th>
                            <th>Sınav Günü &amp; Seansı</th>
                            <th>Durum</th>
                            <th class="no-print">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $rid  = (int) $r['id'];
                            $cur  = (string) ($r['seans'] ?? '');
                            $tcShown = tc_display((string) $r['tc_no']);
                            $json = json_encode([
                                'id' => $rid, 'ad_soyad' => (string) $r['ad_soyad'], 'tc_no' => $tcShown, 'sinif' => (string) $r['sinif'],
                                'sube' => (string) ($r['sube'] ?? ''), 'okul_adi' => (string) $r['okul_adi'],
                                'ogrenci_telefon' => (string) $r['ogrenci_telefon'], 'veli_ad_soyad' => (string) $r['veli_ad_soyad'], 'veli_telefon' => (string) $r['veli_telefon'],
                            ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
                            ?>
                            <tr>
                                <td class="no-print" data-label="Seç"><input type="checkbox" class="rowChk" name="ids[]" value="<?= $rid ?>" form="assignForm"></td>
                                <td data-label="Öğrenci">
                                    <strong><?= $h($r['ad_soyad']) ?></strong>
                                    <div style="font-size:11px;color:#64748b"><?= $h($r['application_no']) ?></div>
                                </td>
                                <td data-label="TC"><?= $h($tcShown) ?></td>
                                <td data-label="Sınıf"><?= $h($r['sinif']) ?></td>
                                <td data-label="Şube"><?= $h($r['sube'] ?? '') ?></td>
                                <td data-label="Öğrenci Tel"><?= $h(Phone::display($r['ogrenci_telefon'])) ?></td>
                                <td data-label="Veli"><?= $h($r['veli_ad_soyad']) ?></td>
                                <td data-label="Veli Tel"><?= $h(Phone::display($r['veli_telefon'])) ?></td>
                                <td data-label="Seans" data-print="<?= $h($cur !== '' ? $cur : 'Atanmadı') ?>">
                                    <?php if ($cur !== ''): ?>
                                        <span style="font-size:12px;font-weight:700;color:var(--brand-burgundy-text)"><?= $h($cur) ?></span>
                                    <?php else: ?>
                                        <span style="font-size:11.5px;font-weight:700;background:var(--t-amber-bg);color:#b45309;padding:3px 9px;border-radius:999px">Atanmadı</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Durum">
                                    <?php
                                        $stCode = (string) ($r['status'] ?? 'yeni');
                                        [$stLbl, $stFg, $stBg] = match ($stCode) {
                                            'sinava_girdi' => ['Sınava Girdi', 'var(--t-blue-fg)', 'var(--t-blue-bg)'],
                                            'onaylandi'    => ['Onaylandı', 'var(--t-green-fg)', 'var(--t-green-bg)'],
                                            'iptal'        => ['İptal', 'var(--t-red-fg)', 'var(--t-red-bg)'],
                                            default        => ['Aktif', 'var(--t-amber-fg)', 'var(--t-amber-bg)'],
                                        };
                                    ?>
                                    <span style="display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:800;white-space:nowrap;background:<?= $stBg ?>;color:<?= $stFg ?>"><?= $h($stLbl) ?></span>
                                </td>
                                <td class="no-print" data-label="İşlem" style="white-space:nowrap">
                                    <button type="button" class="burs-btn burs-btn-sm burs-btn-blue" data-student="<?= $h($json) ?>" onclick="btbInternalEdit(this)">Düzenle</button>
                                    <?php if ($canDelete && $stCode !== 'sinava_girdi'): ?>
                                    <form method="POST" action="<?= $base ?>/panel/bursluluk/kurum-ogrencileri/<?= $rid ?>/sil" style="display:inline"
                                          onsubmit="return confirm('<?= $h(addslashes((string) $r['ad_soyad'])) ?> kurum öğrenci kaydını Çöp Kutusu\'na taşımak istiyor musunuz?');">
                                        <?= CSRF::field() ?>
                                        <button type="submit" class="burs-btn burs-btn-sm burs-btn-red">Sil</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Düzenle penceresi -->
    <div id="internalEditModal" class="burs-modal-overlay no-print" onclick="if(event.target===this)btbInternalClose()">
        <div class="burs-modal-box" style="max-width:560px">
            <h3 style="margin:0 0 14px">Kurum Öğrencisini Düzenle</h3>
            <form id="internalEditForm" method="POST" action="">
                <?= CSRF::field() ?>
                <div class="burs-form-grid" style="margin-bottom:14px">
                    <div class="burs-fg"><label>Ad Soyad *</label><input type="text" name="ad_soyad" id="ie_ad" required minlength="3" maxlength="150"></div>
                    <div class="burs-fg"><label>TC Kimlik No *</label><input type="text" name="tc_no" id="ie_tc" required maxlength="11" pattern="\d{11}"></div>
                    <div class="burs-fg"><label>Sınıf *</label>
                        <select name="sinif" id="ie_sinif" required>
                            <?php foreach ($sinifOptions as $k => $lbl): ?><option value="<?= $h($k) ?>"><?= $h($lbl) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="burs-fg"><label>Şube</label><input type="text" name="sube" id="ie_sube" maxlength="80" list="subeDatalist"></div>
                    <div class="burs-fg"><label>Okul</label><input type="text" name="okul_adi" id="ie_okul" maxlength="150" data-okul-sec autocomplete="off"></div>
                    <div class="burs-fg"><label>Öğrenci Cep Tel</label><input type="tel" name="ogrenci_telefon" id="ie_otel" maxlength="18"></div>
                    <div class="burs-fg"><label>Veli Ad Soyad</label><input type="text" name="veli_ad_soyad" id="ie_vad" maxlength="150"></div>
                    <div class="burs-fg"><label>Veli Cep Tel</label><input type="tel" name="veli_telefon" id="ie_vtel" maxlength="18"></div>
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end">
                    <button type="button" class="burs-btn burs-btn-outline" onclick="btbInternalClose()">Vazgeç</button>
                    <button type="submit" class="burs-btn burs-btn-dark">Kaydet</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Kurum öğrencileriyle eşitleme önizleme penceresi -->
    <div id="internalSyncModal" class="burs-modal-overlay no-print" onclick="if(event.target===this)btbInternalSyncClose()">
        <div class="burs-modal-box burs-sync-modal" role="dialog" aria-modal="true" aria-labelledby="syncModalTitle">
            <div class="burs-sync-head">
                <h3 id="syncModalTitle">&#128260; Kurum Öğrencileriyle Eşitle — Önizleme</h3>
                <button type="button" class="burs-btn burs-btn-sm burs-btn-outline" onclick="btbInternalSyncClose()" aria-label="Kapat">&times;</button>
            </div>
            <div id="syncModalBody" class="burs-sync-body">
                <div class="burs-sync-empty">Sistemdeki aktif kurum öğrencileri kontrol ediliyor...</div>
            </div>
            <div class="burs-sync-foot">
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button type="button" class="burs-btn burs-btn-sm burs-btn-outline" onclick="btbInternalSyncLoad()">&#128260; Yenile</button>
                    <button type="button" class="burs-btn burs-btn-sm burs-btn-outline" onclick="btbInternalSyncClose()">Vazgeç</button>
                </div>
                <form id="internalSyncForm" method="POST" action="<?= $base ?>/panel/bursluluk/kurum-ogrencileri/esitle" style="margin:0">
                    <?= CSRF::field() ?>
                    <button type="submit" id="syncApplyBtn" class="burs-btn burs-btn-green" disabled>Eşitlemeyi Uygula</button>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var base = <?= json_encode($base, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        function esc(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }
        function boxes() { return Array.prototype.slice.call(document.querySelectorAll('.rowChk')); }
        function refresh() {
            var n = boxes().filter(function (b) { return b.checked; }).length;
            var el = document.getElementById('selCount');
            if (el) el.textContent = n + ' öğrenci seçili';
        }
        var all = document.getElementById('chkAll');
        if (all) all.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = all.checked; }); refresh(); });
        document.addEventListener('change', function (e) { if (e.target && e.target.classList && e.target.classList.contains('rowChk')) refresh(); });

        window.btbInternalConfirm = function (f) {
            var scope = f.querySelector('input[name=scope]:checked').value;
            var mode = f.querySelector('input[name=mode]:checked').value;
            if (scope === 'selected' && boxes().filter(function (b) { return b.checked; }).length === 0) {
                alert('Önce tabloda en az bir öğrenci işaretleyin ya da «şube / sınıftaki tüm öğrenciler» seçeneğini kullanın.');
                return false;
            }
            if (mode === 'random' && f.querySelectorAll('input[name="seanslar[]"]:checked').length === 0) {
                alert('Rastgele dağıtım için en az bir seans işaretleyin.');
                return false;
            }
            var what = scope === 'filter'
                ? (f.f_sube.value || f.f_sinif.value ? (f.f_sube.value + ' ' + f.f_sinif.value).trim() + ' kapsamındaki öğrencilere' : 'TÜM kurum öğrencilerine')
                : 'işaretli öğrencilere';
            var how = mode === 'clear' ? 'seans ataması KALDIRILACAK' : (mode === 'random' ? 'seçili seanslara rastgele dağıtılacak' : 'seçili seans atanacak');
            return confirm(what + ' ' + how + '. Onaylıyor musunuz?');
        };

        window.btbInternalEdit = function (btn) {
            var s = JSON.parse(btn.getAttribute('data-student'));
            document.getElementById('internalEditForm').action = base + '/panel/bursluluk/kurum-ogrencileri/' + s.id + '/guncelle';
            document.getElementById('ie_ad').value = s.ad_soyad;
            document.getElementById('ie_tc').value = s.tc_no;
            document.getElementById('ie_sinif').value = s.sinif;
            document.getElementById('ie_sube').value = s.sube;
            document.getElementById('ie_okul').value = s.okul_adi;
            document.getElementById('ie_otel').value = window.btPhone ? window.btPhone.format(s.ogrenci_telefon || '') : (s.ogrenci_telefon || '');
            document.getElementById('ie_vad').value = s.veli_ad_soyad;
            document.getElementById('ie_vtel').value = window.btPhone ? window.btPhone.format(s.veli_telefon || '') : (s.veli_telefon || '');
            document.getElementById('internalEditModal').classList.add('open');
        };
        window.btbInternalClose = function () { document.getElementById('internalEditModal').classList.remove('open'); };

        // Kurum öğrencileriyle eşitleme önizlemesi
        var syncData = null;
        var syncActiveTab = 'add';

        function renderSyncTab(tabKey) {
            syncActiveTab = tabKey;
            var wrap = document.getElementById('syncTabContent');
            if (!wrap || !syncData) return;
            var tabs = document.querySelectorAll('.burs-sync-tab');
            for (var i = 0; i < tabs.length; i++) {
                tabs[i].classList.toggle('active', tabs[i].getAttribute('data-sync-tab') === tabKey);
            }
            var list = syncData[tabKey] || [];
            var total = (syncData.counts && syncData.counts[tabKey]) || list.length;
            var lim = syncData.limit || 300;
            var note = total > list.length
                ? '<div class="burs-alert burs-a-info" style="margin-bottom:10px">İlk ' + esc(lim) + ' kayıt gösteriliyor; onayladığınızda ' + esc(total) + ' kaydın tamamı işlenir.</div>'
                : '';

            if (!list.length) {
                wrap.innerHTML = '<div class="burs-sync-empty">Bu bölümde kayıt yok.</div>';
                return;
            }

            var html = note + '<div class="burs-tbl-wrap"><table class="burs-table"><thead><tr>';
            if (tabKey === 'add') {
                html += '<th>Öğrenci</th><th>TC Kimlik No</th><th>Sınıf</th><th>Şube</th><th>Öğrenci Tel</th><th>Veli / Tel</th></tr></thead><tbody>';
                list.forEach(function (r) {
                    var veli = [r.veli_ad_soyad || '', r.veli_telefon || ''].filter(Boolean).join(' · ');
                    html += '<tr><td><strong>' + esc(r.ad_soyad) + '</strong></td><td>' + esc(r.tc_no) + '</td><td>' + esc(r.sinif) + '</td><td>' + esc(r.sube || '—') + '</td><td>' + esc(r.ogrenci_telefon || '—') + '</td><td>' + esc(veli || '—') + '</td></tr>';
                });
            } else if (tabKey === 'update') {
                html += '<th>Öğrenci</th><th>TC Kimlik No</th><th>Sınıf / Şube</th><th>Değişecek Alanlar</th></tr></thead><tbody>';
                list.forEach(function (r) {
                    var pills = (r.changes || []).map(function (c) { return '<span class="burs-sync-chg">' + esc(c) + '</span>'; }).join('');
                    html += '<tr><td><strong>' + esc(r.ad_soyad) + '</strong></td><td>' + esc(r.tc_no) + '</td><td>' + esc(r.sinif) + (r.sube ? ' · ' + esc(r.sube) : '') + '</td><td>' + pills + '</td></tr>';
                });
            } else if (tabKey === 'convert') {
                html += '<th>Öğrenci</th><th>TC Kimlik No</th><th>Sınıf / Şube</th><th>Mevcut Seans (Korunur)</th><th>Güncelleme</th></tr></thead><tbody>';
                list.forEach(function (r) {
                    var pills = (r.changes || []).map(function (c) { return '<span class="burs-sync-chg">' + esc(c) + '</span>'; }).join('');
                    html += '<tr><td><strong>' + esc(r.ad_soyad) + '</strong></td><td>' + esc(r.tc_no) + '</td><td>' + esc(r.sinif) + (r.sube ? ' · ' + esc(r.sube) : '') + '</td><td>' + esc(r.seans || 'Atanmadı') + '</td><td>' + (pills || 'Kurum öğrencisi işareti') + '</td></tr>';
                });
            } else {
                html += '<th>Öğrenci</th><th>TC Kimlik No</th><th>Şube</th><th>Atlanma Nedeni</th></tr></thead><tbody>';
                list.forEach(function (r) {
                    html += '<tr><td><strong>' + esc(r.ad_soyad || '—') + '</strong></td><td>' + esc(r.tc_no || '—') + '</td><td>' + esc(r.sube || '—') + '</td><td>' + esc(r.reason) + '</td></tr>';
                });
            }
            html += '</tbody></table></div>';
            wrap.innerHTML = html;
        }

        window.btbInternalSyncTab = renderSyncTab;

        window.btbInternalSyncLoad = function () {
            var body = document.getElementById('syncModalBody');
            var btn = document.getElementById('syncApplyBtn');
            if (body) body.innerHTML = '<div class="burs-sync-empty">Sistemdeki aktif kurum öğrencileri kontrol ediliyor...</div>';
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Eşitlemeyi Uygula';
            }

            fetch(base + '/panel/bursluluk/kurum-ogrencileri/esitle-onizle', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(function (resp) {
                    return resp.json().catch(function () {
                        return { success: false, error: resp.status === 423 ? 'Oturum kilitli; önce PIN kilidini açın.' : 'Sunucudan geçerli yanıt alınamadı (' + resp.status + ').' };
                    });
                })
                .then(function (data) {
                    if (!data || !data.success) {
                        body.innerHTML = '<div class="burs-alert burs-a-err">' + esc((data && data.error) || 'Önizleme yüklenemedi.') + '</div>';
                        return;
                    }
                    syncData = data;
                    var c = data.counts || {};
                    var toApply = (c.add || 0) + (c.convert || 0) + (c.update || 0);

                    var termInfo = data.term_name ? '<strong>' + esc(data.term_name) + '</strong> dönemindeki ' : '';
                    var html = '<p class="burs-sync-note">'
                        + termInfo + '<strong>' + esc(c.total_system || 0) + '</strong> aktif kurum öğrencisi incelendi. '
                        + 'Mevcut seanslar korunur, listeden hiçbir kayıt silinmez. 12. sınıflar ve mezunlar kapsam dışıdır.'
                        + '</p>';

                    html += '<div class="burs-sync-stats">'
                        + '<div class="burs-sync-stat st-add"><div class="n">' + esc(c.add || 0) + '</div><div class="l">Yeni Eklenecek</div></div>'
                        + '<div class="burs-sync-stat st-convert"><div class="n">' + esc(c.convert || 0) + '</div><div class="l">Online → Kurum</div></div>'
                        + '<div class="burs-sync-stat st-update"><div class="n">' + esc(c.update || 0) + '</div><div class="l">Güncellenecek</div></div>'
                        + '<div class="burs-sync-stat st-neutral"><div class="n">' + esc(c.unchanged || 0) + '</div><div class="l">Zaten Güncel</div></div>'
                        + '<div class="burs-sync-stat st-neutral"><div class="n">' + esc(c.excluded || 0) + '</div><div class="l">Kapsam Dışı (12/Mezun)</div></div>'
                        + '<div class="burs-sync-stat st-skip"><div class="n">' + esc(c.skipped || 0) + '</div><div class="l">Atlanacak (Eksik)</div></div>'
                        + '</div>';

                    if (toApply === 0) {
                        html += '<div class="burs-alert burs-a-ok">Tüm uygun kurum öğrencileri zaten güncel; uygulanacak yeni değişiklik yok.</div>';
                    }

                    var tabDefs = [
                        { key: 'add', label: 'Eklenecekler (' + (c.add || 0) + ')', count: c.add || 0 },
                        { key: 'update', label: 'Güncellenecekler (' + (c.update || 0) + ')', count: c.update || 0 },
                        { key: 'convert', label: 'Online → Kurum (' + (c.convert || 0) + ')', count: c.convert || 0 },
                        { key: 'skipped', label: 'Atlanacaklar (' + (c.skipped || 0) + ')', count: c.skipped || 0 }
                    ];
                    var firstTab = null;
                    var tabButtons = '';
                    tabDefs.forEach(function (t) {
                        if (t.count > 0) {
                            if (!firstTab) firstTab = t.key;
                            tabButtons += '<button type="button" class="burs-sync-tab" data-sync-tab="' + t.key + '" onclick="btbInternalSyncTab(\'' + t.key + '\')">' + esc(t.label) + '</button>';
                        }
                    });

                    if (firstTab) {
                        html += '<div class="burs-sync-tabs">' + tabButtons + '</div><div id="syncTabContent"></div>';
                    }
                    body.innerHTML = html;
                    if (firstTab) {
                        renderSyncTab(firstTab);
                    }

                    if (btn) {
                        btn.disabled = toApply === 0;
                        btn.textContent = toApply > 0 ? ('Eşitlemeyi Uygula (' + toApply + ' kayıt)') : 'Tüm Kayıtlar Güncel';
                    }
                })
                .catch(function () {
                    body.innerHTML = '<div class="burs-alert burs-a-err">Bağlantı hatası nedeniyle önizleme alınamadı.</div>';
                });
        };

        window.btbInternalSyncOpen = function () {
            document.getElementById('internalSyncModal').classList.add('open');
            window.btbInternalSyncLoad();
        };
        window.btbInternalSyncClose = function () {
            document.getElementById('internalSyncModal').classList.remove('open');
        };
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                window.btbInternalSyncClose();
            }
        });
    })();
    </script>

    <?php endif; ?>
</div>
