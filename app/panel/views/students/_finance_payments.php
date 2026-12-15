<?php
/**
 * Öğrenci kartı → Finans → Ödemeler (Finans v2, Aşama 5b)
 * _finance_v2.php içinden çağrılır. Beklenen: $fin, $pay, $contract, $can, $sid, $base, $h, $money, $isClosed, $isFinal
 *
 * Ödeme al (çoklu satıra dağıtım, fazlası avans; v50: sol altta turuncu Geri ödeme) · Geri ödeme · Makbuz yazdır (A5) · WhatsApp'ta resim · Hesap ekstresi
 */
$ledger     = $pay['ledger'];
$accounts   = $pay['accounts'];
$methods    = $pay['methods'];
$party      = $pay['party'];
$refundable = (int) $pay['refundable'];
$hasAcc     = count($accounts) > 0;
$finBase    = $base . '/panel/ogrenci/' . $sid . '/finans';
$newPay     = (int) ($_GET['makbuz'] ?? 0);
$newRefund  = (int) ($_GET['iade'] ?? 0);
$canPay     = $can['pay'] && !$isClosed;
$canRefund  = $can['refund'] && !$isClosed && $refundable > 0;
// 5d: veliye elle SMS (kart çalışmışsa ve finance_sms yetkisi varsa)
$canSms     = false;
try {
    $canSms = class_exists('FinanceReminders') && FinanceReminders::ready(Database::getInstance()->getConnection())
        && Auth::roleGate(['admin', 'yonetici', 'muhasebe', 'kurucu']) && Auth::can('finance_sms');
} catch (\Throwable $e) {
    $canSms = false;
}

