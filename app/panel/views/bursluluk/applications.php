<?php
$base           = defined('APP_BASE') ? APP_BASE : '';
$isAdmin        = !empty($is_burs_admin);
$canMod         = !empty($can_modify);
$tableReady     = !empty($tableReady);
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
    'yeni'         => ['Yeni Başvuru', '#b45309', '#fef3c7'],
    'onaylandi'    => ['Onaylandı', '#15803d', '#dcfce7'],
    'sinava_girdi' => ['Sınava Girdi', '#1d4ed8', '#dbeafe'],
    'iptal'        => ['İptal', '#b91c1c', '#fee2e2'],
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
                        <span style="background:rgba(244,196,48,.22);border:1px solid rgba(244,196,48,.55);color:#F4C430;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800">
                            &#9203; Son Tarih: <?= date('d.m.Y H:i', strtotime(str_replace('T', ' ', $deadlineRaw))) ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php if ($tableReady): ?>
                    <button type="button" onclick="window.print()" class="burs-btn burs-btn-sm" style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.35)">
                        &#128424; Salon Yoklama Yazdır
                    </button>
                    <a href="<?= $base ?>/panel/bursluluk/basvurular/excel<?= $exportQuery !== '' ? '?' . htmlspecialchars($exportQuery) : '' ?>" class="burs-btn burs-btn-blue burs-btn-sm">
                        &#128229; Excel (CSV) İndir
                    </a>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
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
                <h3 style="margin:0 0 8px;color:#991b1b">&#9888; Veritabanı Tablosu Henüz Oluşturulmamış</h3>
                <p style="margin:0 0 14px;color:#475569">
                    Yeni dönem online bursluluk başvurularının kaydedilebilmesi için Süper Admin Migrasyon Merkezi'nden
                    <strong>Kart 7: Online Bursluluk Başvuru Sistemi (bursluluk_applications)</strong> migrasyonunu tek tıkla çalıştırmanız gerekiyor.
                </p>
                <a href="<?= $base ?>/panel/super-admin/migrasyon" class="burs-btn burs-btn-blue">
                    &#128640; Migrasyon Merkezine Git (Kart 7)
                </a>
            </div>
        </div>
    <?php else: ?>

        <?php if ($isAdmin): ?>
        <!-- Başvuru & Seans Ayarları (Açılır Kart) -->
        <div class="burs-card no-print" id="btbSettingsCard" style="display:none;margin-bottom:18px;border:2px solid #f59e0b">
            <div class="burs-card-head">
                <h3>&#9881; Online Başvuru, Son Tarih ve Ek Seans Ayarları (/bursluluk)</h3>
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
                            <label>Son Başvuru &amp; Seans Değiştirme Tarihi <span style="color:#64748b;font-weight:500">(Boş = süresiz)</span></label>
                            <input type="datetime-local" name="bursluluk_application_deadline"
                                   value="<?= htmlspecialchars($deadlineVal) ?>">
                        </div>
                    </div>
                    <div class="burs-fg" style="margin-bottom:14px">
                        <label>Tarih / Üst Duyuru Metni</label>
                        <input type="text" name="bursluluk_exam_date"
                               value="<?= htmlspecialchars((string) ($settings['date'] ?? '')) ?>">
                    </div>
                    <div class="burs-form-grid" style="margin-bottom:14px">
                        <div class="burs-fg">
                            <label>Sınav Günleri ve Seansları (Her satır 1 seans — yoğunluğa göre yeni satır ekleyerek ek seans açabilirsiniz)</label>
                            <textarea name="bursluluk_exam_sessions" rows="6"><?= htmlspecialchars((string) ($settings['sessions'] ?? '')) ?></textarea>
                        </div>
                        <div class="burs-fg">
                            <label>Sınav Giriş Belgesi Hatırlatma Notu</label>
                            <textarea name="bursluluk_exam_note" rows="6"><?= htmlspecialchars((string) ($settings['note'] ?? '')) ?></textarea>
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                        <label style="display:flex;align-items:center;gap:8px;font-weight:700;cursor:pointer">
                            <input type="checkbox" name="bursluluk_applications_open" value="1" <?= (($settings['open'] ?? '1') === '1') ? 'checked' : '' ?> style="width:18px;height:18px">
                            Online bursluluk başvuruları ve seans değişikliği AÇIK olsun
                        </label>
                        <button type="submit" class="burs-btn burs-btn-green">Ayarları Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- İstatistik Kartları -->
        <div class="stats-grid-4 no-print" style="margin-bottom:18px">
            <div class="burs-stat-box" style="background:#eff6ff;color:#1e40af">
                <div class="n"><?= (int) $stats['aktif'] ?></div>
                <div class="l">AKTİF BAŞVURU</div>
            </div>
            <div class="burs-stat-box" style="background:#fef3c7;color:#92400e">
                <div class="n"><?= (int) $stats['today'] ?></div>
                <div class="l">BUGÜN GELEN</div>
            </div>
            <div class="burs-stat-box" style="background:#dcfce7;color:#166534">
                <div class="n"><?= (int) $stats['sinava_girdi'] ?></div>
                <div class="l">SINAVA GİREN</div>
            </div>
            <div class="burs-stat-box" style="background:#f1f5f9;color:#334155">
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
                           style="background:<?= $filters['sinif'] === $snf ? '#1A2B4C' : '#f1f5f9' ?>;color:<?= $filters['sinif'] === $snf ? '#fff' : '#334155' ?>;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;text-decoration:none">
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
                           style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border-radius:12px;text-decoration:none;border:2px solid <?= $isSel ? '#8B1538' : '#e2e8f0' ?>;background:<?= $isSel ? '#fff1f5' : '#f8fafc' ?>;color:#0f172a">
                            <span style="font-size:12.5px;font-weight:700;line-height:1.3"><?= htmlspecialchars($snName) ?></span>
                            <span style="background:<?= $isSel ? '#8B1538' : '#1A2B4C' ?>;color:#fff;padding:4px 10px;border-radius:999px;font-size:13px;font-weight:900;flex-shrink:0">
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
                        — <span style="color:#8B1538"><?= htmlspecialchars($filters['seans']) ?></span>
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
                                    <th>Durum</th>
                                    <?php if ($isAdmin): ?>
                                        <th class="no-print">Sil</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($apps as $a): ?>
                                <?php
                                    $aid       = (int) $a['id'];
                                    [$stLbl, $stCol, $stBg] = $statusLabels[$a['status']] ?? ['Yeni Başvuru', '#334155', '#f1f5f9'];
                                    $vDigits   = preg_replace('/\D+/', '', (string) ($a['veli_telefon'] ?? ''));
                                    $vWa       = str_starts_with($vDigits, '0') ? ('9' . $vDigits) : $vDigits;
                                    $oDigits   = preg_replace('/\D+/', '', (string) ($a['ogrenci_telefon'] ?? ''));
                                    $curSeans  = (string) ($a['seans'] ?? '');
                                    $rowSessions = $seansList;
                                    if ($curSeans !== '' && !in_array($curSeans, $rowSessions, true)) {
                                        $rowSessions[] = $curSeans;
                                    }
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
                                            &bull; <?= htmlspecialchars((string) $a['okul_adi']) ?>
                                        </div>
                                        <div style="font-size:11.5px;color:#64748b;margin-top:2px">
                                            TC: <strong><?= htmlspecialchars((string) $a['tc_no']) ?></strong>
                                            <?php if (!empty($a['ogrenci_telefon'])): ?>
                                                &bull; Öğr Tel: <a href="tel:<?= htmlspecialchars($oDigits) ?>" style="color:#334155;text-decoration:none"><?= htmlspecialchars((string) $a['ogrenci_telefon']) ?></a>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($a['notlar'])): ?>
                                            <div style="font-size:11.5px;color:#92400e;margin-top:3px">&#128221; <?= htmlspecialchars((string) $a['notlar']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Veli & İletişim">
                                        <div style="font-weight:700"><?= htmlspecialchars((string) $a['veli_ad_soyad']) ?></div>
                                        <div style="font-size:12.5px;margin-top:2px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                                            <a href="tel:<?= htmlspecialchars($vDigits) ?>" style="color:#1d4ed8;font-weight:700;text-decoration:none">
                                                &#128222; <?= htmlspecialchars((string) $a['veli_telefon']) ?>
                                            </a>
                                            <?php if ($vWa !== ''): ?>
                                                <a href="https://wa.me/<?= htmlspecialchars($vWa) ?>" target="_blank" rel="noopener" class="no-print"
                                                   style="background:#dcfce7;color:#15803d;padding:2px 6px;border-radius:6px;font-size:11px;font-weight:700;text-decoration:none">WA</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-label="Sınav Seansı">
                                        <?php if ($canMod && !empty($rowSessions)): ?>
                                            <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/seans" style="margin:0" class="no-print">
                                                <?= CSRF::field() ?>
                                                <select name="seans" onchange="this.form.submit()"
                                                        style="padding:5px 8px;border-radius:8px;border:1px solid #cbd5e1;font-size:12px;font-weight:700;color:#8B1538;max-width:220px">
                                                    <?php foreach ($rowSessions as $sOpt): ?>
                                                        <option value="<?= htmlspecialchars($sOpt) ?>" <?= ($curSeans === $sOpt) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($sOpt) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </form>
                                            <span class="only-print" style="display:none"><?= htmlspecialchars($curSeans) ?></span>
                                        <?php else: ?>
                                            <span style="font-size:12px;font-weight:700;color:#8B1538">
                                                <?= htmlspecialchars($curSeans ?: '—') ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Durum">
                                        <?php if ($canMod): ?>
                                            <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/durum" style="margin:0" class="no-print">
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
                                    <?php if ($isAdmin): ?>
                                    <td data-label="Sil" class="no-print">
                                        <form method="POST" action="<?= $base ?>/panel/bursluluk/basvuru/<?= $aid ?>/sil" style="margin:0"
                                              onsubmit="return confirm('Bu başvuruyu kalıcı olarak silmek istediğinize emin misiniz?')">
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

<style>
@media print {
    .only-print { display: inline !important; }
}
</style>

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
</script>
