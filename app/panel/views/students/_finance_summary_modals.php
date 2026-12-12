<?php
/**
 * Öğrenci kartı → Finans → özet kartlarının döküm pencereleri (v39)
 * _finance_v2.php içinden çağrılır. Beklenen: $fin, $pay, $contract, $rows, $sum, $student, $base, $h, $money, $isClosed, $today
 *
 * Ödenen  = geçerli ödemeler (iptal edilmemiş) − geri ödemeler; toplamlar ve taksitlere dağıtılan/avans
 * Kalan   = açık taksit satırları (vade, tutar, ödenen, kalan)
 * Geciken = vadesi geçmiş açık satırlar (vade, gecikme günü, kalan)
 * Her pencerenin altında «Yazdır»: pencerenin içeriği A4 belge olarak ayrı pencerede basılır (finance-summary.js).
 */
// Kurum adı: Sistem Ayarları › Genel (testte önceden $finInstName verilebilir)
if (!isset($finInstName)) {
    $finInstName = '';
    try {
        $finInstName = (string) (FinancePayments::institution(Database::getInstance()->getConnection())['name'] ?? '');
    } catch (\Throwable $e) {
        // varsayılan ad kalır
    }
}
$instName    = trim((string) $finInstName) ?: 'Bilge Tercih Eğitim Kurumu';
$stuName     = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));
$stuNo       = trim((string) ($student['student_number'] ?? ''));
$termLabel   = (string) ($fin['termName'] ?? '');
$sumRowLabel = static fn(array $r): string => FinanceV2::rowLabel((string) $r['kind'], (int) $r['installment_no']);

// ── Ödenen: geçerli ödemeler ve geri ödemeler ──
$paidLines = [];
$received = 0.0;
$refunded = 0.0;
if (!empty($pay['ready'])) {
    foreach (($pay['ledger'] ?? []) as $l) {
        if ($l['void']) {
            continue;
        }
        $isPay = $l['kind'] === 'odeme';
        $isPay ? $received += (float) $l['amount'] : $refunded += (float) $l['amount'];
        $paidLines[] = [
            'date'   => op_stamp($l['date'], $l['created']),
            'sort'   => $l['date'] . ' ' . $l['created'],
            'number' => $l['number'] ?: '—',
            'type'   => $isPay ? 'Ödeme' : 'Geri ödeme',
            'method' => trim(($l['method'] ?: '—') . ($l['account'] !== '' ? ' · ' . $l['account'] : '')),
            'rows'   => $l['rows'] ?: ($isPay ? '—' : ''),
            'amount' => $isPay ? (float) $l['amount'] : -(float) $l['amount'],
        ];
    }
    usort($paidLines, static fn(array $a, array $b): int => strcmp($a['sort'], $b['sort']));
}
$netPaid  = $received - $refunded;
$credit   = (float) ($pay['totals']['credit'] ?? 0);

// ── Kalan ve Geciken: açık satırlar ──
$openLines = [];
$lateLines = [];
$openSum = 0.0;
$lateSum = 0.0;
if (!$isClosed) {
    foreach ($rows as $r) {
        if (($r['status'] ?? '') === 'cancelled') {
            continue;
        }
        $rem = max(0.0, (float) $r['amount'] - (float) $r['paid_amount']);
        if ($rem < 0.005) {
            continue;
        }
        $line = [
            'label'  => $sumRowLabel($r),
            'due'    => date('d.m.Y', strtotime((string) $r['due_date'])),
            'amount' => (float) $r['amount'],
            'paid'   => (float) $r['paid_amount'],
            'rem'    => $rem,
            'badge'  => FinanceV2::badge($r, $today),
        ];
        $openLines[] = $line;
        $openSum += $rem;
        if ((string) $r['due_date'] < $today) {
            $line['days'] = (int) floor((strtotime($today) - strtotime((string) $r['due_date'])) / 86400);
            $lateLines[] = $line;
            $lateSum += $rem;
        }
    }
}
$unplanned = round((float) $sum['remaining'] - $openSum, 2);

