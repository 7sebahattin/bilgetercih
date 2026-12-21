<?php /* Maaş Yönetimi */ ?>
<?php
$canUpdate  = !empty($canUpdate);
$canDelete  = !empty($canDelete);
$hasActions = $canUpdate || $canDelete;
$cashReady  = !empty($cashReady);
$cashAccounts = $cashAccounts ?? [];
$accNames   = [];
$activeAcc  = [];
foreach ($cashAccounts as $a) {
    $accNames[(int) $a['id']] = $a['name'];
    if ((int) ($a['is_active'] ?? 1) === 1) { $activeAcc[] = $a; }
}
// Ödenen maaşın çıktığı kasa/banka hesabı (Finans v2, 5c)
$accSelect = static function (string $id) use ($activeAcc): string {
    $o = '<select name="cash_account_id" id="' . $id . '" class="form-control"><option value="">— Seçin —</option>';
    foreach ($activeAcc as $a) {
        $o .= '<option value="' . (int) $a['id'] . '">' . htmlspecialchars($a['name'], ENT_QUOTES, 'UTF-8') . '</option>';
    }
    return $o . '</select>';
};
$payModal = $cashReady && $activeAcc;
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Maaşlar</h1>
        <div class="text-sm text-muted"><?= htmlspecialchars((string) $month, ENT_QUOTES, 'UTF-8') ?> dönemi</div>
    </div>
    <?php if ($canCreate): ?>
    <button class="btn btn-primary" data-modal-open="addSalaryModal">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Maaş Ekle
    </button>
    <?php endif; ?>
</div>

<!-- Ay Seçici -->
<form method="GET" action="<?= $base ?>/panel/maaslar" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:1;min-width:140px">
            <label class="form-label">Dönem</label>
            <input type="month" name="ay" value="<?= htmlspecialchars($month) ?>" class="form-control">
        </div>
        <div style="flex:2;min-width:180px">
            <label class="form-label">Personel Ara</label>
            <input type="text" name="ara" value="<?= htmlspecialchars($search) ?>"
                   class="form-control" placeholder="Ad soyad...">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Göster</button>
        </div>
    </div>
</form>

<!-- Özet -->
<div class="stats-grid stats-grid-4" style="margin-bottom:1rem">
    <div class="stat-card blue">
        <div class="stat-card-label">Toplam Net Maaş</div>
        <div class="stat-card-value">₺<?= number_format($summary['toplam_net'] ?? 0, 0, ',', '.') ?></div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Ödenen</div>
        <div class="stat-card-value">₺<?= number_format($summary['odenen'] ?? 0, 0, ',', '.') ?></div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Bekleyen</div>
        <div class="stat-card-value">₺<?= number_format($summary['bekleyen'] ?? 0, 0, ',', '.') ?></div>
    </div>
    <div class="stat-card purple">
        <div class="stat-card-label">Personel Sayısı</div>
        <div class="stat-card-value"><?= (int)($summary['personel_sayisi'] ?? 0) ?></div>
    </div>
</div>

