<?php /* Veli — Ödeme Bilgileri */ ?>
<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 4)) . '/core/FinanceHelper.php';
$base           = defined('APP_BASE') ? APP_BASE : '';
$linkedChildren = $linkedChildren ?? $students ?? [];
$activeChildId  = (int) ($activeChildId ?? ($students[0]['id'] ?? 0));
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">Ödeme Bilgileri</h1>
    <a href="<?= $base ?>/panel/mesaj/yeni" class="btn btn-secondary btn-sm">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        Muhasebe / Kuruma Mesaj
    </a>
</div>

<?php if (empty($students)): ?>
<div class="card"><div class="empty-state">
    <h3>Kayıtlı öğrenci yok</h3>
    <p class="text-muted">Hesabınıza bağlı öğrenci bulunamadı.</p>
</div></div>
<?php else: ?>

<?php
$veliTab = 'finans';
require __DIR__ . '/_child_switcher.php';
?>

<?php foreach ($students as $st):
    $stId         = (int) $st['id'];
    $isFocused    = ($activeChildId > 0 && $stId === $activeChildId && count($students) > 1);
    $installments = $installmentsByStudent[$stId] ?? [];

    // Özet hesapla (iptaller hariç, kısmi ödemeli ve gecikmiş taksitlerin ödenen/kalan kısımları dahil)
    $totalAmount  = 0.0;
    $totalPaid    = 0.0;
    $totalPending = 0.0;
    $totalOverdue = 0.0;
    foreach ($installments as $ins) {
        if ($ins['status'] === 'cancelled') {
            continue;
        }
        $instAmount = (float) $ins['amount'];
        $instPaid   = $ins['status'] === 'paid'
            ? (float) (!empty($ins['amount_paid']) ? $ins['amount_paid'] : $instAmount)
            : (float) ($ins['amount_paid'] ?? 0);
        $instRemain = isset($ins['remaining_due'])
            ? (float) $ins['remaining_due']
            : max(0.0, $instAmount - $instPaid);
        if ($ins['status'] === 'paid') {
            $instRemain = 0.0;
        }

        $totalAmount += $instAmount;
        $totalPaid   += $instPaid;

        if ($ins['status'] === 'overdue') {
            $totalOverdue += $instRemain;
            $totalPending += $instRemain;
        } elseif (in_array($ins['status'], ['pending', 'partial'], true)) {
            $totalPending += $instRemain;
        }
    }
    $paidCount    = count(array_filter($installments, fn($i) => $i['status'] === 'paid'));
    $overdueCount = count(array_filter($installments, fn($i) => $i['status'] === 'overdue'));
?>

