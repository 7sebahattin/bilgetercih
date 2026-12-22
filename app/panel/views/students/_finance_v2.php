<?php
/**
 * Öğrenci kartı → Finans sekmesi (Finans v2, Aşama 5a)
 * Beklenen: $fin (StudentController::fetchFinanceV2), $student, $base
 * Özet şerit (Ücret kartı tıklanınca ücret giriş/değiştir/geçmiş penceresi) · Peşinat + taksit planı (taslak tarayıcıda, Kesinleştir ile kaydedilir)
 * v32: masaüstünde Taksitler ve Ödemeler yan yana (.fin-cols); e-Arşiv aç-kapa öğrenci başlığında (show.php).
 */
$h        = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money    = static fn($v): string => FinanceV2::money((float) $v);
$sid      = (int) $student['id'];
$contract = $fin['contract'];
$rows     = $fin['rows'];
$sum      = $fin['summary'];
$can      = $fin['can'];
$isClosed = !empty($fin['closed']);
$isFinal  = $contract && ($contract['plan_status'] ?? '') === 'kesin';
$pay      = $fin['pay'] ?? ['ready' => false];
$agreed   = $contract ? (int) round((float) $contract['agreed_amount']) : 0;
$planSum  = 0;
foreach ($rows as $r) {
    if (($r['status'] ?? '') !== 'cancelled') {
        $planSum += (int) round((float) $r['amount']);
    }
}
$today = date('Y-m-d');

// v116: ücret kalemleri (Yaz + Kış + Yayın = Toplam); Kış saklanmaz, toplamdan hesaplanır
$fees  = $fin['fees'] ?? null;
$tl    = static fn(?int $v): string => $v === null ? '' : number_format($v, 2, ',', '.');
$part  = static fn($v): ?int => $v === null || $v === '' ? null : (int) round((float) $v);
$cYaz  = $contract ? $part($contract['yaz_bedeli'] ?? null) : null;
$cYay  = $contract ? $part($contract['kaynak_bedeli'] ?? null) : null;
$hasParts = $cYaz !== null || $cYay !== null;
$feeInputs = static function (string $idPrefix, array $v, string $totalLabel) use ($h, $tl): void { ?>
    <div class="form-row cols-2">
        <?php foreach (['yaz' => ['Yaz Kursu', 'yaz_bedeli'], 'kis' => ['Kış Kursu', 'kis_bedeli'], 'yayin' => ['Yayın Ücreti', 'yayin_bedeli']] as $key => [$label, $name]): ?>
        <div class="form-group">
            <label class="form-label" for="<?= $idPrefix . $key ?>"><?= $label ?> (₺)</label>
            <input type="text" inputmode="decimal" data-money="lira" data-fee="<?= $key ?>" id="<?= $idPrefix . $key ?>"
                   name="<?= $name ?>" class="form-control" autocomplete="off" value="<?= $h($tl($v[$key])) ?>">
        </div>
        <?php endforeach; ?>
        <div class="form-group">
            <label class="form-label" for="<?= $idPrefix ?>total"><?= $h($totalLabel) ?> (₺)</label>
            <input type="text" inputmode="decimal" data-money="lira" data-fee="total" id="<?= $idPrefix ?>total"
                   name="agreed_amount" class="form-control fin-price-input" required autocomplete="off" value="<?= $h($tl($v['total'])) ?>">
        </div>
    </div>
    <p class="form-error" data-fee-warn hidden>Yaz Kursu + Yayın Ücreti toplam ücretten büyük olamaz.</p>
<?php };

// JS editörüne giden veri (yalnızca bu planın satırları)
$editorRows = [];
$no = 0;
foreach ($rows as $r) {
    $editorRows[] = [
        'id'       => (int) $r['id'],
        'kind'     => $r['kind'] === 'pesinat' ? 'pesinat' : 'taksit',
        'due_date' => (string) $r['due_date'],
        'amount'   => (int) round((float) $r['amount']),
        'pinned'   => (int) ($r['is_pinned'] ?? 0) === 1,
        'paid'     => (float) $r['paid_amount'],
    ];
}
$editorData = [
    'agreed'   => $agreed,
    'rows'     => $editorRows,
    'maxRows'  => FinanceV2::MAX_ROWS,
    'saveUrl'  => $base . '/panel/ogrenci/' . $sid . '/finans/plan',
    'today'    => $today,
    'isFinal'  => $isFinal,
];
?>

