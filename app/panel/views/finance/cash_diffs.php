<?php
/**
 * Açık / Fazla Geçmişi (Finans v2, Kasa Faz 1, v72) — gün sonu sayım farkları.
 * Fark = sayılan − beklenen: eksi «açık», artı «fazla». Yeniden açılan kapanışlar listede
 * işaretli görünür, toplamlara girmez.
 * Beklenen: $ready, $from, $to, $accountId, $rows, $totals, $accounts, $canExport
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => FinanceV2::money((float) $v);
$qs = http_build_query(array_filter(['bas' => $from, 'bit' => $to, 'hesap' => $accountId ?: null]));
$signed = static fn(float $d): string => ($d > 0 ? '+' : ($d < 0 ? '−' : '')) . FinanceV2::money(abs($d));
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Açık / Fazla Geçmişi</h1>
        <div class="text-sm text-muted"><?= $h(date('d.m.Y', strtotime($from))) ?> – <?= $h(date('d.m.Y', strtotime($to))) ?> arası gün sonu sayım farkları</div>
    </div>
    <div class="kasa-actions">
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa">Kasaya dön</a>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/rapor">Kasa raporu</a>
        <?php if ($ready && $rows && $canExport): ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/farklar?<?= $h($qs) ?>&amp;excel=1">Excel</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">Açık / fazla geçmişi, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı yeniden çalıştırıldıktan sonra açılır.</div>
<?php else: ?>

<form method="GET" action="<?= $base ?>/panel/kasa/farklar" class="card mb-4" style="padding:1rem">
    <div class="kasa-filters">
        <div>
            <label class="form-label" for="kfBas">Başlangıç</label>
            <input type="date" id="kfBas" name="bas" value="<?= $h($from) ?>" class="form-control">
        </div>
        <div>
            <label class="form-label" for="kfBit">Bitiş</label>
            <input type="date" id="kfBit" name="bit" value="<?= $h($to) ?>" class="form-control">
        </div>
        <div>
            <label class="form-label" for="kfHesap">Hesap</label>
            <select id="kfHesap" name="hesap" class="form-control">
                <option value="0">Tüm hesaplar</option>
                <?php foreach ($accounts as $a): ?>
                <option value="<?= (int) $a['id'] ?>"<?= $accountId === (int) $a['id'] ? ' selected' : '' ?>><?= $h($a['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kasa-filters-btns">
            <button type="submit" class="btn btn-primary">Göster</button>
            <a href="<?= $base ?>/panel/kasa/farklar" class="btn btn-secondary">Son 90 gün</a>
        </div>
    </div>
</form>

<div class="kasa-sum mb-4">
    <div class="card warn"><span>Toplam açık (<?= (int) $totals['short_count'] ?> kez)</span><b><?= $h($money($totals['short'])) ?></b></div>
    <div class="card ok"><span>Toplam fazla (<?= (int) $totals['over_count'] ?> kez)</span><b><?= $h($money($totals['over'])) ?></b></div>
    <div class="card"><span>Net fark</span><b><?= $h($signed((float) $totals['net'])) ?></b></div>
    <div class="card"><span>Farklı gün sayısı</span><b><?= (int) $totals['days'] ?></b></div>
</div>

<?php if ($totals['by_account'] && count($totals['by_account']) > 1): ?>
<div class="kasa-groups mb-4">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Hesaba göre</h2></div>
        <div class="card-body">
            <?php foreach ($totals['by_account'] as $name => $r): ?>
            <div class="kasa-group-row"><span><?= $h($name) ?> <span class="text-muted">(<?= (int) $r['count'] ?>)</span></span><span>Açık <span class="kasa-diff-short"><?= $h($money($r['short'])) ?></span> · Fazla <span class="kasa-diff-over"><?= $h($money($r['over'])) ?></span></span></div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <?php if (!$rows): ?>
    <div class="card-body text-muted">Bu aralıkta sayım farkı yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Gün</th><th>Hesap</th><th class="text-right">Beklenen</th><th class="text-right">Sayılan</th><th class="text-right">Fark</th><th>Kapatan</th><th>Açıklama</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r):
                $d  = (float) $r['difference'];
                $re = !empty($r['reopened_at']);
            ?>
            <tr class="<?= $re ? 'kasa-void' : '' ?>">
                <td data-label="Gün" class="nowrap"><a href="<?= $base ?>/panel/kasa?tarih=<?= $h($r['close_date']) ?>"><?= $h(date('d.m.Y', strtotime((string) $r['close_date']))) ?></a></td>
                <td data-label="Hesap"><?= $h($r['account_name'] ?? '') ?></td>
                <td data-label="Beklenen" class="text-right"><?= $h($money($r['expected'])) ?></td>
                <td data-label="Sayılan" class="text-right"><?= $h($money($r['counted'])) ?></td>
                <td data-label="Fark" class="text-right nowrap"><span class="<?= $d < 0 ? 'kasa-diff-short' : 'kasa-diff-over' ?>"><?= $h($signed($d)) ?></span> <span class="badge <?= $d < 0 ? 'badge-red' : 'badge-green' ?> no-dot"><?= $d < 0 ? 'Açık' : 'Fazla' ?></span></td>
                <td data-label="Kapatan"><?= $h($r['closed_by_name'] ?? '') ?><?= !empty($r['closed_at']) ? ' · ' . $h(dt_tr((string) $r['closed_at'])) : '' ?></td>
                <td data-label="Açıklama">
                    <?= $h($r['note'] ?? '') ?>
                    <?php if ($re): ?><div class="text-sm text-muted">Yeniden açıldı <?= $h(dt_tr((string) $r['reopened_at'])) ?><?= !empty($r['reopened_by_name']) ? ' · ' . $h($r['reopened_by_name']) : '' ?><?= !empty($r['reopen_reason']) ? ': ' . $h($r['reopen_reason']) : '' ?> (toplama girmez)</div><?php endif; ?>
                </td>
                <td data-label=""><a class="text-sm" href="<?= $base ?>/panel/kasa/kapanis/<?= (int) $r['closing_id'] ?>" target="_blank" rel="noopener">Fiş</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
