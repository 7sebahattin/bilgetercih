<?php /* Sözleşme Detayı */ ?>
<?php
require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 4)) . '/core/FinanceHelper.php';
$statusMap = ['active'=>['Aktif','green'],'completed'=>['Tamamlandı','blue'],'cancelled'=>['İptal','gray']];
[$sl, $sc] = $statusMap[$contract['status']] ?? ['—','gray'];
$totalPaid2 = array_sum(array_filter(array_column($installments, 'paid_amount')));
$pct = $contract['net_amount'] > 0 ? round($totalPaid2 / $contract['net_amount'] * 100) : 0;
?>

<!-- Breadcrumb + Başlık -->
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <div class="text-sm text-muted mb-1">
            <a href="<?= $base ?>/panel/sozlesmeler" style="color:var(--text-muted)">Sözleşmeler</a>
            <span style="margin:0 .375rem">/</span>
            Sözleşme #<?= $contract['id'] ?>
        </div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">
            <?= htmlspecialchars($contract['first_name'] . ' ' . $contract['last_name']) ?>
        </h1>
        <div class="text-sm text-muted">
            <?= htmlspecialchars($contract['student_number'] ?? '—') ?>
            <?php if ($contract['class_name']): ?> · <?= htmlspecialchars($contract['class_name']) ?><?php endif; ?>
        </div>
    </div>
    <div class="d-flex align-center" style="gap:.5rem;flex-wrap:wrap">
        <span class="badge badge-<?= $sc ?> no-dot" style="font-size:.875rem;padding:.375rem .875rem"><?= $sl ?></span>
        <a href="<?= $base ?>/panel/yazdir?type=ekstre&student_id=<?= $contract['student_id'] ?>"
           target="_blank" class="btn btn-secondary btn-sm">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 style="margin-right:3px"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Finansal Ekstre
        </a>
    </div>
</div>

<!-- Özet Kartlar -->
<div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1rem">
    <div class="stat-card blue">
        <div class="stat-card-label">Toplam Ücret</div>
        <div class="stat-card-value" style="font-size:1.25rem">₺<?= number_format($contract['total_amount'],0,',','.') ?></div>
    </div>
    <div class="stat-card <?= $contract['discount_amount'] > 0 ? 'amber' : 'gray' ?>">
        <div class="stat-card-label">İndirim</div>
        <div class="stat-card-value" style="font-size:1.25rem">
            <?= $contract['discount_amount'] > 0 ? '-₺'.number_format($contract['discount_amount'],0,',','.') : '—' ?>
        </div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Ödenen</div>
        <div class="stat-card-value" style="font-size:1.25rem">₺<?= number_format($totalPaid,0,',','.') ?></div>
    </div>
    <div class="stat-card <?= $totalPending > 0 ? 'red' : 'green' ?>">
        <div class="stat-card-label">Kalan</div>
        <div class="stat-card-value" style="font-size:1.25rem">₺<?= number_format($totalPending,0,',','.') ?></div>
    </div>
</div>

<!-- Ödeme İlerleme -->
<div class="card mb-4" style="padding:1.25rem">
    <div class="d-flex align-center justify-between mb-2">
        <span class="text-sm fw-600">Ödeme İlerlemesi</span>
        <span class="text-sm text-muted">%<?= $pct ?> tamamlandı</span>
    </div>
    <div class="progress" style="height:10px;border-radius:5px">
        <div class="progress-bar <?= $pct >= 100 ? 'green' : ($pct >= 50 ? 'amber' : 'red') ?>"
             style="width:<?= $pct ?>%;border-radius:5px"></div>
    </div>
    <div class="d-flex justify-between" style="margin-top:.5rem">
        <span class="text-xs text-muted">Başlangıç: <?= date('d.m.Y', strtotime($contract['start_date'])) ?></span>
        <?php if ($contract['end_date']): ?>
        <span class="text-xs text-muted">Bitiş: <?= date('d.m.Y', strtotime($contract['end_date'])) ?></span>
        <?php endif; ?>
    </div>
</div>