<?php if (!$fin['termId']): ?>
<div class="alert alert-warning">Aktif dönem yok. Finans kaydı için önce Dönem Yönetimi'nden bir dönem seçin.</div>
<?php endif; ?>

<!-- Özet şerit: Ücret (tıklanınca ücret penceresi) · Ödenen · Kalan · Geciken -->
<?php $feeClickable = $contract || ($can['create'] && $fin['termId']); ?>
<div class="stats-grid stats-grid-4 fin-summary">
    <?php if ($feeClickable): ?>
    <button type="button" class="stat-card blue fin-fee-card" data-modal-open="finFeeModal" aria-haspopup="dialog"
            title="<?= $contract ? 'Ücreti görüntüle / değiştir' : 'Ücret gir' ?>">
        <div class="stat-card-label">Ücret<?= $fin['termName'] ? ' · ' . $h($fin['termName']) : '' ?></div>
        <div class="stat-card-value"><?= $contract ? $money($sum['agreed']) : '—' ?></div>
        <div class="fin-fee-hint"><?= $contract
            ? (($can['price_edit'] && !$isClosed) ? 'Ücret değiştir · geçmiş ›' : 'Ücret geçmişi ›')
            : 'Ücret gir ›' ?></div>
    </button>
    <?php else: ?>
    <div class="stat-card blue"><div class="stat-card-label">Ücret</div><div class="stat-card-value"><?= $contract ? $money($sum['agreed']) : '—' ?></div></div>
    <?php endif; ?>
    <?php if ($contract): /* v39: Ödenen · Kalan · Geciken tıklanınca döküm penceresi (altta Yazdır) */ ?>
    <button type="button" class="stat-card green fin-fee-card" data-modal-open="finPaidModal" aria-haspopup="dialog" title="Ödenen dökümü">
        <div class="stat-card-label">Ödenen</div><div class="stat-card-value"><?= $money($sum['paid']) ?></div>
        <div class="fin-fee-hint">Döküm ›</div>
    </button>
    <button type="button" class="stat-card amber fin-fee-card" data-modal-open="finRemainModal" aria-haspopup="dialog" title="Kalan dökümü">
        <div class="stat-card-label">Kalan</div><div class="stat-card-value"><?= $money($sum['remaining']) ?></div>
        <div class="fin-fee-hint">Döküm ›</div>
    </button>
    <button type="button" class="stat-card red fin-fee-card" data-modal-open="finLateModal" aria-haspopup="dialog" title="Geciken dökümü">
        <div class="stat-card-label">Geciken</div><div class="stat-card-value"><?= $money($sum['overdue']) ?></div>
        <div class="fin-fee-hint">Döküm ›</div>
    </button>
    <?php else: ?>
    <div class="stat-card green"><div class="stat-card-label">Ödenen</div><div class="stat-card-value"><?= $money($sum['paid']) ?></div></div>
    <div class="stat-card amber"><div class="stat-card-label">Kalan</div><div class="stat-card-value"><?= $money($sum['remaining']) ?></div></div>
    <div class="stat-card red"><div class="stat-card-label">Geciken</div><div class="stat-card-value"><?= $money($sum['overdue']) ?></div></div>
    <?php endif; ?>
</div>
<?php if ($contract) { require __DIR__ . '/_finance_summary_modals.php'; } ?>
<?php if (!empty($pay['totals']) && ($pay['totals']['credit'] > 0 || $pay['totals']['refunded'] > 0)): ?>
<div class="fin-extra">
    <?php if ($pay['totals']['credit'] > 0): ?><span class="badge badge-blue no-dot">Avans: <?= $money($pay['totals']['credit']) ?></span><?php endif; ?>
    <?php if ($pay['totals']['refunded'] > 0): ?><span class="badge badge-gray no-dot">Geri ödenen: <?= $money($pay['totals']['refunded']) ?></span><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($isClosed): ?>
