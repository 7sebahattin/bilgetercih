<?php
/**
 * Birebir / Etüt — Veli Görünümü (Salt Okunur)
 * GET /panel/etut (rol: veli)
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

$trDays = [1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar'];
$fmtDate = static function (?string $dateStr) use ($trDays): string {
    if (!$dateStr) return '—';
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return date('d.m.Y', $ts) . ' · ' . ($trDays[(int) date('N', $ts)] ?? '');
};
$fmtTime = static fn(?string $s, ?string $end): string =>
    substr((string) ($s ?? ''), 0, 5) . '–' . substr((string) ($end ?? ''), 0, 5);

$badgeMap = [
    'amber' => 'badge-warning',
    'blue'  => 'badge-info',
    'green' => 'badge-success',
    'red'   => 'badge-danger',
    'gray'  => 'badge-secondary',
];
?>

<div class="page-header mb-4">
    <div class="page-header-left">
        <h1>Öğrenci Birebir / Etüt Takibi</h1>
        <p>Öğrencinizin 20 dakikalık birebir etüt taleplerini, onay durumlarını ve katılım bilgisini takip edin</p>
    </div>
</div>

<?php if (empty($children)): ?>
<div class="card">
    <div class="empty-state" style="padding:2.5rem 1rem">
        <p class="text-muted mb-0">Hesabınıza bağlı aktif öğrenci kaydı bulunamadı.</p>
    </div>
</div>
<?php else: ?>
<div class="card mb-4">
    <div class="card-header">
        <h3>Etüt Kayıtları</h3>
    </div>
    <div class="card-body">
        <?php if (empty($requests)): ?>
            <div class="empty-state" style="padding:2rem 1rem">
                <p class="text-muted mb-0">Henüz kayıtlı etüt randevusu bulunmuyor.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Öğrenci</th>
                        <th>Tarih &amp; Saat</th>
                        <th>Öğretmen</th>
                        <th>Ders / Konu</th>
                        <th>Durum</th>
                        <th>Öğretmen Notu / Açıklama</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $r):
                        $stMeta = $statusMeta[$r['status']] ?? ['label' => $r['status'], 'badge' => 'gray'];
                        $bCls   = $badgeMap[$stMeta['badge']] ?? 'badge-secondary';
                    ?>
                    <tr>
                        <td style="font-weight:600"><?= $e($r['student_name']) ?></td>
                        <td>
                            <div style="font-weight:600"><?= $e($fmtDate($r['etut_date'])) ?></div>
                            <div class="text-xs text-muted"><?= $e($fmtTime($r['start_time'], $r['end_time'])) ?> (20 dk)</div>
                        </td>
                        <td><?= $e($r['teacher_name']) ?></td>
                        <td>
                            <?php if (!empty($r['course_name'])): ?>
                                <div style="font-weight:600"><?= $e($r['course_name']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($r['topic'])): ?>
                                <div class="text-xs text-muted"><?= $e($r['topic']) ?></div>
                            <?php elseif (empty($r['course_name'])): ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $bCls ?>"><?= $e($stMeta['label']) ?></span></td>
                        <td class="text-xs">
                            <?php if (!empty($r['teacher_note'])): ?>
                                <?= nl2br($e($r['teacher_note'])) ?>
                            <?php elseif (!empty($r['reject_reason'])): ?>
                                <span style="color:var(--t-red-fg)">Ret: <?= $e($r['reject_reason']) ?></span>
                            <?php elseif (!empty($r['cancel_reason'])): ?>
                                <span class="text-muted">İptal: <?= $e($r['cancel_reason']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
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

<?php if (!empty($legacyBookings)): ?>
<details class="card mb-4">
    <summary class="card-header" style="cursor:pointer;list-style:none">
        <h3 style="margin:0">Geçmiş Slot Kayıtları (Salt Okunur · <?= count($legacyBookings) ?>)</h3>
    </summary>
    <div class="card-body">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Öğrenci</th>
                        <th>Tarih &amp; Saat</th>
                        <th>Öğretmen</th>
                        <th>Ders / Konu</th>
                        <th>Durum</th>
                        <th>Not</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($legacyBookings as $lb): ?>
                    <tr>
                        <td><?= $e($lb['student_name']) ?></td>
                        <td><?= $e($fmtDate($lb['slot_date'])) ?> · <?= $e($fmtTime($lb['start_time'], $lb['end_time'])) ?></td>
                        <td><?= $e($lb['teacher_name']) ?></td>
                        <td><?= $e($lb['course_name'] ?: '—') ?><?= !empty($lb['topic']) ? ' · ' . $e($lb['topic']) : '' ?></td>
                        <td><span class="badge badge-secondary"><?= $e($statusMeta[$lb['status']]['label'] ?? $lb['status']) ?></span></td>
                        <td class="text-xs"><?= $e($lb['teacher_note'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</details>
<?php endif; ?>
<?php endif; ?>