<!-- Taksit Planı -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Taksit Planı</h2>
        <span class="text-sm text-muted"><?= count($installments) ?> taksit</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Vade</th>
                    <th>Tutar</th>
                    <th>Durum</th>
                    <th>Ödeme Tarihi</th>
                    <th>Yöntem</th>
                    <th>Fiş No</th>
                    <?php if ($canCreate || $canUpdate || $canDelete || $canPrint): ?><th style="width:150px">İşlem</th><?php endif; ?>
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
            foreach ($installments as $inst):
                [$il, $ic] = $instMap[$inst['status']] ?? ['—','gray'];
                $instPaidAmt   = (float) ($inst['paid_amount'] ?? 0);
                $instRemainAmt = (float) ($inst['remaining_amount'] ?? 0);
                $isOverdue = $inst['status'] === 'overdue'
                    || (in_array($inst['status'], ['pending','partial']) && strtotime($inst['due_date']) < strtotime('today'));
            ?>
                <tr <?= $isOverdue && $inst['status'] !== 'paid' ? 'style="background:rgba(239,68,68,.04)"' : '' ?>>
                    <td class="text-muted fw-600"><?= $inst['installment_no'] ?>.</td>
                    <td class="nowrap <?= $isOverdue && $inst['status'] !== 'paid' ? 'text-danger fw-600' : '' ?>">
                        <?= date('d.m.Y', strtotime($inst['due_date'])) ?>
                    </td>
                    <td class="fw-700">
                        ₺<?= number_format($inst['amount'], 2, ',', '.') ?>
                        <?php if ($inst['status'] !== 'paid' && $instPaidAmt > 0): ?>
                            <br><span class="text-xs" style="color:#16a34a">+₺<?= number_format($instPaidAmt,2,',','.') ?> ödendi<?= (int)($inst['payment_count'] ?? 0) > 1 ? ' (' . (int)$inst['payment_count'] . ' ödeme)' : '' ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= $ic ?> no-dot"><?= $il ?></span>
                        <?php if ($inst['status'] !== 'paid' && $inst['status'] !== 'cancelled' && $instPaidAmt > 0 && $instRemainAmt > 0): ?>
                            <div class="text-xs" style="color:#b45309;margin-top:.2rem">Kalan: ₺<?= number_format($instRemainAmt,2,',','.') ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted nowrap">
                        <?= $inst['payment_date'] ? date('d.m.Y', strtotime($inst['payment_date'])) : '—' ?>
                    </td>
                    <td class="text-muted text-sm">
                        <?= htmlspecialchars(FinanceHelper::paymentMethodLabel($inst['payment_method'] ?? null)) ?>
                    </td>
                    <td class="text-muted text-sm">
                        <?php if (!empty($inst['receipt_no'])): ?>
                            <?= htmlspecialchars($inst['receipt_no']) ?>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <?php if ($canCreate || $canUpdate || $canDelete || $canPrint): ?>
                    <td>
                        <div style="display:flex;gap:.25rem;flex-wrap:wrap;align-items:center">
                        <?php $hasAction = false; ?>
                        <?php if (in_array($inst['status'], ['pending','overdue','partial']) && $canCreate): $hasAction = true; ?>
                            <?php $payTarget = $instRemainAmt > 0 ? $instRemainAmt : (float) $inst['amount']; ?>
                            <button class="btn btn-primary btn-sm"
                                    onclick="openPayModal(<?= (int) $inst['id'] ?>,<?= $payTarget ?>,<?= htmlspecialchars(json_encode(date('d.m.Y', strtotime($inst['due_date'])), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                                <?= ($inst['status'] === 'partial' || $instPaidAmt > 0) ? 'Kalan Al' : 'Ödeme Al' ?>
                            </button>
                        <?php endif; ?>
                        <?php if (!empty($inst['payment_id'])): ?>
                            <?php if ($canUpdate): $hasAction = true; ?>
                            <button class="btn btn-secondary btn-sm"
                                    onclick="openEditModal(<?= (int) $inst['payment_id'] ?>,<?= (float) $inst['amount_paid'] ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_date'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_method'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_receipt_no'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_notes'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                                Düzenle
                            </button>
                            <?php endif; ?>
                            <?php if ($canDelete): $hasAction = true; ?>
                            <button class="btn btn-sm" style="background:rgba(239,68,68,.1);color:#dc2626;border:1px solid rgba(239,68,68,.2)"
                                    onclick="openDeleteModal(<?= (int) $inst['payment_id'] ?>,<?= (int) $inst['installment_no'] ?>)">
                                Sil
                            </button>
                            <?php endif; ?>
                            <?php if ($canPrint): $hasAction = true; ?>
                            <a href="<?= $base ?>/panel/yazdir?type=receipt&id=<?= (int) $inst['payment_id'] ?>" target="_blank"
                               class="btn btn-sm" style="background:rgba(37,99,235,.1);color:#2563eb;border:1px solid rgba(37,99,235,.2)">
                                Makbuz
                            </a>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (!$hasAction): ?>
                            <span class="text-muted text-sm">—</span>
                        <?php endif; ?>
                        </div>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($contract['notes']): ?>
    <div class="card-footer">
        <span class="text-sm text-muted">Not: <?= htmlspecialchars($contract['notes']) ?></span>
    </div>
    <?php endif; ?>
</div>

