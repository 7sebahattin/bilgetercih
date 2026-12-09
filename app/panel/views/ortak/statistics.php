<?php /* Ortak — İstatistikler */ ?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">İstatistikler</h1>

<?php
$db = Database::getInstance()->getConnection();

// Öğrenci sayısı (aylık kayıt trendi, son 6 ay)
$enrollTrend = $db->query("
    SELECT DATE_FORMAT(created_at,'%Y-%m') AS ay, COUNT(*) AS cnt
    FROM users WHERE role_id = 7 AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY ay ORDER BY ay
")->fetchAll();

// Sınıf doluluk oranları
$classStats = $db->query("
    SELECT cl.name, cl.capacity,
           COUNT(ce.id) AS enrolled
    FROM classes cl
    LEFT JOIN class_enrollments ce ON ce.class_id = cl.id AND ce.left_at IS NULL
    GROUP BY cl.id ORDER BY cl.name
")->fetchAll();

// Sınav başvuru sayıları (son 5 sınav)
$examStats = $db->query("
    SELECT e.title, e.date_start,
           COUNT(a.id) AS applications
    FROM exams e
    LEFT JOIN applications a ON a.exam_id = e.id
    GROUP BY e.id ORDER BY e.date_start DESC LIMIT 5
")->fetchAll();

// Tahsilat oranı
$totalDue  = (float) $db->query("SELECT COALESCE(SUM(amount),0) FROM installments WHERE status != 'cancelled'")->fetchColumn();
$totalPaid = (float) $db->query("SELECT COALESCE(SUM(amount_paid),0) FROM payments")->fetchColumn();
$collectionRate = $totalDue > 0 ? round($totalPaid / $totalDue * 100) : 0;

// Devamsızlık genel ortalaması (son 30 gün)
$attStats = $db->query("
    SELECT
        SUM(status='present') AS present,
        SUM(status='absent')  AS absent,
        COUNT(*)              AS total
    FROM attendance_records ar
    JOIN attendance_sessions ast ON ast.id = ar.session_id
    WHERE ast.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
")->fetch();
$attRate = ($attStats['total'] > 0) ? round($attStats['present'] / $attStats['total'] * 100) : 0;
?>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.75rem;margin-bottom:1.5rem">
    <div class="card" style="padding:1.125rem;text-align:center">
        <div style="font-size:2rem;font-weight:800;color:var(--primary)"><?= $collectionRate ?>%</div>
        <div class="text-sm text-muted">Tahsilat Oranı</div>
        <div class="text-xs text-muted" style="margin-top:.25rem"><?= number_format($totalPaid,0,',','.') ?> / <?= number_format($totalDue,0,',','.') ?> ₺</div>
    </div>
    <div class="card" style="padding:1.125rem;text-align:center">
        <div style="font-size:2rem;font-weight:800;color:#10b981"><?= $attRate ?>%</div>
        <div class="text-sm text-muted">Devam Oranı</div>
        <div class="text-xs text-muted" style="margin-top:.25rem">Son 30 Gün</div>
    </div>
    <div class="card" style="padding:1.125rem;text-align:center">
        <div style="font-size:2rem;font-weight:800;color:#f59e0b"><?= count($classStats) ?></div>
        <div class="text-sm text-muted">Aktif Sınıf</div>
    </div>
    <div class="card" style="padding:1.125rem;text-align:center">
        <div style="font-size:2rem;font-weight:800;color:#8b5cf6"><?= count($examStats) ?></div>
        <div class="text-sm text-muted">Son Sınav</div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid">

<!-- Kayıt Trendi -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Aylık Öğrenci Kaydı (Son 6 Ay)</h3></div>
    <?php if (empty($enrollTrend)): ?>
    <div class="card-body text-sm text-muted">Veri yok.</div>
    <?php else: ?>
    <div class="card-body">
        <?php
        $maxCnt = max(array_column($enrollTrend, 'cnt')) ?: 1;
        foreach ($enrollTrend as $t):
            $pct = round($t['cnt'] / $maxCnt * 100);
        ?>
        <div style="margin-bottom:.625rem">
            <div class="d-flex justify-between text-xs" style="margin-bottom:.25rem">
                <span><?= htmlspecialchars($t['ay']) ?></span>
                <span style="font-weight:700"><?= $t['cnt'] ?> öğrenci</span>
            </div>
            <div style="background:var(--border);border-radius:999px;height:8px">
                <div style="height:8px;border-radius:999px;width:<?= $pct ?>%;background:var(--primary)"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Sınıf Doluluk -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Sınıf Doluluk Oranları</h3></div>
    <?php if (empty($classStats)): ?>
    <div class="card-body text-sm text-muted">Sınıf bulunamadı.</div>
    <?php else: ?>
    <div class="card-body">
        <?php foreach ($classStats as $cl):
            $cap = (int)($cl['capacity'] ?: 0);
            $enr = (int)$cl['enrolled'];
            $pct = $cap > 0 ? min(100, round($enr / $cap * 100)) : 0;
            $color = $pct >= 90 ? '#ef4444' : ($pct >= 70 ? '#f59e0b' : '#10b981');
        ?>
        <div style="margin-bottom:.625rem">
            <div class="d-flex justify-between text-xs" style="margin-bottom:.25rem">
                <span style="font-weight:600"><?= htmlspecialchars($cl['name']) ?></span>
                <span><?= $enr ?><?= $cap ? ' / '.$cap : '' ?> öğrenci<?= $cap ? ' ('.$pct.'%)' : '' ?></span>
            </div>
            <?php if ($cap > 0): ?>
            <div style="background:var(--border);border-radius:999px;height:6px">
                <div style="height:6px;border-radius:999px;width:<?= $pct ?>%;background:<?= $color ?>"></div>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Sınav Başvuru İstatistikleri -->
<div class="card" style="grid-column:1/-1">
    <div class="card-header"><h3 class="card-title">Son Sınavlar — Başvuru Sayıları</h3></div>
    <?php if (empty($examStats)): ?>
    <div class="card-body text-sm text-muted">Sınav bulunamadı.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Sınav</th><th>Tarih</th><th>Başvuru</th></tr></thead>
            <tbody>
            <?php foreach ($examStats as $e): ?>
            <tr>
                <td style="font-weight:600"><?= htmlspecialchars($e['title']) ?></td>
                <td class="text-sm text-muted nowrap"><?= date('d.m.Y', strtotime($e['date_start'])) ?></td>
                <td style="font-weight:700;color:var(--primary)"><?= $e['applications'] ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

</div>

<style>
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
</style>
