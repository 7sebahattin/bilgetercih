<?php
$base        = defined('APP_BASE') ? APP_BASE : '';
$isAdmin     = !empty($is_burs_admin);
$canMod      = !empty($can_modify);
$tableReady  = !empty($tableReady);
$bursDbOk    = !empty($bursDbOk);
$settings    = $settings ?? [];
$apps        = $applications ?? [];
$stats       = $stats ?? ['total' => 0, 'yeni' => 0, 'eslesti' => 0, 'unmatched' => 0, 'today' => 0];
$filters     = $filters ?? ['sinif' => '', 'status' => '', 'match' => '', 'seans' => '', 'q' => ''];
$seansList   = $seansList ?? [];
$bursStudents = $bursStudents ?? [];
$bursById    = $bursById ?? [];
$sinifList   = $sinifList ?? ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'];
$publicUrl   = (isset($_SERVER['HTTP_HOST']) ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] : 'https://bilgetercih.com') . $base . '/bursluluk';

$statusLabels = [
    'yeni'         => ['Yeni', '#b45309', '#fef3c7'],
    'onaylandi'    => ['Onaylandı', '#15803d', '#dcfce7'],
    'sinava_girdi' => ['Sınava Girdi', '#1d4ed8', '#dbeafe'],
    'eslesti'      => ['Eşleşti', '#6d28d9', '#ede9fe'],
    'iptal'        => ['İptal', '#b91c1c', '#fee2e2'],
];

