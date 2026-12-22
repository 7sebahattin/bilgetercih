<?php
/**
 * Ortak öğrenci penceresinin Ön Kayıt ayarı: yeni kayıt, taslak ve var olan ön kayıt.
 * index.php kapsamından $current, $h, $listUrl, $listPath, $url, $pageQuery, $date kullanır.
 */
require_once APP_ROOT . '/core/OnKayit.php';
$cur     = $current;
$curId   = $cur ? (int) $cur['id'] : 0;
$status  = (string) ($cur['status'] ?? 'yeni');
$isDraft = $cur && $status === 'taslak';
$isDone  = $cur && $status === 'resmi';
$mo      = $modalOld ?? [];
$locked  = $cur ? ($isDone || empty($canUpdate)) : false;
$curName = $cur ? trim(($cur['first_name'] ?? '') . ' ' . ($cur['last_name'] ?? '')) : '';

$fDurum = (string) ($mo['durum'] ?? ($isDraft ? 'yeni' : $status));
$fDate  = substr((string) ($mo['takip_tarihi'] ?? ($cur['follow_up_date'] ?? '')), 0, 10);
$fFee   = isset($mo['gorusulen_ucret'])
    ? (string) $mo['gorusulen_ucret']
    : (($cur['quoted_fee'] ?? null) !== null && (float) $cur['quoted_fee'] > 0 ? number_format((float) $cur['quoted_fee'], 2, ',', '.') : '');