<?php if ($canCreate): ?>
<!-- ── ÖDEME AL MODAL ───────────────────────────────────────── -->
<div id="payModal" class="modal-backdrop">
    <div class="modal" style="max-width:440px">
        <div class="modal-header">
            <h3 class="modal-title">Ödeme Al — <span id="payModalTitle"></span></h3>
            <button class="modal-close" onclick="closeModal('payModal')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/odeme/kaydet">
            <?= CSRF::field() ?>
            <input type="hidden" name="installment_id" id="payInstallmentId">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label">Ödenen Tutar (₺) <span style="color:red">*</span></label>
                    <input type="number" name="amount_paid" id="payAmount" class="form-control" step="0.01" min="0.01" required>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Ödeme Tarihi</label>
                        <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Yöntem</label>
                        <select name="payment_method" class="form-control">
                            <option value="nakit">Nakit</option>
                            <option value="kart">Kart</option>
                            <option value="havale">Havale</option>
                            <option value="eft">EFT</option>
                            <option value="diger">Diğer</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Fiş / Makbuz No</label>
                    <input type="text" name="receipt_no" class="form-control" placeholder="İsteğe bağlı">
                </div>
                <div class="form-group">
                    <label class="form-label">Not</label>
                    <input type="text" name="notes" class="form-control" placeholder="İsteğe bağlı">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('payModal')">İptal</button>
                <button type="submit" class="btn btn-primary">Ödemeyi Kaydet</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canUpdate): ?>
<!-- ── ÖDEME DÜZENLE MODAL ─────────────────────────────────── -->
<div id="editModal" class="modal-backdrop">
    <div class="modal" style="max-width:440px">
        <div class="modal-header">
            <h3 class="modal-title">Ödeme Düzenle</h3>
            <button class="modal-close" onclick="closeModal('editModal')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" id="editForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="_method" value="POST">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label">Ödenen Tutar (₺) <span style="color:red">*</span></label>
                    <input type="number" name="amount_paid" id="editAmount" class="form-control" step="0.01" min="0.01" required>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Ödeme Tarihi</label>
                        <input type="date" name="payment_date" id="editDate" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Yöntem</label>
                        <select name="payment_method" id="editMethod" class="form-control">
                            <option value="nakit">Nakit</option>
                            <option value="kart">Kart</option>
                            <option value="havale">Havale</option>
                            <option value="eft">EFT</option>
                            <option value="diger">Diğer</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Fiş / Makbuz No</label>
                    <input type="text" name="receipt_no" id="editReceipt" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Not</label>
                    <input type="text" name="notes" id="editNotes" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">İptal</button>
                <button type="submit" class="btn btn-primary">Güncelle</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canDelete): ?>
<!-- ── ÖDEME SİL MODAL ────────────────────────────────────── -->
<div id="deleteModal" class="modal-backdrop">
    <div class="modal" style="max-width:380px">
        <div class="modal-header">
            <h3 class="modal-title" style="color:#dc2626">Ödeme Sil</h3>
            <button class="modal-close" onclick="closeModal('deleteModal')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p style="margin:0"><strong id="deleteModalTitle"></strong> numaralı taksitin ödemesi silinecek ve taksit <em>beklemeye</em> alınacak. Devam edilsin mi?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('deleteModal')">Vazgeç</button>
            <form method="POST" id="deleteForm" style="margin:0">
                <?= CSRF::field() ?>
                <button type="submit" class="btn btn-primary" style="background:#dc2626;border-color:#dc2626">Evet, Sil</button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canCreate || $canUpdate || $canDelete): ?>
<script>
const BASE = '<?= $base ?>';

function closeModal(id) {
    document.getElementById(id).classList.remove('open');
}
function openModal(id) {
    document.getElementById(id).classList.add('open');
}

// Overlay tıklaması ile kapat (null-safe — bazı modaller olmayabilir)
['payModal','editModal','deleteModal'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('click', function(e) {
        if (e.target === this) closeModal(id);
    });
});

<?php if ($canCreate): ?>
function openPayModal(installmentId, amount, label) {
    document.getElementById('payInstallmentId').value = installmentId;
    document.getElementById('payAmount').value        = parseFloat(amount).toFixed(2);
    document.getElementById('payAmount').max          = parseFloat(amount).toFixed(2);
    document.getElementById('payModalTitle').textContent = label + ' — ₺' + parseFloat(amount).toLocaleString('tr-TR', {minimumFractionDigits:2});
    openModal('payModal');
}
<?php endif; ?>

<?php if ($canUpdate): ?>
function openEditModal(paymentId, amount, date, method, receipt, notes) {
    document.getElementById('editForm').action = BASE + '/panel/odeme/' + paymentId + '/guncelle';
    document.getElementById('editAmount').value  = amount;
    document.getElementById('editDate').value    = date;
    document.getElementById('editReceipt').value = receipt;
    document.getElementById('editNotes').value   = notes;
    const sel = document.getElementById('editMethod');
    for (let o of sel.options) o.selected = (o.value === method);
    openModal('editModal');
}
<?php endif; ?>

<?php if ($canDelete): ?>
function openDeleteModal(paymentId, installNo) {
    document.getElementById('deleteForm').action = BASE + '/panel/odeme/' + paymentId + '/sil';
    document.getElementById('deleteModalTitle').textContent = installNo + '. Taksit';
    openModal('deleteModal');
}
<?php endif; ?>
</script>
<?php endif; ?>
