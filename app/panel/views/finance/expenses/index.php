<?php /* Gider Listesi */ ?>
<?php
$canUpdate  = !empty($canUpdate);
$canDelete  = !empty($canDelete);
$hasActions = $canUpdate || $canDelete;
$cashReady  = !empty($cashReady);
$cashAccounts = $cashAccounts ?? [];
$accNames   = [];
foreach ($cashAccounts as $a) { $accNames[(int) $a['id']] = $a['name']; }
// Kasa/banka hesabı seçimi (Finans v2, 5c): yalnız aktif hesaplar; düzenlemede eski pasif hesap JS ile eklenir
$accSelect = static function (string $id) use ($cashAccounts): string {
    $o = '<select name="cash_account_id" id="' . $id . '" class="form-control"' . ($cashAccounts ? ' required' : '') . '>'
       . '<option value="">— Seçin —</option>';
    foreach ($cashAccounts as $a) {
        if ((int) ($a['is_active'] ?? 1) !== 1) { continue; }
        $o .= '<option value="' . (int) $a['id'] . '">' . htmlspecialchars($a['name'], ENT_QUOTES, 'UTF-8') . '</option>';
    }
    return $o . '</select>';
};
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Giderler</h1>
        <div class="text-sm text-muted"><?= $total ?> kayıt
            <?php if (!empty($termRange)): ?>
                · <strong><?= htmlspecialchars($termName) ?></strong> dönemi
                (<?= date('d.m.Y', strtotime($termRange[0])) ?> – <?= date('d.m.Y', strtotime($termRange[1])) ?>)
                · <a href="<?= $base ?>/panel/giderler?tum=1">Tüm dönemleri göster</a>
            <?php else: ?>
                · Tüm dönemler · <a href="<?= $base ?>/panel/giderler">Seçili döneme dön</a>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($canCreate): ?>
    <button class="btn btn-primary" data-modal-open="addExpenseModal">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Gider Ekle
    </button>
    <?php endif; ?>
</div>

<!-- Filtre -->
<form method="GET" action="<?= $base ?>/panel/giderler" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <div style="flex:2;min-width:160px">
            <label class="form-label">Ara</label>
            <input type="text" name="ara" value="<?= htmlspecialchars($search) ?>"
                   class="form-control" placeholder="Açıklama, tedarikçi...">
        </div>
        <div style="flex:1;min-width:140px">
            <label class="form-label">Kategori</label>
            <select name="kategori" class="form-control">
                <option value="0">Tüm Kategoriler</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>" <?= $categoryId == $cat['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex:1;min-width:120px">
            <label class="form-label">Ay</label>
            <input type="month" name="ay" value="<?= htmlspecialchars($month) ?>" class="form-control">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filtrele</button>
            <a href="<?= $base ?>/panel/giderler" class="btn btn-secondary">Temizle</a>
        </div>
    </div>
</form>

<!-- Son 12 Ay Mini Bar -->
<?php if (!empty($monthlySums)): ?>
<div class="card mb-4">
    <div class="card-header"><h2 class="card-title">Aylık Gider Trendi</h2></div>
    <div class="card-body">
        <?php
        $maxSum = max(array_values($monthlySums)) ?: 1;
        $sums   = array_reverse($monthlySums, true);
        ?>
        <div style="display:flex;gap:.75rem;align-items:flex-end;height:80px;overflow-x:auto">
        <?php foreach ($sums as $ay => $toplam):
            $h = round($toplam / $maxSum * 64);
        ?>
            <div style="flex:1;min-width:32px;display:flex;flex-direction:column;align-items:center;gap:.25rem">
                <div style="font-size:.6rem;color:var(--text-muted)">₺<?= number_format($toplam/1000,0)?>K</div>
                <div title="<?= $ay ?>: ₺<?= number_format($toplam,0,',','.') ?>"
                     style="width:100%;height:<?= max(4,$h) ?>px;background:var(--danger);border-radius:3px 3px 0 0;min-height:4px"></div>
                <div style="font-size:.6rem;color:var(--text-muted)"><?= substr($ay,5) ?></div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Tablo -->
