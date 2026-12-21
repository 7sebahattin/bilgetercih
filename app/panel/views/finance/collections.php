<?php
/**
 * Tahsilatlar (Finans v2, Aşama 5c) — tarih aralığındaki tahsilat ve geri ödemeler, yöntem/hesap/kişi alt toplamları
 * Beklenen: $ready, $from, $to, $accountId, $accounts, $rows, $by_method, $by_account, $by_user, $totals
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => FinanceV2::money((float) $v);
$qs = http_build_query(array_filter(['bas' => $from, 'bit' => $to, 'hesap' => $accountId ?: null]));
$groups = ['by_method' => 'Ödeme yöntemine göre', 'by_account' => 'Hesaba göre', 'by_user' => 'İşlemi yapana göre'];
$limited = !empty($limited);
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Tahsilatlar</h1>
        <div class="text-sm text-muted"><?= $limited ? $h(date('d.m.Y', strtotime($from))) . ' (bugün) tahsilat ve geri ödemeleri' : $h(date('d.m.Y', strtotime($from))) . ' – ' . $h(date('d.m.Y', strtotime($to))) . ' arası tahsilat ve geri ödemeler' ?></div>
    </div>
    <?php if ($ready && $rows && !$limited && Auth::can('finance_export')): ?>
    <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/finans/tahsilatlar?<?= $h($qs) ?>&amp;excel=1">Excel</a>
    <?php endif; ?>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">Tahsilatlar listesi, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı yeniden çalıştırıldıktan sonra açılır.</div>
<?php else: ?>

<form method="GET" action="<?= $base ?>/panel/finans/tahsilatlar" class="card mb-4" style="padding:1rem">
    <div class="d-flex" style="gap:.75rem;flex-wrap:wrap;align-items:flex-end">
        <?php if (!$limited): ?>
        <div style="min-width:150px">
            <label class="form-label" for="tsBas">Başlangıç</label>
            <input type="date" id="tsBas" name="bas" value="<?= $h($from) ?>" class="form-control">
        </div>
        <div style="min-width:150px">
            <label class="form-label" for="tsBit">Bitiş</label>
            <input type="date" id="tsBit" name="bit" value="<?= $h($to) ?>" class="form-control">
        </div>
        <?php endif; ?>
        <div style="flex:1;min-width:160px">
            <label class="form-label" for="tsHesap">Hesap</label>
            <select id="tsHesap" name="hesap" class="form-control">
                <option value="0">Tüm hesaplar</option>
                <?php foreach ($accounts as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= $accountId === (int) $a['id'] ? 'selected' : '' ?>><?= $h($a['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Göster</button>
            <?php if (!$limited): ?>
            <a href="<?= $base ?>/panel/finans/tahsilatlar" class="btn btn-secondary">Bu ay</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="kasa-sum mb-4">
    <div class="card"><span>Tahsilat (<?= (int) $totals['count'] ?> işlem)</span><b><?= $h($money($totals['in'])) ?></b></div>
    <div class="card warn"><span>Geri ödeme</span><b><?= $h($money($totals['out'])) ?></b></div>
    <div class="card ok"><span>Net</span><b><?= $h($money($totals['net'])) ?></b></div>
</div>

<?php if ($rows): ?>
<div class="kasa-groups mb-4">
    <?php foreach ($groups as $k => $title): ?>
    <div class="card">
        <div class="card-header"><h2 class="card-title"><?= $h($title) ?></h2></div>
        <div class="card-body">
            <?php foreach (${$k} as $name => $sum): ?>
            <div class="kasa-group-row"><span><?= $h($name) ?></span><b><?= $h($money($sum)) ?></b></div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
    <?php if (!$rows): ?>
    <div class="card-body text-muted">Bu aralıkta tahsilat yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Tarih</th><th>Makbuz</th><th>Öğrenci</th><th>Yöntem</th><th>Hesap</th><th class="text-right">Tutar</th><th>İşlemi yapan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $iade = $r['kind'] === 'iade'; $void = (int) $r['is_void'] === 1; ?>
            <tr class="<?= $void ? 'kasa-void' : '' ?>">
                <td data-label="Tarih" class="nowrap"><?= $h(op_stamp((string) $r['tarih'], (string) ($r['olusturma'] ?? ''))) ?></td>
                <td data-label="Makbuz"><?= $h($r['receipt'] ?? '') ?><?= $iade ? ' <span class="badge badge-amber no-dot">İade</span>' : '' ?><?= $void ? ' <span class="badge badge-gray no-dot">İptal</span>' : '' ?></td>
                <td data-label="Öğrenci">
                    <?php if (!empty($r['student_id'])): ?>
                    <a href="<?= $base ?>/panel/ogrenci/<?= (int) $r['student_id'] ?>/finans#odemeler"><?= $h($r['student_name'] ?? '') ?></a>
                    <?php else: ?><?= $h($r['student_name'] ?? '') ?><?php endif; ?>
                </td>
                <td data-label="Yöntem"><?= $h($r['method_name'] ?? '') ?></td>
                <td data-label="Hesap"><?= $h($r['account_name'] ?? '—') ?></td>
                <td data-label="Tutar" class="text-right fw-600<?= $iade ? ' kasa-out' : '' ?>"><?= $iade ? '−' : '' ?><?= $h($money($r['amount'])) ?></td>
                <td data-label="İşlemi yapan"><?= $h($r['user_name'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