<div class="alert alert-info fin-closed-note">
    <strong>Kayıt kapatıldı</strong>
    <?php if (!empty($contract['closed_at'])): ?> · <?= $h(dt_tr((string) $contract['closed_at'])) ?><?php endif; ?>
    <?php if (!empty($contract['close_reason'])): ?> · <?= $h($contract['close_reason']) ?><?php endif; ?>.
    Ödenmemiş satırlar iptal edildi; kayıt yalnızca görüntülenebilir.
</div>
<?php endif; ?>

<?php if ((int) $fin['legacyCount'] > 0): ?>
<div class="alert alert-info">
    Bu öğrencinin eski finans ekranında <?= (int) $fin['legacyCount'] ?> sözleşme kaydı var. Yeni plan bu kayıtlardan bağımsızdır
    (temiz başlangıç); eski kayıtlar Sözleşmeler ekranında görünmeye devam eder.
</div>
<?php endif; ?>

<?php if (!$contract && $can['create'] && $fin['termId']): ?>
<div class="alert alert-info fin-fee-empty">
    Bu dönem için henüz ücret girilmemiş. <button type="button" class="btn btn-primary btn-sm" data-modal-open="finFeeModal">Ücret gir</button>
</div>
<?php elseif (!$contract): ?>
<div class="alert alert-info">Bu dönem için henüz ücret girilmemiş.</div>
<?php endif; ?>

<?php if ($contract && $isFinal && $planSum !== $agreed): ?>
<div class="alert alert-warning">
    Taksit toplamı (<?= $money($planSum) ?>) ücrete eşit değil. «Taksitleri düzenle» ile planı <?= $money($agreed) ?> olacak şekilde güncelleyin.
</div>
<?php endif; ?>