<div id="child-<?= $stId ?>" class="card mb-4" style="<?= $isFocused ? 'border-left:4px solid var(--primary)' : '' ?>">
    <div class="card-header d-flex justify-between align-center" style="flex-wrap:wrap;gap:.5rem">
        <h3 class="card-title" style="margin:0">
            <?= htmlspecialchars($st['name']) ?>
            <?php if (!empty($st['student_number'])): ?>
            <span class="text-sm text-muted" style="font-weight:400">· No: <?= htmlspecialchars($st['student_number']) ?></span>
            <?php endif; ?>
        </h3>
        <div class="d-flex align-center" style="gap:.375rem">
            <?php if ($overdueCount > 0): ?>
            <span class="badge badge-red no-dot"><?= $overdueCount ?> Gecikmiş</span>
            <?php endif; ?>
            <a href="<?= $base ?>/panel/veli/ogrenci/<?= $stId ?>" class="btn btn-secondary btn-xs">Öğrenci Özeti</a>
        </div>
    </div>

    <!-- Özet kartlar -->
    <div class="card-body" style="border-bottom:1px solid var(--border);padding-bottom:1rem">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:.75rem">
            <div style="text-align:center;padding:.75rem;background:var(--surface-2,#f8fafc);border-radius:.5rem">
                <div style="font-size:1.25rem;font-weight:800;color:var(--primary)"><?= number_format($totalAmount, 0, ',', '.') ?> ₺</div>
                <div class="text-xs text-muted">Toplam</div>
            </div>
            <div style="text-align:center;padding:.75rem;background:var(--t-green-bg);border-radius:.5rem">
                <div style="font-size:1.25rem;font-weight:800;color:#10b981"><?= number_format($totalPaid, 0, ',', '.') ?> ₺</div>
                <div class="text-xs text-muted">Ödendi</div>
            </div>
            <div style="text-align:center;padding:.75rem;background:var(--t-amber-bg);border-radius:.5rem">
                <div style="font-size:1.25rem;font-weight:800;color:#f59e0b"><?= number_format($totalPending, 0, ',', '.') ?> ₺</div>
                <div class="text-xs text-muted">Bekleyen</div>
            </div>
            <?php if ($totalAmount > 0): ?>
            <div style="text-align:center;padding:.75rem;background:var(--surface-2,#f8fafc);border-radius:.5rem">
                <div style="font-size:1.25rem;font-weight:800;color:var(--primary)"><?= round($totalPaid / $totalAmount * 100) ?>%</div>
                <div class="text-xs text-muted">Tamamlanan</div>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($totalAmount > 0): ?>
        <div style="background:var(--border);border-radius:999px;height:8px;overflow:hidden;margin-top:.875rem">
            <?php $paidPct = min(100, round($totalPaid / $totalAmount * 100)); ?>
            <div style="height:8px;border-radius:999px;width:<?= $paidPct ?>%;background:#10b981;transition:width .3s"></div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Taksit tablosu -->
    <?php if (empty($installments)): ?>
    <div class="card-body text-sm text-muted">Bu öğrenci için taksit kaydı yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Hizmet</th>
                    <th>Tutar</th>
                    <th>Son Ödeme</th>
                    <th>Durum</th>
                    <th>Ödeme Tarihi</th>
                    <th>Ödeme Yöntemi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($installments as $ins):
                $isOverdue  = $ins['status'] === 'overdue';
                $isPaid     = $ins['status'] === 'paid';
                $instPaid   = (float) ($ins['amount_paid'] ?? $ins['paid_amount'] ?? 0);
                $instRemain = isset($ins['remaining_due'])
                    ? (float) $ins['remaining_due']
                    : max(0.0, (float) $ins['amount'] - $instPaid);
                $statusLabels = [
                    'pending'   => ['Bekliyor',  '#f59e0b', 'var(--t-amber-bg)'],
                    'partial'   => ['Kısmi',     '#2563eb', 'var(--t-blue-bg)'],
                    'paid'      => ['Ödendi',    '#10b981', 'var(--t-green-bg)'],
                    'overdue'   => ['Gecikmiş',  '#ef4444', 'var(--t-red-bg)'],
                    'cancelled' => ['İptal',     '#6b7280', 'var(--surface-3)'],
                ];
                [$label, $color, $bg] = $statusLabels[$ins['status']] ?? ['—', '#6b7280', 'var(--surface-2)'];
            ?>
            <tr style="<?= $isOverdue ? 'background:var(--t-red-bg)' : '' ?>">
                <td data-label="Hizmet" style="font-size:.875rem;max-width:220px">
                    <?= htmlspecialchars($ins['service_description'] ?? '—') ?>
                </td>
                <td data-label="Tutar" style="font-weight:700;white-space:nowrap">
                    <?= number_format((float)$ins['amount'], 2, ',', '.') ?> ₺
                    <?php if (!$isPaid && $ins['status'] !== 'cancelled' && $instPaid > 0): ?>
                    <div class="text-xs" style="color:#10b981;font-weight:600">Ödenen: <?= number_format($instPaid, 2, ',', '.') ?> ₺</div>
                    <div class="text-xs" style="color:#f59e0b;font-weight:600">Kalan: <?= number_format($instRemain, 2, ',', '.') ?> ₺</div>
                    <?php endif; ?>
                </td>
                <td data-label="Son Ödeme" class="text-sm nowrap" style="color:<?= $isOverdue ? '#ef4444' : 'var(--text-muted)' ?>">
                    <?= date('d.m.Y', strtotime($ins['due_date'])) ?>
                    <?= $isOverdue ? ' ⚠️' : '' ?>
                </td>
                <td data-label="Durum">
                    <span style="display:inline-block;padding:.2rem .6rem;border-radius:999px;
                                 font-size:.75rem;font-weight:600;
                                 color:<?= $color ?>;background:<?= $bg ?>">
                        <?= $label ?>
                    </span>
                </td>
                <td data-label="Ödeme Tarihi" class="text-sm text-muted nowrap">
                    <?= $ins['payment_date'] ? date('d.m.Y', strtotime($ins['payment_date'])) : '—' ?>
                </td>
                <td data-label="Ödeme Yöntemi" class="text-sm text-muted">
                    <?= htmlspecialchars(FinanceHelper::paymentMethodLabel($ins['payment_method'] ?? null)) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php endforeach; ?>
<?php endif; ?>
