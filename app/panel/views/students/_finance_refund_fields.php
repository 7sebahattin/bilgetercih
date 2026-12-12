<?php
/**
 * Geri ödeme alanları (Geri ödeme ve Kaydı kapat pencerelerinde ortak).
 * Beklenen: $methods, $accounts, $selectOptions, $accountOptions, $h; $closeMode (true: kapat penceresi, gerekçe ayrıca sorulur)
 */
$closeMode = !empty($closeMode);
$px  = $closeMode ? 'finCloseR' : 'finRef';
$req = $closeMode ? '' : ' required';
?>
<div class="form-row cols-2">
    <div class="form-group">
        <label class="form-label" for="<?= $px ?>Amount">İade tutarı (₺)</label>
        <input type="text" inputmode="decimal" data-money="lira" id="<?= $px ?>Amount" name="refund_amount" class="form-control"<?= $req ?> placeholder="ör. 10.000,00">
    </div>
    <div class="form-group">
        <label class="form-label" for="<?= $px ?>Date">Tarih</label>
        <input type="date" id="<?= $px ?>Date" name="refund_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="<?= $px ?>Method">Ödeme yöntemi</label>
        <select id="<?= $px ?>Method" name="refund_method_id" class="form-control" data-fin-method="<?= $px ?>Account"><?= $selectOptions($methods) ?></select>
    </div>
    <div class="form-group">
        <label class="form-label" for="<?= $px ?>Account">Çıkış yapılan hesap</label>
        <select id="<?= $px ?>Account" name="refund_account_id" class="form-control"><?= $accountOptions($accounts) ?></select>
    </div>
</div>
<?php if (!$closeMode): ?>
<div class="form-group">
    <label class="form-label" for="finRefReason">Gerekçe</label>
    <input type="text" id="finRefReason" name="reason" data-upper class="form-control" maxlength="500" required minlength="3" placeholder="ÖR. FAZLA ÖDEME İADESİ">
</div>
<?php endif; ?>