<?php if ($feeClickable): ?>
<!-- ÜCRET PENCERESİ: giriş · değiştir · geçmiş -->
<div id="finFeeModal" class="modal-backdrop">
    <div class="modal" style="max-width:560px">
        <div class="modal-header">
            <h3 class="modal-title">Ücret<?= $fin['termName'] ? ' · ' . $h($fin['termName']) : '' ?></h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
        <?php if (!$contract):
            // Bursluluk «Kesin Kayda Aktar» sonrası önerilen ücret (?ucret=60000): yalnız kutuyu doldurur, kayıt kullanıcı onayıyla.
            $ucretOneri = (string) ($_GET['ucret'] ?? '');
            $ucretOneri = (ctype_digit($ucretOneri) && (int) $ucretOneri > 0 && (int) $ucretOneri <= 100000000)
                ? number_format((int) $ucretOneri, 2, ',', '.') : '';
        ?>
            <?php if ($fees !== null):
                // Sınıfa tanımlı ücretler hazır gelir; Yayın'da bursluluk YAYIN Ücreti önceliklidir
                $def  = $fees['def'];
                $dYaz = $def['yaz'];
                $dKis = $def['kis'];
                $dYay = $fees['burs'] ?? $def['yayin'];
                $sum0 = (int) $dYaz + (int) $dKis + (int) $dYay;
                $sugg = $ucretOneri !== '' ? (int) ($_GET['ucret'] ?? 0) : null;
                if ($sugg !== null) {
                    $dKis = max(0, $sugg - (int) $dYaz - (int) $dYay);
                }
                $init = ['yaz' => $dYaz, 'kis' => $dKis, 'yayin' => $dYay, 'total' => $sugg ?? ($sum0 > 0 ? $sum0 : null)];
            ?>
            <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/finans/fiyat" class="fin-price-form" data-fin-once
                  data-fee-split data-fixed="<?= $sugg !== null ? '1' : '0' ?>">
                <?= CSRF::field() ?>
                <?php $feeInputs('finNew', $init, 'Toplam ücret'); ?>
                <?php if ($sugg !== null): ?>
                <p class="form-hint">Önerilen ücret yazıldı; kontrol edip kaydedin.</p>
                <?php elseif ($sum0 > 0): ?>
                <p class="form-hint">Değerler <?= $h($def['grade'] !== '' ? $def['grade'] . ' tanımından' : 'bursluluk kaydından') ?> geldi; değiştirebilirsiniz.</p>
                <?php endif; ?>
                <p class="form-hint">Kalemleri ayrı ayrı ya da yalnız toplamı yazın. Toplam yazılınca fark Kış Kursu'na yansır.</p>
                <button type="submit" class="btn btn-primary">Kaydet</button>
                <p class="form-hint">Kaydedildikten sonra ücret kilitlenir; değiştirmek özel yetki ve gerekçe ister. Tutarlar tam lira olarak tutulur.</p>
            </form>
            <?php else: ?>
            <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/finans/fiyat" class="fin-price-form" data-fin-once>
                <?= CSRF::field() ?>
                <label class="form-label" for="finAgreed">Bu dönem için toplam ücret (₺)</label>
                <div class="fin-price-row">
                    <input type="text" inputmode="decimal" data-money="lira" id="finAgreed" name="agreed_amount" class="form-control fin-price-input"
 required autocomplete="off" value="<?= $h($ucretOneri) ?>">
                    <button type="submit" class="btn btn-primary">Kaydet</button>
                </div>
                <?php if ($ucretOneri !== ''): ?>
                <p class="form-hint">Bursluluk bilgilerinden önerilen ücret yazıldı; kontrol edip kaydedin.</p>
                <?php endif; ?>
                <p class="form-hint">Kaydedildikten sonra ücret kilitlenir; değiştirmek özel yetki ve gerekçe ister. Tutarlar tam lira olarak tutulur.</p>
            </form>
            <?php endif; ?>
        <?php else: ?>
            <div class="fin-price-big"><?= $money($agreed) ?></div>
            <?php if ($fees !== null && $hasParts): $split = GradeFees::split($agreed, $cYaz, $cYay); ?>
            <div class="text-sm" style="margin-bottom:.25rem">
                Yaz Kursu <strong><?= $money((int) $cYaz) ?></strong> ·
                Kış Kursu <strong><?= $money($split['kis']) ?></strong> ·
                Yayın Ücreti <strong><?= $money((int) $cYay) ?></strong>
            </div>
            <?php endif; ?>
            <div class="text-xs text-muted">
                <?= $isClosed ? 'Kayıt kapatıldı' : ($isFinal ? 'Plan kesinleşti' : 'Plan henüz kesinleşmedi') ?><?php
                    $fStamp = $isClosed ? dt_tr((string) ($contract['closed_at'] ?? '')) : ($isFinal ? dt_tr((string) ($contract['finalized_at'] ?? '')) : '');
                    if ($fStamp !== '') { echo ' ' . $h($fStamp); } ?>
                · <?= $h(dt_tr((string) $contract['created_at'])) ?> tarihinde girildi
            </div>

            <?php if ($can['price_edit'] && !$isClosed): ?>
            <div class="fin-details fin-fee-section">
                <h4 class="fin-fee-sub">Ücret değiştir</h4>
                <?php if ($fees !== null):
                    $eYay = $cYay ?? $fees['burs'];
                    $eKis = $hasParts || $eYay !== null ? max(0, $agreed - (int) $cYaz - (int) $eYay) : $agreed;
                ?>
                <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/finans/fiyat" class="fin-change-form" data-fin-once
                      data-fee-split data-fixed="1" data-old-total="<?= $agreed ?>">
                    <?= CSRF::field() ?>
                    <?php $feeInputs('finEdit', ['yaz' => $cYaz, 'kis' => $eKis, 'yayin' => $eYay, 'total' => $agreed], 'Toplam ücret'); ?>
                    <div class="form-group">
                        <label class="form-label" for="finReason">Gerekçe (toplam değişiyorsa)</label>
                        <input type="text" id="finReason" name="reason" class="form-control" maxlength="500" data-fee-reason>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Ücreti kaydet</button>
                </form>
                <?php else: ?>
                <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/finans/fiyat" class="fin-change-form" data-fin-once>
                    <?= CSRF::field() ?>
                    <div class="form-row cols-2">
                        <div class="form-group">
                            <label class="form-label" for="finNewAmount">Yeni ücret (₺)</label>
                            <input type="text" inputmode="decimal" data-money="lira" id="finNewAmount" name="agreed_amount" class="form-control" required autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="finReason">Gerekçe</label>
                            <input type="text" id="finReason" name="reason" class="form-control" maxlength="500" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Ücreti değiştir</button>
                </form>
                <?php endif; ?>
            </div>
            <?php elseif (!$isClosed): ?>
            <p class="text-xs text-muted" style="margin:.75rem 0 0">Ücreti değiştirme yetkiniz yok.</p>
            <?php endif; ?>

            <div class="fin-details fin-fee-section">
                <h4 class="fin-fee-sub">Ücret geçmişi (<?= count($fin['history']) ?>)</h4>
                <?php if (count($fin['history']) > 0): ?>
                <ul class="fin-history">
                    <?php foreach ($fin['history'] as $hrow): ?>
                    <li>
                        <span class="nowrap"><?= $h(dt_tr((string) $hrow['changed_at'])) ?></span>
                        · <?= $hrow['old_amount'] !== null ? $money($hrow['old_amount']) . ' → ' : '' ?><strong><?= $money($hrow['new_amount']) ?></strong>
                        · <?= $h(trim(($hrow['first_name'] ?? '') . ' ' . ($hrow['last_name'] ?? '')) ?: '—') ?>
                        <?php if (!empty($hrow['reason'])): ?><span class="text-muted">· <?= $h($hrow['reason']) ?></span><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="text-sm text-muted" style="margin:.4rem 0 0">Kayıt yok.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close>Kapat</button>
        </div>
    </div>
