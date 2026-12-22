<?php
/**
 * Ön Kayıt listesi: özet kartlar, link ile gelen taslaklar, süzgeç, liste, gönderilen linkler,
 * «Link Paylaş» penceresi ve ortak öğrenci penceresi.
 * Değişkenler OnKayitController::index'ten gelir.
 */
require_once APP_ROOT . '/core/OnKayit.php';
$base = defined('APP_BASE') ? APP_BASE : '';
$h    = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<?php if (empty($extra_css)): ?>
<link rel="stylesheet" href="<?= $h($base) ?>/assets/panel/css/on-kayit.css?v=<?= (int) @filemtime(APP_ROOT . '/assets/panel/css/on-kayit.css') ?>">
<?php endif; ?>
<?php if (empty($ready)): ?>
<div class="mb-4"><h1 style="font-size:1.375rem;font-weight:700;margin:0">Ön Kayıt</h1></div>
<div class="alert alert-warning">
    <div>
        <strong>Ön Kayıt henüz kurulmadı.</strong>
        Süper Admin › Migrasyon Merkezi'nde «Ön Kayıt» kartını çalıştırın; ardından bu sayfa açılır.
    </div>
</div>
<?php return; endif; ?>
<?php
$rows    = $rows ?? [];
$drafts  = $drafts ?? [];
$links   = $links ?? [];
$counts  = ($counts ?? []) + ['taslak' => 0, 'bugun' => 0, 'gecikti' => 0, 'devam' => 0, 'resmi_bu_ay' => 0];
$filters = ($filters ?? []) + ['ara' => '', 'durum' => '', 'sinif' => '', 'donem' => '', 'takip' => ''];
$page       = max(1, (int) ($page ?? 1));
$totalPages = max(1, (int) ($totalPages ?? 1));
$total      = (int) ($total ?? count($rows));
$current    = $current ?? null;

$listPath = $base . '/panel/on-kayit';
$query = array_filter([
    'ara'   => (string) $filters['ara'],
    'durum' => (string) $filters['durum'],
    'sinif' => (string) $filters['sinif'],
    'donem' => (string) $filters['donem'],
    'takip' => (string) $filters['takip'],
], static fn(string $v): bool => $v !== '' && $v !== '0');
$url = static function (array $q) use ($listPath): string {
    return $listPath . ($q ? '?' . http_build_query($q) : '');
};
$pageQuery = $page > 1 ? $query + ['sayfa' => $page] : $query;
$listUrl   = $url($pageQuery);
$openUrl   = static fn(int $id): string => $url($pageQuery + ['ac' => $id]);

$today    = date('Y-m-d');
$fullName = static fn(array $r): string => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
$statusBadge = [
    'taslak' => 'badge-amber', 'yeni' => 'badge-blue', 'gorusuldu' => 'badge-cyan',
    'dusunuyor' => 'badge-purple', 'olumsuz' => 'badge-red', 'resmi' => 'badge-green',
];
$short = static function (?string $t, int $n): string {
    $t = trim((string) preg_replace('/\s+/u', ' ', (string) $t));
    return mb_strlen($t, 'UTF-8') > $n ? mb_substr($t, 0, $n - 1, 'UTF-8') . '…' : $t;
};
$date = static fn(?string $d): string => $d ? date('d.m.Y', strtotime($d)) : '';

