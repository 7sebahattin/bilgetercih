<?php
require_once APP_ROOT . '/core/BurslulukSms.php';
$base           = defined('APP_BASE') ? APP_BASE : '';
$isAdmin        = !empty($is_burs_admin);
$canMod         = !empty($can_modify);
$canDelete      = isset($can_delete) ? !empty($can_delete) : Auth::can('bursluluk_delete');
$canExport      = isset($can_export) ? !empty($can_export) : Auth::can('bursluluk_export');
$tableReady     = !empty($tableReady);
$roomsReady     = !empty($roomsReady);
$smsReady       = !empty($smsReady);
$settings       = $settings ?? [];
$activeSessions = $activeSessions ?? [];
$sessionCounts  = $sessionCounts ?? [];
$classCounts    = $classCounts ?? [];
$apps           = $applications ?? [];
$stats          = $stats ?? ['total' => 0, 'aktif' => 0, 'today' => 0, 'sinava_girdi' => 0];
$filters        = $filters ?? ['sinif' => '', 'status' => '', 'seans' => '', 'q' => ''];
$seansList      = $seansList ?? [];
$sinifList      = $sinifList ?? ['8.SINIF', '9.SINIF', '10.SINIF', '11SAY', '11TM'];
$publicUrl      = (isset($_SERVER['HTTP_HOST']) ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] : 'https://bilgetercih.com') . $base . '/bursluluk';

$deadlineRaw = (string) ($settings['deadline'] ?? '');
$deadlineVal = '';
if ($deadlineRaw !== '') {
    $ts = strtotime(str_replace('T', ' ', $deadlineRaw));
    if ($ts !== false) {
        $deadlineVal = date('Y-m-d\TH:i', $ts);
    }
}

$statusLabels = [
    'yeni'         => ['Yeni Başvuru', 'var(--t-amber-fg)', 'var(--t-amber-bg)'],
    'onaylandi'    => ['Onaylandı', 'var(--t-green-fg)', 'var(--t-green-bg)'],
    'sinava_girdi' => ['Sınava Girdi', 'var(--t-blue-fg)', 'var(--t-blue-bg)'],
    'iptal'        => ['İptal', 'var(--t-red-fg)', 'var(--t-red-bg)'],
];