$payData = [
    'open'     => array_map(static fn(array $o): array => [
        'id'    => $o['id'],
        'label' => FinanceV2::rowLabel($o['kind'], $o['installment_no']),
        'due'   => date('d.m.Y', strtotime($o['due_date'])),
        'rem'   => $o['remaining'],
    ], $pay['open']),
    'base'     => $finBase,
    'student'  => trim($student['first_name'] . ' ' . $student['last_name']),
    'guardian' => $party['guardian']['name'],
    'phone'    => $party['guardian']['phone'],
    'logo'     => $base . '/assets/Logo.png',
    'isFinal'  => $isFinal,
];
$selectOptions = static function (array $methods) use ($h): string {
    $out = '';
    foreach ($methods as $m) {
        $out .= '<option value="' . (int) $m['id'] . '" data-account="' . (int) ($m['default_account_id'] ?? 0) . '">' . $h($m['name']) . '</option>';
    }
    return $out;
};
// v43: ödeme yöntemi seçmeli kutu yerine düğme (radyo); Nakit seçili gelir, yoksa ilk yöntem.
$methodChecked = 0;
foreach ($methods as $m) {
    if (($m['code'] ?? '') === 'nakit') {
        $methodChecked = (int) $m['id'];
        break;
    }
}
if (!$methodChecked && $methods) {
    $methodChecked = (int) $methods[0]['id'];
}
$methodButtons = static function (array $methods) use ($h, $methodChecked): string {
    $out = '';
    foreach ($methods as $m) {
        $mid = (int) $m['id'];
        $out .= '<label class="fin-method-btn"><input type="radio" name="payment_method_id" value="' . $mid . '" required'
            . ' data-account="' . (int) ($m['default_account_id'] ?? 0) . '" data-code="' . $h((string) ($m['code'] ?? '')) . '"'
            . ($mid === $methodChecked ? ' checked' : '') . '><span>' . $h($m['name']) . '</span></label>';
    }
    return $out;
};
// e-Arşiv aç/kapa (kredi kartı / havale seçilince ödeme penceresinde de görünür; başlıktaki düğmeyle aynı kayıt)
$canEarsiv = !empty($can['create']) && !empty($contract['id']);
$earsivOn  = (int) ($contract['earsiv_enabled'] ?? 0) === 1;
$accountOptions = static function (array $accounts) use ($h): string {
    $out = '';
    foreach ($accounts as $a) {
        $type = ['kasa' => 'Kasa', 'banka' => 'Banka', 'pos' => 'POS'][$a['type']] ?? $a['type'];
        $out .= '<option value="' . (int) $a['id'] . '">' . $h($a['name']) . ' (' . $h($type) . ')</option>';
    }
    return $out;
};
?>
<div class="card card-head-color head-green" id="odemeler">
    <div class="card-header fin-pay-head">
        <h2 class="card-title">Ödemeler</h2>
        <div class="fin-pay-actions">
            <?php if ($canPay && $hasAcc): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="finPayModal">Ödeme al</button>
            <?php endif; ?>
            <?php if ($canRefund && $hasAcc && !$canPay): ?>
            <?php /* v50: Geri ödeme «Ödeme al» penceresinin sol altında; ödeme alma yetkisi olmayan iade yetkilisi için burada kalır */ ?>
            <button type="button" class="btn btn-secondary btn-sm" data-modal-open="finRefundModal">Geri ödeme</button>
            <?php endif; ?>
            <a class="btn btn-secondary btn-sm" href="<?= $h($finBase) ?>/ekstre" target="_blank" rel="noopener">Hesap ekstresi</a>
            <?php if ($canSms): ?>
            <button type="button" class="btn btn-secondary btn-sm" data-fin-sms-open data-contracts="<?= (int) $contract['id'] ?>">Veliye SMS</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (($canPay || $canRefund) && !$hasAcc): ?>
    <div class="card-body" style="padding-bottom:0">
        <div class="alert alert-warning" style="margin:0">
            Ödeme alabilmek için en az bir kasa veya banka hesabı gerekli.
            <a href="<?= $base ?>/panel/finans/ayarlar">Finans Ayarları</a>'ndan ekleyebilirsiniz.
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$isFinal && !$isClosed && $canPay): ?>
    <div class="card-body text-sm text-muted" style="padding-bottom:0">
        Plan henüz kesinleşmedi: alınan ödemeler avans olarak tutulur ve plan kesinleşince ilk taksitlerden düşülür.
    </div>
    <?php endif; ?>

    <?php if ($newPay || $newRefund):
        $kind = $newPay ? 'odeme' : 'iade';
        $nid  = $newPay ?: $newRefund;
        $path = $newPay ? '/makbuz/' . $newPay : '/iade-makbuz/' . $newRefund;
    ?>
    <div class="card-body" style="padding-bottom:0">
        <div class="fin-receipt-ready">
            <span><strong>Makbuz hazır.</strong> Yazdırabilir veya veliye resim olarak gönderebilirsiniz.</span>
            <span class="fin-receipt-ready-btns">
                <a class="btn btn-secondary btn-sm" href="<?= $h($finBase . $path) ?>?bicim=a5" target="_blank" rel="noopener">Makbuz yazdır</a>
                <button type="button" class="btn btn-success btn-sm" data-fin-share="<?= $h($kind) ?>" data-id="<?= $nid ?>"
                        data-receipt-url="<?= $h($finBase . $path) ?>?bicim=a5">Makbuzu gönder</button>
            </span>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$ledger): ?>
    <div class="card-body text-muted">Henüz ödeme yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table fin-ledger">
            <thead><tr><th>Tarih</th><th>Makbuz</th><th class="text-right">Tutar</th><th>Yöntem · Hesap</th><th>Kapattığı satırlar</th><th>Alan</th></tr></thead>
            <tbody>
            <?php foreach ($ledger as $l):
                $isPay  = $l['kind'] === 'odeme';
                $isNew  = ($isPay && $l['id'] === $newPay) || (!$isPay && $l['id'] === $newRefund);
                $rPath  = $isPay ? '/makbuz/' . $l['id'] : '/iade-makbuz/' . $l['id'];
                $vPath  = $isPay ? '/odeme/' . $l['id'] . '/iptal' : '/iade/' . $l['id'] . '/iptal';
                $cls    = trim('fin-row-open ' . ($l['void'] ? 'fin-void' : '') . ' ' . ($isPay ? '' : 'fin-refund') . ' ' . ($isNew ? 'fin-new' : ''));
                $vLabel = ($isPay ? 'Ödeme ' : 'Geri ödeme ') . ($l['number'] ?: '') . ' · ' . FinanceV2::money($l['amount']);
                // Satır tıklanınca makbuz penceresi açılır (Makbuz yazdır · İptal penceredeki düğmelerdedir)
            ?>
                <tr class="<?= $h($cls) ?>" tabindex="0" role="button" title="Makbuzu aç"
                    aria-label="<?= $h($vLabel . ' makbuzunu aç') ?>"
                    data-fin-share="<?= $h($l['kind']) ?>" data-id="<?= $l['id'] ?>"
                    data-receipt-url="<?= $h($finBase . $rPath . '?bicim=a5') ?>"
                    <?= $l['void'] ? 'data-voided="1" data-voided-note="' . $h(trim(($l['voided'] !== '' ? dt_tr($l['voided']) . ' · ' : '') . $l['reason'])) . '"' : '' ?>
                    <?php if ($can['void'] && !$isClosed && !$l['void']): ?>data-void-url="<?= $h($finBase . $vPath) ?>" data-void-label="<?= $h($vLabel) ?>"<?php endif; ?>>
                    <td data-label="Tarih" class="nowrap"><?= $h(op_stamp($l['date'], $l['created'])) ?></td>
                    <td data-label="Makbuz" class="nowrap">
                        <?= $h($l['number'] ?: '—') ?>
                        <?php if (!$isPay): ?><span class="badge badge-gray no-dot">Geri ödeme</span><?php endif; ?>
                        <?php if ($l['void']): ?><span class="badge badge-red no-dot" title="<?= $h(trim(($l['voided'] !== '' ? dt_tr($l['voided']) . ' · ' : '') . $l['reason'])) ?>">İptal<?= $l['voided'] !== '' ? ' · ' . $h(dt_tr($l['voided'])) : '' ?></span><?php endif; ?>
                    </td>
                    <td data-label="Tutar" class="text-right fw-600 nowrap"><?= $isPay ? '' : '−' ?><?= $money($l['amount']) ?></td>
                    <td data-label="Yöntem"><?= $h($l['method'] ?: '—') ?><?= $l['account'] !== '' ? ' · ' . $h($l['account']) : '' ?></td>
                    <td data-label="Satırlar" class="text-sm">
                        <?= $h($l['rows'] ?: ($isPay ? '—' : '')) ?>
                        <?php if ($isPay && !$l['void'] && $l['avans'] > 0.004): ?>
                            <span class="badge badge-blue no-dot">Avans <?= $money($l['avans']) ?></span>
                        <?php endif; ?>
                        <?php if (!$isPay && $l['note'] !== ''): ?><span class="text-muted"><?= $h($l['note']) ?></span><?php endif; ?>
                    </td>
                    <td data-label="Alan" class="text-sm"><?= $h($l['by'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($canPay && $hasAcc): ?>
<!-- ÖDEME AL -->
<div id="finPayModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:640px">
        <form method="POST" action="<?= $h($finBase) ?>/odeme" id="finPayForm" autocomplete="off">
            <?= CSRF::field() ?>
            <div class="modal-header">
                <h3 class="modal-title">Ödeme al</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label" for="finPayAmount">Tutar (₺)</label>
                        <input type="text" inputmode="decimal" data-money="lira" id="finPayAmount" name="amount" class="form-control fin-price-input" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="finPayDate">Tarih</label>
                        <input type="date" id="finPayDate" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group fin-method-group">
                        <span class="form-label" id="finPayMethodLbl">Ödeme yöntemi</span>
                        <div class="fin-method-btns" role="radiogroup" aria-labelledby="finPayMethodLbl" data-fin-method="finPayAccount"><?= $methodButtons($methods) ?></div>
                        <?php if ($canEarsiv): ?>
                        <div class="fin-pay-earsiv" data-fin-earsiv-box hidden>
                            <label class="bt-switch">
                                <input type="checkbox" data-fin-earsiv data-url="<?= $h($finBase) ?>/earsiv" <?= $earsivOn ? 'checked' : '' ?>>
                                <span class="bt-switch-track" aria-hidden="true"></span>
                                <span>e-Arşiv</span>
                            </label>
                            <span class="text-sm text-muted" data-fin-earsiv-msg role="status" aria-live="polite"></span>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="finPayAccount">Kasa / banka hesabı</label>
                        <select id="finPayAccount" name="cash_account_id" class="form-control" required><?= $accountOptions($accounts) ?></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="finPayPayer">Ödeyen</label>
                        <input type="text" id="finPayPayer" name="payer_name" data-upper class="form-control" maxlength="120" value="<?= $h(FinancePayments::upper((string) $party['guardian']['name'])) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="finPayNote">Not</label>
                        <input type="text" id="finPayNote" name="notes" data-upper class="form-control" maxlength="500">
                    </div>
                </div>

                <?php if ($pay['open']): ?>
                <div class="fin-alloc">
                    <div class="fin-alloc-mode">
                        <span class="form-label" style="margin:0">Dağıtım</span>
                        <label><input type="radio" name="dagitim" value="oto" checked> Otomatik (en eski vadeden)</label>
                        <label><input type="radio" name="dagitim" value="elle"> Elle</label>
                    </div>
                    <div class="table-wrap">
                        <table class="table fin-alloc-table">
                            <thead><tr><th>Satır</th><th>Vade</th><th class="text-right">Kalan</th><th class="text-right">Bu ödemeden</th></tr></thead>
                            <tbody id="finAllocRows"></tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
                <div class="fin-balance" id="finAllocInfo" role="status" aria-live="polite"></div>
            </div>
            <div class="modal-footer fin-pay-footer">
                <?php if ($canRefund): ?>
                <button type="button" class="btn fin-refund-open" data-fin-refund-open>Geri ödeme</button>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-primary" id="finPaySubmit">Ödemeyi kaydet</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canRefund && $hasAcc): ?>
<!-- GERİ ÖDEME -->
<div id="finRefundModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:560px">
        <form method="POST" action="<?= $h($finBase) ?>/iade" autocomplete="off" data-fin-confirm="Geri ödeme kaydedilsin mi? Tutar seçilen hesaptan çıkış olarak yazılır.">
            <?= CSRF::field() ?>
            <div class="modal-header">
                <h3 class="modal-title">Geri ödeme (iade)</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <p class="text-sm text-muted" style="margin-top:0">En çok <?= $money($refundable) ?> iade edilebilir (alınan ödemeler − önceki iadeler). Taksit planı değişmez; iade, ödenen tutardan düşer.</p>
                <?php require __DIR__ . '/_finance_refund_fields.php'; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-primary">Geri ödemeyi kaydet</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($can['void'] && !$isClosed): ?>
<!-- İPTAL (ödeme / geri ödeme) -->
<div id="finVoidModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:480px">
        <form method="POST" action="" id="finVoidForm" autocomplete="off">
            <?= CSRF::field() ?>
            <div class="modal-header">
                <h3 class="modal-title">İptal et</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <p style="margin-top:0"><strong id="finVoidLabel"></strong> iptal edilecek. Kayıt silinmez, «İptal» olarak kalır; kasaya ters kayıt yazılır.</p>
                <label class="form-label" for="finVoidReason">Gerekçe</label>
                <input type="text" id="finVoidReason" name="reason" data-upper class="form-control" maxlength="500" required minlength="3">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-danger">İptal et</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- MAKBUZU GÖNDER: makbuz resmi (elle gönderim; sunucu mesaj göndermez, resim saklanmaz)
     Mobil: «Paylaş» telefonun paylaş menüsünü açar (resim + mesaj birlikte).
     Bilgisayar: «Paylaş» resmi panoya kopyalar ve WhatsApp Web'de veli sohbetini mesajla açar; Ctrl+V ile resim eklenir, mesaj açıklama olur.
     v41: Kapat düğmesi yok (sağ üstteki ×); sıra: Ödemeyi iptal et (sol) · Makbuz yazdır · Resmi kopyala · Paylaş.
     v43: «Toplam borç göster» tikliyse resim, mesaj ve yazdırma (…&borc=1) sözleşmenin güncel kalan borcunu ekler. -->
<div id="finShareModal" class="modal-backdrop">
    <div class="modal" style="max-width:740px">
        <div class="modal-header">
            <h3 class="modal-title">Makbuzu gönder</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
            <p class="text-muted" data-share-loading style="margin:0">Makbuz resmi hazırlanıyor…</p>
            <p class="text-danger" data-share-error hidden style="margin:0"></p>
            <p class="fin-share-voided" data-share-voided hidden></p>
            <div data-share-ready hidden>
                <img alt="Makbuz resmi" class="fin-share-img" data-share-img>
                <ol class="fin-share-steps text-sm" data-share-steps-desktop>
                    <li>«Paylaş»a basın: makbuz resmi kopyalanır ve WhatsApp Web'de veliyle sohbet, mesaj kutuya yazılmış olarak açılır.</li>
                    <li>Sohbette <strong>Enter'a basmadan</strong> önce <strong>Ctrl+V</strong> ile resmi yapıştırın: mesaj resmin altına açıklama olarak geçer. Sonra gönderin.</li>
                </ol>
                <p class="fin-share-next" data-share-next hidden>Resim kopyalandı. WhatsApp sekmesinde sohbet açılınca <strong>Enter'a basmayın</strong>; <strong>Ctrl+V</strong> ile resmi yapıştırın, mesaj resmin altına geçer, sonra gönderin.</p>
                <ol class="fin-share-steps text-sm" data-share-steps-mobile hidden>
                    <li>«Paylaş»a basın ve listeden WhatsApp'ı seçin.</li>
                    <li>Veliyi seçip gönderin; resim ve mesaj birlikte gider.</li>
                </ol>
                <label class="fin-share-debt"><input type="checkbox" data-share-debt> Toplam borç göster</label>
                <label class="form-label" for="finSharePhone">Veli telefonu</label>
                <input type="tel" id="finSharePhone" class="form-control" data-share-phone data-ornek="hayir">
            </div>
        </div>
        <div class="modal-footer fin-share-actions">
            <?php if ($can['void'] && !$isClosed): ?>
            <button type="button" class="btn btn-danger fin-share-ico" data-share-void hidden>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M4.9 4.9l14.2 14.2"/></svg>
                <span>Ödemeyi iptal et</span>
            </button>
            <?php endif; ?>
            <span class="fin-share-spacer" aria-hidden="true"></span>
            <a class="btn btn-secondary fin-share-ico" data-share-print href="#" target="_blank" rel="noopener" hidden>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                <span>Makbuz yazdır</span>
            </a>
            <button type="button" class="btn btn-secondary fin-share-ico" data-share-copy hidden>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                <span>Resmi kopyala</span>
            </button>
            <button type="button" class="btn btn-success fin-share-ico" data-share-send hidden>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M16 6l-4-4-4 4"/><path d="M12 2v13"/></svg>
                <span>Paylaş</span>
            </button>
        </div>
    </div>
</div>

<script type="application/json" id="finPayData"><?= json_encode($payData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= $base ?>/assets/panel/js/finance-payments.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-payments.js') ?>" defer></script>
<?php if ($canSms):
    $smsText = FinanceReminders::settings(Database::getInstance()->getConnection())['manual_text'];
    include APP_ROOT . '/app/panel/views/finance/_sms_modal.php'; ?>
<script src="<?= $base ?>/assets/panel/js/finance-sms.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-sms.js') ?>" defer></script>
<?php endif; ?>
