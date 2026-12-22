<?php
/**
 * Yoklama Listesi
 * /panel/yazdir?type=yoklama&class_id=3&tarih=2026-03&mode=blank|filled
 */
$tarihLabel  = date_tr('F Y', strtotime($tarih . '-01'));
$modeLabel   = $mode === 'filled' ? 'Doldurulan' : 'Boş';
$docType     = 'YOKLAMA LİSTESİ — ' . mb_strtoupper($classInfo['name']);
$docRef      = $tarihLabel . ' / ' . $modeLabel;
$printOrient = count($dates) > 15 ? 'landscape' : 'portrait';
$withSignature = true;
$sigLabels   = ['Öğretmen İmzası', 'Müdür / Yönetici İmzası'];

include APP_ROOT . '/app/panel/views/print/_header.php';

$statusSymbols = [
    'present' => '<span style="color:#16a34a;font-weight:900">✓</span>',
    'absent'  => '<span style="color:#dc2626;font-weight:900">✗</span>',
    'late'    => '<span style="color:#d97706;font-weight:700">G</span>',
    'excused' => '<span style="color:#7c3aed;font-weight:700">M</span>',
];

// Tarih sütunlarını kısalt
$dayNames = ['','Pzt','Sal','Çar','Per','Cum','Cmt','Paz'];
?>

<!-- Sınıf Bilgi Satırı -->
<div class="info-grid" style="grid-template-columns:120pt 1fr 120pt 1fr;margin-bottom:12pt">
    <div class="k">Sınıf</div>
    <div class="v"><strong><?= htmlspecialchars($classInfo['name']) ?></strong></div>
    <div class="k">Akademik Yıl</div>
    <div class="v"><?= htmlspecialchars($classInfo['academic_year'] ?? '—') ?></div>
    <div class="k">Dönem</div>
    <div class="v"><?= $tarihLabel ?></div>
    <div class="k">Öğrenci Sayısı</div>
    <div class="v"><?= count($students) ?></div>
</div>

<?php if ($mode === 'filled'): ?>
<!-- Sembol Açıklaması -->
<div style="display:flex;gap:16pt;font-size:8pt;margin-bottom:10pt;flex-wrap:wrap">
    <span><?= $statusSymbols['present'] ?> Katıldı</span>
    <span><?= $statusSymbols['absent']  ?> Devamsız</span>
    <span><?= $statusSymbols['late']    ?> Geç Geldi</span>
    <span><?= $statusSymbols['excused'] ?> Mazeretli</span>
    <span>Sembolün yanındaki sayı: o gün kaç derste. Kat. / Dev. ders sayısıdır.</span>
</div>
<?php endif; ?>

<!-- Yoklama Tablosu -->
<table class="pt" style="font-size:<?= count($dates) > 20 ? '7.5pt' : '9pt' ?>">
    <thead>
        <tr>
            <th style="width:20pt">#</th>
            <th style="min-width:90pt">Ad Soyad</th>
            <th style="width:50pt">Öğr. No</th>
            <?php foreach ($dates as $d):
                $dow = (int)date('N', strtotime($d));
                $isSat = $dow === 6;
            ?>
            <th class="c" style="padding:3pt 2pt;min-width:16pt;<?= $isSat ? 'background:#f0f9ff' : '' ?>">
                <div><?= $dayNames[$dow] ?></div>
                <div style="font-weight:400;font-size:7pt"><?= date('d', strtotime($d)) ?></div>
            </th>
            <?php endforeach; ?>
            <?php if ($mode === 'filled'): ?>
            <th class="r" style="min-width:24pt">Kat.</th>
            <th class="r" style="min-width:24pt">Dev.</th>
            <th class="r" style="min-width:30pt">Dev %</th>
            <?php endif; ?>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($students as $idx => $s):
        $absCount = 0; $presCount = 0; $lessonCount = 0;
        if ($mode === 'filled') {
            foreach ($attendanceMap[$s['id']] ?? [] as $day) {
                $absCount    += $day['absent'] ?? 0;
                $presCount   += ($day['present'] ?? 0) + ($day['late'] ?? 0);
                $lessonCount += array_sum($day);
            }
            $devPct = $lessonCount > 0 ? round($absCount / $lessonCount * 100) : 0;
        }
    ?>
    <tr>
        <td class="c sm"><?= $idx + 1 ?></td>
        <td style="font-weight:<?= $mode === 'blank' ? '600' : '400' ?>">
            <?= htmlspecialchars($s['last_name'] . ', ' . $s['first_name']) ?>
        </td>
        <td class="c sm"><?= htmlspecialchars($s['student_number'] ?? '') ?></td>
        <?php foreach ($dates as $d):
            $dow    = (int)date('N', strtotime($d));
            $day    = $attendanceMap[$s['id']][$d] ?? [];
            $bgStyle = $dow === 6 ? 'background:#f0f9ff;' : '';
        ?>
        <td class="c" style="<?= $bgStyle ?>padding:2pt;height:16pt">
            <?php if ($mode === 'filled' && $day):
                // Günün tüm derslerine geldiyse ✓; değilse gelmediği / geç / mazeretli ders sayıları
                $marks = [];
                foreach (['absent', 'late', 'excused'] as $k) {
                    if (!empty($day[$k])) {
                        $marks[] = $statusSymbols[$k] . (array_sum($day) > 1 ? '<span style="font-size:7pt">' . (int) $day[$k] . '</span>' : '');
                    }
                }
                echo $marks ? implode('<br>', $marks) : $statusSymbols['present'];
            elseif ($mode === 'blank'):
                echo '<span style="color:#e2e8f0;font-size:7pt">□</span>';
            endif; ?>
        </td>
        <?php endforeach; ?>
        <?php if ($mode === 'filled'): ?>
        <td class="r sm" style="color:#16a34a"><?= $presCount ?></td>
        <td class="r sm" style="color:<?= $absCount > 0 ? '#dc2626' : '#16a34a' ?>"><?= $absCount ?></td>
        <td class="r sm" style="color:<?= $devPct >= 20 ? '#dc2626' : ($devPct >= 10 ? '#d97706' : '#16a34a') ?>">
            <?= $devPct ?>%
        </td>
        <?php endif; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php include APP_ROOT . '/app/panel/views/print/_footer.php'; ?>
