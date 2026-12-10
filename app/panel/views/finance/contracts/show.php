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
        <?php if ($canUpdate && $contract['status'] !== 'cancelled'): ?>
        <button type="button" class="btn btn-secondary btn-sm" onclick="openContractEditModal()">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 style="margin-right:3px"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            Sözleşme Düzenle
        </button>
        <?php endif; ?>
        <?php if (!empty($canCancel) && $contract['status'] !== 'cancelled'): ?>
        <button type="button" class="btn btn-sm"
                style="background:rgba(239,68,68,.1);color:#dc2626;border:1px solid rgba(239,68,68,.25)"
                onclick="btModal.open('cancelContractModal')">
            İptal Et
        </button>
        <?php endif; ?>
        <a href="<?= $base ?>/panel/yazdir?type=ekstre&student_id=<?= $contract['student_id'] ?>"
           target="_blank" class="btn btn-secondary btn-sm">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 style="margin-right:3px"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            Finansal Ekstre
        </a>
    </div>
</div>

<!-- Özet Kartlar -->
<div class="stats-grid stats-grid-4" style="margin-bottom:1rem">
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
                    <?php if ($canCreate || $canUpdate || $canDelete || $canPrint): ?><th style="width:220px">İşlem</th><?php endif; ?>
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
                    <td class="td-actions">
                        <div style="display:flex;gap:.25rem;flex-wrap:wrap;align-items:center">
                        <?php $hasAction = false; ?>
                        <?php if (in_array($inst['status'], ['pending','overdue','partial'], true) && $canCreate): $hasAction = true; ?>
                            <?php $payTarget = $instRemainAmt > 0 ? $instRemainAmt : (float) $inst['amount']; ?>
                            <button type="button" class="btn btn-primary btn-sm"
                                    onclick="openPayModal(<?= (int) $inst['id'] ?>,<?= $payTarget ?>,<?= htmlspecialchars(json_encode(date('d.m.Y', strtotime($inst['due_date'])), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                                <?= ($inst['status'] === 'partial' || $instPaidAmt > 0) ? 'Kalan Al' : 'Ödeme Al' ?>
                            </button>
                        <?php endif; ?>
                        <?php if (in_array($inst['status'], ['pending','overdue','partial'], true) && $canUpdate && $contract['status'] !== 'cancelled'): $hasAction = true; ?>
                            <button type="button" class="btn btn-secondary btn-sm"
                                    onclick="openInstEditModal(<?= (int) $inst['id'] ?>,<?= htmlspecialchars(json_encode((string) $inst['due_date'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>,<?= (float) $inst['amount'] ?>,<?= $instPaidAmt ?>,<?= (int) $inst['installment_no'] ?>)">
                                Tarih/Tutar Düzenle
                            </button>
                        <?php endif; ?>
                        <?php if (!empty($inst['payment_id'])): ?>
                            <?php if ($canUpdate): $hasAction = true; ?>
                            <button type="button" class="btn btn-secondary btn-sm"
                                    onclick="openEditModal(<?= (int) $inst['payment_id'] ?>,<?= (float) $inst['amount_paid'] ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_date'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_method'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_receipt_no'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>,<?= htmlspecialchars(json_encode((string) ($inst['payment_notes'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                                Ödeme Düzenle
                            </button>
                            <?php endif; ?>
                            <?php if ($canDelete): $hasAction = true; ?>
                            <button type="button" class="btn btn-sm" style="background:rgba(239,68,68,.1);color:#dc2626;border:1px solid rgba(239,68,68,.2)"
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

<?php if ($canUpdate && $contract['status'] !== 'cancelled'): ?>
<!-- ── SÖZLEŞME DÜZENLE MODAL ──────────────────────────────── -->
<div id="editContractModal" class="modal-backdrop">
    <div class="modal" style="max-width:500px">
        <div class="modal-header">
            <h3 class="modal-title">Sözleşme Düzenle — #<?= (int) $contract['id'] ?></h3>
            <button type="button" class="modal-close" data-modal-close="editContractModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/sozlesme/<?= (int) $contract['id'] ?>/guncelle">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Toplam Ücret (₺) <span class="req">*</span></label>
                        <input type="number" name="total_amount" id="editContractTotal" class="form-control"
                               step="0.01" min="0.01" required
                               value="<?= htmlspecialchars(number_format((float) $contract['total_amount'], 2, '.', '')) ?>"
                               oninput="calcContractEditNet()">
                    </div>
                    <div class="form-group">
                        <label class="form-label">İndirim (₺)</label>
                        <input type="number" name="discount_amount" id="editContractDiscount" class="form-control"
                               step="0.01" min="0"
                               value="<?= htmlspecialchars(number_format((float) $contract['discount_amount'], 2, '.', '')) ?>"
                               oninput="calcContractEditNet()">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Net Tutar</label>
                    <div class="form-control" id="editContractNetDisplay"
                         style="background:var(--content-bg);font-weight:700;color:var(--primary)">
                        ₺<?= number_format((float) $contract['net_amount'], 2, ',', '.') ?>
                    </div>
                    <?php if ($totalPaid > 0): ?>
                    <div class="form-hint">Ödenmiş toplam tutar: ₺<?= number_format($totalPaid, 2, ',', '.') ?> (net tutar bunun altına düşemez).</div>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label class="form-label">Kurum Sınıfı</label>
                    <select name="class_id" class="form-control">
                        <option value="">— Seçiniz —</option>
                        <?php foreach (($classes ?? []) as $cl): ?>
                        <option value="<?= (int) $cl['id'] ?>" <?= (int) ($contract['class_id'] ?? 0) === (int) $cl['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cl['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Başlangıç Tarihi <span class="req">*</span></label>
                        <input type="date" name="start_date" class="form-control" required
                               value="<?= htmlspecialchars((string) $contract['start_date']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Bitiş Tarihi</label>
                        <input type="date" name="end_date" class="form-control"
                               value="<?= htmlspecialchars((string) ($contract['end_date'] ?? '')) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Notlar</label>
                    <textarea name="notes" class="form-control" rows="2"><?= htmlspecialchars((string) ($contract['notes'] ?? '')) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="editContractModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<!-- ── TAKSİT TARİH / TUTAR DÜZENLE MODAL ──────────────────── -->
<div id="editInstallmentModal" class="modal-backdrop">
    <div class="modal" style="max-width:440px">
        <div class="modal-header">
            <h3 class="modal-title">Taksit Düzenle — <span id="editInstTitle"></span></h3>
            <button type="button" class="modal-close" data-modal-close="editInstallmentModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" id="editInstForm">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label">Vade Tarihi <span class="req">*</span></label>
                    <input type="date" name="due_date" id="editInstDueDate" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Taksit Tutarı (₺) <span class="req">*</span></label>
                    <input type="number" name="amount" id="editInstAmount" class="form-control" step="0.01" min="0.01" required>
                    <div class="form-hint" id="editInstPaidHint" style="display:none"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="editInstallmentModal">İptal</button>
                <button type="submit" class="btn btn-primary">Güncelle</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($canCancel) && $contract['status'] !== 'cancelled'): ?>
