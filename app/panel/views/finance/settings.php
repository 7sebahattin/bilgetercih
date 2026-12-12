<?php
/**
 * Finans Ayarları (Finans v2, Aşama 5a): ödeme yöntemleri + kasa/banka hesapları
 * Beklenen: $ready, $methods, $accounts, $types, $base
 */
$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$activeAccounts = array_values(array_filter($accounts, static fn(array $a): bool => (int) $a['is_active'] === 1));
$accountOptions = static function (?int $selected) use ($activeAccounts, $h): string {
    $out = '<option value="">— Seçilmedi —</option>';
    foreach ($activeAccounts as $a) {
        $sel = $selected === (int) $a['id'] ? ' selected' : '';
        $out .= '<option value="' . (int) $a['id'] . '"' . $sel . '>' . $h($a['name']) . '</option>';
    }
    return $out;
};
?>

<?php if (!$ready): ?>
<div class="alert alert-warning">
    Finans Ayarları, Süper Admin → Migrasyon Merkezi'nde «Finans v2» kartı çalıştırıldıktan sonra açılır.
</div>
<?php else: ?>

<div class="alert alert-info d-flex align-center justify-between" style="gap:.75rem;flex-wrap:wrap">
    <span>Velilere otomatik ödeme hatırlatma SMS'leri, kurallar ve gönderim saati ayrı ekranda.</span>
    <a href="<?= $base ?>/panel/finans/sms-hatirlatma" class="btn btn-primary btn-sm">SMS Hatırlatma</a>
</div>

<div class="fin-set-grid">

<!-- ÖDEME YÖNTEMLERİ -->
<div class="card card-head-color head-navy">
    <div class="card-header"><h2 class="card-title">Ödeme yöntemleri</h2></div>
    <div class="card-body">
        <p class="text-sm text-muted" style="margin-top:0">
            Nakit, Kart ve Havale/EFT sabittir. Yeni yöntem ekleyebilir, her yönteme ödemenin varsayılan olarak gideceği kasa/banka hesabını seçebilirsiniz.
        </p>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead><tr><th>Yöntem</th><th>Varsayılan hesap</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($methods as $m): $sys = (int) $m['is_system'] === 1; $act = (int) $m['is_active'] === 1; ?>
                <tr>
                    <td data-label="Yöntem" class="fw-600"><?= $h($m['name']) ?><?= $sys ? ' <span class="badge badge-gray no-dot">Sabit</span>' : '' ?></td>
                    <td data-label="Varsayılan hesap"><?= $h($m['account_name'] ?? '—') ?></td>
                    <td data-label="Durum"><span class="badge badge-<?= $act ? 'green' : 'gray' ?> no-dot"><?= $act ? 'Aktif' : 'Pasif' ?></span></td>
                    <td data-label="">
                        <details class="fin-inline-edit">
                            <summary>Düzenle</summary>
                            <form method="POST" action="<?= $base ?>/panel/finans/ayarlar/yontem/kaydet">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                <?php if (!$sys): ?>
                                <input type="text" name="name" class="form-control" value="<?= $h($m['name']) ?>" maxlength="60" required aria-label="Yöntem adı">
                                <?php endif; ?>
                                <select name="default_account_id" class="form-select" aria-label="Varsayılan hesap"><?= $accountOptions($m['default_account_id'] !== null ? (int) $m['default_account_id'] : null) ?></select>
                                <input type="number" name="sort_order" class="form-control" value="<?= (int) $m['sort_order'] ?>" min="0" max="999" aria-label="Sıra">
                                <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
                            </form>
                            <?php if (!$sys): ?>
                            <form method="POST" action="<?= $base ?>/panel/finans/ayarlar/yontem/<?= (int) $m['id'] ?>/durum">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm"><?= $act ? 'Pasife al' : 'Aktif et' ?></button>
                            </form>
                            <?php endif; ?>
                        </details>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <details class="fin-details">
            <summary>+ Yeni ödeme yöntemi</summary>
            <form method="POST" action="<?= $base ?>/panel/finans/ayarlar/yontem/kaydet" class="form-row cols-2">
                <?= CSRF::field() ?>
                <div class="form-group">
                    <label class="form-label" for="pmName">Ad</label>
                    <input type="text" id="pmName" name="name" class="form-control" maxlength="60" required placeholder="ör. Çek, Sanal POS">
                </div>
                <div class="form-group">
                    <label class="form-label" for="pmAccount">Varsayılan hesap</label>
                    <select id="pmAccount" name="default_account_id" class="form-select"><?= $accountOptions(null) ?></select>
                </div>
                <div><button type="submit" class="btn btn-primary btn-sm">Ekle</button></div>
            </form>
        </details>
    </div>
</div>

