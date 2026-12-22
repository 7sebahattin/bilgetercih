<?php
$base             = defined('APP_BASE') ? APP_BASE : '';
$tableReady       = !empty($tableReady);
$roomsReady       = !empty($roomsReady);
$checkinColsReady = !empty($checkinColsReady);
$seansList        = is_array($seansList ?? null) ? $seansList : [];
$selectedSeans    = (string) ($selectedSeans ?? '');
$stats            = $stats ?? ['total' => 0, 'entered' => 0, 'waiting' => 0, 'rate' => 0.0];
$recent           = is_array($recent ?? null) ? $recent : [];

$configPayload = [
    'lookupUrl'        => $base . '/panel/bursluluk/karekod-giris/sorgula',
    'confirmUrl'       => $base . '/panel/bursluluk/karekod-giris/onayla',
    'undoUrl'          => $base . '/panel/bursluluk/karekod-giris/geri-al',
    'pageUrl'          => $base . '/panel/bursluluk/karekod-giris',
    'heartbeatUrl'     => $base . '/panel/kilit/nabiz',
    'lockUrl'          => $base . '/panel/kilit',
    'loginUrl'         => $base . '/panel/giris',
    'csrfToken'        => CSRF::token(),
    'selectedSeans'    => $selectedSeans,
    'checkinColsReady' => $checkinColsReady,
    'roomsReady'       => $roomsReady,
];
?>
<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px">
    <h1 style="margin:0;font-size:20px;font-weight:800;color:var(--text-primary)">Karekod ile Sınav Girişi</h1>
</div>