<!-- Tablo -->
<div class="card">
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Personel</th>
                    <th>Rol</th>
                    <th>Dönem</th>
                    <th>Baz Maaş</th>
                    <th>Prim</th>
                    <th>Kesinti</th>
                    <th>Net Maaş</th>
                    <th>Durum</th>
                    <?php if ($hasActions): ?><th style="width:220px">İşlem</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($salaries)): ?>
                <tr><td colspan="<?= $hasActions ? 9 : 8 ?>" class="td-empty">
                    <div class="empty-state">
                        <p>Bu dönem için maaş kaydı bulunamadı.</p>
                    </div>
                </td></tr>
            <?php else: foreach ($salaries as $s): ?>
                <tr>
                    <td data-label="Personel">
                        <div class="fw-600"><?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?></div>
                    </td>
                    <td data-label="Rol">
                        <span class="badge badge-blue no-dot"><?= htmlspecialchars($s['role_label']) ?></span>
                    </td>
                    <td class="text-muted" data-label="Dönem"><?= htmlspecialchars($s['month']) ?></td>
                    <td data-label="Baz Maaş">₺<?= number_format($s['base_salary'], 2, ',', '.') ?></td>
                    <td class="<?= $s['bonus'] > 0 ? 'text-success' : 'text-muted' ?>" data-label="Prim">
                        <?= $s['bonus'] > 0 ? '+₺'.number_format($s['bonus'],2,',','.') : '—' ?>
                    </td>
                    <td class="<?= $s['deduction'] > 0 ? 'text-danger' : 'text-muted' ?>" data-label="Kesinti">
                        <?= $s['deduction'] > 0 ? '-₺'.number_format($s['deduction'],2,',','.') : '—' ?>
                    </td>
                    <td class="fw-700" data-label="Net Maaş">₺<?= number_format($s['net_salary'], 2, ',', '.') ?></td>
                    <td data-label="Durum">
                        <div>
                        <?php if ($s['paid']): ?>
                        <span class="badge badge-green no-dot">Ödendi</span>
                        <?php if ($s['paid_date']): ?>
                        <div class="text-xs text-muted"><?= date('d.m.Y', strtotime($s['paid_date'])) ?></div>
                        <?php endif; ?>
                        <?php if ($cashReady && !empty($s['cash_account_id'])): ?>
                        <div class="text-xs text-muted"><?= htmlspecialchars($accNames[(int) $s['cash_account_id']] ?? '') ?></div>
                        <?php endif; ?>
                        <?php else: ?>
                        <span class="badge badge-amber no-dot">Bekliyor</span>
                        <?php endif; ?>
                        </div>
                    </td>
                    <?php if ($hasActions): ?>
                    <td class="td-actions" data-label="İşlem">
                        <div class="d-flex align-center" style="gap:.375rem;flex-wrap:wrap">
                            <?php if ($canUpdate && empty($s['paid']) && $payModal): ?>
                            <button type="button" class="btn btn-sm"
                                    style="background:rgba(22,163,74,.12);color:#15803d;border:1px solid rgba(22,163,74,.25)"
                                    onclick='openPaySalaryModal(<?= (int) $s['id'] ?>, <?= htmlspecialchars(json_encode((string) ($s['first_name'].' '.$s['last_name']), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= (float) $s['net_salary'] ?>)'>
                                ✓ Ödendi
                            </button>
                            <?php elseif ($canUpdate && empty($s['paid'])): ?>
                            <form method="POST" action="<?= $base ?>/panel/maas/<?= (int) $s['id'] ?>/ode" style="margin:0;display:inline">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-sm"
                                        style="background:rgba(22,163,74,.12);color:#15803d;border:1px solid rgba(22,163,74,.25)">
                                    ✓ Ödendi
                                </button>
                            </form>
                            <?php endif; ?>
                            <?php if ($canUpdate): ?>
                            <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openEditSalaryModal(<?= (int) $s['id'] ?>, <?= htmlspecialchars(json_encode((string) ($s['first_name'].' '.$s['last_name']), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string) $s['month'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= (float) $s['base_salary'] ?>, <?= (float) $s['bonus'] ?>, <?= (float) $s['deduction'] ?>, <?= !empty($s['paid']) ? 1 : 0 ?>, <?= htmlspecialchars(json_encode((string) ($s['paid_date'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string) ($s['notes'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= (int) ($s['cash_account_id'] ?? 0) ?>)'>
                                Düzenle
                            </button>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                            <form method="POST" action="<?= $base ?>/panel/maas/<?= (int) $s['id'] ?>/sil" style="margin:0;display:inline">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-sm"
                                        style="background:rgba(239,68,68,.1);color:#dc2626;border:1px solid rgba(239,68,68,.2)"
                                        data-confirm="Bu maaş kaydını silmek istediğinize emin misiniz?">
                                    Sil
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Maaş Ekle -->
<?php if ($canCreate): ?>
<div id="addSalaryModal" class="modal-backdrop">
    <div class="modal" style="max-width:500px">
        <div class="modal-header">
            <h3 class="modal-title">Maaş Kaydı Ekle</h3>
            <button class="modal-close" data-modal-close="addSalaryModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/maas/kaydet">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-group">
                    <label class="form-label">Personel <span class="req">*</span></label>
                    <select name="user_id" class="form-control" required>
                        <option value="">— Seçiniz —</option>
                        <?php foreach ($staff as $st): ?>
                        <option value="<?= $st['id'] ?>">
                            <?= htmlspecialchars($st['first_name'].' '.$st['last_name']) ?>
                            (<?= htmlspecialchars($st['role_label']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Dönem <span class="req">*</span></label>
                        <input type="month" name="month" class="form-control" value="<?= htmlspecialchars((string) $month, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Baz Maaş (₺) <span class="req">*</span></label>
                        <input type="text" inputmode="decimal" data-money name="base_salary" class="form-control" autocomplete="off" placeholder="0,00" required
                               oninput="calcNet()">
                    </div>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Prim (₺)</label>
                        <input type="text" inputmode="decimal" data-money name="bonus" class="form-control" autocomplete="off" value="0,00"
                               oninput="calcNet()">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kesinti (₺)</label>
                        <input type="text" inputmode="decimal" data-money name="deduction" class="form-control" autocomplete="off" value="0,00"
                               oninput="calcNet()">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Net Maaş</label>
                    <div class="form-control" id="salaryNetDisplay"
                         style="background:var(--content-bg);font-weight:700;color:var(--primary)">₺0,00</div>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group d-flex align-center" style="gap:.5rem;padding-top:1.5rem">
                        <input type="checkbox" name="paid" id="salaryPaid" value="1" style="width:18px;height:18px">
                        <label for="salaryPaid" class="form-label" style="margin:0;cursor:pointer">Ödendi olarak işaretle</label>
                    </div>
                    <div class="form-group" id="paidDateGroup" style="display:none">
                        <label class="form-label">Ödeme Tarihi</label>
                        <input type="date" name="paid_date" class="form-control" value="<?= date('Y-m-d') ?>">
                        <?php if ($cashReady): ?>
                        <label class="form-label" style="margin-top:.5rem">Çıktığı hesap<?= $activeAcc ? ' <span class="req">*</span>' : '' ?></label>
                        <?= $accSelect('addSalAccount') ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Notlar</label>
                    <input type="text" name="notes" class="form-control" data-upper>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="addSalaryModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<script>
function calcNet() {
    const scope = document.getElementById('addSalaryModal');
    if (!scope) return;
    const base = window.btMoney.parse(scope.querySelector('[name=base_salary]').value);
    const bonus = window.btMoney.parse(scope.querySelector('[name=bonus]').value);
    const ded = window.btMoney.parse(scope.querySelector('[name=deduction]').value);
    const net = base + bonus - ded;
    document.getElementById('salaryNetDisplay').textContent = '₺'+net.toLocaleString('tr-TR',{minimumFractionDigits:2});
}
document.getElementById('salaryPaid').addEventListener('change', function() {
    document.getElementById('paidDateGroup').style.display = this.checked ? 'block' : 'none';
});
</script>
<?php endif; ?>

<!-- Modal: Maaş Düzenle -->
<?php if ($canUpdate): ?>
<div id="editSalaryModal" class="modal-backdrop">
    <div class="modal" style="max-width:500px">
        <div class="modal-header">
            <h3 class="modal-title">Maaş Düzenle — <span id="editSalaryStaffName"></span></h3>
            <button type="button" class="modal-close" data-modal-close="editSalaryModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" id="editSalaryForm">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Dönem <span class="req">*</span></label>
                        <input type="month" name="month" id="editSalMonth" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Baz Maaş (₺) <span class="req">*</span></label>
                        <input type="text" inputmode="decimal" data-money name="base_salary" id="editSalBase" class="form-control" autocomplete="off" placeholder="0,00" required
                               oninput="calcEditSalNet()">
                    </div>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Prim (₺)</label>
                        <input type="text" inputmode="decimal" data-money name="bonus" id="editSalBonus" class="form-control" autocomplete="off" value="0,00"
                               oninput="calcEditSalNet()">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kesinti (₺)</label>
                        <input type="text" inputmode="decimal" data-money name="deduction" id="editSalDed" class="form-control" autocomplete="off" value="0,00"
                               oninput="calcEditSalNet()">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Net Maaş</label>
                    <div class="form-control" id="editSalaryNetDisplay"
                         style="background:var(--content-bg);font-weight:700;color:var(--primary)">₺0,00</div>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group d-flex align-center" style="gap:.5rem;padding-top:1.5rem">
                        <input type="checkbox" name="paid" id="editSalPaid" value="1" style="width:18px;height:18px">
                        <label for="editSalPaid" class="form-label" style="margin:0;cursor:pointer">Ödendi</label>
                    </div>
                    <div class="form-group" id="editPaidDateGroup" style="display:none">
                        <label class="form-label">Ödeme Tarihi</label>
                        <input type="date" name="paid_date" id="editSalPaidDate" class="form-control" value="<?= date('Y-m-d') ?>">
                        <?php if ($cashReady): ?>
                        <label class="form-label" style="margin-top:.5rem">Çıktığı hesap<?= $activeAcc ? ' <span class="req">*</span>' : '' ?></label>
                        <?= $accSelect('editSalAccount') ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Notlar</label>
                    <input type="text" name="notes" id="editSalNotes" class="form-control" data-upper>
                    <?php if ($cashReady): ?><div class="form-hint">Kapatılmış kasa gününe düşen ödeme değiştirilemez; önce gün yeniden açılmalı.</div><?php endif; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="editSalaryModal">İptal</button>
                <button type="submit" class="btn btn-primary">Güncelle</button>
            </div>
        </form>
    </div>
</div>

<script>
function calcEditSalNet() {
    const base  = window.btMoney.parse(document.getElementById('editSalBase').value)  || 0;
    const bonus = window.btMoney.parse(document.getElementById('editSalBonus').value) || 0;
    const ded   = window.btMoney.parse(document.getElementById('editSalDed').value)   || 0;
    const net   = base + bonus - ded;
    document.getElementById('editSalaryNetDisplay').textContent = '₺' + net.toLocaleString('tr-TR', {minimumFractionDigits:2});
}
document.getElementById('editSalPaid').addEventListener('change', function() {
    document.getElementById('editPaidDateGroup').style.display = this.checked ? 'block' : 'none';
});
function openEditSalaryModal(id, staffName, month, base, bonus, ded, paid, paidDate, notes, accountId) {
    var acc = document.getElementById('editSalAccount');
    if (acc) {
        var names = <?= json_encode((object) array_map('strval', $accNames), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
        if (accountId && !acc.querySelector('option[value="' + accountId + '"]') && names[accountId]) {
            var o = document.createElement('option'); o.value = accountId; o.textContent = names[accountId] + ' (pasif)'; acc.appendChild(o);
        }
        acc.value = accountId ? String(accountId) : '';
    }
    document.getElementById('editSalaryForm').action = '<?= $base ?>/panel/maas/' + id + '/guncelle';
    document.getElementById('editSalaryStaffName').textContent = staffName || '';
    document.getElementById('editSalMonth').value    = month || '';
    document.getElementById('editSalBase').value     = window.btMoney.format(parseFloat(base) || 0);
    document.getElementById('editSalBonus').value    = window.btMoney.format(parseFloat(bonus) || 0);
    document.getElementById('editSalDed').value      = window.btMoney.format(parseFloat(ded) || 0);
    document.getElementById('editSalNotes').value    = notes || '';
    const paidEl = document.getElementById('editSalPaid');
    paidEl.checked = Boolean(paid);
    document.getElementById('editSalPaidDate').value = paidDate || '<?= date('Y-m-d') ?>';
    document.getElementById('editPaidDateGroup').style.display = paidEl.checked ? 'block' : 'none';
    calcEditSalNet();
    btModal.open('editSalaryModal');
}
</script>
<?php endif; ?>

<?php if ($canUpdate && $payModal): ?>
<!-- Modal: Maaşı öde (kasa/banka hesabı ile; Finans v2, 5c) -->
<div id="paySalaryModal" class="modal-backdrop">
    <div class="modal" style="max-width:420px">
        <div class="modal-header">
            <h3 class="modal-title">Maaşı öde — <span id="paySalName"></span></h3>
            <button type="button" class="modal-close" data-modal-close="paySalaryModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" id="paySalaryForm">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="text-sm">Net maaş: <strong id="paySalNet"></strong></div>
                <div class="form-group">
                    <label class="form-label">Ödeme tarihi</label>
                    <input type="date" name="paid_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Çıktığı hesap <span class="req">*</span></label>
                    <?= str_replace('<select ', '<select required ', $accSelect('paySalAccount')) ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="paySalaryModal">İptal</button>
                <button type="submit" class="btn btn-primary">Ödendi olarak kaydet</button>
            </div>
        </form>
    </div>
</div>
<script>
function openPaySalaryModal(id, staffName, net) {
    document.getElementById('paySalaryForm').action = '<?= $base ?>/panel/maas/' + id + '/ode';
    document.getElementById('paySalName').textContent = staffName || '';
    document.getElementById('paySalNet').textContent = '₺' + Number(net || 0).toLocaleString('tr-TR', {minimumFractionDigits: 2});
    btModal.open('paySalaryModal');
}
</script>
<?php endif; ?>
<script src="<?= $base ?>/assets/panel/js/finance-cash.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-cash.js') ?>" defer></script>