/** Belge başı: kurum, başlık, öğrenci, dönem (yazdırmada da kullanılır) */
$docHead = static function (string $title) use ($h, $instName, $stuName, $stuNo, $termLabel): string {
    $out  = '<div class="fin-doc-head">';
    $out .= '<div class="fin-doc-inst">' . $h($instName) . '</div>';
    $out .= '<div class="fin-doc-title">' . $h($title) . '</div>';
    $out .= '<div class="fin-doc-meta"><span>Öğrenci: <b>' . $h($stuName) . '</b></span>';
    if ($stuNo !== '') {
        $out .= '<span>No: <b>' . $h($stuNo) . '</b></span>';
    }
    if ($termLabel !== '') {
        $out .= '<span>Dönem: <b>' . $h($termLabel) . '</b></span>';
    }
    $out .= '<span class="fin-doc-printed" data-print-stamp>Yazdırma: <b></b></span></div>';
    $out .= '</div>';
    return $out;
};
$printIcon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>';
$docFoot = static function (string $id, string $title) use ($h, $printIcon): string {
    return '<div class="modal-footer">'
        . '<button type="button" class="btn btn-primary fin-share-ico" data-fin-doc-print="' . $h($id) . '" data-title="' . $h($title) . '">' . $printIcon . '<span>Yazdır</span></button>'
        . '<button type="button" class="btn btn-secondary" data-modal-close>Kapat</button>'
        . '</div>';
};
?>