$exportQuery = http_build_query(array_filter($filters, fn($v) => $v !== ''));
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <!-- Üst Bilgilendirme & Paylaşım Bandı -->
    <div class="burs-card" style="margin-bottom:18px;background:linear-gradient(135deg,#1A2B4C 0%,#2b4270 60%,#8B1538 100%);color:#fff;border:none">
        <div class="burs-card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <div style="font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#F4C430">
                    Online Bursluluk Başvuru Yönetimi &amp; Eşleştirme
                </div>
                <h2 style="margin:4px 0 6px;font-size:22px;font-weight:900;color:#fff">
                    <?= htmlspecialchars((string) ($settings['title'] ?? 'Bursluluk Sınavı')) ?>
                </h2>
                <div style="font-size:13px;opacity:.9;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <span>Başvuru Adresi: <a href="<?= htmlspecialchars($base) ?>/bursluluk" target="_blank" style="color:#F4C430;font-weight:700;text-decoration:underline"><?= htmlspecialchars($publicUrl) ?></a></span>
                    <button type="button" onclick="btbCopyLink('<?= htmlspecialchars($publicUrl, ENT_QUOTES, 'UTF-8') ?>')" class="burs-btn burs-btn-sm" style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.3)">
                        &#128203; Linki Kopyala
                    </button>
                    <?php if (($settings['open'] ?? '1') === '1'): ?>
                        <span style="background:#16a34a;color:#fff;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">&#9989; BAŞVURU AÇIK</span>
                    <?php else: ?>
                        <span style="background:#dc2626;color:#fff;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">&#128274; BAŞVURU KAPALI</span>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php if ($tableReady && $canMod && $bursDbOk): ?>
                    <form method="POST" action="<?= $base ?>/panel/bursluluk/basvurular/otomatik-eslestir" style="margin:0"
                          onsubmit="return confirm('Eşleşmemiş tüm online başvurular, bursluluk sonuç listesindeki öğrencilerle Ad Soyad / Sınıf / Telefon üzerinden otomatik eşleştirilecek. Devam edilsin mi?')">
                        <?= CSRF::field() ?>
                        <button type="submit" class="burs-btn burs-btn-green burs-btn-sm">
                            &#128279; Otomatik Toplu Eşleştir
                        </button>
                    </form>
                <?php endif; ?>
                <?php if ($tableReady): ?>
                    <a href="<?= $base ?>/panel/bursluluk/basvurular/excel<?= $exportQuery !== '' ? '?' . htmlspecialchars($exportQuery) : '' ?>" class="burs-btn burs-btn-blue burs-btn-sm">
                        &#128229; Excel (CSV) İndir
                    </a>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                    <button type="button" onclick="btbToggleSettings()" class="burs-btn burs-btn-orange burs-btn-sm">
                        &#9881; Başvuru Ayarları
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (!$tableReady): ?>
        <div class="burs-card" style="border-left:5px solid #dc2626">
            <div class="burs-card-body">
                <h3 style="margin:0 0 8px;color:#991b1b">&#9888; Veritabanı Tablosu Henüz Oluşturulmamış</h3>
                <p style="margin:0 0 14px;color:#475569">
                    Online bursluluk başvurularının kaydedilebilmesi için Süper Admin Migrasyon Merkezi'nden
                    <strong>Kart 7: Online Bursluluk Başvuru Sistemi (bursluluk_applications)</strong> migrasyonunu tek tıkla çalıştırmanız gerekiyor.
                </p>
                <a href="<?= $base ?>/panel/super-admin/migrasyon" class="burs-btn burs-btn-blue">
                    &#128640; Migrasyon Merkezine Git (Kart 7)
                </a>
            </div>
        </div>
    <?php else: ?>

        <?php if ($isAdmin): ?>
        <!-- Başvuru Ayarları (Açılır Kart) -->
        <div class="burs-card" id="btbSettingsCard" style="display:none;margin-bottom:18px;border:2px solid #f59e0b">
            <div class="burs-card-head">
                <h3>&#9881; Online Başvuru Ekranı Ayarları (/bursluluk)</h3>
                <button type="button" onclick="btbToggleSettings()" class="burs-btn burs-btn-outline burs-btn-sm">Kapat</button>
            </div>
            <div class="burs-card-body">
                <form method="POST" action="<?= $base ?>/panel/bursluluk/basvurular/ayarlar">
                    <?= CSRF::field() ?>
                    <div class="burs-form-grid" style="margin-bottom:14px">
                        <div class="burs-fg">
                            <label>Sınav Başlığı</label>
                            <input type="text" name="bursluluk_exam_title" required
                                   value="<?= htmlspecialchars((string) ($settings['title'] ?? '')) ?>">
                        </div>
                        <div class="burs-fg">
                            <label>Tarih / Üst Duyuru Metni</label>
                            <input type="text" name="bursluluk_exam_date"
                                   value="<?= htmlspecialchars((string) ($settings['date'] ?? '')) ?>">
                        </div>
                    </div>
                    <div class="burs-form-grid" style="margin-bottom:14px">
                        <div class="burs-fg">
                            <label>Sınav Oturumları (Her satır bir seçenek)</label>
                            <textarea name="bursluluk_exam_sessions" rows="4"><?= htmlspecialchars((string) ($settings['sessions'] ?? '')) ?></textarea>
                        </div>
                        <div class="burs-fg">
                            <label>Sınav Giriş Belgesi Hatırlatma Notu</label>
                            <textarea name="bursluluk_exam_note" rows="4"><?= htmlspecialchars((string) ($settings['note'] ?? '')) ?></textarea>
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                        <label style="display:flex;align-items:center;gap:8px;font-weight:700;cursor:pointer">
                            <input type="checkbox" name="bursluluk_applications_open" value="1" <?= (($settings['open'] ?? '1') === '1') ? 'checked' : '' ?> style="width:18px;height:18px">
                            Online bursluluk başvuruları AÇIK olsun (bilgetercih.com/bursluluk)
                        </label>
                        <button type="submit" class="burs-btn burs-btn-green">Ayarları Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- İstatistik Kartları -->
        <div class="stats-grid-4" style="margin-bottom:18px">
            <div class="burs-stat-box" style="background:#eff6ff;color:#1e40af">
                <div class="n"><?= (int) $stats['total'] ?></div>
                <div class="l">TOPLAM BAŞVURU</div>
            </div>
            <div class="burs-stat-box" style="background:#fef3c7;color:#92400e">
                <div class="n"><?= (int) $stats['today'] ?></div>
                <div class="l">BUGÜN GELEN</div>
            </div>
            <div class="burs-stat-box" style="background:#ede9fe;color:#5b21b6">
                <div class="n"><?= (int) $stats['eslesti'] ?></div>
                <div class="l">BURSLULUKLA EŞLEŞEN</div>
            </div>
            <div class="burs-stat-box" style="background:#fee2e2;color:#991b1b">
                <div class="n"><?= (int) $stats['unmatched'] ?></div>
                <div class="l">EŞLEŞME BEKLEYEN</div>
            </div>
        </div>

        <!-- Filtre Çubuğu -->
        <div class="burs-card" style="margin-bottom:18px">
            <div class="burs-card-body">
                <form method="GET" action="<?= $base ?>/panel/bursluluk/basvurular" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;align-items:end">
                    <div class="burs-fg" style="margin:0">
                        <label>Arama</label>
                        <input type="text" name="q" placeholder="Ad, veli, tel, no, okul..." value="<?= htmlspecialchars((string) $filters['q']) ?>">
                    </div>
                    <div class="burs-fg" style="margin:0">
                        <label>Sınıf</label>
                        <select name="sinif">
                            <option value="">Tümü</option>
                            <?php foreach ($sinifList as $snf): ?>
                                <option value="<?= htmlspecialchars($snf) ?>" <?= ($filters['sinif'] === $snf) ? 'selected' : '' ?>><?= htmlspecialchars($snf) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="burs-fg" style="margin:0">
                        <label>Durum</label>
                        <select name="status">
                            <option value="">Tümü</option>
                            <?php foreach ($statusLabels as $sKey => [$sLbl]): ?>
                                <option value="<?= $sKey ?>" <?= ($filters['status'] === $sKey) ? 'selected' : '' ?>><?= htmlspecialchars($sLbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="burs-fg" style="margin:0">
                        <label>Eşleşme</label>
                        <select name="match">
                            <option value="">Tümü</option>
                            <option value="unmatched" <?= ($filters['match'] === 'unmatched') ? 'selected' : '' ?>>Eşleşmeyenler</option>
                            <option value="matched" <?= ($filters['match'] === 'matched') ? 'selected' : '' ?>>Eşleşenler</option>
                        </select>
                    </div>
                    <?php if (!empty($seansList)): ?>
                    <div class="burs-fg" style="margin:0">
                        <label>Oturum</label>
                        <select name="seans">
                            <option value="">Tümü</option>
                            <?php foreach ($seansList as $sn): ?>
                                <option value="<?= htmlspecialchars((string) $sn) ?>" <?= ($filters['seans'] === (string) $sn) ? 'selected' : '' ?>><?= htmlspecialchars((string) $sn) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div style="display:flex;gap:6px">
                        <button type="submit" class="burs-btn burs-btn-blue burs-btn-sm" style="flex:1">Filtrele</button>
                        <a href="<?= $base ?>/panel/bursluluk/basvurular" class="burs-btn burs-btn-outline burs-btn-sm">Temizle</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Başvuru Listesi -->
        <div class="burs-card">
            <div class="burs-card-head">
                <h3>Başvuru Listesi (<?= count($apps) ?> kayıt)</h3>
                <?php if (!$bursDbOk): ?>
                    <span style="font-size:12px;color:#b91c1c;font-weight:700">&#9888; Bursluluk DB bağlantısı yok — eşleştirme pasif</span>
                <?php endif; ?>
            </div>
            <div class="burs-card-body" style="padding:0">
                <?php if (empty($apps)): ?>
                    <div style="padding:36px 20px;text-align:center;color:#64748b">
                        Henüz kriterlere uygun online bursluluk başvurusu bulunmuyor.
                    </div>
                <?php else: ?>
                    <div class="burs-tbl-wrap">
                        <table class="burs-table bt-responsive-table">
                            <thead>
                                <tr>
                                    <th>Başvuru No / Tarih</th>
                                    <th>Öğrenci &amp; Okul</th>
                                    <th>Veli &amp; İletişim</th>
                                    <th>Oturum</th>
                                    <th>Durum</th>
                                    <th>Bursluluk Eşleşmesi</th>
                                    <?php if ($canMod || $isAdmin): ?>
                                        <th>İşlemler</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($apps as $a): ?>
                                <?php
                                    $aid       = (int) $a['id'];
                                    $matchedId = !empty($a['matched_burs_student_id']) ? (int) $a['matched_burs_student_id'] : 0;
                                    $matchedSt = $matchedId > 0 ? ($bursById[$matchedId] ?? null) : null;
                                    [$stLbl, $stCol, $stBg] = $statusLabels[$a['status']] ?? ['Yeni', '#334155', '#f1f5f9'];
                                    $telDigits = preg_replace('/\D+/', '', (string) ($a['veli_telefon'] ?? ''));
                                    $waNum     = str_starts_with($telDigits, '0') ? ('9' . $telDigits) : $telDigits;
                                ?>
                                <tr>
                                    <td data-label="Başvuru No">
                                        <div style="font-weight:800;color:#1A2B4C;font-size:13px"><?= htmlspecialchars((string) $a['application_no']) ?></div>
                                        <div style="font-size:11px;color:#64748b"><?= !empty($a['created_at']) ? date('d.m.Y H:i', strtotime((string) $a['created_at'])) : '—' ?></div>
                                    </td>
                                    <td data-label="Öğrenci">
                                        <div style="font-weight:800;color:#0f172a"><?= htmlspecialchars((string) $a['ad_soyad']) ?></div>
                                        <div style="font-size:12px;color:#475569;margin-top:2px">
                                            <span style="background:#e2e8f0;color:#1e293b;padding:2px 7px;border-radius:6px;font-weight:700;font-size:11px"><?= htmlspecialchars((string) $a['sinif']) ?></span>
                                            <?php if (!empty($a['okul_adi'])): ?>
                                                &bull; <?= htmlspecialchars((string) $a['okul_adi']) ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($a['tc_no'])): ?>
                                            <div style="font-size:11px;color:#64748b">TC: <?= htmlspecialchars((string) $a['tc_no']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($a['notlar'])): ?>
                                            <div style="font-size:11.5px;color:#92400e;margin-top:3px">&#128221; <?= htmlspecialchars((string) $a['notlar']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Veli & İletişim">
                                        <div style="font-weight:700"><?= htmlspecialchars((string) $a['veli_ad_soyad']) ?></div>
                                        <div style="font-size:12.5px;margin-top:2px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                                            <a href="tel:<?= htmlspecialchars($telDigits) ?>" style="color:#1d4ed8;font-weight:700;text-decoration:none">
                                                &#128222; <?= htmlspecialchars((string) $a['veli_telefon']) ?>
                                            </a>
                                            <?php if ($waNum !== ''): ?>
                                                <a href="https://wa.me/<?= htmlspecialchars($waNum) ?>" target="_blank" rel="noopener"
                                                   style="background:#dcfce7;color:#15803d;padding:2px 6px;border-radius:6px;font-size:11px;font-weight:700;text-decoration:none">WA</a>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($a['ogrenci_telefon'])): ?>
                                            <div style="font-size:11.5px;color:#64748b">Öğr: <?= htmlspecialchars((string) $a['ogrenci_telefon']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Oturum">
                                        <span style="font-size:12px;font-weight:600;color:#334155">
                                            <?= htmlspecialchars((string) ($a['seans'] ?: '—')) ?>
                                        </span>
                                    </td>
                                    <td data-label="Durum">
                                        <?php if ($canMod): ?>
                                            <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/durum" style="margin:0">
                                                <?= CSRF::field() ?>
                                                <select name="status" onchange="this.form.submit()"
                                                        style="padding:5px 8px;border-radius:8px;border:1px solid #cbd5e1;font-size:12px;font-weight:700;background:<?= $stBg ?>;color:<?= $stCol ?>">
                                                    <?php foreach ($statusLabels as $sKey => [$sLbl]): ?>
                                                        <option value="<?= $sKey ?>" <?= ($a['status'] === $sKey) ? 'selected' : '' ?>><?= htmlspecialchars($sLbl) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </form>
                                        <?php else: ?>
                                            <span style="background:<?= $stBg ?>;color:<?= $stCol ?>;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:800">
                                                <?= htmlspecialchars($stLbl) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Bursluluk Eşleşmesi">
                                        <?php if ($matchedId > 0): ?>
                                            <div style="display:flex;flex-direction:column;gap:4px">
                                                <a href="<?= $base ?>/panel/bursluluk/ogrenci/<?= $matchedId ?>" style="font-weight:800;color:#6d28d9;text-decoration:none">
                                                    &#128279; <?= htmlspecialchars((string) ($matchedSt['ad_soyad'] ?? ('Öğrenci #' . $matchedId))) ?>
                                                </a>
                                                <?php if ($matchedSt): ?>
                                                    <div style="font-size:11.5px;color:#475569">
                                                        <?= htmlspecialchars((string) $matchedSt['sinif']) ?>
                                                        <?php if ((int) ($matchedSt['sira'] ?? 0) > 0): ?>
                                                            &bull; Sıra #<?= (int) $matchedSt['sira'] ?>
                                                        <?php endif; ?>
                                                        <?php if ((float) ($matchedSt['toplam_net'] ?? 0) > 0): ?>
                                                            &bull; Net: <?= number_format((float) $matchedSt['toplam_net'], 2) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span style="color:#94a3b8;font-size:12px">Henüz eşleşmedi</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($canMod || $isAdmin): ?>
                                    <td data-label="İşlemler">
                                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                                            <?php if ($canMod && $bursDbOk): ?>
                                                <button type="button" class="burs-btn burs-btn-blue btn-xs"
                                                        onclick="btbOpenMatchModal(<?= $aid ?>, <?= htmlspecialchars(json_encode((string) $a['ad_soyad'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string) $a['sinif'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= $matchedId ?>)">
                                                    &#128279; <?= $matchedId > 0 ? 'Değiştir' : 'Eşleştir' ?>
                                                </button>
                                                <?php if ($matchedId === 0): ?>
                                                    <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/aday-aktar" style="margin:0"
                                                          onsubmit="return confirm('Bu başvuru Bursluluk öğrenci listesine yeni aday olarak eklenecek ve eşleştirilecek. Devam edilsin mi?')">
                                                        <?= CSRF::field() ?>
                                                        <button type="submit" class="burs-btn burs-btn-green btn-xs" title="Sınav sonucu henüz yüklenmediyse bursluluk listesine doğrudan aday ekle">
                                                            &#10133; Listeye Aktar
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <?php if ($isAdmin): ?>
                                                <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/sil" style="margin:0"
                                                      onsubmit="return confirm('Bu başvuruyu kalıcı olarak silmek istediğinize emin misiniz?')">
                                                    <?= CSRF::field() ?>
                                                    <button type="submit" class="burs-btn burs-btn-red btn-xs">&#128465;</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?>
</div>

<?php if ($canMod && $bursDbOk): ?>
<!-- Manuel Eşleştirme Modalı -->
<div id="btbMatchModal" class="burs-modal-overlay" onclick="if(event.target===this)btbCloseMatchModal()">
    <div class="burs-modal-box" style="max-width:520px">
        <h3 style="margin:0 0 6px;color:#1A2B4C;font-size:18px">&#128279; Bursluluk Öğrencisi ile Eşleştir</h3>
        <p id="btbMatchSub" style="font-size:13px;color:#64748b;margin:0 0 14px"></p>

        <form method="POST" id="btbMatchForm" action="">
            <?= CSRF::field() ?>
            <div class="burs-fg" style="margin-bottom:12px">
                <label>Öğrenci Ara (Ad Soyad / Sınıf)</label>
                <input type="text" id="btbMatchSearch" placeholder="Listeyi filtrelemek için yazın..." oninput="btbFilterMatchOptions()">
            </div>
            <div class="burs-fg" style="margin-bottom:16px">
                <label>Bursluluk Listesindeki Öğrenci</label>
                <select name="burs_student_id" id="btbMatchSelect" size="8" style="height:210px">
                    <option value="0">-- Eşleştirmeyi Kaldır (Boş) --</option>
                    <?php foreach ($bursStudents as $bs): ?>
                        <?php
                            $optLabel = $bs['sinif'] . ' — ' . $bs['ad_soyad']
                                . ((int) ($bs['sira'] ?? 0) > 0 ? ' (Sıra #' . (int) $bs['sira'] . ')' : '')
                                . ((float) ($bs['toplam_net'] ?? 0) > 0 ? ' [Net: ' . number_format((float) $bs['toplam_net'], 2) . ']' : '');
                        ?>
                        <option value="<?= (int) $bs['id'] ?>" data-sinif="<?= htmlspecialchars((string) $bs['sinif']) ?>">
                            <?= htmlspecialchars($optLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex;gap:10px">
                <button type="submit" class="burs-btn burs-btn-green" style="flex:1">Eşleştirmeyi Kaydet</button>
                <button type="button" onclick="btbCloseMatchModal()" class="burs-btn burs-btn-outline" style="flex:1">Vazgeç</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function btbToggleSettings() {
    var el = document.getElementById('btbSettingsCard');
    if (!el) return;
    el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
}

function btbCopyLink(url) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () {
            alert('Başvuru linki panoya kopyalandı:\n' + url);
        });
    } else {
        prompt('Başvuru linkini kopyalayın:', url);
    }
}