$exportQuery = http_build_query(array_filter($filters, fn($v) => $v !== ''));
?>
<div class="burs-wrap">
    <?php include __DIR__ . '/_subnav.php'; ?>

    <!-- Üst Bilgilendirme & Paylaşım Bandı -->
    <div class="burs-card no-print" style="margin-bottom:18px;background:linear-gradient(135deg,#1A2B4C 0%,#2b4270 60%,#8B1538 100%);color:#fff;border:none">
        <div class="burs-card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <div style="font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase;color:#F4C430">
                    Yeni Dönem Online Bursluluk Başvuruları &amp; Seans Yönetimi
                </div>
                <h2 style="margin:4px 0 6px;font-size:22px;font-weight:900;color:#fff">
                    <?= htmlspecialchars((string) ($settings['title'] ?? 'Bursluluk Sınavı')) ?>
                </h2>
                <div style="font-size:13px;opacity:.92;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <span>Başvuru Adresi: <a href="<?= htmlspecialchars($base) ?>/bursluluk" target="_blank" style="color:#F4C430;font-weight:700;text-decoration:underline"><?= htmlspecialchars($publicUrl) ?></a></span>
                    <button type="button" onclick="btbCopyLink('<?= htmlspecialchars($publicUrl, ENT_QUOTES, 'UTF-8') ?>')" class="burs-btn burs-btn-sm" style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.3)">
                        &#128203; Linki Kopyala
                    </button>
                    <?php if (($settings['open'] ?? '1') === '1'): ?>
                        <span style="background:#16a34a;color:#fff;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">&#9989; BAŞVURU AÇIK</span>
                    <?php else: ?>
                        <span style="background:#dc2626;color:#fff;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">&#128274; BAŞVURU KAPALI</span>
                    <?php endif; ?>
                    <?php if ($deadlineRaw !== '' && strtotime(str_replace('T', ' ', $deadlineRaw)) !== false): ?>
                        <span style="background:rgba(244,196,48,.22);border:1px solid var(--t-amber-bd);color:#F4C430;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">
                            &#9203; Son Tarih: <?= date('d.m.Y H:i', strtotime(str_replace('T', ' ', $deadlineRaw))) ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php if ($tableReady && Auth::can('bursluluk_update')): ?>
                    <a href="<?= $base ?>/panel/bursluluk/karekod-giris" class="burs-btn burs-btn-green burs-btn-sm">
                        &#128247; Karekod Giriş
                    </a>
                <?php endif; ?>
                <?php if ($tableReady): ?>
                    <button type="button" onclick="bursPrintApplications()" class="burs-btn burs-btn-sm" style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.35)">
                        &#128424; Başvuru / Yoklama Listesi Yazdır
                    </button>
                    <?php if ($canExport): ?>
                    <a href="<?= $base ?>/panel/bursluluk/basvurular/excel<?= $exportQuery !== '' ? '?' . htmlspecialchars($exportQuery) : '' ?>" class="burs-btn burs-btn-blue burs-btn-sm">
                        &#128229; Excel (CSV) İndir
                    </a>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($canMod): ?>
                    <button type="button" onclick="btbToggleSettings()" class="burs-btn burs-btn-orange burs-btn-sm">
                        &#9881; Seans &amp; Başvuru Ayarları
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (!$tableReady): ?>
        <div class="burs-card" style="border-left:5px solid #dc2626">
            <div class="burs-card-body">
                <h3 style="margin:0 0 8px;color:var(--t-red-fg)">&#9888; Veritabanı Tablosu Henüz Oluşturulmamış</h3>
                <p style="margin:0 0 14px;color:var(--t-blue-fg)">
                    Yeni dönem online bursluluk başvurularının kaydedilebilmesi için Süper Admin Migrasyon Merkezi'nden
                    <strong>Kart 7: Online Bursluluk Başvuru Sistemi (bursluluk_applications)</strong> migrasyonunu tek tıkla çalıştırmanız gerekiyor.
                </p>
                <a href="<?= $base ?>/panel/super-admin/migrasyon" class="burs-btn burs-btn-blue">
                    &#128640; Migrasyon Merkezine Git (Kart 7)
                </a>
            </div>
        </div>
    <?php else: ?>

        <?php if ($canMod): ?>
        <!-- Başvuru & Seans Ayarları (Açılır Kart) -->
        <div class="burs-card no-print" id="btbSettingsCard" style="display:none;margin-bottom:18px;border:2px solid #f59e0b">
            <div class="burs-card-head">
                <h3>&#9881; Online Başvuru, Son Tarih ve Ek Seans Ayarları (/bursluluk)</h3>
                <button type="button" onclick="btbToggleSettings()" class="burs-btn burs-btn-outline burs-btn-sm">Kapat</button>
            </div>
            <div class="burs-card-body">
                <form method="POST" action="<?= $base ?>/panel/bursluluk/basvurular/ayarlar" data-buyuk-harf="hayir">
                    <?= CSRF::field() ?>
                    <div class="burs-form-grid" style="margin-bottom:14px">
                        <div class="burs-fg">
                            <label>Sınav Başlığı</label>
                            <input type="text" name="bursluluk_exam_title" required
                                   value="<?= htmlspecialchars((string) ($settings['title'] ?? '')) ?>">
                        </div>
                        <div class="burs-fg">
                            <label>Son Başvuru &amp; Seans Değiştirme Tarihi <span style="color:#64748b;font-weight:500">(Boş = süresiz)</span></label>
                            <input type="datetime-local" name="bursluluk_application_deadline"
                                   value="<?= htmlspecialchars($deadlineVal) ?>">
                        </div>
                    </div>
                    <div class="burs-fg" style="margin-bottom:14px">
                        <label>Tarih / Üst Duyuru Metni</label>
                        <input type="text" name="bursluluk_exam_date" id="btbExamDateText"
                               value="<?= htmlspecialchars((string) ($settings['date'] ?? '')) ?>">
                    </div>
                    <div style="background:var(--surface-2);border:1.5px solid var(--border);border-radius:12px;padding:14px;margin-bottom:14px">
                        <div style="font-size:12px;font-weight:800;color:var(--brand-navy-text);margin-bottom:10px;text-transform:uppercase;letter-spacing:.5px">
                            &#128197; Sınav Gün Tarihleri (Hangi Cumartesi / Hangi Pazar?)
                        </div>
                        <div class="burs-form-grid" style="align-items:end">
                            <div class="burs-fg" style="margin:0">
                                <label>1. Sınav Günü Tarihi</label>
                                <input type="date" name="bursluluk_exam_day1" id="btbExamDay1"
                                       value="<?= htmlspecialchars((string) ($settings['exam_day1'] ?? '')) ?>">
                            </div>
                            <div class="burs-fg" style="margin:0">
                                <label>2. Sınav Günü Tarihi</label>
                                <input type="date" name="bursluluk_exam_day2" id="btbExamDay2"
                                       value="<?= htmlspecialchars((string) ($settings['exam_day2'] ?? '')) ?>">
                            </div>
                            <div class="burs-fg" style="margin:0">
                                <button type="button" onclick="btbGenerateSessionsFromDates()" class="burs-btn burs-btn-blue" style="width:100%">
                                    &#128197; Tarihlerden 4 Seansı Otomatik Oluştur
                                </button>
                            </div>
                        </div>
                        <div style="font-size:11.5px;color:#64748b;margin-top:8px">
                            İpucu: 1. Gün ve 2. Gün tarihlerini seçip butona basarsanız seans listesi gerçek tarih ve gün adıyla (örn. <em>18 Nisan 2026 Cumartesi — 10:00 (1. Seans)</em>) otomatik dolar. Yoğunluğa göre alta yeni satır ekleyerek ek seans açabilirsiniz.
                        </div>
                    </div>
                    <div class="burs-form-grid" style="margin-bottom:14px">
                        <div class="burs-fg">
                            <label>Sınav Günleri ve Seansları (Her satır 1 seans)</label>
                            <textarea name="bursluluk_exam_sessions" id="btbSessionsTextarea" rows="6"><?= htmlspecialchars((string) ($settings['sessions'] ?? '')) ?></textarea>
                        </div>
                        <div class="burs-fg">
                            <label>Sınav Giriş Belgesi Hatırlatma Notu</label>
                            <textarea name="bursluluk_exam_note" rows="6"><?= htmlspecialchars((string) ($settings['note'] ?? '')) ?></textarea>
                        </div>
                    </div>
                    <?php
                    $smsVeliOn    = (($settings['sms_veli_enabled'] ?? '1') === '1');
                    $smsOgrOn     = (($settings['sms_ogrenci_enabled'] ?? '1') === '1');
                    $smsSeansOn   = (($settings['sms_seans_enabled'] ?? '1') === '1');
                    $smsVeliTpl   = (string) ($settings['sms_veli_tpl'] ?? BurslulukSms::DEFAULT_VELI_TPL);
                    $smsOgrTpl    = (string) ($settings['sms_ogrenci_tpl'] ?? BurslulukSms::DEFAULT_OGRENCI_TPL);
                    $smsSeansTpl  = (string) ($settings['sms_seans_tpl'] ?? BurslulukSms::DEFAULT_SEANS_TPL);
                    ?>
                    <div style="background:var(--surface-2);border:1.5px solid var(--border);border-radius:12px;padding:14px;margin-bottom:14px">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:10px">
                            <div style="font-size:12px;font-weight:800;color:var(--brand-navy-text);text-transform:uppercase;letter-spacing:.5px">
                                &#128172; Otomatik Başvuru SMS'i (Veli &amp; Öğrenci)
                            </div>
                            <?php if ($smsReady): ?>
                                <span style="background:var(--t-green-bg);color:var(--t-green-fg);padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">
                                    &#9989; SMS Servisi Hazır
                                </span>
                            <?php else: ?>
                                <span style="background:var(--t-amber-bg);color:var(--t-amber-fg);padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">
                                    &#9888; Genel SMS Servisi Kapalı / Eksik (Sistem Ayarları &rsaquo; SMS)
                                </span>
                            <?php endif; ?>
                        </div>

                        <div style="display:flex;flex-wrap:wrap;gap:14px;margin-bottom:10px">
                            <label style="display:flex;align-items:center;gap:7px;font-weight:700;cursor:pointer;font-size:13px">
                                <input type="checkbox" name="bursluluk_sms_veli_enabled" value="1" <?= $smsVeliOn ? 'checked' : '' ?> style="width:17px;height:17px">
                                Yeni başvuruda veliye SMS gönder
                            </label>
                            <label style="display:flex;align-items:center;gap:7px;font-weight:700;cursor:pointer;font-size:13px">
                                <input type="checkbox" name="bursluluk_sms_ogrenci_enabled" value="1" <?= $smsOgrOn ? 'checked' : '' ?> style="width:17px;height:17px">
                                Yeni başvuruda öğrenciye SMS gönder
                            </label>
                            <label style="display:flex;align-items:center;gap:7px;font-weight:700;cursor:pointer;font-size:13px">
                                <input type="checkbox" name="bursluluk_sms_seans_enabled" value="1" <?= $smsSeansOn ? 'checked' : '' ?> style="width:17px;height:17px">
                                Seans değişikliğinde güncelleme SMS'i gönder
                            </label>
                        </div>

                        <div style="font-size:11.5px;color:var(--text-muted);margin-bottom:10px">
                            Veli ve öğrenci aynı numarayı yazdıysa çift mesaj gitmez (yalnız veli metni gönderilir). Mükerrer TC denemelerinde SMS gönderilmez; aynı numaraya 24 saatte en fazla <?= BurslulukSms::DAILY_PHONE_LIMIT ?> bursluluk SMS'i gider.
                        </div>

                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:12px">
                            <span style="font-size:11.5px;font-weight:700;color:var(--text-secondary)">Alana ekle:</span>
                            <?php foreach (BurslulukSms::VARS as $vCode => $vInfo): ?>
                                <button type="button"
                                        class="burs-btn burs-btn-outline burs-btn-sm"
                                        style="padding:3px 9px;font-size:11.5px"
                                        onclick="btbSmsInsertVar('{<?= htmlspecialchars($vCode, ENT_QUOTES, 'UTF-8') ?>}')"
                                        title="Örnek: <?= htmlspecialchars($vInfo[1], ENT_QUOTES, 'UTF-8') ?>">
                                    + <?= htmlspecialchars($vInfo[0]) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <div class="burs-form-grid" style="margin-bottom:12px">
                            <div class="burs-fg" style="margin:0">
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:4px">
                                    <label for="btbSmsVeliTpl" style="margin:0">Veli Başvuru SMS Metni</label>
                                    <button type="button" class="burs-btn burs-btn-outline burs-btn-sm" style="padding:2px 8px;font-size:11px"
                                            onclick="btbSmsResetTpl('btbSmsVeliTpl', 'veli')">Varsayılan</button>
                                </div>
                                <textarea name="bursluluk_sms_veli_tpl" id="btbSmsVeliTpl" rows="3" maxlength="500"
                                          onfocus="btbSmsActiveEl=this" oninput="btbSmsUpdatePreview('btbSmsVeliTpl')"><?= htmlspecialchars($smsVeliTpl) ?></textarea>
                                <div id="btbSmsVeliTpl_meta" style="font-size:11.5px;margin-top:5px;color:var(--text-muted)"></div>
                                <div id="btbSmsVeliTpl_prev" style="font-size:11.5px;margin-top:4px;padding:7px 9px;border-radius:8px;background:var(--card-bg);border:1px solid var(--border);color:var(--text-secondary);word-break:break-word"></div>
                            </div>
                            <div class="burs-fg" style="margin:0">
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:4px">
                                    <label for="btbSmsOgrTpl" style="margin:0">Öğrenci Başvuru SMS Metni</label>
                                    <button type="button" class="burs-btn burs-btn-outline burs-btn-sm" style="padding:2px 8px;font-size:11px"
                                            onclick="btbSmsResetTpl('btbSmsOgrTpl', 'ogrenci')">Varsayılan</button>
                                </div>
                                <textarea name="bursluluk_sms_ogrenci_tpl" id="btbSmsOgrTpl" rows="3" maxlength="500"
                                          onfocus="btbSmsActiveEl=this" oninput="btbSmsUpdatePreview('btbSmsOgrTpl')"><?= htmlspecialchars($smsOgrTpl) ?></textarea>
                                <div id="btbSmsOgrTpl_meta" style="font-size:11.5px;margin-top:5px;color:var(--text-muted)"></div>
                                <div id="btbSmsOgrTpl_prev" style="font-size:11.5px;margin-top:4px;padding:7px 9px;border-radius:8px;background:var(--card-bg);border:1px solid var(--border);color:var(--text-secondary);word-break:break-word"></div>
                            </div>
                        </div>

                        <div class="burs-fg" style="margin:0">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:4px">
                                <label for="btbSmsSeansTpl" style="margin:0">Seans Değişikliği SMS Metni</label>
                                <button type="button" class="burs-btn burs-btn-outline burs-btn-sm" style="padding:2px 8px;font-size:11px"
                                        onclick="btbSmsResetTpl('btbSmsSeansTpl', 'seans')">Varsayılan</button>
                            </div>
                            <textarea name="bursluluk_sms_seans_tpl" id="btbSmsSeansTpl" rows="2" maxlength="500"
                                      onfocus="btbSmsActiveEl=this" oninput="btbSmsUpdatePreview('btbSmsSeansTpl')"><?= htmlspecialchars($smsSeansTpl) ?></textarea>
                            <div id="btbSmsSeansTpl_meta" style="font-size:11.5px;margin-top:5px;color:var(--text-muted)"></div>
                            <div id="btbSmsSeansTpl_prev" style="font-size:11.5px;margin-top:4px;padding:7px 9px;border-radius:8px;background:var(--card-bg);border:1px solid var(--border);color:var(--text-secondary);word-break:break-word"></div>
                        </div>
                    </div>

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                        <div style="display:flex;flex-direction:column;gap:8px">
                            <label style="display:flex;align-items:center;gap:8px;font-weight:700;cursor:pointer">
                                <input type="checkbox" name="bursluluk_applications_open" value="1" <?= (($settings['open'] ?? '1') === '1') ? 'checked' : '' ?> style="width:18px;height:18px">
                                Online bursluluk başvuruları ve seans değişikliği AÇIK olsun
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;font-weight:700;cursor:pointer;color:var(--t-purple-fg)">
                                <input type="checkbox" name="bursluluk_rooms_published" value="1" <?= (($settings['rooms_published'] ?? '0') === '1') ? 'checked' : '' ?> style="width:18px;height:18px">
                                &#128226; Sınav salon ve sıra bilgileri halka açık sayfada DUYURULSUN
                            </label>
                        </div>
                        <button type="submit" class="burs-btn burs-btn-green">Ayarları Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- İstatistik Kartları -->
        <div class="stats-grid-4 no-print" style="margin-bottom:18px">
            <div class="burs-stat-box" style="background:var(--t-blue-bg);color:var(--t-blue-fg)">
                <div class="n"><?= (int) $stats['aktif'] ?></div>
                <div class="l">AKTİF BAŞVURU</div>
                <div style="font-size:11.5px;font-weight:700;margin-top:6px;opacity:.92;line-height:1.35">
                    Online Başvuru: <?= (int) ($stats['external_aktif'] ?? $stats['aktif']) ?> &middot; Kurum Öğrencisi: <?= (int) ($stats['internal_aktif'] ?? 0) ?>
                </div>
            </div>
            <div class="burs-stat-box" style="background:var(--t-amber-bg);color:var(--t-amber-fg)">
                <div class="n"><?= (int) $stats['today'] ?></div>
                <div class="l">BUGÜN GELEN</div>
            </div>
            <div class="burs-stat-box" style="background:var(--t-green-bg);color:var(--t-green-fg)">
                <div class="n"><?= (int) $stats['sinava_girdi'] ?></div>
                <div class="l">SINAVA GİREN</div>
            </div>
            <div class="burs-stat-box" style="background:var(--surface-3);color:var(--t-blue-fg)">
                <div class="n"><?= count($activeSessions) ?></div>
                <div class="l">AÇIK SEANS SAYISI</div>
            </div>
        </div>

        <!-- Seans Bazlı Yoğunluk Kartları (Tıklayarak Filtrele / Ek Seans Kararı) -->
        <?php if (!empty($sessionCounts)): ?>
        <div class="burs-card no-print" style="margin-bottom:18px">
            <div class="burs-card-head">
                <h3>&#128197; Seans Bazlı Başvuru Yoğunluğu</h3>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <?php foreach ($sinifList as $snf): ?>
                        <?php $cCnt = (int) ($classCounts[$snf] ?? 0); ?>
                        <a href="<?= $base ?>/panel/bursluluk/basvurular?sinif=<?= urlencode($snf) ?>"
                           style="background:<?= $filters['sinif'] === $snf ? 'var(--brand-navy)' : 'var(--surface-3)' ?>;color:<?= $filters['sinif'] === $snf ? 'var(--on-accent)' : 'var(--text-secondary)' ?>;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;text-decoration:none">
                            <?= htmlspecialchars($snf) ?>: <?= $cCnt ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="burs-card-body">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px">
                    <?php foreach ($sessionCounts as $snName => $snCnt): ?>
                        <?php $isSel = ($filters['seans'] === $snName); ?>
                        <a href="<?= $base ?>/panel/bursluluk/basvurular?seans=<?= urlencode($snName) ?>"
                           style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border-radius:12px;text-decoration:none;border:2px solid <?= $isSel ? 'var(--brand-burgundy)' : 'var(--border)' ?>;background:<?= $isSel ? 'var(--t-red-bg)' : 'var(--surface-2)' ?>;color:var(--t-blue-fg)">
                            <?php
                            // "1. Gün — Cumartesi 14:00 (2. Seans)" → 2 satır: gün/tarih  |  saat (seans)
                            $snLine1 = (string) $snName;
                            $snLine2 = '';
                            if (preg_match('/^(.*?)[\s—–-]*(\d{1,2}:\d{2}.*)$/u', (string) $snName, $snM) && trim($snM[1]) !== '') {
                                $snLine1 = trim($snM[1]);
                                $snLine2 = trim($snM[2]);
                            }
                            ?>
                            <span style="font-size:12.5px;font-weight:700;line-height:1.35">
                                <span style="display:block"><?= htmlspecialchars($snLine1) ?></span>
                                <?php if ($snLine2 !== ''): ?>
                                <span style="display:block;color:var(--t-blue-fg)"><?= htmlspecialchars($snLine2) ?></span>
                                <?php endif; ?>
                            </span>
                            <span style="background:<?= $isSel ? 'var(--brand-burgundy)' : 'var(--brand-navy)' ?>;color:#fff;padding:4px 10px;border-radius:999px;font-size:13px;font-weight:900;flex-shrink:0">
                                <?= (int) $snCnt ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Filtre Çubuğu -->
        <div class="burs-card no-print" style="margin-bottom:18px">
            <div class="burs-card-body">
                <form method="GET" action="<?= $base ?>/panel/bursluluk/basvurular" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;align-items:end">
                    <div class="burs-fg" style="margin:0">
                        <label>Arama</label>
                        <input type="text" name="q" placeholder="Ad, TC, veli, tel, okul, no..." value="<?= htmlspecialchars((string) $filters['q']) ?>">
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
                        <label>Seans</label>
                        <select name="seans">
                            <option value="">Tümü</option>
                            <?php foreach ($seansList as $sn): ?>
                                <option value="<?= htmlspecialchars((string) $sn) ?>" <?= ($filters['seans'] === (string) $sn) ? 'selected' : '' ?>><?= htmlspecialchars((string) $sn) ?></option>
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
                <h3>
                    Yeni Dönem Başvuru Listesi (<?= count($apps) ?> kayıt)
                    <?php if ($filters['seans'] !== ''): ?>
                        — <span style="color:var(--brand-burgundy-text)"><?= htmlspecialchars($filters['seans']) ?></span>
                    <?php endif; ?>
                </h3>
            </div>
            <div class="burs-card-body" style="padding:0">
                <?php if (empty($apps)): ?>
                    <div style="padding:36px 20px;text-align:center;color:#64748b">
                        Henüz kriterlere uygun yeni bursluluk başvurusu bulunmuyor.
                    </div>
                <?php else: ?>
                    <div class="burs-tbl-wrap">
                        <table class="burs-table bt-responsive-table">
                            <thead>
                                <tr>
                                    <th>Başvuru No / Tarih</th>
                                    <th>Öğrenci, TC &amp; Okul</th>
                                    <th>Veli &amp; İletişim</th>
                                    <th>Sınav Günü &amp; Seansı</th>
                                    <?php if ($roomsReady): ?>
                                        <th>Salon / Sıra</th>
                                    <?php endif; ?>
                                    <th>Durum</th>
                                    <?php if ($canDelete): ?>
                                        <th class="no-print">Sil</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($apps as $a): ?>
                                <?php
                                    $aid       = (int) $a['id'];
                                    [$stLbl, $stCol, $stBg] = $statusLabels[$a['status']] ?? ['Yeni Başvuru', 'var(--text-secondary)', 'var(--surface-3)'];
                                    $vDigits   = Phone::telHref((string) ($a['veli_telefon'] ?? ''));
                                    $vWa       = (string) (Phone::intl((string) ($a['veli_telefon'] ?? '')) ?? '');
                                    $oDigits   = Phone::telHref((string) ($a['ogrenci_telefon'] ?? ''));
                                    $curSeans  = (string) ($a['seans'] ?? '');
                                    $rowSessions = $seansList;
                                    if ($curSeans !== '' && !in_array($curSeans, $rowSessions, true)) {
                                        $rowSessions[] = $curSeans;
                                    }
                                ?>
                                <tr>
                                    <td data-label="Başvuru No">
                                        <div style="font-weight:800;color:var(--brand-navy-text);font-size:13px"><?= htmlspecialchars((string) $a['application_no']) ?></div>
                                        <div style="font-size:11px;color:#64748b"><?= !empty($a['created_at']) ? date('d.m.Y H:i', strtotime((string) $a['created_at'])) : '—' ?></div>
                                    </td>
                                    <td data-label="Öğrenci">
                                        <div style="font-weight:800;color:var(--t-blue-fg)"><?= htmlspecialchars((string) $a['ad_soyad']) ?></div>
                                        <div style="font-size:12px;color:var(--t-blue-fg);margin-top:2px">
                                            <span style="background:var(--t-blue-bg);color:var(--t-blue-fg);padding:2px 7px;border-radius:6px;font-weight:700;font-size:11px"><?= htmlspecialchars((string) $a['sinif']) ?></span>
                                            <?php if (!empty($a['is_internal'])): ?>
                                                <span style="background:var(--t-blue-bg);color:var(--t-purple-fg);padding:2px 7px;border-radius:6px;font-weight:800;font-size:11px">&#127891; Kurum<?= !empty($a['sube']) ? ' · ' . htmlspecialchars((string) $a['sube']) : '' ?></span>
                                            <?php endif; ?>
                                            &bull; <?= htmlspecialchars((string) $a['okul_adi']) ?>
                                        </div>
                                        <div style="font-size:11.5px;color:#64748b;margin-top:2px">
                                            TC: <strong><?= htmlspecialchars(tc_display((string) $a['tc_no'])) ?></strong>
                                            <?php if (!empty($a['ogrenci_telefon'])): ?>
                                                &bull; Öğr Tel: <a href="tel:<?= htmlspecialchars($oDigits) ?>" style="color:var(--t-blue-fg);text-decoration:none"><?= htmlspecialchars(Phone::display((string) $a['ogrenci_telefon'])) ?></a>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($a['notlar'])): ?>
                                            <div style="font-size:11.5px;color:var(--t-amber-fg);margin-top:3px">&#128221; <?= htmlspecialchars((string) $a['notlar']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Veli & İletişim">
                                        <div style="font-weight:700"><?= htmlspecialchars((string) $a['veli_ad_soyad']) ?></div>
                                        <div style="font-size:12.5px;margin-top:2px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                                            <a href="tel:<?= htmlspecialchars($vDigits) ?>" style="color:var(--t-blue-fg);font-weight:700;text-decoration:none">
                                                &#128222; <?= htmlspecialchars(Phone::display((string) $a['veli_telefon'])) ?>
                                            </a>
                                            <?php if ($vWa !== ''): ?>
                                                <a href="https://wa.me/<?= htmlspecialchars($vWa) ?>" target="_blank" rel="noopener" class="no-print"
                                                   style="background:var(--t-green-bg);color:#15803d;padding:2px 6px;border-radius:6px;font-size:11px;font-weight:700;text-decoration:none">WA</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-label="Sınav Seansı">
                                        <?php if ($canMod && !empty($rowSessions)): ?>
                                            <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/seans" style="margin:0" class="no-print">
                                                <?= CSRF::field() ?>
                                                <select name="seans" onchange="this.form.submit()"
                                                        style="padding:5px 8px;border-radius:8px;border:1px solid var(--border);font-size:12px;font-weight:700;color:var(--brand-burgundy-text);max-width:220px">
                                                    <?php if ($curSeans === ''): ?>
                                                        <option value="" selected disabled>Seans atanmadı</option>
                                                    <?php endif; ?>
                                                    <?php foreach ($rowSessions as $sOpt): ?>
                                                        <option value="<?= htmlspecialchars($sOpt) ?>" <?= ($curSeans === $sOpt) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($sOpt) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </form>
                                            <span class="only-print" style="display:none"><?= htmlspecialchars($curSeans) ?></span>
                                        <?php else: ?>
                                            <span style="font-size:12px;font-weight:700;color:var(--brand-burgundy-text)">
                                                <?= htmlspecialchars($curSeans ?: '—') ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($roomsReady): ?>
                                    <td data-label="Salon / Sıra">
                                        <?php if (!empty($a['room_name'])): ?>
                                            <div style="font-size:12px;font-weight:800;color:var(--brand-navy-text)">
                                                <?= htmlspecialchars((string) $a['room_floor']) ?> &bull; <?= htmlspecialchars((string) $a['room_name']) ?>
                                            </div>
                                            <div style="font-size:11.5px;font-weight:700;color:var(--brand-burgundy-text)">
                                                Sıra #<?= (int) ($a['seat_no'] ?? 0) ?>
                                            </div>
                                        <?php else: ?>
                                            <span style="font-size:11.5px;color:#94a3b8">Atanmadı</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php endif; ?>
                                    <td data-label="Durum">
                                        <?php if ($canMod): ?>
                                            <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/durum" style="margin:0" class="no-print">
                                                <?= CSRF::field() ?>
                                                <select name="status" onchange="this.form.submit()"
                                                        style="padding:5px 8px;border-radius:8px;border:1px solid var(--border);font-size:12px;font-weight:700;background:<?= $stBg ?>;color:<?= $stCol ?>">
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
                                    <?php if ($canDelete): ?>
                                    <td data-label="Sil" class="no-print">
                                        <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/sil" style="margin:0"
                                              onsubmit="return confirm('Bu başvuruyu Çöp Kutusu\'na taşımak istediğinize emin misiniz? (30 gün boyunca Süper Admin › Çöp Kutusu\'ndan geri alınabilir.)')">
                                            <?= CSRF::field() ?>
                                            <button type="submit" class="burs-btn burs-btn-red btn-xs">&#128465;</button>
                                        </form>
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