<!-- KASA / BANKA HESAPLARI -->
<div class="card card-head-color head-teal">
    <div class="card-header"><h2 class="card-title">Kasa ve banka hesapları</h2></div>
    <div class="card-body">
        <p class="text-sm text-muted" style="margin-top:0">
            Hesaplar silinmez; kullanılmayan hesabı pasife alabilirsiniz. Açılış bakiyesi, hesabın takibe başladığı günkü tutardır.
        </p>
        <?php if (!$accounts): ?>
            <p class="text-muted">Henüz hesap yok. Önce bir kasa (ör. «Merkez Kasa») ve kullandığınız banka hesaplarını ekleyin.</p>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table bt-responsive-table">
                <thead><tr><th>Hesap</th><th>Tür</th><th class="text-right">Açılış</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($accounts as $a): $act = (int) $a['is_active'] === 1; ?>
                <tr>
                    <td data-label="Hesap">
                        <span class="fw-600"><?= $h($a['name']) ?></span>
                        <?php if (!empty($a['bank_name']) || !empty($a['iban'])): ?>
                        <div class="text-xs text-muted"><?= $h(trim(($a['bank_name'] ?? '') . ' ' . ($a['iban'] ?? ''))) ?></div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Tür"><?= $h($types[$a['type']] ?? $a['type']) ?></td>
                    <td data-label="Açılış" class="text-right nowrap">
                        <?= FinanceV2::money((float) $a['opening_balance']) ?>
                        <?php if (!empty($a['opening_date'])): ?><div class="text-xs text-muted"><?= $h(date('d.m.Y', strtotime((string) $a['opening_date']))) ?></div><?php endif; ?>
                    </td>
                    <td data-label="Durum"><span class="badge badge-<?= $act ? 'green' : 'gray' ?> no-dot"><?= $act ? 'Aktif' : 'Pasif' ?></span></td>
                    <td data-label="">
                        <details class="fin-inline-edit">
                            <summary>Düzenle</summary>
                            <form method="POST" action="<?= $base ?>/panel/finans/ayarlar/hesap/kaydet">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <input type="text" name="name" class="form-control" value="<?= $h($a['name']) ?>" maxlength="60" required aria-label="Hesap adı">
                                <select name="type" class="form-select" aria-label="Tür">
                                    <?php foreach ($types as $tk => $tl): ?>
                                    <option value="<?= $h($tk) ?>"<?= $a['type'] === $tk ? ' selected' : '' ?>><?= $h($tl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" name="bank_name" class="form-control" value="<?= $h($a['bank_name'] ?? '') ?>" maxlength="100" placeholder="Banka adı" aria-label="Banka adı">
                                <input type="text" name="iban" class="form-control" value="<?= $h($a['iban'] ?? '') ?>" maxlength="34" placeholder="IBAN (isteğe bağlı)" aria-label="IBAN">
                                <input type="text" inputmode="decimal" data-money="lira" data-money-neg name="opening_balance" class="form-control" value="<?= (int) round((float) $a['opening_balance']) ?>" aria-label="Açılış bakiyesi">
                                <input type="date" name="opening_date" class="form-control" value="<?= $h($a['opening_date'] ?? '') ?>" aria-label="Açılış tarihi">
                                <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
                            </form>
                            <form method="POST" action="<?= $base ?>/panel/finans/ayarlar/hesap/<?= (int) $a['id'] ?>/durum">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-secondary btn-sm"><?= $act ? 'Pasife al' : 'Aktif et' ?></button>
                            </form>
                        </details>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <details class="fin-details"<?= $accounts ? '' : ' open' ?>>
            <summary>+ Yeni hesap</summary>
            <form method="POST" action="<?= $base ?>/panel/finans/ayarlar/hesap/kaydet" class="form-row cols-2">
                <?= CSRF::field() ?>
                <div class="form-group">
                    <label class="form-label" for="caName">Ad</label>
                    <input type="text" id="caName" name="name" class="form-control" maxlength="60" required placeholder="ör. Merkez Kasa">
                </div>
                <div class="form-group">
                    <label class="form-label" for="caType">Tür</label>
                    <select id="caType" name="type" class="form-select">
                        <?php foreach ($types as $tk => $tl): ?>
                        <option value="<?= $h($tk) ?>"><?= $h($tl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="caBank">Banka adı</label>
                    <input type="text" id="caBank" name="bank_name" class="form-control" maxlength="100" placeholder="Kasa için boş bırakın">
                </div>
                <div class="form-group">
                    <label class="form-label" for="caIban">IBAN</label>
                    <input type="text" id="caIban" name="iban" class="form-control" maxlength="34" placeholder="TR.. (isteğe bağlı)">
                </div>
                <div class="form-group">
                    <label class="form-label" for="caOpen">Açılış bakiyesi (₺)</label>
                    <input type="text" inputmode="decimal" data-money="lira" data-money-neg id="caOpen" name="opening_balance" class="form-control" placeholder="0,00">
                </div>
                <div class="form-group">
                    <label class="form-label" for="caDate">Açılış tarihi</label>
                    <input type="date" id="caDate" name="opening_date" class="form-control" value="<?= $h(date('Y-m-d')) ?>">
                </div>
                <div><button type="submit" class="btn btn-primary btn-sm">Ekle</button></div>
            </form>
        </details>
    </div>
</div>

</div>
<?php endif; ?>
