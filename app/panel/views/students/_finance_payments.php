<?php
/**
 * Öğrenci kartı → Finans → Ödemeler (Finans v2, Aşama 5b)
 * _finance_v2.php içinden çağrılır. Beklenen: $fin, $pay, $contract, $can, $sid, $base, $h, $money, $isClosed, $isFinal
 *
 * Ödeme al (çoklu satıra dağıtım, fazlası avans) · Geri ödeme · Kaydı kapat · Makbuz yazdır (A5) · WhatsApp'ta resim · Hesap ekstresi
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
$canClose   = $can['close'] && !$isClosed;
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
            <?php if ($canRefund && $hasAcc): ?>
            <button type="button" class="btn btn-secondary btn-sm" data-modal-open="finRefundModal">Geri ödeme</button>
            <?php endif; ?>
            <a class="btn btn-secondary btn-sm" href="<?= $h($finBase) ?>/ekstre" target="_blank" rel="noopener">Hesap ekstresi</a>
            <?php if ($canSms): ?>
            <button type="button" class="btn btn-secondary btn-sm" data-fin-sms-open data-contracts="<?= (int) $contract['id'] ?>">Veliye SMS</button>
            <?php endif; ?>
            <?php if ($canClose): ?>
            <button type="button" class="btn btn-secondary btn-sm fin-close-btn" data-modal-open="finCloseModal">Kaydı kapat</button>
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
            <span><strong>Makbuz hazır.</strong> Yazdırabilir veya veliye WhatsApp'tan resim olarak gönderebilirsiniz.</span>
            <span class="fin-receipt-ready-btns">
                <a class="btn btn-secondary btn-sm" href="<?= $h($finBase . $path) ?>?bicim=a5" target="_blank" rel="noopener">Makbuz yazdır</a>
                <button type="button" class="btn btn-success btn-sm" data-fin-share="<?= $h($kind) ?>" data-id="<?= $nid ?>">WhatsApp'ta gönder</button>
            </span>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$ledger): ?>
    <div class="card-body text-muted">Henüz ödeme yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table fin-ledger">
            <thead><tr><th>Tarih</th><th>Makbuz</th><th class="text-right">Tutar</th><th>Yöntem · Hesap</th><th>Kapattığı satırlar</th><th>Alan</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ledger as $l):
                $isPay  = $l['kind'] === 'odeme';
                $isNew  = ($isPay && $l['id'] === $newPay) || (!$isPay && $l['id'] === $newRefund);
                $rPath  = $isPay ? '/makbuz/' . $l['id'] : '/iade-makbuz/' . $l['id'];
                $vPath  = $isPay ? '/odeme/' . $l['id'] . '/iptal' : '/iade/' . $l['id'] . '/iptal';
                $cls    = trim(($l['void'] ? 'fin-void' : '') . ' ' . ($isPay ? '' : 'fin-refund') . ' ' . ($isNew ? 'fin-new' : ''));
            ?>
                <tr<?= $cls !== '' ? ' class="' . $h($cls) . '"' : '' ?>>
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
                    <td data-label="" class="fin-ledger-btns">
                        <a class="btn btn-ghost btn-xs" href="<?= $h($finBase . $rPath) ?>?bicim=a5" target="_blank" rel="noopener" title="Makbuzu yazdır">Makbuz yazdır</a>
                        <?php if (!$l['void']): ?>
                        <button type="button" class="btn btn-ghost btn-xs fin-wa-btn" data-fin-share="<?= $h($l['kind']) ?>" data-id="<?= $l['id'] ?>" title="WhatsApp'ta resim olarak gönder">WhatsApp</button>
                        <?php if ($can['void'] && !$isClosed): ?>
                        <button type="button" class="btn btn-ghost btn-xs text-danger" data-fin-void="<?= $h($finBase . $vPath) ?>"
                                data-label="<?= $h(($isPay ? 'Ödeme ' : 'Geri ödeme ') . ($l['number'] ?: '') . ' · ' . FinanceV2::money($l['amount'])) ?>">İptal</button>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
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
                        <input type="text" inputmode="numeric" id="finPayAmount" name="amount" class="form-control fin-price-input" required placeholder="ör. 5.000">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="finPayDate">Tarih</label>
                        <input type="date" id="finPayDate" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="finPayMethod">Ödeme yöntemi</label>
                        <select id="finPayMethod" name="payment_method_id" class="form-control" required data-fin-method="finPayAccount"><?= $selectOptions($methods) ?></select>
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
            <div class="modal-footer">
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

<?php if ($canClose): ?>
<!-- KAYDI KAPAT -->
<div id="finCloseModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:560px">
        <form method="POST" action="<?= $h($finBase) ?>/kapat" autocomplete="off" id="finCloseForm"
              data-fin-confirm="Kayıt kapatılsın mı? Ödenmemiş taksitler iptal edilir ve bu işlem geri alınamaz.">
            <?= CSRF::field() ?>
            <div class="modal-header">
                <h3 class="modal-title">Kaydı kapat</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <p class="text-sm" style="margin-top:0">
                    Ödenmemiş satırlar iptal edilir, kısmen ödenen satır ödenen tutara iner. Alınan ödemeler ve makbuzlar kalır.
                    Kapatılan kayıtta yeni ödeme alınamaz.
                </p>
                <div class="form-group">
                    <span class="form-label">İade edilecek tutar var mı?</span>
                    <div class="fin-alloc-mode">
                        <label><input type="radio" name="iade_var" value="0" checked> İadesiz kapat</label>
                        <?php if ($can['refund'] && $refundable > 0 && $hasAcc): ?>
                        <label><input type="radio" name="iade_var" value="1"> İade girerek kapat</label>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($can['refund'] && $refundable > 0 && $hasAcc): ?>
                <div id="finCloseRefund" hidden>
                    <p class="text-sm text-muted">En çok <?= $money($refundable) ?> iade edilebilir.</p>
                    <?php $closeMode = true; require __DIR__ . '/_finance_refund_fields.php'; $closeMode = false; ?>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label class="form-label" for="finCloseReason">Gerekçe</label>
                    <input type="text" id="finCloseReason" name="reason" data-upper class="form-control" maxlength="500" required minlength="3" placeholder="ÖR. KAYDINI SİLDİRDİ">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-danger">Kaydı kapat</button>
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

<!-- WHATSAPP'TA MAKBUZ RESMİ (elle gönderim; sunucu mesaj göndermez, resim saklanmaz)
     Mobil: «Paylaş» telefonun paylaş menüsünü açar (resim + mesaj birlikte).
     Bilgisayar: «Paylaş» resmi panoya kopyalar ve WhatsApp Web'de veli sohbetini mesajla açar; Ctrl+V ile resim eklenir. -->
<div id="finShareModal" class="modal-backdrop">
    <div class="modal" style="max-width:560px">
        <div class="modal-header">
            <h3 class="modal-title">Makbuzu WhatsApp'ta gönder</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
            <p class="text-muted" data-share-loading style="margin:0">Makbuz resmi hazırlanıyor…</p>
            <p class="text-danger" data-share-error hidden style="margin:0"></p>
            <div data-share-ready hidden>
                <img alt="Makbuz resmi" class="fin-share-img" data-share-img>
                <ol class="fin-share-steps text-sm" data-share-steps-desktop>
                    <li>«Paylaş»a basın: makbuz resmi kopyalanır ve WhatsApp Web'de veliyle sohbet, mesaj yazılı olarak açılır.</li>
                    <li>Sohbette <strong>Ctrl+V</strong> ile resmi yapıştırın ve gönderin. Mesaj metni resmin altına açıklama olarak eklenir.</li>
                </ol>
                <ol class="fin-share-steps text-sm" data-share-steps-mobile hidden>
                    <li>«Paylaş»a basın ve listeden WhatsApp'ı seçin.</li>
                    <li>Veliyi seçip gönderin; resim ve mesaj birlikte gider.</li>
                </ol>
                <label class="form-label" for="finSharePhone">Veli telefonu</label>
                <input type="tel" id="finSharePhone" class="form-control" placeholder="05XX XXX XX XX" data-share-phone>
            </div>
        </div>
        <div class="modal-footer fin-share-actions">
            <button type="button" class="btn btn-success" data-share-send hidden>Paylaş</button>
            <button type="button" class="btn btn-secondary" data-share-copy hidden>Resmi kopyala</button>
            <button type="button" class="btn btn-secondary" data-modal-close>Kapat</button>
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