function btbOpenMatchModal(appId, appName, appSinif, currentBursId) {
    var modal  = document.getElementById('btbMatchModal');
    var form   = document.getElementById('btbMatchForm');
    var sub    = document.getElementById('btbMatchSub');
    var search = document.getElementById('btbMatchSearch');
    var sel    = document.getElementById('btbMatchSelect');
    if (!modal || !form || !sel) return;

    form.action = <?= json_encode($base . '/panel/bursluluk/basvuru/') ?> + appId + '/eslestir';
    sub.textContent = 'Başvuru: ' + appName + ' (' + appSinif + ')';
    search.value = '';
    btbFilterMatchOptions();
    sel.value = String(currentBursId || 0);
    modal.classList.add('open');
    setTimeout(function () { search.focus(); }, 100);
}

function btbCloseMatchModal() {
    var modal = document.getElementById('btbMatchModal');
    if (modal) modal.classList.remove('open');
}

function btbFilterMatchOptions() {
    var q   = (document.getElementById('btbMatchSearch').value || '').toLocaleLowerCase('tr-TR').trim();
    var sel = document.getElementById('btbMatchSelect');
    if (!sel) return;
    for (var i = 0; i < sel.options.length; i++) {
        var opt = sel.options[i];
        if (opt.value === '0') {
            opt.style.display = '';
            continue;
        }
        var txt = (opt.textContent || '').toLocaleLowerCase('tr-TR');
        opt.style.display = (q === '' || txt.indexOf(q) !== -1) ? '' : 'none';
    }
}
</script>