</div>
<?php if ($fees !== null): ?>
<script src="<?= $base ?>/assets/panel/js/fee-split.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/fee-split.js') ?>" defer></script>
<?php endif; ?>
<script>
/* Ücret penceresi: çift gönderim koruması; hata sonrası pencere ilk girişte kendiliğinden açılır */
(function () {
    document.querySelectorAll('#finFeeModal form[data-fin-once]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (f.dataset.sending === '1') { e.preventDefault(); return; }
            f.dataset.sending = '1';
            f.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; });
        });
    });
    if (location.hash === '#ucret') {
        window.addEventListener('load', function () { if (window.btModal) window.btModal.open('finFeeModal'); });
    }
})();
</script>
<?php endif; ?>

<div class="fin-cols">
<?php if ($contract): ?>
<!-- PEŞİNAT + TAKSİT PLANI -->
<div class="card card-head-color head-teal" id="finPlanCard">
    <div class="card-header">
        <h2 class="card-title">Taksitler</h2>
        <?php if ($isFinal && $can['update']): ?>
        <button type="button" class="btn btn-secondary btn-sm" id="finEditBtn">Taksitleri düzenle</button>
        <?php endif; ?>
    </div>

    <?php if ($isFinal || $isClosed): ?>
    <!-- Kesinleşmiş plan -->
    <div class="table-wrap" id="finPlanView">
        <table class="table bt-responsive-table">
            <thead><tr><th>Satır</th><th>Vade</th><th class="text-right">Tutar</th><th class="text-right">Ödenen</th><th>Durum</th></tr></thead>
            <tbody>
            <?php $tn = 0; foreach ($rows as $r):
                $label = $r['kind'] === 'pesinat' ? 'Peşinat' : (++$tn) . '. Taksit';
                $b = FinanceV2::badge($r, $today);
            ?>
                <tr<?= ($r['status'] ?? '') === 'cancelled' ? ' class="fin-row-cancelled"' : '' ?>>
                    <td data-label="Satır" class="fw-600"><?= $h($label) ?></td>
                    <td data-label="Vade" class="nowrap"><?= $h(date('d.m.Y', strtotime((string) $r['due_date']))) ?></td>
                    <td data-label="Tutar" class="text-right fw-600 nowrap"><?= $money($r['amount']) ?></td>
                    <td data-label="Ödenen" class="text-right nowrap"><?= (float) $r['paid_amount'] > 0 ? $money($r['paid_amount']) : '—' ?></td>
                    <td data-label="Durum"><span class="badge badge-<?= $h($b['tone']) ?> no-dot"><?= $h($b['label']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><td colspan="2" class="fw-600">Toplam</td><td class="text-right fw-600 nowrap"><?= $money($planSum) ?></td><td class="text-right nowrap"><?= $money($sum['paid']) ?></td><td></td></tr></tfoot>
        </table>
    </div>
    <?php elseif ($can['create'] && !$isClosed): ?>
    <!-- Taksitlendir -->
    <div class="card-body" id="finBuildPanel">
        <p class="text-sm text-muted" style="margin-top:0">
            Peşinat isteğe bağlıdır; listede «Peşinat» olarak görünür ve sonra da alınabilir. Kalan tutar taksitlere tam lira olarak bölünür, lira farkı son taksite eklenir.
        </p>
        <div class="form-row fin-build-grid">
            <div class="form-group">
                <label class="form-label" for="finDown">Peşinat tutarı (₺)</label>
                <input type="text" inputmode="decimal" data-money="lira" id="finDown" class="form-control" autocomplete="off">
            </div>
            <div class="form-group">
                <label class="form-label" for="finDownDate">Peşinat vadesi</label>
                <input type="date" id="finDownDate" class="form-control" value="<?= $h($today) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="finCount">Taksit sayısı</label>
                <input type="number" id="finCount" class="form-control" min="0" max="<?= FinanceV2::MAX_ROWS - 1 ?>" value="8">
            </div>
            <div class="form-group">
                <label class="form-label" for="finFirst">İlk taksit tarihi</label>
                <input type="date" id="finFirst" class="form-control" value="<?= $h(date('Y-m-d', strtotime('first day of next month'))) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="finDay">Ödeme günü</label>
                <input type="number" id="finDay" class="form-control" min="1" max="31">
            </div>
        </div>
        <button type="button" class="btn btn-primary" id="finBuildBtn">Taksitlendir</button>
    </div>
    <?php else: ?>
    <div class="card-body text-muted">Plan henüz oluşturulmadı.</div>
    <?php endif; ?>

    <?php if (!$isClosed && (($isFinal && $can['update']) || (!$isFinal && $can['create']))): ?>
    <!-- Plan düzenleyici (taslak tarayıcıda; Kesinleştir ile kaydedilir) -->
    <div class="card-body fin-editor" id="finEditor" hidden>
        <div class="table-wrap">
            <table class="table fin-editor-table">
                <thead><tr><th>Satır</th><th>Vade</th><th class="text-right">Tutar (₺)</th><th class="text-center" title="Sabit satır «Tekrar hesapla»da değişmez">Sabit</th><th></th></tr></thead>
                <tbody id="finRows"></tbody>
            </table>
        </div>
        <div class="fin-balance" id="finBalance" role="status" aria-live="polite"></div>
        <div class="fin-editor-actions">
            <button type="button" class="btn btn-secondary btn-sm" id="finAddRow">+ Satır ekle</button>
            <button type="button" class="btn btn-secondary btn-sm" id="finAddDown">+ Peşinat ekle</button>
            <button type="button" class="btn btn-secondary btn-sm" id="finRecalc" title="Sabit olmayan satırlara kalan tutarı eşit böler">Tekrar hesapla</button>
            <span style="flex:1"></span>
            <button type="button" class="btn btn-secondary btn-sm" id="finCancel">Vazgeç</button>
            <button type="button" class="btn btn-primary btn-sm" id="finSave" disabled><?= $isFinal ? 'Değişiklikleri kaydet' : 'Kesinleştir' ?></button>
        </div>
        <p class="form-hint">Tutarını elle değiştirdiğiniz satır sabitlenir. Ödeme alınmış satır silinemez ve tutarı ödenen miktarın altına inemez.</p>
    </div>
    <script type="application/json" id="finPlanData"><?= json_encode($editorData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
    <script src="<?= $base ?>/assets/panel/js/finance-plan.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-plan.js') ?>" defer></script>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($contract && !empty($pay['ready'])): ?>
<?php require __DIR__ . '/_finance_payments.php'; ?>
<?php elseif ($contract && ($can['pay'] ?? false)): ?>
<div class="alert alert-warning" id="odemeler">
    Ödeme almak için Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartını yeniden çalıştırın (v26 ödeme tabloları).
</div>
<?php endif; ?>
</div><!-- /.fin-cols -->
