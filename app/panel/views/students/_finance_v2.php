<?php
/**
 * Öğrenci kartı → Finans sekmesi (Finans v2, Aşama 5a)
 * Beklenen: $fin (StudentController::fetchFinanceV2), $student, $base
 * Özet şerit · Anlaşılan fiyat (kilitli, özel yetkiyle değişir) · Peşinat + taksit planı (taslak tarayıcıda, Kesinleştir ile kaydedilir)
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

<!-- Özet şerit: Anlaşılan · Ödenen · Kalan · Geciken -->
<div class="stats-grid stats-grid-4 fin-summary">
    <div class="stat-card blue"><div class="stat-card-label">Anlaşılan</div><div class="stat-card-value"><?= $money($sum['agreed']) ?></div></div>
    <div class="stat-card green"><div class="stat-card-label">Ödenen</div><div class="stat-card-value"><?= $money($sum['paid']) ?></div></div>
    <div class="stat-card amber"><div class="stat-card-label">Kalan</div><div class="stat-card-value"><?= $money($sum['remaining']) ?></div></div>
    <div class="stat-card red"><div class="stat-card-label">Geciken</div><div class="stat-card-value"><?= $money($sum['overdue']) ?></div></div>
</div>
<?php if (!empty($pay['totals']) && ($pay['totals']['credit'] > 0 || $pay['totals']['refunded'] > 0)): ?>
<div class="fin-extra">
    <?php if ($pay['totals']['credit'] > 0): ?><span class="badge badge-blue no-dot">Avans: <?= $money($pay['totals']['credit']) ?></span><?php endif; ?>
    <?php if ($pay['totals']['refunded'] > 0): ?><span class="badge badge-gray no-dot">Geri ödenen: <?= $money($pay['totals']['refunded']) ?></span><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($isClosed): ?>
<div class="alert alert-info fin-closed-note">
    <strong>Kayıt kapatıldı</strong>
    <?php if (!empty($contract['closed_at'])): ?> · <?= $h(date('d.m.Y H:i', strtotime((string) $contract['closed_at']))) ?><?php endif; ?>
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

<!-- ANLAŞILAN FİYAT -->
<div class="card card-head-color head-navy fin-price-card">
    <div class="card-header">
        <h2 class="card-title">Anlaşılan fiyat<?= $fin['termName'] ? ' · ' . $h($fin['termName']) : '' ?></h2>
        <?php if ($contract): ?>
            <?php $ea = (int) $contract['earsiv_enabled'] === 1; ?>
            <?php if ($can['create']): ?>
            <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/finans/earsiv" class="fin-earsiv-form">
                <?= CSRF::field() ?>
                <input type="hidden" name="enabled" value="<?= $ea ? 0 : 1 ?>">
                <button type="submit" class="fin-earsiv-btn<?= $ea ? ' on' : '' ?>"
                        title="<?= $ea ? 'e-Arşiv açık: kapatmak için tıklayın' : 'e-Arşiv kapalı: açmak için tıklayın' ?>"
                        aria-pressed="<?= $ea ? 'true' : 'false' ?>">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="13" x2="15" y2="13"/><line x1="9" y1="17" x2="13" y2="17"/></svg>
                    e-Arşiv <?= $ea ? 'açık' : 'kapalı' ?>
                </button>
            </form>
            <?php else: ?>
            <span class="badge badge-<?= $ea ? 'green' : 'gray' ?> no-dot">e-Arşiv <?= $ea ? 'açık' : 'kapalı' ?></span>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$contract): ?>
            <?php if ($can['create'] && $fin['termId']): ?>
            <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/finans/fiyat" class="fin-price-form">
                <?= CSRF::field() ?>
                <label class="form-label" for="finAgreed">Bu dönem için anlaşılan toplam ücret (₺)</label>
                <div class="fin-price-row">
                    <input type="text" inputmode="numeric" id="finAgreed" name="agreed_amount" class="form-control fin-price-input"
                           placeholder="ör. 85.000" required autocomplete="off">
                    <button type="submit" class="btn btn-primary">Kaydet</button>
                </div>
                <p class="form-hint">Kaydedildikten sonra fiyat kilitlenir; değiştirmek özel yetki ve gerekçe ister. Tutarlar tam lira olarak tutulur.</p>
            </form>
            <?php else: ?>
            <p class="text-muted" style="margin:0">Bu dönem için henüz anlaşılan fiyat girilmemiş.</p>
            <?php endif; ?>
        <?php else: ?>
            <div class="fin-price-big"><?= $money($agreed) ?></div>
            <div class="text-xs text-muted">
                <?= $isClosed ? 'Kayıt kapatıldı' : ($isFinal ? 'Plan kesinleşti' : 'Plan henüz kesinleşmedi') ?>
                · <?= $h(date('d.m.Y', strtotime((string) $contract['created_at']))) ?> tarihinde girildi
            </div>

            <?php if ($isFinal && $planSum !== $agreed): ?>
            <div class="alert alert-warning" style="margin:.75rem 0 0">
                Taksit toplamı (<?= $money($planSum) ?>) anlaşılan fiyata eşit değil. «Taksitleri düzenle» ile planı <?= $money($agreed) ?> olacak şekilde güncelleyin.
            </div>
            <?php endif; ?>

            <?php if ($can['price_edit'] && !$isClosed): ?>
            <details class="fin-details">
                <summary>Fiyatı değiştir</summary>
                <form method="POST" action="<?= $base ?>/panel/ogrenci/<?= $sid ?>/finans/fiyat" class="fin-change-form">
                    <?= CSRF::field() ?>
                    <div class="form-row cols-2">
                        <div class="form-group">
                            <label class="form-label" for="finNewAmount">Yeni anlaşılan fiyat (₺)</label>
                            <input type="text" inputmode="numeric" id="finNewAmount" name="agreed_amount" class="form-control" required autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="finReason">Gerekçe</label>
                            <input type="text" id="finReason" name="reason" class="form-control" maxlength="500" required placeholder="ör. kardeş indirimi">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary btn-sm">Fiyatı değiştir</button>
                </form>
            </details>
            <?php endif; ?>

            <?php if (count($fin['history']) > 0): ?>
            <details class="fin-details">
                <summary>Fiyat geçmişi (<?= count($fin['history']) ?>)</summary>
                <ul class="fin-history">
                    <?php foreach ($fin['history'] as $hrow): ?>
                    <li>
                        <span class="nowrap"><?= $h(date('d.m.Y H:i', strtotime((string) $hrow['changed_at']))) ?></span>
                        · <?= $hrow['old_amount'] !== null ? $money($hrow['old_amount']) . ' → ' : '' ?><strong><?= $money($hrow['new_amount']) ?></strong>
                        · <?= $h(trim(($hrow['first_name'] ?? '') . ' ' . ($hrow['last_name'] ?? '')) ?: '—') ?>
                        <?php if (!empty($hrow['reason'])): ?><span class="text-muted">· <?= $h($hrow['reason']) ?></span><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </details>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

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
                <input type="text" inputmode="numeric" id="finDown" class="form-control" placeholder="0" autocomplete="off">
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
                <input type="number" id="finDay" class="form-control" min="1" max="31" placeholder="ilk tarihin günü">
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