<!-- ÖDENEN DÖKÜMÜ -->
<div id="finPaidModal" class="modal-backdrop">
    <div class="modal fin-doc-modal">
        <div class="modal-header">
            <h3 class="modal-title">Ödenen · Döküm</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
            <div class="fin-doc" id="finPaidDoc">
                <?= $docHead('Ödenen Dökümü') ?>
                <?php if (empty($pay['ready'])): ?>
                <p class="text-muted fin-doc-empty">Ödeme ayrıntısı için Finans v2 kartının yeniden çalıştırılması gerekiyor.</p>
                <?php elseif (!$paidLines): ?>
                <p class="text-muted fin-doc-empty">Henüz geçerli ödeme yok.</p>
                <?php else: ?>
                <div class="table-wrap">
                    <table class="table fin-doc-table">
                        <thead><tr><th>Tarih</th><th>Makbuz</th><th>Tür</th><th>Yöntem · Hesap</th><th>Kapattığı satırlar</th><th class="text-right">Tutar</th></tr></thead>
                        <tbody>
                        <?php foreach ($paidLines as $pl): ?>
                            <tr<?= $pl['amount'] < 0 ? ' class="fin-doc-neg"' : '' ?>>
                                <td class="nowrap"><?= $h($pl['date']) ?></td>
                                <td class="nowrap"><?= $h($pl['number']) ?></td>
                                <td class="nowrap"><?= $h($pl['type']) ?></td>
                                <td><?= $h($pl['method']) ?></td>
                                <td class="text-sm"><?= $h($pl['rows']) ?></td>
                                <td class="text-right nowrap fw-600"><?= $pl['amount'] < 0 ? '−' : '' ?><?= $money(abs($pl['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <?php if (!empty($pay['ready'])): ?>
                <table class="fin-doc-totals">
                    <tr><td>Alınan ödemeler</td><td><?= $money($received) ?></td></tr>
                    <?php if ($refunded > 0.004): ?><tr><td>Geri ödenen</td><td>−<?= $money($refunded) ?></td></tr><?php endif; ?>
                    <tr class="fin-doc-grand"><td>Net ödenen</td><td><?= $money($netPaid) ?></td></tr>
                    <tr><td>Taksitlere dağıtılan</td><td><?= $money($sum['paid']) ?></td></tr>
                    <?php if ($credit > 0.004): ?><tr><td>Avans (satıra dağıtılmamış)</td><td><?= $money($credit) ?></td></tr><?php endif; ?>
                </table>
                <?php endif; ?>
            </div>
        </div>
        <?= $docFoot('finPaidDoc', 'Ödenen Dökümü') ?>
    </div>
</div>

<!-- KALAN DÖKÜMÜ -->
<div id="finRemainModal" class="modal-backdrop">
    <div class="modal fin-doc-modal">
        <div class="modal-header">
            <h3 class="modal-title">Kalan · Döküm</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
            <div class="fin-doc" id="finRemainDoc">
                <?= $docHead('Kalan Borç Dökümü') ?>
                <?php if ($isClosed): ?>
                <p class="text-muted fin-doc-empty">Kayıt kapatıldı; kalan borç yok.</p>
                <?php elseif (!$openLines): ?>
                <p class="text-muted fin-doc-empty">Açık taksit yok.</p>
                <?php else: ?>
                <div class="table-wrap">
                    <table class="table fin-doc-table">
                        <thead><tr><th>Satır</th><th>Vade</th><th class="text-right">Tutar</th><th class="text-right">Ödenen</th><th class="text-right">Kalan</th><th>Durum</th></tr></thead>
                        <tbody>
                        <?php foreach ($openLines as $ol): ?>
                            <tr>
                                <td class="nowrap"><?= $h($ol['label']) ?></td>
                                <td class="nowrap"><?= $h($ol['due']) ?></td>
                                <td class="text-right nowrap"><?= $money($ol['amount']) ?></td>
                                <td class="text-right nowrap"><?= $ol['paid'] > 0.004 ? $money($ol['paid']) : '—' ?></td>
                                <td class="text-right nowrap fw-600"><?= $money($ol['rem']) ?></td>
                                <td class="text-sm"><?= $h($ol['badge']['label']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <table class="fin-doc-totals">
                    <tr><td>Ücret</td><td><?= $money($sum['agreed']) ?></td></tr>
                    <tr><td>Ödenen</td><td><?= $money($sum['paid']) ?></td></tr>
                    <?php if (!$isClosed && abs($unplanned) > 0.004): ?>
                    <tr><td>Açık satırlar toplamı</td><td><?= $money($openSum) ?></td></tr>
                    <tr><td>Plana dağıtılmamış</td><td><?= $unplanned < 0 ? '−' : '' ?><?= $money(abs($unplanned)) ?></td></tr>
                    <?php endif; ?>
                    <tr class="fin-doc-grand"><td>Kalan</td><td><?= $money($sum['remaining']) ?></td></tr>
                </table>
            </div>
        </div>
        <?= $docFoot('finRemainDoc', 'Kalan Borç Dökümü') ?>
    </div>
</div>

<!-- GECİKEN DÖKÜMÜ -->
<div id="finLateModal" class="modal-backdrop">
    <div class="modal fin-doc-modal">
        <div class="modal-header">
            <h3 class="modal-title">Geciken · Döküm</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
            <div class="fin-doc" id="finLateDoc">
                <?= $docHead('Geciken Ödemeler Dökümü') ?>
                <?php if ($isClosed): ?>
                <p class="text-muted fin-doc-empty">Kayıt kapatıldı; geciken borç yok.</p>
                <?php elseif (!$lateLines): ?>
                <p class="text-muted fin-doc-empty">Vadesi geçmiş ödenmemiş taksit yok.</p>
                <?php else: ?>
                <div class="table-wrap">
                    <table class="table fin-doc-table">
                        <thead><tr><th>Satır</th><th>Vade</th><th class="text-right">Gecikme</th><th class="text-right">Tutar</th><th class="text-right">Ödenen</th><th class="text-right">Kalan</th></tr></thead>
                        <tbody>
                        <?php foreach ($lateLines as $ll): ?>
                            <tr>
                                <td class="nowrap"><?= $h($ll['label']) ?></td>
                                <td class="nowrap"><?= $h($ll['due']) ?></td>
                                <td class="text-right nowrap"><?= (int) $ll['days'] ?> gün</td>
                                <td class="text-right nowrap"><?= $money($ll['amount']) ?></td>
                                <td class="text-right nowrap"><?= $ll['paid'] > 0.004 ? $money($ll['paid']) : '—' ?></td>
                                <td class="text-right nowrap fw-600"><?= $money($ll['rem']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <table class="fin-doc-totals">
                    <tr class="fin-doc-grand"><td>Geciken toplam</td><td><?= $money($isClosed ? 0 : $lateSum) ?></td></tr>
                </table>
            </div>
        </div>
        <?= $docFoot('finLateDoc', 'Geciken Ödemeler Dökümü') ?>
    </div>
</div>
<script src="<?= $base ?>/assets/panel/js/finance-summary.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-summary.js') ?>" defer></script>