$fLost  = (string) ($mo['olumsuz_neden'] ?? ($cur['lost_reason'] ?? ''));
$fNote  = (string) ($mo['new_note'] ?? '');
$errs   = $modalErrors ?? [];
$err    = static fn(string $k): string => '<div class="form-error" data-err-for="' . $k . '">' . htmlspecialchars((string) ($errs[$k] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';

ob_start();
?>
<div class="ok-meet">
    <?php if ($isDraft): ?>
    <div class="ok-meet-banner">
        <strong><?= $h(OnKayit::sourceLabel($cur['source'] ?? '')) ?></strong> · <?= $h(dt_tr($cur['created_at'] ?? '')) ?>.
        Bilgileri kontrol edin. <?= !empty($canConvert) ? '«Onayla ve Kaydı Aç» öğrenci kaydını hemen açar; ' : '' ?>«Kaydet ve Ön Kayda Al» görüşme listesine alır.
    </div>
    <?php elseif ($isDone): ?>
    <div class="ok-meet-banner is-done">
        <strong>Resmi kayıt açıldı</strong><?= !empty($cur['converted_at']) ? ' · ' . $h(dt_tr($cur['converted_at'])) : '' ?>.
        Değişiklikleri öğrenci kartından yapın.
    </div>
    <?php endif; ?>

    <?php if (!empty($currentWarnings)): ?>
    <ul class="ok-warnings" aria-label="Uyarılar">
        <?php foreach ($currentWarnings as $w): ?>
        <li>
            <?= $h($w['text'] ?? '') ?>
            <?php if (!empty($w['url'])): ?><a href="<?= $h($w['url']) ?>" target="_blank" rel="noopener">Görüntüle</a><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <section class="ok-meet-card">
        <h4 class="ok-meet-title">Öğrenci ve görüşme</h4>
        <div class="ok-quick">
            <div class="form-group">
                <label class="form-label" for="okFAd">Ad <span class="req">*</span></label>
                <input type="text" name="first_name" id="okFAd" class="form-control cap-name" value="<?= $h($mo['first_name'] ?? '') ?>" maxlength="100" required autocomplete="off">
                <?= $err('first_name') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="okFSoyad">Soyad <span class="req">*</span></label>
                <input type="text" name="last_name" id="okFSoyad" class="form-control cap-name" value="<?= $h($mo['last_name'] ?? '') ?>" maxlength="100" required autocomplete="off">
                <?= $err('last_name') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="okFTel">Telefon <span class="req">*</span></label>
                <input type="tel" name="phone" id="okFTel" class="form-control" value="<?= $h($mo['phone'] ?? '') ?>" required autocomplete="off">
                <?= $err('phone') ?>
            </div>
            <div class="form-group">
                <label class="form-label" for="okFSinif">Sınıfı <span class="req">*</span></label>
                <select name="school_grade" id="okFSinif" class="form-control" required>
                    <option value="">— Seçiniz —</option>
                    <?php foreach (OnKayit::GRADES as $g): ?>
                    <option value="<?= $h($g) ?>" <?= ($mo['school_grade'] ?? '') === $g ? 'selected' : '' ?>><?= $h($g) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('school_grade') ?>
            </div>
        </div>
        <div class="ok-meet-grid">
            <div class="ok-meet-fields">
                <?php if ($isDone): ?>
                <div class="form-group">
                    <span class="form-label">Durum</span>
                    <div><span class="badge badge-green">Resmi kayıt</span></div>
                </div>
                <?php else: ?>
                <div class="form-group">
                    <label class="form-label" for="okFDurum">Durum</label>
                    <select name="durum" id="okFDurum" class="form-control">
                        <?php foreach (OnKayit::EDITABLE_STATUSES as $sk): ?>
                        <option value="<?= $h($sk) ?>" <?= $fDurum === $sk ? 'selected' : '' ?>><?= $h(OnKayit::STATUSES[$sk] ?? $sk) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('durum') ?>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label class="form-label" for="okFTakip">Takip (yeniden arama) tarihi</label>
                    <input type="date" name="takip_tarihi" id="okFTakip" class="form-control" value="<?= $h($fDate) ?>">
                    <?= $err('takip_tarihi') ?>
                </div>
                <div class="form-group">
                    <label class="form-label" for="okFUcret">Görüşülen ücret (₺)</label>
                    <input type="text" name="gorusulen_ucret" id="okFUcret" class="form-control" inputmode="decimal" data-money="lira" value="<?= $h($fFee) ?>">
                    <?= $err('gorusulen_ucret') ?>
                </div>
                <div class="form-group ok-meet-lost" id="okLostWrap" <?= $fDurum === 'olumsuz' ? '' : 'hidden' ?>>
                    <label class="form-label" for="okFNeden">Olumsuz nedeni</label>
                    <input type="text" name="olumsuz_neden" id="okFNeden" class="form-control" maxlength="255" value="<?= $h($fLost) ?>">
                    <?= $err('olumsuz_neden') ?>
                </div>
            </div>
            <div class="ok-meet-notes">
                <?php if (!$locked): ?>
                <div class="form-group">
                    <label class="form-label" for="okFNot">Görüşme notu</label>
                    <textarea name="new_note" id="okFNot" class="form-control" rows="3" maxlength="2000" placeholder="Bu görüşmede konuşulanlar..."><?= $h($fNote) ?></textarea>
                    <?= $err('new_note') ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($currentNotes)): ?>
                <span class="form-label">Not geçmişi</span>
                <ol class="ok-history">
                    <?php
                    $notes = $currentNotes;
                    usort($notes, static fn(array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
                    foreach ($notes as $n): ?>
                    <li>
                        <div class="ok-history-meta"><?= $h(dt_tr($n['created_at'] ?? '')) ?><?= !empty($n['user_name']) ? ' · ' . $h($n['user_name']) : '' ?></div>
                        <div class="ok-history-text"><?= nl2br($h($n['note'] ?? '')) ?></div>
                    </li>
                    <?php endforeach; ?>
                </ol>
                <?php elseif ($locked): ?>
                <p class="ok-sub">Görüşme notu yok.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
<?php
$okNotice = ob_get_clean();

$footerLeft = '';
$extra      = '';
if ($cur && !empty($canDelete) && !$isDone) {
    $footerLeft = '<button type="submit" form="okDeleteForm" class="btn btn-danger">Sil</button>';
}
if ($cur && !$isDone && !empty($canConvert)) {
    $extra = '<button type="submit" class="btn btn-primary" formaction="' . $h($listPath . '/' . $curId . '/resmi-kayit') . '"'
           . ' data-onay="' . $h($curName . ' için resmi öğrenci kaydı açılacak. Devam edilsin mi?') . '">' . ($isDraft ? 'Onayla ve Kaydı Aç' : 'Resmi Kayıt Aç') . '</button>';
}
if ($isDone && !empty($cur['converted_user_id'])) {
    $extra = '<a class="btn btn-success" href="' . $h($base . '/panel/ogrenci/' . (int) $cur['converted_user_id']) . '">Öğrenci kartına git</a>';
}

$missing  = $cur && !$isDone ? OnKayit::missingForRegistration($mo) : [];
$moreErrs = array_diff_key($errs, array_flip(['first_name', 'last_name', 'phone', 'school_grade', 'general', 'durum', 'takip_tarihi', 'gorusulen_ucret', 'olumsuz_neden', 'new_note']));

$nsOpt = [
    'action'    => $cur ? $listPath . '/' . $curId . '/guncelle' : $listPath . '/kaydet',
    'title'     => !$cur ? 'Yeni Ön Kayıt' : ($isDraft ? 'Ön Kayıt Taslağı — ' : 'Ön Kayıt — ') . $curName,
    'subtitle'  => 'Ön Kayıt Formu',
    'submit'    => $isDraft ? 'Kaydet ve Ön Kayda Al' : 'Kaydet',
    'notice'    => $okNotice,
    'tc_renew'  => false,
    // «Yeni» düğmesiyle açılan pencere sayfayı yenilemeden kapanır
    'close_url' => ($cur || !empty($openNewModal)) ? $listUrl : null,
    'guardian_required' => true,
    'login_card'    => false,
    'quick'         => true,
    'more_title'    => 'Diğer bilgiler (TC, veli, okul, adres)',
    'more_hint'     => $isDone ? '' : ($missing
        ? 'Resmi kayıt için eksik: ' . implode(', ', $missing) . '.'
        : ($cur ? 'Resmi kayıt için gereken bilgiler tamam.' : 'İsteğe bağlı. Yıldızlı alanlar yalnız resmi kayıtta istenir.')),
    'more_open'     => $isDraft || $isDone || $moreErrs,
    'footer_left'   => $footerLeft,
    'extra_buttons' => $extra,
    'readonly'      => $locked,
    'photo_url'     => ($cur && !empty($cur['photo_path'])) ? $listPath . '/' . $curId . '/foto' : null,
];
// Düzenleme yetkisi olmadan yalnız «Resmi Kayıt Aç» yetkisi: form gönderilebilmeli (veliler formdan okunur),
// bu yüzden alanlar açık kalır, yalnız Kaydet gizlenir
if ($locked && !$isDone && !empty($canConvert)) {
    $nsOpt['readonly'] = false;
    echo '<style>#nsSubmitBtn{display:none!important}</style>';
}
if ($cur) {
    $openNewModal = true;
}
$classes     = $classes ?? [];
$terms       = $terms ?? [];
$studentDefs = $studentDefs ?? null;
require APP_ROOT . '/app/panel/views/students/_new_student_window.php';
?>
<?php if ($footerLeft !== ''): ?>
<form id="okDeleteForm" method="POST" action="<?= $h($listPath . '/' . $curId . '/sil') ?>"
      data-onay="<?= $h($curName . ' ön kaydı silinecek. Devam edilsin mi?') ?>">
    <?= CSRF::field() ?>
</form>
<?php endif; ?>