// Özet kartları: [anahtar, etiket, süzgeç, ton]
$cards = [
    ['taslak',      'Bekleyen taslak',    ['durum' => 'taslak'],  'amber'],
    ['bugun',       'Bugün aranacak',     ['takip' => 'bugun'],   'blue'],
    ['gecikti',     'Geciken takip',      ['takip' => 'gecikti'], 'red'],
    ['devam',       'Devam eden',         [],                     'cyan'],
    ['resmi_bu_ay', 'Bu ay resmi kayıt',  ['durum' => 'resmi'],   'green'],
];
$activeCard = null;
if ($filters['takip'] === 'bugun' || $filters['takip'] === 'gecikti') {
    $activeCard = $filters['takip'] === 'bugun' ? 'bugun' : 'gecikti';
} elseif ($filters['durum'] === 'taslak') {
    $activeCard = 'taslak';
} elseif ($filters['durum'] === 'resmi') {
    $activeCard = 'resmi_bu_ay';
} elseif ($filters['durum'] === '') {
    $activeCard = 'devam';
}
$filtered = $query !== [];
?>
<div class="ok-page">
<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Ön Kayıt</h1>
        <div class="text-sm text-muted"><?= $total ?> kayıt</div>
    </div>
    <?php if (!empty($canCreate)): ?>
    <div class="d-flex ok-head-actions" style="gap:.5rem;flex-wrap:wrap">
        <button type="button" class="btn btn-success" id="okShareOpen" aria-haspopup="dialog">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
            Link Paylaş
        </button>
        <?php if ($current): ?>
        <a class="btn btn-primary" href="<?= $h($url($pageQuery + ['yeni' => 1])) ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Yeni Ön Kayıt
        </a>
        <?php else: ?>
        <button type="button" id="openNewStudentBtn" class="btn btn-primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Yeni Ön Kayıt
        </button>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<nav class="ok-stats mb-4" aria-label="Özet ve hızlı süzgeçler">
    <?php foreach ($cards as [$key, $label, $q, $tone]): ?>
    <a class="ok-stat ok-stat-<?= $tone ?><?= $activeCard === $key ? ' is-active' : '' ?><?= (int) $counts[$key] === 0 ? ' is-zero' : '' ?>"
       href="<?= $h($url($q)) ?>"<?= $activeCard === $key ? ' aria-current="true"' : '' ?>>
        <span class="ok-stat-num"><?= (int) $counts[$key] ?></span>
        <span class="ok-stat-label"><?= $h($label) ?></span>
    </a>
    <?php endforeach; ?>
</nav>