<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <?php if (!$tableReady): ?>
        <div class="burs-card" style="border-left:5px solid var(--danger)">
            <div class="burs-card-body">
                <h3 style="margin:0 0 8px;color:var(--t-red-fg)">&#9888; Veritabanı Tablosu Henüz Oluşturulmamış</h3>
                <p style="margin:0 0 14px;color:var(--text-secondary)">
                    Karekod ile sınav girişi için önce Süper Admin Migrasyon Merkezi'nden
                    <strong>Online Bursluluk Başvuru Sistemi (bursluluk_applications)</strong> kartını çalıştırmanız gerekiyor.
                </p>
                <a href="<?= $base ?>/panel/super-admin/migrasyon" class="burs-btn burs-btn-blue">
                    &#128640; Migrasyon Merkezine Git
                </a>
            </div>
        </div>
    <?php else: ?>

        <?php if (!$checkinColsReady): ?>
            <div class="burs-qr-notice">
                &#9888;&#65039; <strong>Uyarı:</strong> Giriş saati, görevli ve yöntem (QR / TC / Kod) detay kolonları henüz eklenmemiş.
                Ekran mevcut <code>status</code> kolonuyla eksiksiz çalışıyor; ayrıntılı kayıt için
                <?php if (Auth::role() === 'admin'): ?>
                    <a href="<?= $base ?>/panel/super-admin/migrasyon" style="color:inherit;text-decoration:underline;font-weight:800">Migrasyon Merkezi › Bursluluk Karekod Giriş Kaydı</a>
                <?php else: ?>
                    Süper Admin'den <strong>Bursluluk Karekod Giriş Kaydı</strong> migrasyonunu
                <?php endif; ?>
                çalıştırmasını isteyebilirsiniz.
            </div>
        <?php endif; ?>

        <!-- Üst Şerit: Seans Filtresi -->
        <div class="burs-card">
            <div class="burs-card-body">
                <div class="burs-qr-toolbar">
                    <form method="GET" action="<?= $base ?>/panel/bursluluk/karekod-giris" class="burs-qr-session-form" id="bursQrSessionForm" data-buyuk-harf="hayir">
                        <label for="bursQrSession">&#128197; Aktif Seans:</label>
                        <select id="bursQrSession" name="seans">
                            <option value="">Tüm Seanslar</option>
                            <?php foreach ($seansList as $sn): ?>
                                <option value="<?= htmlspecialchars($sn, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedSeans === $sn ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sn, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                        <span class="burs-qr-engine-pill" id="bursQrEngineBadge">Motor hazırlanıyor...</span>
                        <a href="<?= $base ?>/panel/bursluluk/basvurular" class="burs-btn burs-btn-outline burs-btn-sm">
                            &#128203; Başvurular
                        </a>
                        <a href="<?= $base ?>/panel/bursluluk/salonlar<?= $selectedSeans !== '' ? '?seans=' . rawurlencode($selectedSeans) : '' ?>" class="burs-btn burs-btn-outline burs-btn-sm">
                            &#127979; Salonlar
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4 Canlı Özet Kartı -->
        <div class="burs-stat-grid">
            <div class="burs-stat-card">
                <div class="burs-stat-ic ic-blue">&#128101;</div>
                <div>
                    <div class="burs-stat-n" id="bursStatTotal"><?= (int) $stats['total'] ?></div>
                    <div class="burs-stat-l">TOPLAM AKTİF</div>
                </div>
            </div>
            <div class="burs-stat-card">
                <div class="burs-stat-ic ic-green">&#9989;</div>
                <div>
                    <div class="burs-stat-n" id="bursStatEntered"><?= (int) $stats['entered'] ?></div>
                    <div class="burs-stat-l">GİRİŞ YAPAN</div>
                </div>
            </div>
            <div class="burs-stat-card">
                <div class="burs-stat-ic ic-orange">&#9203;</div>
                <div>
                    <div class="burs-stat-n" id="bursStatWaiting"><?= (int) $stats['waiting'] ?></div>
                    <div class="burs-stat-l">BEKLEYEN</div>
                </div>
            </div>
            <div class="burs-stat-card">
                <div class="burs-stat-ic ic-purple">&#128202;</div>
                <div>
                    <div class="burs-stat-n" id="bursStatRate">%<?= number_format((float) $stats['rate'], 1, ',', '') ?></div>
                    <div class="burs-stat-l">KATILIM ORANI</div>
                </div>
            </div>
        </div>

        <!-- Ana İki Sütun -->
        <div class="burs-qr-layout">
            <!-- Sol: Kamera Karekod Okuyucu -->
            <section class="burs-card" style="margin-bottom:0">
                <div class="burs-card-head">
                    <h3>&#128247; Kamera Karekod Okuyucu</h3>
                    <span class="burs-badge b-blue" id="bursQrStatePill">Hazır</span>
                </div>
                <div class="burs-card-body">
                    <div class="burs-qr-stage" id="bursQrStage">
                        <video id="bursQrVideo" class="burs-qr-video" playsinline muted autoplay></video>
                        <canvas id="bursQrCanvas" class="burs-qr-canvas"></canvas>
                        <div class="burs-qr-reticle" aria-hidden="true">
                            <span class="burs-qr-corner tl"></span>
                            <span class="burs-qr-corner tr"></span>
                            <span class="burs-qr-corner bl"></span>
                            <span class="burs-qr-corner br"></span>
                            <span class="burs-qr-scanline"></span>
                        </div>
                        <div class="burs-qr-placeholder" id="bursQrPlaceholder">
                            <div class="burs-qr-placeholder-ic">&#128247;</div>
                            <div class="burs-qr-placeholder-txt">
                                Öğrencinin sınav giriş belgesindeki karekodu okutmak için kamerayı başlatın.
                            </div>
                        </div>
                    </div>

                    <div class="burs-qr-controls">
                        <button type="button" class="burs-btn burs-btn-green" id="bursQrStart">
                            &#9654; Kamerayı Başlat
                        </button>
                        <button type="button" class="burs-btn burs-btn-red" id="bursQrStop" style="display:none">
                            &#9632; Durdur
                        </button>
                        <button type="button" class="burs-btn burs-btn-outline" id="bursQrFlip">
                            &#128260; Ön / Arka Kamera
                        </button>
                        <button type="button" class="burs-btn burs-btn-outline" id="bursQrTorch" style="display:none">
                            &#128294; Fener
                        </button>
                    </div>

                    <div class="burs-qr-cam-status" id="bursQrCamStatus">
                        Kamera başlatılmadı. Dilerseniz sağdaki kutudan TC Kimlik No, BTB-... veya el okuyucu kullanabilirsiniz.
                    </div>

                    <div class="burs-qr-toggles">
                        <label class="burs-qr-toggle">
                            <input type="checkbox" id="bursQrAuto" checked>
                            <span>Okutunca Otomatik Giriş Onayla</span>
                        </label>
                        <label class="burs-qr-toggle">
                            <input type="checkbox" id="bursQrSound" checked>
                            <span>Sesli Uyarı (Başarı / Uyarı / Hata)</span>
                        </label>
                    </div>
                </div>
            </section>

            <!-- Sağ: Manuel Giriş / El Okuyucu + Anlık Sonuç Kartı -->
            <section class="burs-card" style="margin-bottom:0">
                <div class="burs-card-head">
                    <h3>&#9000;&#65039; Manuel Sorgulama &amp; El Okuyucu</h3>
                    <span class="burs-badge b-gray">Enter ile gönder</span>
                </div>
                <div class="burs-card-body">
                    <form id="bursQrManualForm" class="burs-qr-manual-form" data-buyuk-harf="hayir" data-tekrar-gonder autocomplete="off">
                        <input type="text"
                               id="bursQrInput"
                               name="scan_input"
                               class="burs-qr-manual-input"
                               placeholder="TC Kimlik No (11 hane), BTB-... veya karekod okutun"
                               autocomplete="off"
                               autofocus
                               data-buyuk-harf="hayir"
                               aria-label="TC Kimlik No, Başvuru No veya karekod URL'si">
                        <button type="submit" class="burs-btn burs-btn-blue" id="bursQrSubmit">
                            &#128269; Sorgula / Giriş Yap
                        </button>
                    </form>
                    <div class="burs-qr-manual-hint">
                        USB / Bluetooth karekod okuyucular doğrudan bu kutuya yazıp otomatik Enter gönderir.
                    </div>

                    <div class="burs-qr-result is-idle" id="bursQrResult" role="status" aria-live="polite">
                        <div style="font-size:32px;margin-bottom:6px">&#128241;</div>
                        <div style="font-weight:800;font-size:15px;margin-bottom:4px">Okutma Bekleniyor</div>
                        <div style="font-size:12.5px">Karekod okutulduğunda veya TC / BTB-... girildiğinde öğrenci bilgileri, kat, salon ve sıra numarası burada dev olarak görünür.</div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Alt Bölüm: Son Giriş Yapanlar -->
        <section class="burs-card">
            <div class="burs-card-head">
                <h3>&#128337; Son Giriş Yapanlar (Son 30)</h3>
                <span class="burs-badge b-green" id="bursQrRecentCount"><?= count($recent) ?> kayıt</span>
            </div>
            <div class="burs-card-body" style="padding:0">
                <div class="table-wrap burs-tbl-wrap">
                    <table class="burs-table">
                        <thead>
                            <tr>
                                <th>Saat</th>
                                <th>Öğrenci</th>
                                <th>Sınıf</th>
                                <th>Seans</th>
                                <th>Salon / Sıra</th>
                                <th>Yöntem</th>
                                <th>İşlem Yapan</th>
                                <th>İşlem</th>
                            </tr>
                        </thead>
                        <tbody id="bursQrRecentBody">
                            <?php if (empty($recent)): ?>
                                <tr>
                                    <td colspan="8" class="burs-qr-recent-empty">Henüz bu kapsamda giriş yapan öğrenci yok.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recent as $row): ?>
                                    <?php
                                        $methodCode = (string) ($row['checkin_method'] ?? '');
                                        $methodCls  = match ($methodCode) {
                                            'qr'    => 'm-qr',
                                            'tc'    => 'm-tc',
                                            'kod'   => 'm-kod',
                                            default => '',
                                        };
                                        $roomParts = [];
                                        if (!empty($row['room_floor'])) {
                                            $roomParts[] = (string) $row['room_floor'];
                                        }
                                        if (!empty($row['room_name'])) {
                                            $roomParts[] = (string) $row['room_name'];
                                        }
                                        $roomTxt = implode(' · ', $roomParts);
                                        if (!empty($row['seat_no'])) {
                                            $roomTxt .= ($roomTxt !== '' ? ' · ' : '') . 'Sıra #' . (int) $row['seat_no'];
                                        }
                                    ?>
                                    <tr data-app-id="<?= (int) $row['id'] ?>">
                                        <td style="white-space:nowrap;font-weight:800" title="<?= htmlspecialchars((string) ($row['checked_in_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars((string) ($row['checked_in_label'] ?: '-'), ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td>
                                            <div style="font-weight:800;color:var(--b-dark-text)">
                                                <?= htmlspecialchars((string) $row['ad_soyad'], ENT_QUOTES, 'UTF-8') ?>
                                                <?php if (!empty($row['is_internal'])): ?>
                                                    <span class="burs-badge b-orange" style="margin-left:4px;font-size:10px">Kurum İçi</span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="font-size:11px;color:var(--text-muted)">
                                                <?= htmlspecialchars((string) $row['application_no'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </td>
                                        <td style="white-space:nowrap">
                                            <?= htmlspecialchars((string) $row['sinif'], ENT_QUOTES, 'UTF-8') ?>
                                            <?php if (!empty($row['sube'])): ?>
                                                <div style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars((string) $row['sube'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td style="min-width:140px;font-size:12px">
                                            <?= htmlspecialchars((string) ($row['seans'] ?: 'Atanmamış'), ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td style="white-space:nowrap;font-weight:700">
                                            <?= $roomTxt !== '' ? htmlspecialchars($roomTxt, ENT_QUOTES, 'UTF-8') : '<span style="color:var(--text-muted)">Atanmamış</span>' ?>
                                        </td>
                                        <td>
                                            <span class="burs-qr-method-tag <?= $methodCls ?>">
                                                <?= htmlspecialchars((string) ($row['checkin_method_label'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>
                                        <td style="white-space:nowrap;font-size:12px">
                                            <?= htmlspecialchars((string) ($row['checked_in_by_name'] ?: '-'), ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td>
                                            <button type="button"
                                                    class="burs-btn burs-btn-outline burs-btn-sm js-burs-undo"
                                                    data-app-id="<?= (int) $row['id'] ?>"
                                                    data-student="<?= htmlspecialchars((string) $row['ad_soyad'], ENT_QUOTES, 'UTF-8') ?>">
                                                Geri Al
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <script type="application/json" id="bursQrConfig"><?= json_encode($configPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        <script src="<?= $base ?>/assets/bursluluk/jsQR.min.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/bursluluk/jsQR.min.js') ?>"></script>
        <script src="<?= $base ?>/assets/bursluluk/qr-checkin.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/bursluluk/qr-checkin.js') ?>"></script>
    <?php endif; ?>
</div>