<!-- ── SÖZLEŞME İPTAL MODAL ────────────────────────────────── -->
<div id="cancelContractModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px">
        <div class="modal-header">
            <h3 class="modal-title" style="color:#dc2626">Sözleşmeyi İptal Et</h3>
            <button type="button" class="modal-close" data-modal-close="cancelContractModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p style="margin:0 0 .5rem"><strong>Sözleşme #<?= (int) $contract['id'] ?></strong> iptal durumuna alınacaktır.</p>
            <p class="text-sm text-muted" style="margin:0">Ödenmemiş (bekleyen/gecikmiş) taksitler iptal edilecek, ödenmiş taksitlere dokunulmayacaktır. Devam edilsin mi?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close="cancelContractModal">Vazgeç</button>
            <form method="POST" action="<?= $base ?>/panel/sozlesme/<?= (int) $contract['id'] ?>/iptal" style="margin:0">
                <?= CSRF::field() ?>
                <button type="submit" class="btn btn-primary" style="background:#dc2626;border-color:#dc2626">Evet, İptal Et</button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canCreate || $canUpdate || $canDelete || !empty($canCancel)): ?>
<script>
const BASE = '<?= $base ?>';

<?php if ($canCreate): ?>
function openPayModal(installmentId, amount, label) {
    document.getElementById('payInstallmentId').value = installmentId;
    document.getElementById('payAmount').value        = parseFloat(amount).toFixed(2);
    document.getElementById('payAmount').max          = parseFloat(amount).toFixed(2);
    document.getElementById('payModalTitle').textContent = label + ' — ₺' + parseFloat(amount).toLocaleString('tr-TR', {minimumFractionDigits:2});
    btModal.open('payModal');
}
<?php endif; ?>

<?php if ($canUpdate): ?>
function openContractEditModal() {
    calcContractEditNet();
    btModal.open('editContractModal');
}

function calcContractEditNet() {
    const totalEl = document.getElementById('editContractTotal');
    const discEl  = document.getElementById('editContractDiscount');
    const outEl   = document.getElementById('editContractNetDisplay');
    if (!totalEl || !discEl || !outEl) return;
    const total = parseFloat(totalEl.value) || 0;
    const disc  = parseFloat(discEl.value)  || 0;
    const net   = Math.max(0, total - disc);
    outEl.textContent = '₺' + net.toLocaleString('tr-TR', {minimumFractionDigits:2});
}

function openInstEditModal(instId, dueDate, amount, paidAmount, installNo) {
    document.getElementById('editInstForm').action = BASE + '/panel/taksit/' + instId + '/guncelle';
    document.getElementById('editInstTitle').textContent = installNo + '. Taksit';
    document.getElementById('editInstDueDate').value = dueDate;
    const amtEl  = document.getElementById('editInstAmount');
    const hintEl = document.getElementById('editInstPaidHint');
    amtEl.value  = parseFloat(amount).toFixed(2);
    const paid   = parseFloat(paidAmount) || 0;
    amtEl.min    = paid > 0 ? paid.toFixed(2) : '0.01';
    if (paid > 0) {
        hintEl.textContent = 'Ödenmiş tutar: ₺' + paid.toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' (tutar bunun altına düşemez).';
        hintEl.style.display = 'block';
    } else {
        hintEl.style.display = 'none';
    }
    btModal.open('editInstallmentModal');
}

function openEditModal(paymentId, amount, date, method, receipt, notes) {
    document.getElementById('editForm').action = BASE + '/panel/odeme/' + paymentId + '/guncelle';
    document.getElementById('editAmount').value  = amount;
    document.getElementById('editDate').value    = date;
    document.getElementById('editReceipt').value = receipt;
    document.getElementById('editNotes').value   = notes;
    const sel = document.getElementById('editMethod');
    for (let o of sel.options) o.selected = (o.value === method);
    btModal.open('editModal');
}
<?php endif; ?>

<?php if ($canDelete): ?>
function openDeleteModal(paymentId, installNo) {
    document.getElementById('deleteForm').action = BASE + '/panel/odeme/' + paymentId + '/sil';
    document.getElementById('deleteModalTitle').textContent = installNo + '. Taksit';
    btModal.open('deleteModal');
}
<?php endif; ?>
</script>
<?php endif; ?>