<?php if ($drafts && $filters['durum'] !== 'taslak'): ?>
<section class="card ok-drafts mb-4" id="ok-taslaklar" aria-labelledby="okDraftTitle">
    <div class="ok-drafts-head">
        <h2 id="okDraftTitle">Ön Kayıt Taslakları <span class="badge badge-amber no-dot"><?= count($drafts) ?></span></h2>
        <p>Paylaşılan linkten ve web sitesindeki kayıt formundan gelenler. Açıp kontrol edin, sonra kaydı onaylayın ya da ön kayıt listesine alın.</p>
    </div>
    <ul class="ok-draft-list">
        <?php foreach ($drafts as $d): $dn = $fullName($d); ?>
        <li>
            <a class="ok-draft" href="<?= $h($openUrl((int) $d['id'])) ?>">
                <span class="ok-draft-main">
                    <strong><?= $h($dn) ?></strong>
                    <span><?= $h(implode(' · ', array_filter([$d['school_grade'] ?? '', $d['school_name'] ?? ''])) ?: 'Okul bilgisi yok') ?></span>
                </span>
                <span class="ok-draft-veli">
                    <span><?= $h($d['guardian_name'] ?? '') ?></span>
                    <span><?= $h(Phone::display($d['guardian_phone'] ?? '')) ?></span>
                </span>
                <span class="ok-draft-time"><?= $h(OnKayit::sourceLabel($d['source'] ?? '')) ?> · <?= $h(dt_tr($d['created_at'] ?? '')) ?></span>
                <span class="btn btn-sm btn-secondary ok-draft-btn">Kontrol et</span>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<form method="GET" action="<?= $h($listPath) ?>" class="card mb-4 ok-filter" data-anlik-filtre>
    <div class="ok-filter-search">
        <label class="form-label" for="okAra">Ara</label>
        <input type="text" id="okAra" name="ara" value="<?= $h($filters['ara']) ?>" class="form-control" placeholder="Ad, soyad, TC, telefon, veli..." data-buyuk-harf="hayir">
    </div>
    <div>
        <label class="form-label" for="okDurum">Durum</label>
        <select id="okDurum" name="durum" class="form-control">
            <option value="">Devam eden</option>
            <option value="hepsi" <?= $filters['durum'] === 'hepsi' ? 'selected' : '' ?>>Tümü</option>
            <?php foreach (OnKayit::STATUSES as $sk => $sl): ?>
            <option value="<?= $h($sk) ?>" <?= $filters['durum'] === $sk ? 'selected' : '' ?>><?= $h($sl) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="okSinif">Sınıf</label>
        <select id="okSinif" name="sinif" class="form-control">
            <option value="">Tümü</option>
            <?php foreach (StudentExcel::knownGrades() as $g): ?>
            <option value="<?= $h($g) ?>" <?= (string) $filters['sinif'] === $g ? 'selected' : '' ?>><?= $h($g) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="okDonem">Dönem</label>
        <select id="okDonem" name="donem" class="form-control">
            <option value="">Tümü</option>
            <?php foreach ($terms ?? [] as $term): ?>
            <option value="<?= (int) $term['id'] ?>" <?= (int) $filters['donem'] === (int) $term['id'] ? 'selected' : '' ?>><?= $h($term['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="okTakip">Takip</label>
        <select id="okTakip" name="takip" class="form-control">
            <option value="">Tümü</option>
            <option value="bugun"   <?= $filters['takip'] === 'bugun' ? 'selected' : '' ?>>Bugün aranacak</option>
            <option value="gecikti" <?= $filters['takip'] === 'gecikti' ? 'selected' : '' ?>>Geciken</option>
            <option value="ileri"   <?= $filters['takip'] === 'ileri' ? 'selected' : '' ?>>İleri tarihli</option>
        </select>
    </div>
</form>

<div class="card ok-list">
    <div class="table-wrap">
        <table class="table bt-responsive-table ok-table">
            <thead>
                <tr>
                    <th>Öğrenci</th><th>Veli</th><th>Durum</th><th>Takip</th>
                    <th class="ok-num">Görüşülen ücret</th><th>Son not</th><th>Kayıt</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="td-empty">
                    <?php if ($filtered): ?>
                        Bu süzgece uyan kayıt yok. <a href="<?= $h($url(['durum' => 'hepsi'])) ?>">Tüm ön kayıtları göster</a>
                    <?php elseif (!empty($canCreate)): ?>
                        Henüz ön kayıt yok. Görüşmeye gelen öğrenciyi «Yeni Ön Kayıt» ile ekleyin ya da «Link Paylaş» ile formu veliye gönderin.
                    <?php else: ?>
                        Henüz ön kayıt yok.
                    <?php endif; ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
                $name   = $fullName($r);
                $status = (string) ($r['status'] ?? 'yeni');
                $due    = (string) ($r['follow_up_date'] ?? '');
                $dueCls = '';
                $dueTxt = '';
                if ($due !== '' && !in_array($status, ['resmi', 'olumsuz'], true)) {
                    $due = substr($due, 0, 10);
                    if ($due === $today) {
                        $dueCls = 'is-today';
                        $dueTxt = 'Bugün aranacak';
                    } elseif ($due < $today) {
                        $dueCls = 'is-late';
                        $dueTxt = (int) round((strtotime($today) - strtotime($due)) / 86400) . ' gün gecikti';
                    }
                }
                $gPhone = (string) ($r['guardian_phone'] ?? '');
                $wa     = $gPhone !== '' ? Phone::intl($gPhone) : null;
                $fee    = (float) ($r['quoted_fee'] ?? 0);
                $sPhone = (string) ($r['phone'] ?? '');
                $sWa    = $sPhone !== '' ? Phone::intl($sPhone) : null;
                $sub    = implode(' · ', array_filter([$r['school_grade'] ?? '', $r['school_name'] ?? '']));
            ?>
                <tr class="ok-row" data-href="<?= $h($openUrl((int) $r['id'])) ?>" tabindex="0" aria-label="<?= $h($name . ' ön kaydını aç') ?>">
                    <td data-label="Öğrenci">
                        <div class="ok-cell">
                            <strong><?= $h($name) ?></strong>
                            <?php if ($sub !== ''): ?><span class="ok-sub"><?= $h($sub) ?></span><?php endif; ?>
                            <?php if ($sPhone !== ''): ?>
                            <span class="ok-phone">
                                <a href="tel:<?= $h(Phone::telHref($sPhone)) ?>"><?= $h(Phone::display($sPhone)) ?></a>
                                <?php if ($sWa): ?><a class="ok-wa" href="https://wa.me/<?= $h($sWa) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $h($name . ' ile WhatsApp') ?>">WhatsApp</a><?php endif; ?>
                            </span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Veli">
                        <div class="ok-cell">
                            <span><?= $h($r['guardian_name'] ?? '') ?: '—' ?></span>
                            <?php if ($gPhone !== ''): ?>
                            <span class="ok-phone">
                                <a href="tel:<?= $h(Phone::telHref($gPhone)) ?>"><?= $h(Phone::display($gPhone)) ?></a>
                                <?php if ($wa): ?>
                                <a class="ok-wa" href="https://wa.me/<?= $h($wa) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $h(($r['guardian_name'] ?? 'Veli') . ' ile WhatsApp') ?>">WhatsApp</a>
                                <?php endif; ?>
                            </span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-label="Durum">
                        <span class="badge <?= $statusBadge[$status] ?? 'badge-gray' ?>"><?= $h(OnKayit::STATUSES[$status] ?? $status) ?></span>
                    </td>
                    <td data-label="Takip">
                        <?php if ($due !== ''): ?>
                        <div class="ok-cell ok-due <?= $dueCls ?>">
                            <span><?= $h($date($due)) ?></span>
                            <?php if ($dueTxt !== ''): ?><span class="ok-due-note"><?= $h($dueTxt) ?></span><?php endif; ?>
                        </div>
                        <?php else: ?><span class="ok-sub">—</span><?php endif; ?>
                    </td>
                    <td data-label="Ücret" class="ok-num">
                        <?= $fee > 0 ? $h(number_format($fee, 2, ',', '.') . ' ₺') : '<span class="ok-sub">—</span>' ?>
                    </td>
                    <td data-label="Son not" class="ok-note-cell">
                        <?php if (trim((string) ($r['last_note'] ?? '')) !== ''): ?>
                        <span class="ok-note" title="<?= $h(dt_tr($r['last_note_at'] ?? '')) ?>"><?= $h($short($r['last_note'], 70)) ?></span>
                        <?php else: ?><span class="ok-sub">—</span><?php endif; ?>
                    </td>
                    <td data-label="Kayıt">
                        <div class="ok-cell">
                            <span><?= $h(dt_tr($r['created_at'] ?? '')) ?></span>
                            <span class="ok-sub"><?= $h(($r['creator_name'] ?? '') ?: OnKayit::sourceLabel($r['source'] ?? '')) ?></span>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="card-footer d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
        <div class="text-sm text-muted">Sayfa <?= $page ?> / <?= $totalPages ?></div>
        <div class="d-flex" style="gap:.375rem;flex-wrap:wrap">
            <?php if ($page > 1): ?><a class="btn btn-sm btn-secondary" href="<?= $h($url($query + ['sayfa' => $page - 1])) ?>" aria-label="Önceki sayfa">‹</a><?php endif; ?>
            <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
            <a class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>" href="<?= $h($url($query + ['sayfa' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?><a class="btn btn-sm btn-secondary" href="<?= $h($url($query + ['sayfa' => $page + 1])) ?>" aria-label="Sonraki sayfa">›</a><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($links): ?>
<details class="card ok-links">
    <summary>Gönderilen linkler <span class="badge badge-gray no-dot"><?= count($links) ?></span></summary>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Telefon</th><th>Oluşturan</th><th>Son geçerlilik</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($links as $l):
                $expired = ($l['state'] ?? '') === 'suresi_doldu';
                [$lLabel, $lCls] = $expired ? ['Süresi doldu', 'badge-gray']
                    : (!empty($l['opened_at']) ? ['Açıldı', 'badge-blue'] : ['Açılmadı', 'badge-amber']);
            ?>
                <tr>
                    <td data-label="Telefon"><?= !empty($l['phone']) ? $h(Phone::display($l['phone'])) : '<span class="ok-sub">Kopyalandı</span>' ?></td>
                    <td data-label="Oluşturan"><?= $h($l['creator_name'] ?? '') ?></td>
                    <td data-label="Son geçerlilik"><?= $h(dt_tr($l['expires_at'] ?? '')) ?></td>
                    <td data-label="Durum"><span class="badge <?= $lCls ?>"><?= $lLabel ?></span></td>
                    <td class="td-actions">
                        <?php if (!$expired && !empty($canCreate)): ?>
                        <form method="POST" action="<?= $h($listPath . '/link/' . (int) $l['id'] . '/iptal') ?>"
                              data-onay="Bu link iptal edilecek; formu artık açılamaz. Devam edilsin mi?" style="margin:0">
                            <?= CSRF::field() ?>
                            <button type="submit" class="btn btn-sm btn-secondary">İptal et</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</details>
<?php endif; ?>
</div>

<?php
if (!empty($canCreate)) {
    include __DIR__ . '/_link_penceresi.php';
}
if ($current || !empty($canCreate)) {
    include __DIR__ . '/_pencere.php';
}
?>
<script type="application/json" id="okConfig"><?= json_encode(
    ['base' => $base, 'listUrl' => $listUrl],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?></script>
<script src="<?= $h($base) ?>/assets/panel/js/on-kayit.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/panel/js/on-kayit.js') ?>" defer></script>
