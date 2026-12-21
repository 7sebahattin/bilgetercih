<?php
/**
 * Kasa Raporu (Finans v2, Kasa Faz 1, v72) — tarih aralığındaki kasa hareketleri,
 * hesap / işlem türü / ödeme yöntemi / gider kategorisi / iptal süzgeçleri, özetler ve Excel.
 * Beklenen: $ready, $from, $to, $filters, $rows (bu sayfa), $total, $page, $pages, $breakdown,
 *           $accounts, $methods, $categories, $canExport
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn($v): string => FinanceV2::money((float) $v);
$q = array_filter([
    'bas'      => $from,
    'bit'      => $to,
    'hesap'    => $filters['account_id'] ?: null,
    'kaynak'   => $filters['source'] !== '' ? $filters['source'] : null,
    'yontem'   => $filters['method_id'] ?: null,
    'kategori' => $filters['category_id'] ?: null,
    'iptal'    => $filters['iptal'] !== '' ? $filters['iptal'] : null,
]);
$qs = http_build_query($q);
$pageUrl = static fn(int $p): string => $base . '/panel/kasa/rapor?' . http_build_query($q + ['sayfa' => $p]);
$t = $breakdown['totals'];
$sel = static fn($a, $b): string => (string) $a === (string) $b ? ' selected' : '';
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Kasa Raporu</h1>
        <div class="text-sm text-muted"><?= $h(date('d.m.Y', strtotime($from))) ?> – <?= $h(date('d.m.Y', strtotime($to))) ?> arası kasa ve banka hareketleri</div>
    </div>
    <div class="kasa-actions">
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa?tarih=<?= $h($to) ?>">Kasaya dön</a>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/farklar">Açık / fazla geçmişi</a>
        <?php if ($ready && $total && $canExport): ?>
        <a class="btn btn-secondary btn-sm" href="<?= $base ?>/panel/kasa/rapor?<?= $h($qs) ?>&amp;excel=1">Excel</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning">Kasa raporu, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı yeniden çalıştırıldıktan sonra açılır.</div>
<?php else: ?>

<form method="GET" action="<?= $base ?>/panel/kasa/rapor" class="card mb-4" style="padding:1rem">
    <div class="kasa-filters">
        <div>
            <label class="form-label" for="krBas">Başlangıç</label>
            <input type="date" id="krBas" name="bas" value="<?= $h($from) ?>" class="form-control">
        </div>
        <div>
            <label class="form-label" for="krBit">Bitiş</label>
            <input type="date" id="krBit" name="bit" value="<?= $h($to) ?>" class="form-control">
        </div>
        <div>
            <label class="form-label" for="krHesap">Hesap</label>
            <select id="krHesap" name="hesap" class="form-control">
                <option value="0">Tüm hesaplar</option>
                <?php foreach ($accounts as $a): ?>
                <option value="<?= (int) $a['id'] ?>"<?= $sel($filters['account_id'], (int) $a['id']) ?>><?= $h($a['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="krKaynak">İşlem türü</label>
            <select id="krKaynak" name="kaynak" class="form-control">
                <option value="">Tümü</option>
                <?php foreach (FinanceCashReport::SOURCE_ORDER as $src): ?>
                <option value="<?= $h($src) ?>"<?= $sel($filters['source'], $src) ?>><?= $h(FinanceCashReport::sourceLabel($src)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="krYontem">Ödeme yöntemi</label>
            <select id="krYontem" name="yontem" class="form-control">
                <option value="0">Tümü</option>
                <?php foreach ($methods as $pm): ?>
                <option value="<?= (int) $pm['id'] ?>"<?= $sel($filters['method_id'], (int) $pm['id']) ?>><?= $h($pm['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="krKategori">Gider kategorisi</label>
            <select id="krKategori" name="kategori" class="form-control">
                <option value="0">Tümü</option>
                <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= $sel($filters['category_id'], (int) $c['id']) ?>><?= $h($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="krIptal">İptaller</label>
            <select id="krIptal" name="iptal" class="form-control">
                <option value="">Listede göster</option>
                <option value="haric"<?= $sel($filters['iptal'], 'haric') ?>>Gizle</option>
                <option value="yalniz"<?= $sel($filters['iptal'], 'yalniz') ?>>Yalnız iptaller</option>
            </select>
        </div>
        <div class="kasa-filters-btns">
            <button type="submit" class="btn btn-primary">Göster</button>
            <a href="<?= $base ?>/panel/kasa/rapor" class="btn btn-secondary">Temizle</a>
        </div>
    </div>
    <div class="text-sm text-muted mt-2">Ödeme yöntemi süzgeci tahsilat ve geri ödemeleri, gider kategorisi süzgeci giderleri gösterir.</div>
</form>

<div class="kasa-sum mb-4">
    <div class="card ok"><span>Giriş (<?= (int) $t['count'] ?> işlem)</span><b><?= $h($money($t['in'])) ?></b></div>
    <div class="card warn"><span>Çıkış</span><b><?= $h($money($t['out'])) ?></b></div>
    <div class="card"><span>Net</span><b><?= $h($money($t['net'])) ?></b></div>
    <?php if ($t['void_count'] > 0): ?>
    <div class="card"><span>İptal edilen (<?= (int) $t['void_count'] ?> kayıt, toplama girmez)</span><b><?= $h($money($t['void_amount'])) ?></b></div>
    <?php endif; ?>
</div>

<?php if ($t['count'] > 0): ?>
<div class="kasa-groups mb-4">
    <?php if ($breakdown['methods']): ?>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Ödeme yöntemine göre</h2></div>
        <div class="card-body">
            <?php foreach ($breakdown['methods'] as $name => $r): ?>
            <div class="kasa-group-row"><span><?= $h($name) ?> <span class="text-muted">(<?= (int) $r['count'] ?>)</span></span><b><?= $h($money($r['net'])) ?></b></div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <div class="card">
        <div class="card-header"><h2 class="card-title">İşlem türüne göre</h2></div>
        <div class="card-body">
            <?php foreach ($breakdown['sources'] as $r): ?>
            <div class="kasa-group-row"><span><?= $h($r['label']) ?> <span class="text-muted">(<?= (int) $r['count'] ?>)</span></span><b class="<?= $r['net'] < 0 ? 'kasa-out' : 'kasa-in' ?>"><?= $r['net'] < 0 ? '−' : '' ?><?= $h($money(abs($r['net']))) ?></b></div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($breakdown['categories']): ?>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Gider kategorisine göre</h2></div>
        <div class="card-body">
            <?php foreach ($breakdown['categories'] as $name => $r): ?>
            <div class="kasa-group-row"><span><?= $h($name) ?> <span class="text-muted">(<?= (int) $r['count'] ?>)</span></span><b class="kasa-out"><?= $h($money($r['out'] - $r['in'])) ?></b></div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <?php if (!$rows): ?>
    <div class="card-body text-muted">Bu süzgeçle kasa hareketi yok.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Tarih · saat</th><th>Hesap</th><th>Tür</th><th>Yöntem / kategori</th><th>Açıklama</th><th class="text-right">Giriş</th><th class="text-right">Çıkış</th><th>İşlemi yapan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $m):
                $void = (int) $m['is_void'] === 1;
                $in   = $m['direction'] === 'giris';
                $src  = (string) $m['source_type'];
                $extra = !empty($m['method_name']) ? (string) $m['method_name'] : (!empty($m['category_name']) ? (string) $m['category_name'] : '');
            ?>
            <tr class="<?= $void ? 'kasa-void' : '' ?>">
                <td data-label="Tarih · saat" class="nowrap"><?= $h(op_stamp((string) $m['movement_date'], (string) $m['created_at'])) ?></td>
                <td data-label="Hesap"><?= $h($m['account_name'] ?? '') ?></td>
                <td data-label="Tür"><?= $h(FinanceCashReport::sourceLabel($src)) ?><?= $void ? ' <span class="badge badge-gray no-dot">İptal</span>' : '' ?></td>
                <td data-label="Yöntem / kategori"><?= $h($extra !== '' ? $extra : '—') ?></td>
                <td data-label="Açıklama">
                    <?php if (!empty($m['student_id']) && in_array($src, FinanceCashReport::METHOD_SOURCES, true)): ?>
                        <a href="<?= $base ?>/panel/ogrenci/<?= (int) $m['student_id'] ?>/finans#odemeler"><?= $h($m['description']) ?></a>
                    <?php else: ?>
                        <?= $h($m['description']) ?>
                    <?php endif; ?>
                    <?php if ($void && (!empty($m['void_reason']) || !empty($m['voided_at']))): ?><div class="text-sm text-muted">İptal<?= !empty($m['voided_at']) ? ' ' . $h(dt_tr((string) $m['voided_at'])) : '' ?><?= !empty($m['voided_by_name']) ? ' · ' . $h($m['voided_by_name']) : '' ?><?= !empty($m['void_reason']) ? ': ' . $h($m['void_reason']) : '' ?></div><?php endif; ?>
                </td>
                <td data-label="Giriş" class="text-right kasa-in"><?= $in ? $h($money($m['amount'])) : '' ?></td>
                <td data-label="Çıkış" class="text-right kasa-out"><?= !$in ? $h($money($m['amount'])) : '' ?></td>
                <td data-label="İşlemi yapan"><?= $h($m['user_name'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
    <div class="card-body d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
        <span class="text-sm text-muted"><?= (int) $total ?> hareket · sayfa <?= (int) $page ?> / <?= (int) $pages ?> (Excel tümünü verir)</span>
        <span class="d-flex" style="gap:.5rem">
            <?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="<?= $h($pageUrl($page - 1)) ?>">‹ Önceki</a><?php endif; ?>
            <?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= $h($pageUrl($page + 1)) ?>">Sonraki ›</a><?php endif; ?>
        </span>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