<div class="card">
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Tarih</th>
                    <th>Kategori</th>
                    <th>Açıklama</th>
                    <th>Tedarikçi</th>
                    <th>Tutar</th>
                    <th>Yöntem</th>
                    <th>Kaydeden</th>
                    <?php if ($hasActions): ?><th style="width:140px">İşlem</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php
            $methodMap = ['nakit'=>'Nakit','kart'=>'Kart','havale'=>'Havale','eft'=>'EFT','diger'=>'Diğer'];
            if (empty($expenses)): ?>
                <tr><td colspan="<?= $hasActions ? 8 : 7 ?>" class="td-empty">
                    <div class="empty-state"><p>Gider kaydı bulunamadı.</p></div>
                </td></tr>
            <?php else: foreach ($expenses as $e): ?>
                <tr>
                    <td class="nowrap" data-label="Tarih"><?= htmlspecialchars(op_stamp((string) $e['expense_date'], (string) ($e['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="Kategori">
                        <?php if ($e['category_name']): ?>
                        <span class="badge badge-purple no-dot"><?= htmlspecialchars($e['category_name']) ?></span>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-sm" data-label="Açıklama"><?= htmlspecialchars($e['description'] ?? '—') ?></td>
                    <td class="text-muted text-sm" data-label="Tedarikçi"><?= htmlspecialchars($e['vendor'] ?? '—') ?></td>
                    <td class="fw-700" data-label="Tutar">₺<?= number_format($e['amount'], 2, ',', '.') ?></td>
                    <td class="text-muted text-sm" data-label="Yöntem">
                        <?= $e['payment_method'] ? ($methodMap[$e['payment_method']] ?? $e['payment_method']) : '—' ?>
                        <?php if ($cashReady && !empty($e['cash_account_id'])): ?>
                        <div><?= htmlspecialchars($accNames[(int) $e['cash_account_id']] ?? '') ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted text-sm" data-label="Kaydeden">
                        <?= $e['entered_by_first'] ? htmlspecialchars($e['entered_by_first'].' '.$e['entered_by_last']) : '—' ?>
                    </td>
                    <?php if ($hasActions): ?>
                    <td class="td-actions" data-label="İşlem">
                        <div class="d-flex align-center" style="gap:.375rem;flex-wrap:wrap">
                            <?php if ($canUpdate): ?>
                            <button type="button" class="btn btn-secondary btn-sm"
                                    onclick='openEditExpenseModal(<?= (int) $e['id'] ?>, <?= (float) $e['amount'] ?>, <?= htmlspecialchars(json_encode((string) ($e['expense_date'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= (int) ($e['category_id'] ?? 0) ?>, <?= htmlspecialchars(json_encode((string) ($e['description'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string) ($e['vendor'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string) ($e['payment_method'] ?? ''), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= (int) ($e['cash_account_id'] ?? 0) ?>)'>
                                Düzenle
                            </button>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                            <form method="POST" action="<?= $base ?>/panel/gider/<?= (int) $e['id'] ?>/sil" style="margin:0;display:inline">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-sm"
                                        style="background:rgba(239,68,68,.1);color:#dc2626;border:1px solid rgba(239,68,68,.2)"
                                        data-confirm="Bu gider kaydını silmek istediğinize emin misiniz?">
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

    <?php if ($totalPages > 1): ?>
    <div class="card-footer d-flex align-center justify-between">
        <div class="text-sm text-muted">Sayfa <?= $page ?> / <?= $totalPages ?></div>
        <div class="d-flex" style="gap:.375rem">
            <?php for ($p = max(1,$page-2); $p <= min($totalPages,$page+2); $p++): ?>
            <a href="<?= $base ?>/panel/giderler?sayfa=<?= $p ?>&kategori=<?= $categoryId ?>&ay=<?= $month ?>&ara=<?= urlencode($search) ?><?= empty($termRange) ? '&tum=1' : '' ?>"
               class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal: Gider Ekle -->
<?php if ($canCreate): ?>
<div id="addExpenseModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px">
        <div class="modal-header">
            <h3 class="modal-title">Yeni Gider Ekle</h3>
            <button class="modal-close" data-modal-close="addExpenseModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/gider/kaydet">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Tutar (₺) <span class="req">*</span></label>
                        <input type="text" inputmode="decimal" data-money="<?= $cashReady ? 'lira' : '' ?>" name="amount" class="form-control" placeholder="0,00" autocomplete="off" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tarih</label>
                        <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Kategori</label>
                    <select name="category_id" class="form-control">
                        <option value="">— Seçiniz —</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Açıklama</label>
                    <input type="text" name="description" class="form-control" placeholder="Gider açıklaması..." data-upper>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Tedarikçi / Kişi</label>
                        <input type="text" name="vendor" class="form-control" data-upper>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ödeme Yöntemi</label>
                        <select name="payment_method" class="form-control">
                            <option value="">— Seçiniz —</option>
                            <option value="nakit">Nakit</option>
                            <option value="kart">Kart</option>
                            <option value="havale">Havale</option>
                            <option value="eft">EFT</option>
                            <option value="diger">Diğer</option>
                        </select>
                    </div>
                </div>
                <?php if ($cashReady): ?>
                <div class="form-group">
                    <label class="form-label">Ödendiği kasa / banka hesabı<?= $cashAccounts ? ' <span class="req">*</span>' : '' ?></label>
                    <?= $accSelect('addExpAccount') ?>
                    <?php if (!$cashAccounts): ?><div class="form-hint">Hesap tanımlı değil; Finans Ayarları'ndan ekleyebilirsiniz.</div><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="addExpenseModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Gider Düzenle -->
<?php if ($canUpdate): ?>
<div id="editExpenseModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px">
        <div class="modal-header">
            <h3 class="modal-title">Gider Düzenle</h3>
            <button type="button" class="modal-close" data-modal-close="editExpenseModal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" id="editExpenseForm">
            <?= CSRF::field() ?>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:.875rem">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Tutar (₺) <span class="req">*</span></label>
                        <input type="text" inputmode="decimal" data-money="<?= $cashReady ? 'lira' : '' ?>" name="amount" id="editExpAmount" class="form-control" autocomplete="off" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tarih</label>
                        <input type="date" name="expense_date" id="editExpDate" class="form-control" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Kategori</label>
                    <select name="category_id" id="editExpCategory" class="form-control">
                        <option value="">— Seçiniz —</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Açıklama</label>
                    <input type="text" name="description" id="editExpDesc" class="form-control" placeholder="Gider açıklaması..." data-upper>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Tedarikçi / Kişi</label>
                        <input type="text" name="vendor" id="editExpVendor" class="form-control" data-upper>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ödeme Yöntemi</label>
                        <select name="payment_method" id="editExpMethod" class="form-control">
                            <option value="">— Seçiniz —</option>
                            <option value="nakit">Nakit</option>
                            <option value="kart">Kart</option>
                            <option value="havale">Havale</option>
                            <option value="eft">EFT</option>
                            <option value="diger">Diğer</option>
                        </select>
                    </div>
                </div>
                <?php if ($cashReady): ?>
                <div class="form-group">
                    <label class="form-label">Ödendiği kasa / banka hesabı<?= $cashAccounts ? ' <span class="req">*</span>' : '' ?></label>
                    <?= $accSelect('editExpAccount') ?>
                    <div class="form-hint">Tarihi kapatılmış kasa gününe düşen gider değiştirilemez; önce gün yeniden açılmalı.</div>
                </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="editExpenseModal">İptal</button>
                <button type="submit" class="btn btn-primary">Güncelle</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditExpenseModal(id, amount, date, categoryId, description, vendor, method, accountId) {
    document.getElementById('editExpenseForm').action = '<?= $base ?>/panel/gider/' + id + '/guncelle';
    document.getElementById('editExpAmount').value    = window.btMoney.format(<?= $cashReady ? 'Math.round(parseFloat(amount))' : 'parseFloat(amount)' ?>);
    document.getElementById('editExpDate').value      = date || '';
    document.getElementById('editExpCategory').value  = categoryId ? String(categoryId) : '';
    document.getElementById('editExpDesc').value      = description || '';
    document.getElementById('editExpVendor').value    = vendor || '';
    document.getElementById('editExpMethod').value    = method || '';
    var acc = document.getElementById('editExpAccount');
    if (acc) {
        var names = <?= json_encode((object) array_map('strval', $accNames), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
        if (accountId && !acc.querySelector('option[value="' + accountId + '"]') && names[accountId]) {
            var o = document.createElement('option'); o.value = accountId; o.textContent = names[accountId] + ' (pasif)'; acc.appendChild(o);
        }
        acc.value = accountId ? String(accountId) : '';
    }
    btModal.open('editExpenseModal');
}
</script>
<?php endif; ?>

<script src="<?= $base ?>/assets/panel/js/finance-cash.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-cash.js') ?>" defer></script>
