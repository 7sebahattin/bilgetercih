<?php
$base     = defined('APP_BASE') ? APP_BASE : '';
$room     = $room ?? [];
$seans    = (string) ($seans ?? '');
$settings = $settings ?? [];
$students = $students ?? [];
$roomSessions = is_array($roomSessions ?? null) ? $roomSessions : [];
$logoUrl      = $base . '/assets/bursluluk/bilge.png';
?>
<div class="burs-wrap">
    <div class="no-print" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;gap:10px;flex-wrap:wrap">
        <a href="<?= $base ?>/panel/bursluluk/salonlar<?= $seans !== '' ? '?seans=' . urlencode($seans) : '' ?>" class="burs-btn burs-btn-outline burs-btn-sm">
            &#8592; Salonlara Dön
        </a>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <?php if (count($roomSessions) > 1): ?>
                <form method="GET" action="<?= $base ?>/panel/bursluluk/salonlar/<?= (int) ($room['id'] ?? 0) ?>/yazdir" style="margin:0">
                    <select name="seans" onchange="this.form.submit()" aria-label="Sınav seansı seç"
                            style="padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-weight:700;font-size:13px">
                        <?php foreach ($roomSessions as $rs): ?>
                            <option value="<?= htmlspecialchars($rs) ?>" <?= $seans === $rs ? 'selected' : '' ?>><?= htmlspecialchars($rs) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>
            <button type="button" onclick="bursPrintRoom()" class="burs-btn burs-btn-blue">
                &#128424; Kapı &amp; Yoklama Listesini Yazdır
            </button>
        </div>
    </div>

    <div class="burs-card" style="border:2px solid #0f172a">
        <div class="burs-card-body" style="padding:24px">
            <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:3px solid #1A2B4C;padding-bottom:14px;margin-bottom:18px;gap:16px">
                <div style="display:flex;align-items:center;gap:14px">
                    <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Bilge Tercih" style="height:64px;width:auto">
                    <div>
                        <div style="font-size:12px;font-weight:800;color:#8B1538;text-transform:uppercase;letter-spacing:.6px">
                            <?= htmlspecialchars((string) ($settings['title'] ?? 'Bilge Tercih Bursluluk Sınavı')) ?>
                        </div>
                        <h2 style="margin:3px 0 0;font-size:22px;font-weight:900;color:#1A2B4C">
                            <?= htmlspecialchars((string) ($room['floor'] ?? '')) ?> &mdash; <?= htmlspecialchars((string) ($room['name'] ?? '')) ?>
                        </h2>
                        <?php if ($seans !== ''): ?>
                            <div style="font-size:13px;font-weight:700;color:#334155;margin-top:3px">
                                Sınav Seansı: <?= htmlspecialchars($seans) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div style="text-align:right">
                    <div style="border:2px solid #1A2B4C;border-radius:10px;padding:8px 16px;display:inline-block">
                        <div style="font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase">ÖĞRENCİ / KAPASİTE</div>
                        <div style="font-size:20px;font-weight:900;color:#1A2B4C"><?= count($students) ?> / <?= (int) ($room['capacity'] ?? 0) ?></div>
                    </div>
                </div>
            </div>

            <?php if (empty($students)): ?>
                <div style="text-align:center;padding:32px;color:#64748b">
                    Bu salon ve seansta henüz yerleştirilmiş öğrenci bulunmuyor.
                </div>
            <?php else: ?>
                <table class="burs-table" style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th style="width:65px;text-align:center">Sıra No</th>
                            <th style="width:130px">Başvuru No</th>
                            <th>Öğrenci Adı Soyadı</th>
                            <th style="width:120px">TC Kimlik No</th>
                            <th style="width:85px">Sınıf</th>
                            <th>Okul</th>
                            <th style="width:110px;text-align:center">İmza</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($students as $st): ?>
                        <tr>
                            <td style="text-align:center;font-weight:900;font-size:15px;color:#1A2B4C"><?= (int) ($st['seat_no'] ?? 0) ?></td>
                            <td style="font-weight:700;font-size:12px"><?= htmlspecialchars((string) $st['application_no']) ?></td>
                            <td style="font-weight:800"><?= htmlspecialchars((string) $st['ad_soyad']) ?></td>
                            <td style="font-size:12px"><?= htmlspecialchars(mask_tc((string) $st['tc_no'])) ?></td>
                            <td style="font-weight:700;font-size:12px"><?= htmlspecialchars((string) $st['sinif']) ?></td>
                            <td style="font-size:12px"><?= htmlspecialchars((string) $st['okul_adi']) ?></td>
                            <td style="border-left:1px solid #cbd5e1">&nbsp;</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div style="display:flex;justify-content:space-between;margin-top:26px;font-size:12px;color:#475569">
                <span>Salon Gözetmeni Ad Soyad / İmza: ____________________________</span>
                <span>Tarih: <?= date('d.m.Y') ?></span>
            </div>
        </div>
    </div>
</div>

<?php
$roomRows = [];
foreach ($students as $stp) {
    $roomRows[] = [
        (string) (int) ($stp['seat_no'] ?? 0),
        (string) ($stp['application_no'] ?? ''),
        (string) ($stp['ad_soyad'] ?? ''),
        mask_tc((string) ($stp['tc_no'] ?? '')),
        (string) ($stp['sinif'] ?? ''),
        (string) ($stp['okul_adi'] ?? ''),
    ];
}
?>
<script src="<?= $base ?>/assets/panel/js/bursluluk-print.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/bursluluk-print.js') ?>"></script>
<script>
function bursPrintRoom() {
    bursPrint({
        title: <?= json_encode('Sınav Salonu Kapı & Yoklama Listesi', JSON_UNESCAPED_UNICODE) ?>,
        meta: <?= json_encode(array_values(array_filter([
            ['Salon', trim((string) ($room['floor'] ?? '') . ' — ' . (string) ($room['name'] ?? ''), ' —')],
            ['Seans', $seans],
            ['Mevcut / Kapasite', count($students) . ' / ' . (int) ($room['capacity'] ?? 0)],
        ], static fn($m) => $m[1] !== '')), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
        headers: ['Sıra No', 'Başvuru No', 'Öğrenci Adı Soyadı', 'TC Kimlik No', 'Sınıf', 'Okul'],
        align: ['c', '', '', '', 'c', ''],
        widths: ['55px', '', '', '', '', ''],
        rows: <?= json_encode($roomRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
        numbered: false,
        blankCols: ['İmza'],
        signature: 'Salon Gözetmeni Ad Soyad / İmza: ____________________________      Tarih: <?= date('d.m.Y') ?>',
        landscape: false
    });
}
</script>
