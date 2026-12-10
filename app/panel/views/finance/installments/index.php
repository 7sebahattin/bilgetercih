<?php /* Taksit Listesi */ ?>
<?php require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 4)) . '/core/FinanceHelper.php'; ?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Taksitler</h1>
        <div class="text-sm text-muted"><?= $total ?> kayıt</div>
    </div>
</div>

<!-- Özet -->
<div class="stats-grid stats-grid-4" style="margin-bottom:1rem">
    <div class="stat-card green">
        <div class="stat-card-label">Toplam Ödenen</div>
        <div class="stat-card-value">₺<?= number_format($summary['paid'] ?? 0, 0, ',', '.') ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Bekleyen</div>
        <div class="stat-card-value">₺<?= number_format($summary['pending'] ?? 0, 0, ',', '.') ?></div>
    </div>
    <div class="stat-card red">
        <div class="stat-card-label">Gecikmiş</div>
        <div class="stat-card-value">₺<?= number_format($summary['overdue'] ?? 0, 0, ',', '.') ?></div>
        <div class="stat-card-sub"><?= (int)($summary['overdue_count'] ?? 0) ?> taksit</div>
    </div>
    <div class="stat-card blue">
        <div class="stat-card-label">Bu Ay Beklenen</div>
        <div class="stat-card-value" style="font-size:1rem"><?= date_tr('M Y') ?></div>
    </div>
</div>

<!-- Filtreler -->
<form method="GET" action="<?= $base ?>/panel/taksitler" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:2;min-width:160px">
            <label class="form-label">Öğrenci Ara</label>
            <input type="text" name="ara" value="<?= htmlspecialchars($search) ?>" class="form-control" placeholder="Ad soyad...">
        </div>
        <div style="flex:1;min-width:120px">
            <label class="form-label">Durum</label>
            <select name="durum" class="form-control">
                <option value="">Tümü</option>
                <option value="pending"  <?= $status === 'pending'  ? 'selected' : '' ?>>Bekliyor</option>
                <option value="partial"  <?= $status === 'partial'  ? 'selected' : '' ?>>Kısmi</option>
                <option value="overdue"  <?= $status === 'overdue'  ? 'selected' : '' ?>>Gecikmiş</option>
                <option value="paid"     <?= $status === 'paid'     ? 'selected' : '' ?>>Ödendi</option>
                <option value="cancelled"<?= $status === 'cancelled'? 'selected' : '' ?>>İptal</option>
            </select>
        </div>
        <div style="flex:1;min-width:120px">
            <label class="form-label">Ay</label>
            <input type="month" name="ay" value="<?= htmlspecialchars($month) ?>" class="form-control">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filtrele</button>
            <a href="<?= $base ?>/panel/taksitler" class="btn btn-secondary">Temizle</a>
        </div>
    </div>
</form>

<!-- Tablo -->
<div class="card">
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>#</th>
                    <th>Vade</th>
                    <th>Tutar</th>
                    <th>Durum</th>
                    <th>Ödeme Tarihi</th>
                    <th>Yöntem</th>
                    <th style="width:100px">İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $instMap = [
                'pending'   => ['Bekliyor','amber'],
                'partial'   => ['Kısmi','blue'],
                'paid'      => ['Ödendi','green'],
                'overdue'   => ['Gecikti','red'],
                'cancelled' => ['İptal','gray'],
            ];
            if (empty($installments)): ?>
                <tr><td colspan="8" class="td-empty">
                    <div class="empty-state"><p>Taksit bulunamadı.</p></div>
                </td></tr>
            <?php else: foreach ($installments as $i):
                [$il, $ic] = $instMap[$i['status']] ?? ['—','gray'];
                $paidAmt   = (float) ($i['amount_paid'] ?? $i['paid_amount'] ?? 0);
                $remainAmt = isset($i['remaining_due'])
                    ? (float) $i['remaining_due']
                    : max(0.0, (float) $i['amount'] - $paidAmt);
                $overdue = $i['status'] === 'overdue'
                    || (in_array($i['status'], ['pending', 'partial']) && strtotime($i['due_date']) < strtotime('today'));
            ?>
                <tr <?= $overdue && $i['status'] !== 'paid' ? 'style="background:rgba(239,68,68,.04)"' : '' ?>>
                    <td data-label="Öğrenci">
                        <div>
                            <div class="fw-600">
                                <a href="<?= $base ?>/panel/ogrenci/<?= $i['student_id'] ?>" style="color:inherit">
                                    <?= htmlspecialchars($i['first_name'].' '.$i['last_name']) ?>
                                </a>
                            </div>
                            <?php if ($i['student_number']): ?>
                            <div class="text-xs text-muted"><?= htmlspecialchars($i['student_number']) ?></div>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="text-muted text-sm" data-label="#"><?= $i['installment_no'] ?>.</td>
                    <td class="nowrap <?= $overdue && $i['status'] !== 'paid' ? 'text-danger fw-600' : '' ?>" data-label="Vade">
                        <?= date('d.m.Y', strtotime($i['due_date'])) ?>
                    </td>
                    <td class="fw-700" data-label="Tutar">
                        <div>
                            ₺<?= number_format($i['amount'], 2, ',', '.') ?>
                            <?php if ($i['status'] !== 'paid' && $i['status'] !== 'cancelled' && $paidAmt > 0): ?>
                                <div class="text-xs" style="color:#16a34a">Ödenen: ₺<?= number_format($paidAmt, 2, ',', '.') ?></div>
                                <div class="text-xs" style="color:#b45309">Kalan: ₺<?= number_format($remainAmt, 2, ',', '.') ?></div>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Durum"><span class="badge badge-<?= $ic ?> no-dot"><?= $il ?></span></td>
                    <td class="text-muted nowrap text-sm" data-label="Ödeme Tarihi">
                        <?= $i['payment_date'] ? date('d.m.Y', strtotime($i['payment_date'])) : '—' ?>
                    </td>
                    <td class="text-muted text-sm" data-label="Yöntem">
                        <?= htmlspecialchars(FinanceHelper::paymentMethodLabel($i['payment_method'] ?? null)) ?>
                    </td>
                    <td class="td-actions" data-label="İşlem">
                        <a href="<?= $base ?>/panel/sozlesme/<?= $i['contract_id'] ?>" class="btn btn-secondary btn-sm">Sözleşme</a>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="card-footer d-flex align-center justify-between">
        <div class="text-sm text-muted">Sayfa <?= $page ?> / <?= $totalPages ?></div>
        <div class="d-flex" style="gap:.375rem">
            <?php for ($p = max(1,$page-2); $p <= min($totalPages,$page+2); $p++): ?>
            <a href="<?= $base ?>/panel/taksitler?sayfa=<?= $p ?>&durum=<?= $status ?>&ay=<?= $month ?>&ara=<?= urlencode($search) ?>"
               class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
