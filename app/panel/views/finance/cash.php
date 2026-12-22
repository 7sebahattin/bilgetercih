<?php
/**
 * Kasa (Finans v2, Aşama 5c): günlük hesap kartları, hareketler, transfer, elle kayıt, gider, gün sonu kapanışı
 * Beklenen: $ready, $date, $today, $accountId; hazırsa $moves, $accounts, $allAccounts, $lockedUntil, $locked,
 *           $closing, $lastClosing, $unclosed, $recent, $categories, $canCreate, $canVoid, $canClose, $canReopen, $canExpense
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => FinanceV2::money((float) $v);
$fmtDate = static fn(string $d): string => date('d.m.Y', strtotime($d));
$days = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$url  = static fn(string $d, int $acc = 0): string => $base . '/panel/kasa?tarih=' . $d . ($acc ? '&hesap=' . $acc : '');
$ledger       = !empty($ledger);
$mode         = (string) ($mode ?? 'manager');
$limited      = !empty($limited);
$blind        = !empty($blind);
$blindSetting = !empty($blindSetting);
$pending      = $pending ?? null;
$handovers    = $handovers ?? [];
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Kasa</h1>
        <div class="text-sm text-muted"><?= $limited ? 'Günlük kasa defteri ve gün sonu kapanışı' : 'Kasa ve banka hesaplarının günlük hareketleri ve gün sonu kapanışı' ?></div>
    </div>
    <?php if ($ready): ?>
    <div class="kasa-actions">
        <?php if ($canCreate && !$locked && $allAccounts): ?>
        <button type="button" class="btn btn-secondary btn-sm" data-modal-open="kasaMoveModal">Giriş / çıkış</button>
        <?php if (count($allAccounts) > 1): ?>
        <button type="button" class="btn btn-secondary btn-sm" data-modal-open="kasaTransferModal">Transfer</button>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($canExpense && !$locked && $allAccounts): ?>
        <button type="button" class="btn btn-secondary btn-sm" data-modal-open="kasaExpenseModal">Gider ekle</button>
        <?php endif; ?>
        <?php if ($canClose && !$locked && $accounts): ?>
        <button type="button" class="btn btn-primary btn-sm" data-modal-open="kasaCloseModal">Günü kapat</button>
        <?php endif; ?>
        <?php if (!$limited): ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/rapor?bas=<?= $h($date) ?>&amp;bit=<?= $h($date) ?>">Kasa raporu</a>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/farklar">Açık / fazla geçmişi</a>
        <?php if ($ledger): ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/aylik">Aylık döküm</a>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($ledger && !empty($canHandover)): ?>
        <form method="POST" action="<?= $base ?>/panel/kasa/kor-sayim" style="display:inline">
            <?= CSRF::field() ?>
            <input type="hidden" name="blind" value="<?= $blindSetting ? '0' : '1' ?>">
            <button type="submit" class="btn btn-secondary btn-sm" title="Kör sayım açıkken muhasebeci beklenen kasayı görmez">Kör sayım: <?= $blindSetting ? 'Açık' : 'Kapalı' ?></button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">
    Kasa ekranı, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı yeniden çalıştırıldıktan sonra açılır.
</div>
<?php else: ?>

<?php if ($ledger && !empty($canHandover) && $pending): ?>
<!-- BEKLEYEN DEVİR (v73) -->
<div class="alert alert-warning d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <strong>Bekleyen kasa devri:</strong>
        <?= $h($fmtDate((string) $pending['close_date'])) ?> kapanışı ·
        Sayılan nakit <strong><?= $h($money($pending['cash_total'])) ?></strong>
        <?php if (!empty($pending['closed_by_name'])): ?> · Kapatan: <?= $h($pending['closed_by_name']) ?><?php endif; ?>
    </div>
    <button type="button" class="btn btn-primary btn-sm" data-modal-open="kasaHandoverModal">Teslim aldım</button>
</div>
<?php endif; ?>

<!-- TARİH ÇUBUĞU -->
<?php if ($limited): ?>
<div class="card kasa-datebar">
    <strong><?= $h($fmtDate($date)) ?></strong>
    <span class="kasa-day"><?= $h($days[(int) date('w', strtotime($date))]) ?></span>
    <span class="kasa-state"><span class="badge badge-green no-dot">Açık gün</span></span>
</div>
<?php else: ?>
<form method="GET" action="<?= $base ?>/panel/kasa" class="card kasa-datebar">
    <a class="btn btn-secondary btn-sm" href="<?= $h($url($prev, $accountId)) ?>" aria-label="Önceki gün">‹</a>
    <input type="date" name="tarih" value="<?= $h($date) ?>" max="<?= $h($today) ?>" class="form-control" onchange="this.form.submit()" aria-label="Tarih">
    <?php if ($date < $today): ?>
    <a class="btn btn-secondary btn-sm" href="<?= $h($url($next, $accountId)) ?>" aria-label="Sonraki gün">›</a>
    <a class="btn btn-secondary btn-sm" href="<?= $h($url($today, $accountId)) ?>">Bugün</a>
    <?php endif; ?>
    <span class="kasa-day"><?= $h($days[(int) date('w', strtotime($date))]) ?></span>
    <?php if ($accountId): ?><input type="hidden" name="hesap" value="<?= (int) $accountId ?>"><?php endif; ?>
    <span class="kasa-state">
        <?php if ($closing): ?>
            <span class="badge badge-gray no-dot">Kapalı gün</span>
            <span class="text-sm text-muted"><?= $h($closing['closed_by_name'] ?? '') ?> · <?= $h(dt_tr((string) $closing['closed_at'])) ?></span>
        <?php elseif ($locked): ?>
            <span class="badge badge-gray no-dot">Kilitli</span>
            <span class="text-sm text-muted"><?= $h($fmtDate((string) $lockedUntil)) ?> kapanışıyla kilitlendi</span>
        <?php else: ?>
            <span class="badge badge-green no-dot">Açık gün</span>
        <?php endif; ?>
    </span>
</form>
<?php endif; ?>

<?php if ($unclosed && !$locked): ?>
<div class="alert alert-warning kasa-warn">
    Kapatılmamış geçmiş günler var:
    <?php foreach ($unclosed as $i => $u): ?><?= $i ? ', ' : ' ' ?><a href="<?= $h($url((string) $u['movement_date'])) ?>"><?= $h($fmtDate((string) $u['movement_date'])) ?></a><?php endforeach; ?>.
    Bir günü kapatınca o gün ve öncesi kilitlenir.
</div>
<?php endif; ?>

<?php if (!$allAccounts): ?>
<div class="alert alert-info">Henüz aktif kasa/banka hesabı yok. Hesapları <a href="<?= $base ?>/panel/finans/ayarlar">Finans Ayarları</a>'ndan tanımlayabilirsiniz.</div>
<?php endif; ?>

<!-- HESAP KARTLARI -->
<?php
$tot = ['opening' => 0.0, 'in' => 0.0, 'out' => 0.0, 'closing' => 0.0];
foreach ($accounts as $a) { foreach ($tot as $k => $_) { $tot[$k] += $a[$k]; } }
?>
<div class="kasa-grid">
    <?php foreach ($accounts as $a): $sel = $accountId === (int) $a['id']; $hideBal = !empty($a['hide_bal']); ?>
    <a class="card kasa-acc<?= $sel ? ' sel' : '' ?>" href="<?= $h($url($date, $sel ? 0 : (int) $a['id'])) ?>" title="<?= $sel ? 'Tüm hesapları göster' : 'Yalnız bu hesabın hareketleri' ?>">
        <div class="kasa-acc-head">
            <span class="fw-600"><?= $h($a['name']) ?></span>
            <span class="badge badge-gray no-dot"><?= $h(FinanceV2::ACCOUNT_TYPES[$a['type']] ?? $a['type']) ?></span>
        </div>
        <?php if (!$hideBal && !$blind): ?>
        <div class="kasa-acc-bal"><?= $h($money($a['closing'])) ?></div>
        <?php elseif ($hideBal): ?>
        <div class="text-sm text-muted" style="margin:.35rem 0">Günlük hareket</div>
        <?php else: ?>
        <div class="text-sm text-muted" style="margin:.35rem 0">Kör sayım açık</div>
        <?php endif; ?>
        <div class="kasa-acc-rows">
            <?php if (!$hideBal): ?><span>Devreden <b><?= $h($money($a['opening'])) ?></b></span><?php endif; ?>
            <span class="in">Giriş <b><?= $h($money($a['in'])) ?></b></span>
            <span class="out">Çıkış <b><?= $h($money($a['out'])) ?></b></span>
        </div>
    </a>
    <?php endforeach; ?>
    <?php if (!$limited && count($accounts) > 1): ?>
    <div class="card kasa-acc kasa-total">
        <div class="kasa-acc-head"><span class="fw-600">Toplam</span></div>
        <div class="kasa-acc-bal"><?= $h($money($tot['closing'])) ?></div>
        <div class="kasa-acc-rows">
            <span>Devreden <b><?= $h($money($tot['opening'])) ?></b></span>
            <span class="in">Giriş <b><?= $h($money($tot['in'])) ?></b></span>
            <span class="out">Çıkış <b><?= $h($money($tot['out'])) ?></b></span>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php $bd = $breakdown ?? null; if ($bd && $bd['totals']['count'] > 0): ?>
<!-- GÜN ÖZETİ (v72): yönteme ve kaynağa göre -->
<div class="card mb-4 kasa-dayreport">
    <div class="card-header">
        <h2 class="card-title">Gün özeti<?= $accountId && isset($accounts[$accountId]) ? ' · ' . $h($accounts[$accountId]['name']) : '' ?></h2>
        <span class="text-sm text-muted">Giriş <b class="kasa-in"><?= $h($money($bd['totals']['in'])) ?></b> · Çıkış <b class="kasa-out"><?= $h($money($bd['totals']['out'])) ?></b> · Net <b><?= $h($money($bd['totals']['net'])) ?></b></span>
    </div>
    <div class="card-body kasa-groups">
        <?php if ($bd['methods']): ?>
        <div>
            <div class="fw-600 mb-2">Ödeme yöntemine göre</div>
            <?php foreach ($bd['methods'] as $name => $r): ?>
            <div class="kasa-group-row"><span><?= $h($name) ?> <span class="text-muted">(<?= (int) $r['count'] ?>)</span></span><span><span class="kasa-in"><?= $h($money($r['in'])) ?></span><?= $r['out'] > 0 ? ' · <span class="kasa-out">−' . $h($money($r['out'])) . '</span>' : '' ?></span></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div>
            <div class="fw-600 mb-2">İşlem türüne göre</div>
            <?php foreach ($bd['sources'] as $r): ?>
            <div class="kasa-group-row"><span><?= $h($r['label']) ?> <span class="text-muted">(<?= (int) $r['count'] ?>)</span></span><span><?php if ($r['in'] > 0): ?><span class="kasa-in"><?= $h($money($r['in'])) ?></span><?php endif; ?><?= ($r['in'] > 0 && $r['out'] > 0) ? ' · ' : '' ?><?php if ($r['out'] > 0): ?><span class="kasa-out">−<?= $h($money($r['out'])) ?></span><?php endif; ?></span></div>
            <?php endforeach; ?>
            <?php if ($bd['totals']['void_count'] > 0): ?>
            <div class="kasa-group-row text-muted"><span>İptal edilen kayıt (toplama girmez)</span><span><?= (int) $bd['totals']['void_count'] ?> · <?= $h($money($bd['totals']['void_amount'])) ?></span></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- HAREKETLER -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Hareketler<?= $accountId && isset($accounts[$accountId]) ? ' · ' . $h($accounts[$accountId]['name']) : '' ?></h2>
        <?php if ($closing): ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/kapanis/<?= (int) $closing['id'] ?>" target="_blank" rel="noopener">Kapanış fişi</a>
        <?php endif; ?>
    </div>
    <?php if (!$moves): ?>
    <div class="card-body text-muted text-sm">Bu gün için kasa hareketi yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table kasa-moves">
            <thead><tr><th>Tarih · saat</th><th>Hesap</th><th>Tür</th><th>Açıklama</th><th class="text-right">Giriş</th><th class="text-right">Çıkış</th><th>İşlemi yapan</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($moves as $m):
                $void = (int) $m['is_void'] === 1;
                $in   = $m['direction'] === 'giris';
                $src  = (string) $m['source_type'];
                $canVoidRow = !$void && !$locked && $canVoid && ($src === 'manuel' || $src === 'transfer');
            ?>
            <tr class="<?= $void ? 'kasa-void' : '' ?>">
                <td data-label="Tarih · saat" class="nowrap"><?= $h(op_stamp((string) $m['movement_date'], (string) $m['created_at'])) ?></td>
                <td data-label="Hesap"><?= $h($m['account_name']) ?></td>
                <td data-label="Tür"><?= $h(FinanceCash::sourceLabel($src)) ?><?= $void ? ' <span class="badge badge-gray no-dot">İptal</span>' : '' ?></td>
                <td data-label="Açıklama">
                    <?php if ($m['student_id'] && in_array($src, ['odeme', 'odeme_iptal', 'iade', 'iade_iptal'], true)): ?>
                        <a href="<?= $base ?>/panel/ogrenci/<?= (int) $m['student_id'] ?>/finans#odemeler"><?= $h($m['description']) ?></a>
                    <?php else: ?>
                        <?= $h($m['description']) ?>
                    <?php endif; ?>
                    <?php if ($void && (!empty($m['void_reason']) || !empty($m['voided_at']))): ?><div class="text-sm text-muted">İptal<?= !empty($m['voided_at']) ? ' ' . $h(dt_tr((string) $m['voided_at'])) : '' ?><?= !empty($m['void_reason']) ? ': ' . $h($m['void_reason']) : '' ?></div><?php endif; ?>
                </td>
                <td data-label="Giriş" class="text-right kasa-in"><?= $in ? $h($money($m['amount'])) : '' ?></td>
                <td data-label="Çıkış" class="text-right kasa-out"><?= !$in ? $h($money($m['amount'])) : '' ?></td>
                <td data-label="İşlemi yapan"><?= $h($m['user_name'] ?? '') ?></td>
                <td data-label="">
                    <?php if ($canVoidRow): ?>
                    <details class="fin-inline-edit">
                        <summary>İptal</summary>
                        <form method="POST" action="<?= $base ?>/panel/kasa/<?= $src === 'transfer' ? 'transfer/' . (int) $m['source_id'] : 'hareket/' . (int) $m['id'] ?>/iptal">
                            <?= CSRF::field() ?>
                            <input type="hidden" name="back_date" value="<?= $h($date) ?>">
                            <input type="text" name="reason" data-upper class="form-control" maxlength="500" required minlength="3" placeholder="Gerekçe" aria-label="İptal gerekçesi">
                            <button type="submit" class="btn btn-secondary btn-sm"><?= $src === 'transfer' ? 'Transferi iptal et' : 'Kaydı iptal et' ?></button>
                        </form>
                    </details>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($closing && $canReopen && $lastClosing && (int) $lastClosing['id'] === (int) $closing['id']): ?>
<details class="card mb-4 kasa-reopen">
    <summary class="card-body">Günü yeniden aç</summary>
    <form method="POST" action="<?= $base ?>/panel/kasa/kapanis/<?= (int) $closing['id'] ?>/ac" class="card-body" style="padding-top:0">
        <?= CSRF::field() ?>
        <input type="hidden" name="back_date" value="<?= $h($date) ?>">
        <p class="text-sm text-muted" style="margin-top:0">Gün açılınca bu tarihe yeniden kayıt girilebilir; sayım farkı kaydı iptal edilir ve gün tekrar kapatılmalıdır.</p>
        <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
            <input type="text" name="reason" data-upper class="form-control" style="flex:1;min-width:220px" maxlength="500" required minlength="3" placeholder="Gerekçe" aria-label="Yeniden açma gerekçesi">
            <button type="submit" class="btn btn-secondary">Yeniden aç</button>
        </div>
    </form>
</details>
<?php endif; ?>

<?php if ($recent): ?>
<div class="card mb-4">
    <div class="card-header"><h2 class="card-title">Son kapanışlar</h2></div>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Gün</th><th class="text-right">Giriş</th><th class="text-right">Çıkış</th><th class="text-right">Sayım farkı</th><th>Kapatan</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($recent as $c): $re = $c['reopened_at'] !== null; ?>
            <tr>
                <td data-label="Gün"><a href="<?= $h($url((string) $c['close_date'])) ?>"><?= $h($fmtDate((string) $c['close_date'])) ?></a></td>
                <td data-label="Giriş" class="text-right"><?= $h($money($c['total_in'])) ?></td>
                <td data-label="Çıkış" class="text-right"><?= $h($money($c['total_out'])) ?></td>
                <td data-label="Sayım farkı" class="text-right"><?= (float) $c['total_diff'] > 0 ? $h($money($c['total_diff'])) : '—' ?></td>
                <td data-label="Kapatan"><?= $h($c['closed_by_name'] ?? '') ?> · <?= $h(dt_tr((string) $c['closed_at'])) ?></td>
                <td data-label="Durum">
                    <?php if ($re): ?>
                    <span class="badge badge-amber no-dot" title="<?= $h(($c['reopened_by_name'] ?? '') . ' · ' . ($c['reopen_reason'] ?? '')) ?>">Yeniden açıldı · <?= $h(dt_tr((string) $c['reopened_at'])) ?></span>
                    <?php else: ?>
                    <span class="badge badge-gray no-dot">Kapalı</span>
                    <?php endif; ?>
                </td>
                <td data-label=""><a class="text-sm" href="<?= $base ?>/panel/kasa/kapanis/<?= (int) $c['id'] ?>" target="_blank" rel="noopener">Fiş</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if ($ledger && !$limited && $handovers): ?>
<div class="card mb-4">
    <div class="card-header"><h2 class="card-title">Son devirler</h2></div>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Kapanış günü</th>
                    <th class="text-right">Sayılan nakit</th>
                    <th class="text-right">Teslim alınan</th>
                    <th class="text-right">Bozukluk</th>
                    <?php if ($mode === 'manager'): ?><th class="text-right">Devir farkı</th><?php endif; ?>
                    <th>Teslim alan</th>
                    <th>Durum</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($handovers as $ho):
                $st = (string) ($ho['status'] ?? '');
                $d  = (float) ($ho['diff'] ?? 0);
            ?>
            <tr>
                <td data-label="Kapanış günü"><?= $h($fmtDate((string) $ho['close_date'])) ?></td>
                <td data-label="Sayılan nakit" class="text-right"><?= $h($money($ho['cash_total'])) ?></td>
                <td data-label="Teslim alınan" class="text-right"><?= $ho['received_amount'] !== null ? $h($money($ho['received_amount'])) : '—' ?></td>
                <td data-label="Bozukluk" class="text-right"><?= $ho['float_left'] !== null && (float) $ho['float_left'] > 0 ? $h($money($ho['float_left'])) : '—' ?></td>
                <?php if ($mode === 'manager'): ?>
                <td data-label="Devir farkı" class="text-right">
                    <?php if ($st === 'teslim' && abs($d) >= 0.005): ?>
                        <span class="<?= $d > 0 ? 'kasa-out' : 'kasa-in' ?>" title="<?= $h($ho['diff_note'] ?? '') ?>">
                            <?= $d > 0 ? '−' : '+' ?><?= $h($money(abs($d))) ?>
                        </span>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <?php endif; ?>
                <td data-label="Teslim alan"><?= !empty($ho['received_by_name']) ? $h($ho['received_by_name']) . ' · ' . $h(dt_tr((string) $ho['received_at'])) : '—' ?></td>
                <td data-label="Durum">
                    <?php if ($st === 'teslim'): ?>
                        <span class="badge badge-green no-dot">Teslim alındı</span>
                    <?php elseif ($st === 'bekliyor'): ?>
                        <span class="badge badge-amber no-dot">Bekliyor</span>
                    <?php else: ?>
                        <span class="badge badge-gray no-dot">Sonraki devirle kapatıldı</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
$accOptions = static function (string $empty = '— Seçin —') use ($allAccounts, $h): string {
    $o = '<option value="">' . $h($empty) . '</option>';
    foreach ($allAccounts as $a) {
        $o .= '<option value="' . (int) $a['id'] . '">' . $h($a['name']) . ' (' . $h(FinanceV2::ACCOUNT_TYPES[$a['type']] ?? $a['type']) . ')</option>';
    }
    return $o;
};
?>

<?php if ($canCreate && !$locked && $allAccounts): ?>
<!-- ELLE GİRİŞ / ÇIKIŞ -->
<div id="kasaMoveModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:520px">
        <form method="POST" action="<?= $base ?>/panel/kasa/hareket" autocomplete="off">
            <?= CSRF::field() ?>
            <input type="hidden" name="date" value="<?= $h($date) ?>">
            <div class="modal-header">
                <h3 class="modal-title">Kasa girişi / çıkışı · <?= $h($fmtDate($date)) ?></h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <p class="text-sm text-muted" style="margin-top:0">Öğrenci tahsilatı öğrenci kartından, gider «Gider ekle»den girilir. Burası diğer giriş ve çıkışlar içindir (ör. kırtasiye satışı, bankaya yatan faiz).</p>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label" for="kasaMoveDir">Tür</label>
                        <select id="kasaMoveDir" name="direction" class="form-control" required>
                            <option value="giris">Giriş</option>
                            <option value="cikis">Çıkış</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaMoveAmount">Tutar (₺)</label>
                        <input type="text" inputmode="decimal" data-money="lira" id="kasaMoveAmount" name="amount" class="form-control" required placeholder="ör. 1.500,00">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="kasaMoveAcc">Kasa / banka hesabı</label>
                    <select id="kasaMoveAcc" name="account_id" class="form-control" required><?= $accOptions() ?></select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="kasaMoveDesc">Açıklama</label>
                    <input type="text" id="kasaMoveDesc" name="description" data-upper class="form-control" maxlength="255" required minlength="3">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<?php if (count($allAccounts) > 1): ?>
<!-- TRANSFER -->
<div id="kasaTransferModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:520px">
        <form method="POST" action="<?= $base ?>/panel/kasa/transfer" autocomplete="off">
            <?= CSRF::field() ?>
            <input type="hidden" name="date" value="<?= $h($date) ?>">
            <div class="modal-header">
                <h3 class="modal-title">Hesaplar arası transfer · <?= $h($fmtDate($date)) ?></h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label" for="kasaTrFrom">Çıkan hesap</label>
                        <select id="kasaTrFrom" name="from_account_id" class="form-control" required><?= $accOptions() ?></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaTrTo">Giren hesap</label>
                        <select id="kasaTrTo" name="to_account_id" class="form-control" required><?= $accOptions() ?></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaTrAmount">Tutar (₺)</label>
                        <input type="text" inputmode="decimal" data-money="lira" id="kasaTrAmount" name="amount" class="form-control" required placeholder="ör. 20.000,00">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaTrNote">Not</label>
                        <input type="text" id="kasaTrNote" name="note" data-upper class="form-control" maxlength="200" placeholder="ör. BANKAYA YATIRILDI">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-primary">Transferi kaydet</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($canExpense && !$locked && $allAccounts): ?>
<!-- GİDER -->
<div id="kasaExpenseModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:520px">
        <form method="POST" action="<?= $base ?>/panel/gider/kaydet" autocomplete="off">
            <?= CSRF::field() ?>
            <input type="hidden" name="expense_date" value="<?= $h($date) ?>">
            <input type="hidden" name="donus" value="kasa">
            <div class="modal-header">
                <h3 class="modal-title">Gider ekle · <?= $h($fmtDate($date)) ?></h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label" for="kasaExpAmount">Tutar (₺)</label>
                        <input type="text" inputmode="decimal" data-money="lira" id="kasaExpAmount" name="amount" class="form-control" required placeholder="ör. 750,00">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaExpAcc">Ödendiği hesap</label>
                        <select id="kasaExpAcc" name="cash_account_id" class="form-control" required><?= $accOptions() ?></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaExpCat">Kategori</label>
                        <select id="kasaExpCat" name="category_id" class="form-control">
                            <option value="">— Seçilmedi —</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"><?= $h($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaExpVendor">Tedarikçi</label>
                        <input type="text" id="kasaExpVendor" name="vendor" data-upper class="form-control" maxlength="150">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="kasaExpDesc">Açıklama</label>
                    <input type="text" id="kasaExpDesc" name="description" data-upper class="form-control" maxlength="255">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-primary">Gideri kaydet</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canClose && !$locked && $accounts):
    $closeAccounts = $limited
        ? array_values(array_filter($accounts, static fn(array $a): bool => ($a['type'] ?? '') === 'kasa'))
        : array_values($accounts);
?>
<!-- GÜNÜ KAPAT -->
<div id="kasaCloseModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:640px">
        <form method="POST" action="<?= $base ?>/panel/kasa/kapat" autocomplete="off" id="kasaCloseForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="date" value="<?= $h($date) ?>">
            <div class="modal-header">
                <h3 class="modal-title">Günü kapat · <?= $h($fmtDate($date)) ?></h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <p class="text-sm text-muted" style="margin-top:0">
                    <?php if ($blind): ?>
                        Kör sayım açık: kasada fiilen saydığınız nakit tutarı girin. Kapatılan gün ve öncesine yeni kayıt girilemez.
                    <?php else: ?>
                        <?= $limited ? 'Nakit kasada saydığınız tutarı girin.' : 'Her hesap için sayılan ya da hesap ekstresindeki tutarı girin.' ?>
                        Fark varsa açıklama zorunludur ve fark kasaya «Kapanış farkı» olarak işlenir.
                        Kapatılan gün ve öncesine yeni kayıt girilemez.
                    <?php endif; ?>
                </p>
                <div class="table-wrap">
                    <table class="table kasa-close-table">
                        <thead>
                            <tr>
                                <th>Hesap</th>
                                <?php if (!$blind): ?><th class="text-right">Beklenen</th><?php endif; ?>
                                <th class="text-right">Sayılan</th>
                                <?php if (!$blind): ?><th class="text-right">Fark</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($closeAccounts as $a): ?>
                        <tr<?= $blind ? '' : ' data-expected="' . $h(round($a['closing'], 2)) . '"' ?>>
                            <td><?= $h($a['name']) ?></td>
                            <?php if (!$blind): ?><td class="text-right"><?= $h($money($a['closing'])) ?></td><?php endif; ?>
                            <td class="text-right"><input type="text" inputmode="decimal" data-money="lira" data-money-neg name="counted[<?= (int) $a['id'] ?>]" class="form-control kasa-count" value="<?= $blind ? '' : $h((string) (int) round($a['closing'])) ?>"<?= $blind ? ' required' : '' ?> aria-label="<?= $h($a['name']) ?> sayılan"></td>
                            <?php if (!$blind): ?><td class="text-right kasa-diff">—</td><?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="form-group" style="margin-top:.75rem">
                    <label class="form-label" for="kasaCloseNote">Açıklama <span class="text-muted text-sm">(<?= $blind ? 'isteğe bağlı' : 'fark varsa zorunlu' ?>)</span></label>
                    <input type="text" id="kasaCloseNote" name="note" data-upper class="form-control" maxlength="500">
                </div>
                <?php if ($unclosed): ?>
                <div class="alert alert-warning text-sm" style="margin:0">Önceki kapatılmamış günler de bu kapanışla kilitlenecek.</div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-primary">Günü kapat</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($ledger && !empty($canHandover) && $pending): ?>
<!-- MÜDÜR TESLİM ALDI (v73) -->
<div id="kasaHandoverModal" class="modal-backdrop" data-static-backdrop="1">
    <div class="modal" style="max-width:540px">
        <form method="POST" action="<?= $base ?>/panel/kasa/devir" autocomplete="off" id="kasaHandoverForm" data-expected="<?= $h(round((float) $pending['cash_total'], 2)) ?>">
            <?= CSRF::field() ?>
            <input type="hidden" name="handover_id" value="<?= (int) $pending['id'] ?>">
            <div class="modal-header">
                <h3 class="modal-title">Kasayı teslim al · <?= $h($fmtDate((string) $pending['close_date'])) ?></h3>
                <button type="button" class="modal-close" data-modal-close aria-label="Kapat">×</button>
            </div>
            <div class="modal-body">
                <p class="text-sm text-muted" style="margin-top:0">
                    Muhasebeci kapanışta <strong><?= $h($money($pending['cash_total'])) ?></strong> nakit saydı.
                    Teslim aldığınız tutar MÜDÜR KASASI'na aktarılır; ertesi gün için bırakılan bozukluk nakit kasada kalır.
                </p>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label" for="kasaHoReceived">Teslim alınan (₺)</label>
                        <input type="text" inputmode="decimal" data-money="lira" id="kasaHoReceived" name="received" class="form-control" value="<?= $h((string) (int) round((float) $pending['cash_total'])) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kasaHoFloat">Bırakılan bozukluk (₺)</label>
                        <input type="text" inputmode="decimal" data-money="lira" id="kasaHoFloat" name="float_left" class="form-control" value="0">
                    </div>
                </div>
                <div class="text-sm mb-3" id="kasaHoDiffBox"></div>
                <div class="form-group" style="margin-bottom:0">
                    <label class="form-label" for="kasaHoNote">Fark açıklaması <span class="text-muted text-sm">(tutar farklıysa zorunlu)</span></label>
                    <input type="text" id="kasaHoNote" name="note" data-upper class="form-control" maxlength="500">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
                <button type="submit" class="btn btn-primary">Teslim aldım</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script src="<?= $base ?>/assets/panel/js/finance-cash.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-cash.js') ?>" defer></script>
<?php endif; ?>
