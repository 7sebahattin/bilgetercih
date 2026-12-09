<?php /* Ortak — Gelir / Gider Detayı */ ?>
<?php require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 4)) . '/core/FinanceHelper.php'; ?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Gelir / Gider Detayı</h1>

<?php
$db = Database::getInstance()->getConnection();

// Genel toplamlar (Gelir, İşletme Gideri, Ödenmiş Maaşlar, Net Kâr)
$totalIncome  = (float) $db->query("SELECT COALESCE(SUM(amount_paid),0) FROM payments")->fetchColumn();
$totalExpense = (float) $db->query("SELECT COALESCE(SUM(amount),0) FROM expenses")->fetchColumn();
$totalSalary  = 0.0;
$recentSalaries = [];
try {
    $totalSalary = (float) $db->query("SELECT COALESCE(SUM(net_salary),0) FROM staff_salaries WHERE paid = 1")->fetchColumn();
    $recentSalaries = $db->query("
        SELECT ss.net_salary, ss.month, ss.paid_date,
               CONCAT(u.first_name,' ',u.last_name) AS staff_name,
               r.label AS role_label
        FROM staff_salaries ss
        JOIN users u ON u.id = ss.user_id
        LEFT JOIN roles r ON r.id = u.role_id
        WHERE ss.paid = 1
        ORDER BY COALESCE(ss.paid_date, CONCAT(ss.month, '-01')) DESC, ss.id DESC
        LIMIT 20
    ")->fetchAll();
} catch (\Throwable $e) {
    $totalSalary = 0.0;
    $recentSalaries = [];
}
$netTotal = $totalIncome - ($totalExpense + $totalSalary);

// Aylık gelir/gider/maaş (son 12 ay)
try {
    $monthly = $db->query("
        SELECT ay_str,
               SUM(gelir)  AS gelir,
               SUM(gider)  AS gider,
               SUM(maas)   AS maas
        FROM (
            SELECT DATE_FORMAT(payment_date,'%Y-%m') AS ay_str, amount_paid AS gelir, 0 AS gider, 0 AS maas
            FROM payments WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            UNION ALL
            SELECT DATE_FORMAT(expense_date,'%Y-%m') AS ay_str, 0 AS gelir, amount AS gider, 0 AS maas
            FROM expenses WHERE expense_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            UNION ALL
            SELECT DATE_FORMAT(COALESCE(paid_date, CONCAT(month, '-01')),'%Y-%m') AS ay_str, 0 AS gelir, 0 AS gider, net_salary AS maas
            FROM staff_salaries
            WHERE paid = 1
              AND COALESCE(paid_date, CONCAT(month, '-01')) >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        ) t
        GROUP BY ay_str ORDER BY ay_str
    ")->fetchAll();
} catch (\Throwable $e) {
    $monthly = $db->query("
        SELECT ay_str,
               SUM(gelir)  AS gelir,
               SUM(gider)  AS gider,
               0           AS maas
        FROM (
            SELECT DATE_FORMAT(payment_date,'%Y-%m') AS ay_str, amount_paid AS gelir, 0 AS gider
            FROM payments WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            UNION ALL
            SELECT DATE_FORMAT(expense_date,'%Y-%m') AS ay_str, 0, amount
            FROM expenses WHERE expense_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        ) t
        GROUP BY ay_str ORDER BY ay_str
    ")->fetchAll();
}

// Son ödemeler
$recentPayments = $db->query("
    SELECT p.amount_paid, p.payment_date, p.payment_method,
           CONCAT(u.first_name,' ',u.last_name) AS student_name
    FROM payments p
    JOIN installments i ON i.id = p.installment_id
    JOIN users u ON u.id = i.student_id
    ORDER BY p.payment_date DESC LIMIT 20
")->fetchAll();

// Son giderler
$recentExpenses = $db->query("
    SELECT e.amount, e.expense_date, ec.name AS category, e.description
    FROM expenses e
    LEFT JOIN expense_categories ec ON ec.id = e.category_id
    ORDER BY e.expense_date DESC LIMIT 20
")->fetchAll();
?>

<!-- Özet Kartlar -->
<div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1.25rem">
    <div class="stat-card green">
        <div class="stat-card-label">Toplam Gelir</div>
        <div class="stat-card-value">₺<?= number_format($totalIncome, 0, ',', '.') ?></div>
        <div class="stat-card-sub">Tüm zamanlar</div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">İşletme Gideri</div>
        <div class="stat-card-value">₺<?= number_format($totalExpense, 0, ',', '.') ?></div>
        <div class="stat-card-sub">Tüm zamanlar</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Ödenen Maaşlar</div>
        <div class="stat-card-value">₺<?= number_format($totalSalary, 0, ',', '.') ?></div>
        <div class="stat-card-sub">Personel maaş ödemeleri</div>
    </div>
    <div class="stat-card <?= $netTotal >= 0 ? 'blue' : 'red' ?>">
        <div class="stat-card-label">Net Kâr</div>
        <div class="stat-card-value"><?= $netTotal < 0 ? '-' : '' ?>₺<?= number_format(abs($netTotal), 0, ',', '.') ?></div>
        <div class="stat-card-sub">Gelir − (Gider + Maaş)</div>
    </div>
</div>

<!-- Aylık özet tablosu -->
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Aylık Özet (Son 12 Ay)</h3></div>
    <?php if (empty($monthly)): ?>
    <div class="card-body text-sm text-muted">Veri yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Ay</th><th>Gelir</th><th>Gider</th><th>Ödenen Maaş</th><th>Net Kâr</th></tr></thead>
            <tbody>
            <?php
            $sumGelir = 0.0;
            $sumGider = 0.0;
            $sumMaas  = 0.0;
            foreach ($monthly as $m):
                $gelir = (float) $m['gelir'];
                $gider = (float) $m['gider'];
                $maas  = (float) ($m['maas'] ?? 0);
                $net   = $gelir - ($gider + $maas);
                $sumGelir += $gelir;
                $sumGider += $gider;
                $sumMaas  += $maas;
            ?>
            <tr>
                <td style="font-weight:600"><?= htmlspecialchars($m['ay_str']) ?></td>
                <td style="color:#10b981;font-weight:600"><?= number_format($gelir,2,',','.') ?> ₺</td>
                <td style="color:#ef4444;font-weight:600"><?= number_format($gider,2,',','.') ?> ₺</td>
                <td style="color:#f59e0b;font-weight:600"><?= number_format($maas,2,',','.') ?> ₺</td>
                <td style="font-weight:700;color:<?= $net >= 0 ? '#10b981' : '#ef4444' ?>">
                    <?= ($net >= 0 ? '+' : '') . number_format($net,2,',','.') ?> ₺
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
            <?php $sumNet = $sumGelir - ($sumGider + $sumMaas); ?>
            <tfoot>
            <tr style="background:var(--surface-2,#f8fafc);font-weight:700">
                <td>TOPLAM</td>
                <td style="color:#10b981"><?= number_format($sumGelir,2,',','.') ?> ₺</td>
                <td style="color:#ef4444"><?= number_format($sumGider,2,',','.') ?> ₺</td>
                <td style="color:#f59e0b"><?= number_format($sumMaas,2,',','.') ?> ₺</td>
                <td style="color:<?= $sumNet >= 0 ? '#10b981' : '#ef4444' ?>">
                    <?= ($sumNet >= 0 ? '+' : '') . number_format($sumNet,2,',','.') ?> ₺
                </td>
            </tr>
            </tfoot>
        </table>
    </div>
    <?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid mb-4">

<!-- Son Ödemeler -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Son Tahsilatlar</h3></div>
    <?php if (empty($recentPayments)): ?>
    <div class="card-body text-sm text-muted">Kayıt yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Öğrenci</th><th>Tutar</th><th>Yöntem</th><th>Tarih</th></tr></thead>
            <tbody>
            <?php foreach ($recentPayments as $p): ?>
            <tr>
                <td class="text-sm"><?= htmlspecialchars($p['student_name']) ?></td>
                <td style="font-weight:600;color:#10b981"><?= number_format((float)$p['amount_paid'],2,',','.') ?> ₺</td>
                <td class="text-xs text-muted"><?= htmlspecialchars(FinanceHelper::paymentMethodLabel($p['payment_method'] ?? null)) ?></td>
                <td class="text-xs text-muted nowrap"><?= date('d.m.Y', strtotime($p['payment_date'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Son Giderler -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Son Giderler</h3></div>
    <?php if (empty($recentExpenses)): ?>
    <div class="card-body text-sm text-muted">Kayıt yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Kategori</th><th>Tutar</th><th>Tarih</th></tr></thead>
            <tbody>
            <?php foreach ($recentExpenses as $e): ?>
            <tr>
                <td>
                    <div class="text-sm" style="font-weight:600"><?= htmlspecialchars($e['category'] ?? '—') ?></div>
                    <?php if ($e['description']): ?>
                    <div class="text-xs text-muted"><?= htmlspecialchars(mb_substr($e['description'],0,40)) ?></div>
                    <?php endif; ?>
                </td>
                <td style="font-weight:600;color:#ef4444"><?= number_format((float)$e['amount'],2,',','.') ?> ₺</td>
                <td class="text-xs text-muted nowrap"><?= date('d.m.Y', strtotime($e['expense_date'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

</div>

<!-- Son Ödenen Maaşlar -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Son Ödenen Maaşlar</h3></div>
    <?php if (empty($recentSalaries)): ?>
    <div class="card-body text-sm text-muted">Ödenmiş maaş kaydı yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Personel</th><th>Dönem</th><th>Tutar</th><th>Ödeme Tarihi</th></tr></thead>
            <tbody>
            <?php foreach ($recentSalaries as $sal): ?>
            <tr>
                <td>
                    <div class="text-sm" style="font-weight:600"><?= htmlspecialchars($sal['staff_name']) ?></div>
                    <?php if (!empty($sal['role_label'])): ?>
                    <div class="text-xs text-muted"><?= htmlspecialchars($sal['role_label']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-sm text-muted"><?= htmlspecialchars($sal['month']) ?></td>
                <td style="font-weight:600;color:#f59e0b"><?= number_format((float)$sal['net_salary'],2,',','.') ?> ₺</td>
                <td class="text-xs text-muted nowrap"><?= !empty($sal['paid_date']) ? date('d.m.Y', strtotime($sal['paid_date'])) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<style>
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
</style>
