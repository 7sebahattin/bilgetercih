<?php /* Ortak — Gelir / Gider Detayı */ ?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Gelir / Gider Detayı</h1>

<?php
$db = Database::getInstance()->getConnection();

// Aylık gelir/gider (son 12 ay)
$monthly = $db->query("
    SELECT ay_str,
           SUM(gelir)  AS gelir,
           SUM(gider)  AS gider
    FROM (
        SELECT DATE_FORMAT(payment_date,'%Y-%m') AS ay_str, amount_paid AS gelir, 0 AS gider
        FROM payments WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        UNION ALL
        SELECT DATE_FORMAT(expense_date,'%Y-%m') AS ay_str, 0, amount
        FROM expenses WHERE expense_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    ) t
    GROUP BY ay_str ORDER BY ay_str
")->fetchAll();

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

<!-- Aylık özet tablosu -->
<div class="card mb-4">
    <div class="card-header"><h3 class="card-title">Aylık Özet (Son 12 Ay)</h3></div>
    <?php if (empty($monthly)): ?>
    <div class="card-body text-sm text-muted">Veri yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Ay</th><th>Gelir</th><th>Gider</th><th>Net Kâr</th></tr></thead>
            <tbody>
            <?php foreach ($monthly as $m):
                $net = (float)$m['gelir'] - (float)$m['gider'];
            ?>
            <tr>
                <td style="font-weight:600"><?= htmlspecialchars($m['ay_str']) ?></td>
                <td style="color:#10b981;font-weight:600"><?= number_format((float)$m['gelir'],2,',','.') ?> ₺</td>
                <td style="color:#ef4444;font-weight:600"><?= number_format((float)$m['gider'],2,',','.') ?> ₺</td>
                <td style="font-weight:700;color:<?= $net >= 0 ? '#10b981' : '#ef4444' ?>">
                    <?= ($net >= 0 ? '+' : '') . number_format($net,2,',','.') ?> ₺
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="two-col-grid">

<!-- Son Ödemeler -->
<div class="card">
    <div class="card-header"><h3 class="card-title">Son Tahsilatlar</h3></div>
    <?php if (empty($recentPayments)): ?>
    <div class="card-body text-sm text-muted">Kayıt yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Öğrenci</th><th>Tutar</th><th>Tarih</th></tr></thead>
            <tbody>
            <?php foreach ($recentPayments as $p): ?>
            <tr>
                <td class="text-sm"><?= htmlspecialchars($p['student_name']) ?></td>
                <td style="font-weight:600;color:#10b981"><?= number_format((float)$p['amount_paid'],2,',','.') ?> ₺</td>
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

<style>
@media(max-width:768px){.two-col-grid{grid-template-columns:1fr!important}}
</style>