<?php
// Yazdırma: ekrandaki (filtrelenmiş) listeden Excel benzeri düz tablo verisi
$printRows = [];
foreach ($apps ?? [] as $pa) {
    $printRows[] = [
        (string) ($pa['seans'] ?? ''),
        !empty($pa['room_name']) ? ((string) ($pa['room_floor'] ?? '') . ' ' . (string) $pa['room_name']) : '',
        (int) ($pa['seat_no'] ?? 0),
        (string) ($pa['application_no'] ?? ''),
        (string) ($pa['ad_soyad'] ?? ''),
        (string) ($pa['sinif'] ?? ''),
        (string) ($pa['okul_adi'] ?? ''),
        tc_display((string) ($pa['tc_no'] ?? '')),
        (string) ($pa['veli_ad_soyad'] ?? ''),
        trim((string) ($pa['veli_telefon'] ?? '')),
        trim((string) ($pa['ogrenci_telefon'] ?? '')),
        (string) ($statusLabels[$pa['status'] ?? '']['0'] ?? ($pa['status'] ?? '')),
    ];
}
// Seans → salon → sıra → ad sırasıyla
usort($printRows, static function (array $x, array $y): int {
    return [$x[0], $x[1], $x[2] ?: PHP_INT_MAX, $x[4]] <=> [$y[0], $y[1], $y[2] ?: PHP_INT_MAX, $y[4]];
});
$printData = array_map(static function (array $r): array {
    return [$r[0], $r[1], $r[2] > 0 ? (string) $r[2] : '', $r[3], $r[4], $r[5], $r[6], $r[7], $r[8], $r[9], $r[10], $r[11]];
}, $printRows);
$printFilters = array_filter([
    ['Dönem', (string) ($burs_term_name ?? '')],
    ['Sınıf', (string) ($filters['sinif'] ?? '')],
    ['Seans', (string) ($filters['seans'] ?? '')],
    ['Durum', (string) (($statusLabels[$filters['status'] ?? '']['0'] ?? ''))],
    ['Arama', (string) ($filters['q'] ?? '')],
], static fn($m) => $m[1] !== '');
?>
<script>
function bursPrintApplications() {
    bursPrint({
        title: 'Online Bursluluk Başvuru / Yoklama Listesi',
        meta: <?= json_encode(array_values($printFilters), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
        headers: ['Seans', 'Salon', 'Sıra', 'Başvuru No', 'Öğrenci Adı Soyadı', 'Sınıf', 'Okul', 'TC Kimlik No', 'Veli', 'Veli Tel', 'Öğrenci Tel', 'Durum'],
        align: ['', '', 'c', '', '', 'c', '', '', '', '', '', 'c'],
        rows: <?= json_encode($printData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
        blankCols: ['İmza'],
        landscape: true
    });
}
</script>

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

function btbFormatTrDate(isoStr) {
    if (!isoStr || !/^\d{4}-\d{2}-\d{2}$/.test(isoStr)) return '';
    var parts = isoStr.split('-');
    var d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
    var months = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
    var days   = ['Pazar','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi'];
    return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear() + ' ' + days[d.getDay()];
}

function btbGenerateSessionsFromDates() {
    var d1 = (document.getElementById('btbExamDay1') || {}).value || '';
    var d2 = (document.getElementById('btbExamDay2') || {}).value || '';
    if (!d1 && !d2) {
        alert('Lütfen önce 1. Sınav Günü (ve varsa 2. Sınav Günü) tarihini seçin.');
        return;
    }
    var lines = [];
    var n = 1;
    if (d1) {
        var f1 = btbFormatTrDate(d1);
        lines.push(f1 + ' — 10:00 (' + (n++) + '. Seans)');
        lines.push(f1 + ' — 14:00 (' + (n++) + '. Seans)');
    }
    if (d2) {
        var f2 = btbFormatTrDate(d2);
        lines.push(f2 + ' — 10:00 (' + (n++) + '. Seans)');
        lines.push(f2 + ' — 14:00 (' + (n++) + '. Seans)');
    }
    var ta = document.getElementById('btbSessionsTextarea');
    if (ta) {
        ta.value = lines.join('\n');
    }
    var dtInput = document.getElementById('btbExamDateText');
    if (dtInput) {
        if (d1 && d2) {
            dtInput.value = 'Sınav ' + btbFormatTrDate(d1) + ' ve ' + btbFormatTrDate(d2) + ' tarihlerinde 4 seansta yapılacaktır. Size uygun gün ve seansı seçebilirsiniz.';
        } else {
            dtInput.value = 'Sınav ' + btbFormatTrDate(d1 || d2) + ' tarihinde yapılacaktır. Size uygun seansı seçebilirsiniz.';
        }
    }
}

var btbSmsActiveEl = null;
var btbSmsDefaults = <?= json_encode([
    'veli'    => BurslulukSms::DEFAULT_VELI_TPL,
    'ogrenci' => BurslulukSms::DEFAULT_OGRENCI_TPL,
    'seans'   => BurslulukSms::DEFAULT_SEANS_TPL,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var btbSmsSamples = <?= json_encode(array_map(static fn(array $v): string => $v[1], BurslulukSms::VARS), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

function btbSmsRenderSample(tpl) {
    var out = String(tpl || '');
    Object.keys(btbSmsSamples).forEach(function (k) {
        out = out.split('{' + k + '}').join(btbSmsSamples[k]);
    });
    return out.replace(/\s+/g, ' ').trim();
}

function btbSmsUpdatePreview(id) {
    var ta   = document.getElementById(id);
    var meta = document.getElementById(id + '_meta');
    var prev = document.getElementById(id + '_prev');
    if (!ta || !meta || !prev) return;

    var sample = btbSmsRenderSample(ta.value);
    var len    = sample.length;
    var isTr   = /[çğıöşüÇĞİÖŞÜ]/.test(sample);
    var single = isTr ? 155 : 160;
    var multi  = isTr ? 149 : 153;
    var parts  = len === 0 ? 0 : (len <= single ? 1 : Math.ceil(len / multi));

    meta.textContent = 'Örnek uzunluk: ' + len + ' / ' + single + ' karakter · ' + parts + ' SMS' + (parts > 1 ? ' (1 SMS için kısaltmanız önerilir)' : '');
    meta.style.color = parts > 1 ? 'var(--t-amber-fg)' : 'var(--t-green-fg)';
    prev.textContent = sample || '(Boş bırakılırsa varsayılan metin kullanılır)';
}

function btbSmsInsertVar(token) {
    var ta = btbSmsActiveEl || document.getElementById('btbSmsVeliTpl');
    if (!ta) return;
    var start = typeof ta.selectionStart === 'number' ? ta.selectionStart : ta.value.length;
    var end   = typeof ta.selectionEnd === 'number' ? ta.selectionEnd : ta.value.length;
    ta.value = ta.value.slice(0, start) + token + ta.value.slice(end);
    ta.focus();
    if (typeof ta.setSelectionRange === 'function') {
        ta.setSelectionRange(start + token.length, start + token.length);
    }
    btbSmsUpdatePreview(ta.id);
}

function btbSmsResetTpl(id, key) {
    var ta = document.getElementById(id);
    if (!ta || !btbSmsDefaults[key]) return;
    ta.value = btbSmsDefaults[key];
    btbSmsUpdatePreview(id);
}

['btbSmsVeliTpl', 'btbSmsOgrTpl', 'btbSmsSeansTpl'].forEach(btbSmsUpdatePreview);
</script>
