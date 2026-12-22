<?php /* Öğrenci Kayıt / Düzenleme Formu */ ?>
<?php
$isEdit    = !empty($student);
$action    = $isEdit ? $base.'/panel/ogrenci/' . $student['id'] . '/guncelle' : $base.'/panel/ogrenci/kaydet';
$o         = $old ?: ($isEdit ? array_merge((array)$student, (array)$profile) : []);
$val       = fn($key, $def = '') => htmlspecialchars($o[$key] ?? $def);
$err       = fn($key) => isset($errors[$key]) ? '<div class="form-error">' . htmlspecialchars($errors[$key]) . '</div>' : '';
$req       = '<span class="req">*</span>';
$enrolled0 = $enrolled[0] ?? 0;

// v49: öğrenci kartında «Düzenle» penceresi olarak mı (show.php), ayrı sayfa olarak mı (/duzenle) çiziliyor
$inWindow  = $isEdit && !empty($inWindow);
$windowTab = (string) ($windowTab ?? 'genel');

// Dönem: aktif dönem otomatik seç
$selTermId = (int)($o['term_id'] ?? $o['current_term_id'] ?? $termId ?? 0);

// Veli verileri: hata sonrası eski form verisi varsa onu öncelikle kullan
$formGuardians = $guardians ?? [];
if (!empty($old) && isset($old['veli_phone']) && is_array($old['veli_phone'])) {
    $formGuardians = [];
    foreach ($old['veli_phone'] as $gi => $gPhone) {
        $formGuardians[] = [
            'phone'               => $gPhone,
            'first_name'          => $old['veli_first_name'][$gi]          ?? '',
            'last_name'           => $old['veli_last_name'][$gi]           ?? '',
            'relationship'        => $old['veli_relationship'][$gi]        ?? 'diger',
            'is_primary'          => (int)($old['veli_is_primary'][$gi]    ?? ($gi === 0 ? 1 : 0)),
            'no_payment_reminder' => !empty($old['veli_no_payment_reminder'][$gi]) ? 1 : 0,
            'tc_no'               => $old['veli_tc_no'][$gi]               ?? '',
        ];
    }
}
$sdDefs     = $studentDefs ?? ['referans' => [], 'kurs_tipi' => [], 'alan_bolum_dal' => []];
$sdTeachers = $teachers ?? [];
$sdRenderOpts = static function (array $list, string $selected): string {
    $html  = '<option value="">— Seçiniz —</option>';
    $found = false;
    foreach ($list as $item) {
        $n = (string) ($item['name'] ?? '');
        if ($n === '') continue;
        $sel = ($selected !== '' && $selected === $n);
        if ($sel) $found = true;
        $html .= '<option value="' . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '"' . ($sel ? ' selected' : '') . '>'
               . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '</option>';
    }
    if ($selected !== '' && !$found) {
        $html .= '<option value="' . htmlspecialchars($selected, ENT_QUOTES, 'UTF-8') . '" selected>'
               . htmlspecialchars($selected, ENT_QUOTES, 'UTF-8') . ' (eski kayıt)</option>';
    }
    return $html;
};
?>

<?php if ($inWindow): ?>
<!-- v49: «Düzenle» penceresi (öğrenci kartında); ayrı /duzenle sayfası yedek olarak durur -->
<div id="studentEditModal" class="modal-backdrop sf-window-backdrop" data-static-backdrop="1" aria-hidden="true">
<div class="modal sf-window" role="dialog" aria-modal="true" aria-labelledby="sfWinTitle">
    <div class="modal-header sf-window-head">
        <div class="sf-window-title-wrap">
            <h3 class="sf-window-title" id="sfWinTitle">Öğrenci Düzenle</h3>
            <div class="sf-window-sub"><?= htmlspecialchars(trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''))) ?></div>
        </div>
        <button type="button" class="modal-close" data-modal-close="studentEditModal" aria-label="Pencereyi kapat" title="Kapat">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>
<?php endif; ?>

<div id="sfp" class="sf-page<?= $inWindow ? ' sf-in-window' : '' ?>">

<form method="POST" action="<?= $action ?>" id="studentForm" enctype="multipart/form-data" novalidate>
    <?= CSRF::field() ?>
    <?php if ($inWindow): ?>
    <input type="hidden" name="_pencere" value="<?= htmlspecialchars($windowTab) ?>">
    <?php endif; ?>

    <div class="<?= $inWindow ? 'modal-body sf-window-body' : 'sf-page-body' ?>">

    <?php if (!empty($errors['general'])): ?>
    <div class="alert alert-danger mb-3">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        <span><?= $errors['general'] ?></span>
    </div>
    <?php endif; ?>

    <!-- v49: masaüstünde 2 sütun — solda Kişisel + Okul, sağda Adres & Sağlık + Veli; telefonda alt alta -->
    <div class="sf-grid">

    <!-- ─── SOL SÜTUN: KİŞİSEL + OKUL ─── -->
    <div class="sf-col">
        <div class="ns-card">
            <div class="ns-card-head blue">
                <span class="ns-card-head-title">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Kişisel Bilgiler
                </span>
                <?php if (!empty($o['photo_path'])): ?>
                <img src="<?= $base ?>/<?= htmlspecialchars($o['photo_path']) ?>" alt="Fotoğraf" class="sf-photo-thumb">
                <?php endif; ?>
            </div>
            <div class="ns-card-body">
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Ad <?= $req ?></label>
                        <input type="text" name="first_name" class="form-control cap-name <?= isset($errors['first_name']) ? 'is-error' : '' ?>"
                               value="<?= $val('first_name') ?>" required autocomplete="given-name">
                        <?= $err('first_name') ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Soyad <?= $req ?></label>
                        <input type="text" name="last_name" class="form-control cap-name <?= isset($errors['last_name']) ? 'is-error' : '' ?>"
                               value="<?= $val('last_name') ?>" required autocomplete="family-name">
                        <?= $err('last_name') ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">TC Kimlik No <?= $req ?></label>
                        <input type="text" name="tc_no" class="form-control <?= isset($errors['tc_no']) ? 'is-error' : '' ?>"
                               value="<?= $val('tc_no') ?>" maxlength="11" pattern="\d{11}" inputmode="numeric" required>
                        <?= $err('tc_no') ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Telefon <?= $req ?></label>
                        <input type="tel" name="phone" class="form-control <?= isset($errors['phone']) ? 'is-error' : '' ?>"
                               value="<?= $val('phone') ?>" required autocomplete="tel">
                        <?= $err('phone') ?>
                    </div>
                    <?php if (!$isEdit): ?>
                    <!-- TC ile kayıt yenileme: kayıtlı öğrenci bulunursa kimlik/veli bilgisi yeniden yazılmadan yeni döneme bağlanır -->
                    <div id="tcRenewBox" class="sf-renew" style="display:none;grid-column:1/-1">
                        <div id="tcRenewMsg" style="margin-bottom:.5rem"></div>
                        <div class="d-flex" style="gap:.5rem;flex-wrap:wrap;align-items:center">
                            <select name="class_id" form="tcRenewForm" class="form-control form-control-sm" style="max-width:200px">
                                <option value="0">Şube seçmeden</option>
                                <?php foreach ($classes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label style="display:flex;align-items:center;gap:.25rem;margin:0">
                                <input type="checkbox" name="bump_grade" value="1" form="tcRenewForm" checked> Sınıf seviyesini +1 yükselt
                            </label>
                            <button type="submit" form="tcRenewForm" class="btn btn-primary btn-sm" id="tcRenewBtn">Bu Döneme Kaydı Yenile</button>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label class="form-label">Doğum Tarihi <?= $req ?></label>
                        <input type="date" name="birth_date" class="form-control <?= isset($errors['birth_date']) ? 'is-error' : '' ?>"
                               value="<?= $val('birth_date') ?>" required>
                        <?= $err('birth_date') ?>
                    </div>
                    <?php if (!empty($parentNamesReady)): ?>
                    <!-- v68: kayıt sözleşmesi için (boşsa sözleşmede yakınlığı Anne/Baba olan velinin adı yazılır) -->
                    <div class="form-group">
                        <label class="form-label">Anne Adı</label>
                        <input type="text" name="anne_adi" class="form-control cap-name" value="<?= $val('anne_adi') ?>" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Baba Adı</label>
                        <input type="text" name="baba_adi" class="form-control cap-name" value="<?= $val('baba_adi') ?>" maxlength="100">
                    </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label class="form-label">E-posta</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= $val('email') ?>" autocomplete="email">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Cinsiyet</label>
                        <select name="gender" class="form-control">
                            <option value="">— Seçiniz —</option>
                            <option value="male"   <?= ($o['gender'] ?? '') === 'male'   ? 'selected' : '' ?>>Erkek</option>
                            <option value="female" <?= ($o['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Kız</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kan Grubu</label>
                        <select name="blood_type" class="form-control">
                            <option value="">— Seçiniz —</option>
                            <?php foreach (['A+','A-','B+','B-','AB+','AB-','0+','0-'] as $bt): ?>
                            <option value="<?= $bt ?>" <?= ($o['blood_type'] ?? '') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Referans</label>
                        <select name="reference_source" class="form-control">
                            <?= $sdRenderOpts($sdDefs['referans'] ?? [], (string) ($o['reference_source'] ?? '')) ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Fotoğraf <small class="text-muted">(JPG/PNG/WebP, en çok 2 MB)</small></label>
                        <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <?php if ($isEdit): ?>
                    <div class="form-group" style="grid-column:1/-1">
                        <label class="form-label">Hesap Durumu</label>
                        <select name="status" class="form-control">
                            <option value="active"    <?= ($o['status'] ?? '') === 'active'    ? 'selected' : '' ?>>Aktif</option>
                            <option value="passive"   <?= in_array($o['status'] ?? '', ['passive', 'inactive'], true) ? 'selected' : '' ?>>Pasif</option>
                            <option value="suspended" <?= ($o['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Askıya Alındı</option>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="ns-card">
            <div class="ns-card-head teal">
                <span class="ns-card-head-title">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                    Okul Bilgileri
                </span>
            </div>
            <div class="ns-card-body">
                <div class="form-row cols-2">
                    <?php if ($isEdit): ?>
                    <div class="form-group">
                        <label class="form-label">Kurum No <small class="text-muted">(boşsa değişmez)</small></label>
                        <input type="text" name="student_number" class="form-control <?= isset($errors['student_number']) ? 'is-error' : '' ?>"
                               value="<?= $val('student_number') ?>" placeholder="Otomatik">
                        <?= $err('student_number') ?>
                    </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label class="form-label">Dönem</label>
                        <select name="term_id" class="form-control" title="Boş bırakılırsa tarihe göre atanır">
                            <option value="0">— Otomatik Belirle —</option>
                            <?php foreach ($terms ?? [] as $term): ?>
                            <option value="<?= (int) $term['id'] ?>" <?= $selTermId === (int) $term['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($term['name']) ?><?= !empty($term['is_active']) ? ' ✓' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Okul Sınıfı</label>
                        <select name="school_grade" class="form-control">
                            <option value="">— Seçiniz —</option>
                            <?php foreach (['5. Sınıf','6. Sınıf','7. Sınıf','8. Sınıf','9. Sınıf','10. Sınıf','11. Sınıf','12. Sınıf','Mezun'] as $g): ?>
                            <option value="<?= $g ?>" <?= ($o['school_grade'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kurum Şubesi</label>
                        <select name="class_id" class="form-control">
                            <option value="0">— Atanmamış —</option>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) ($o['class_id'] ?? $enrolled0) === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kurs Tipi</label>
                        <select name="course_type" class="form-control">
                            <?= $sdRenderOpts($sdDefs['kurs_tipi'] ?? [], (string) ($o['course_type'] ?? '')) ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Danışman Öğretmen</label>
                        <select name="advisor_teacher_id" class="form-control">
                            <option value="0">— Seçiniz —</option>
                            <?php $selAdv = (int) ($o['advisor_teacher_id'] ?? 0); ?>
                            <?php foreach ($sdTeachers as $t): ?>
                            <option value="<?= (int) $t['id'] ?>" <?= $selAdv === (int) $t['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['name']) ?><?= ($t['status'] ?? 'active') !== 'active' ? ' (pasif)' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="grid-column:1/-1">
                        <label class="form-label">Alan Bölüm Dal</label>
                        <select name="department_field" class="form-control">
                            <?= $sdRenderOpts($sdDefs['alan_bolum_dal'] ?? [], (string) ($o['department_field'] ?? '')) ?>
                        </select>
                    </div>
                    <div class="form-group" style="grid-column:1/-1">
                        <label class="form-label">Okul Adı</label>
                        <input type="text" name="school_name" class="form-control" value="<?= $val('school_name') ?>" maxlength="150" data-okul-sec>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- ─── SAĞ SÜTUN: ADRES & SAĞLIK + VELİ (+ yeni kayıtta giriş bilgisi) ─── -->
    <div class="sf-col">
        <div class="ns-card">
            <div class="ns-card-head orange">
                <span class="ns-card-head-title">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    Adres &amp; Sağlık
                </span>
            </div>
            <div class="ns-card-body">
                <div class="form-row cols-2">
                    <?php
                    // İl / İlçe sabit listeden (v44); yeni kayıtta Antalya / Manavgat seçili gelir
                    $ilIlceNew      = !$isEdit && empty($old);
                    $ilIlceCity     = $ilIlceNew ? IlIlce::DEFAULT_IL : (string) ($o['city'] ?? '');
                    $ilIlceDistrict = $ilIlceNew ? IlIlce::DEFAULT_ILCE : (string) ($o['district'] ?? '');
                    $ilIlceErrors   = $errors ?? [];
                    $ilIlceId       = 'sf';
                    require __DIR__ . '/_il_ilce_fields.php';
                    ?>
                    <div class="form-group" style="grid-column:1/-1">
                        <label class="form-label">Açık Adres</label>
                        <textarea name="address" class="form-control" rows="2"><?= $val('address') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Sağlık Notları</label>
                        <textarea name="health_notes" class="form-control" rows="2" placeholder="Alerji, kronik hastalık vb."><?= $val('health_notes') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Not</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Genel notlar"><?= $val('notes') ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="ns-card">
            <div class="ns-card-head purple">
                <span class="ns-card-head-title">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    Veli / Vasi Bilgileri
                </span>
                <button type="button" class="btn btn-xs sf-head-btn" id="addGuardianBtn" onclick="addGuardianCard()">+ Veli Ekle</button>
            </div>
            <div class="ns-card-body">
                <div id="guardianContainer"><!-- Veli kartları JS ile oluşturulur --></div>
                <?= $err('guardians') ?>
                <p class="text-muted" style="font-size:.72rem;margin:.35rem 0 0">
                    En fazla 3 veli. SMS ve bildirimler yalnızca ★ Öncelikli işaretli velilere gönderilir (birden fazla veli öncelikli işaretlenebilir). Telefon girilince kayıtlı veli bilgisi doldurulur.
                </p>
            </div>
        </div>

        <?php if (!$isEdit): ?>
        <div class="ns-card">
            <div class="ns-card-head slate">
                <span class="ns-card-head-title">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Giriş Bilgileri
                </span>
                <span class="sf-head-pill">Otomatik</span>
            </div>
            <div class="ns-card-body">
                <div class="alert alert-info" style="margin:0;padding:.65rem .85rem;font-size:.82rem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <div style="line-height:1.5">
                        <strong>Kullanıcı adı:</strong> TC kimlik numarası<br>
                        <strong>Şifre:</strong> Kayıttan sonra öğrenci kartında <strong>«Şifre paylaş»</strong> ile geçici şifre gönderilir<br>
                        <span style="font-size:.75rem;color:var(--text-muted)">Öğrenci ilk girişte kendi şifresini belirler.</span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    </div><!-- /.sf-grid -->

    </div><!-- /gövde -->

    <!-- ─── BUTONLAR ─── (solda kırmızı «Kaydı kapat», sağda İptal + yeşil Kaydet; sayfada alta yapışık, pencerede alt çubuk) -->
    <?php $finCloseOk = $isEdit && !empty($finClose); ?>
    <div class="sf-actions <?= $inWindow ? 'modal-footer sf-window-foot' : 'sf-actions-sticky' ?>">
        <div class="sf-actions-left">
            <?php if ($finCloseOk): ?>
            <button type="button" class="btn btn-danger" data-modal-open="finCloseModal">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Kaydı kapat
            </button>
            <?php endif; ?>
        </div>
        <div class="sf-actions-right">
            <?php if ($inWindow): ?>
            <button type="button" class="btn btn-secondary" data-modal-close="studentEditModal">İptal</button>
            <?php else: ?>
            <a href="<?= $isEdit ? $base.'/panel/ogrenci/' . $student['id'] : $base.'/panel/ogrenciler' ?>"
               class="btn btn-secondary">İptal</a>
            <?php endif; ?>
            <button type="submit" class="btn btn-success" id="submitBtn">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                <?= $isEdit ? 'Kaydet' : 'Öğrenci Ekle' ?>
            </button>
        </div>
    </div>
</form>

<!-- Veli Kart Şablonu (hidden) -->
<template id="guardianCardTpl">
    <div class="guardian-card sf-guardian">
        <div class="sf-guardian-head">
            <span class="guardian-label">Veli</span>
            <div style="display:flex;gap:.35rem;align-items:center">
                <button type="button" class="btn btn-xs priority-btn" onclick="setPrimary(this)"
                        title="Öncelikli veli olarak işaretle">☆ Öncelikli</button>
                <input type="hidden" name="veli_is_primary[]" class="is-primary-input" value="0">
                <button type="button" class="btn btn-xs btn-danger remove-guardian-btn" onclick="removeGuardianCard(this)">✕ Kaldır</button>
            </div>
        </div>
        <div class="sf-guardian-grid">
            <div class="form-group">
                <label class="form-label">Yakınlık</label>
                <select name="veli_relationship[]" class="form-control form-control-sm">
                    <option value="anne">Anne</option>
                    <option value="baba">Baba</option>
                    <option value="kardes">Kardeş</option>
                    <option value="1derece">1. Derece Yakın</option>
                    <option value="2derece">2. Derece Yakın</option>
                    <option value="diger">Diğer</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Telefon</label>
                <div style="display:flex;gap:.3rem">
                    <input type="tel" name="veli_phone[]" class="form-control form-control-sm veli-phone-input"
                           placeholder="5xx xxx xx xx" autocomplete="tel" onblur="lookupGuardian(this)">
                    <button type="button" class="btn btn-sm btn-secondary" style="flex-shrink:0;padding:.3rem .5rem"
                            onclick="lookupGuardian(this.previousElementSibling)" title="Telefona göre ara">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                    </button>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Ad</label>
                <input type="text" name="veli_first_name[]" class="form-control form-control-sm cap-name" placeholder="Ad">
            </div>
            <div class="form-group">
                <label class="form-label">Soyad</label>
                <input type="text" name="veli_last_name[]" class="form-control form-control-sm cap-name" placeholder="Soyad">
            </div>
            <div class="form-group" style="grid-column:1/-1">
                <label class="form-label">TC Kimlik No <small class="text-muted">(isteğe bağlı, sözleşme için)</small></label>
                <input type="text" name="veli_tc_no[]" class="form-control form-control-sm" maxlength="11" pattern="[0-9]{11}" inputmode="numeric" autocomplete="off" title="11 rakam">
            </div>
            <div class="form-group" style="grid-column:1/-1;margin-top:.15rem">
                <input type="hidden" name="veli_no_payment_reminder[]" class="no-payment-reminder-input" value="0">
                <label style="display:inline-flex;align-items:center;gap:.45rem;font-size:.8rem;cursor:pointer;margin:0;color:var(--text-secondary)">
                    <input type="checkbox" class="no-payment-reminder-cb"
                           onchange="this.closest('.form-group').querySelector('.no-payment-reminder-input').value = this.checked ? '1' : '0'">
                    <span>Veli Ödeme ikazı gönderilmesin</span>
                </label>
            </div>
        </div>
    </div>
</template>

</div><!-- /#sfp -->
<?php if ($inWindow): ?>
</div><!-- /.sf-window -->
</div><!-- /#studentEditModal -->
<?php endif; ?>

<?php if (!empty($finCloseOk)):
    // «Kaydı kapat» penceresi öğrenci formunun dışında (iç içe form olmaz); gönderim finans kartına döner.
    $h        = $h ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $money    = static fn($v): string => FinanceV2::money((float) $v);
    $finBase  = $base . '/panel/ogrenci/' . (int) $student['id'] . '/finans';
    $methods  = $finClose['methods'];
    $accounts = $finClose['accounts'];
    $hasAcc   = count($accounts) > 0;
    $refundable     = (int) $finClose['refundable'];
    $closeCanRefund = (bool) $finClose['canRefund'];
    $selectOptions  = static function (array $methods) use ($h): string {
        $out = '';
        foreach ($methods as $m) {
            $out .= '<option value="' . (int) $m['id'] . '" data-account="' . (int) ($m['default_account_id'] ?? 0) . '">' . $h($m['name']) . '</option>';
        }
        return $out;
    };
    $accountOptions = static function (array $accounts) use ($h): string {
        $out = '';
        foreach ($accounts as $a) {
            $type = ['kasa' => 'Kasa', 'banka' => 'Banka', 'pos' => 'POS'][$a['type']] ?? $a['type'];
            $out .= '<option value="' . (int) $a['id'] . '">' . $h($a['name']) . ' (' . $h($type) . ')</option>';
        }
        return $out;
    };
    require __DIR__ . '/_finance_close_modal.php';
?>
<script src="<?= $base ?>/assets/panel/js/finance-close.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/finance-close.js') ?>" defer></script>
<?php endif; ?>

<?php if (!$isEdit): ?>
<form id="tcRenewForm" method="POST" action="" style="display:none">
    <?= CSRF::field() ?>
    <input type="hidden" name="term_id" value="<?= (int) $selTermId ?>">
</form>
<?php endif; ?>

<script>
(function () {
// v49: öğrenci kartında pencere olarak da açıldığı için betik kendi kapsamında; satır içi
// onclick'lerin çağırdığı dört işlev window'a verilir.
const BASE     = '<?= $base ?>';
const CSRF_TOK = document.querySelector('meta[name="csrf-token"]')?.content || '';

// Mevcut veliler (edit modunda PHP'den gelir)
const trUp = s => (window.btTrUpper ? window.btTrUpper(String(s || '')) : String(s || '').toLocaleUpperCase('tr-TR'));
const EXISTING_GUARDIANS = <?= json_encode(array_values($formGuardians)) ?>;

let guardianCount = 0;

function addGuardianCard(data = null) {
    if (guardianCount >= 3) return;

    const tpl  = document.getElementById('guardianCardTpl');
    const card = tpl.content.cloneNode(true).querySelector('.guardian-card');
    const idx  = guardianCount++;

    // İlk kart otomatik öncelikli olur (ya da is_primary=1 olan)
    const isPrimary = data ? (data.is_primary == 1) : (idx === 0);
    const priBtn    = card.querySelector('.priority-btn');
    const priInput  = card.querySelector('.is-primary-input');

    if (isPrimary) {
        priBtn.innerHTML  = '★ Öncelikli';
        priBtn.style.color = 'var(--warning, #f59e0b)';
        priInput.value    = '1';
    }

    // Veli sıra etiketi
    const labels = ['1. Veli', '2. Veli', '3. Veli'];
    card.querySelector('.guardian-label').textContent = labels[idx] || 'Veli';

    // Mevcut veri doldur
    if (data) {
        const relSel = card.querySelector('[name="veli_relationship[]"]');
        if (relSel) relSel.value = data.relationship || 'diger';
        const phoneIn = card.querySelector('[name="veli_phone[]"]');
        if (phoneIn) phoneIn.value = data.phone || '';
        const fnIn = card.querySelector('[name="veli_first_name[]"]');
        if (fnIn) fnIn.value = trUp(data.first_name);
        const lnIn = card.querySelector('[name="veli_last_name[]"]');
        if (lnIn) lnIn.value = trUp(data.last_name);
        const tcIn = card.querySelector('[name="veli_tc_no[]"]');
        if (tcIn) tcIn.value = data.tc_no || '';
        const noRem = data.no_payment_reminder == 1;
        const noRemCb = card.querySelector('.no-payment-reminder-cb');
        const noRemIn = card.querySelector('.no-payment-reminder-input');
        if (noRemCb) noRemCb.checked = noRem;
        if (noRemIn) noRemIn.value = noRem ? '1' : '0';
    }

    document.getElementById('guardianContainer').appendChild(card);
    updateAddBtn();
    updateGuardianLabels();
}

function removeGuardianCard(btn) {
    const card = btn.closest('.guardian-card');
    card.remove();
    guardianCount--;
    updateAddBtn();
    updateGuardianLabels();
    // Hiç öncelikli veli kalmadıysa ilk kalana öncelik ver
    const anyPrimary = document.querySelector('#guardianContainer .is-primary-input[value="1"]');
    if (!anyPrimary) {
        const first = document.querySelector('#guardianContainer .guardian-card');
        if (first) markPrimary(first.querySelector('.priority-btn'));
    }
}

function setPrimary(btn) {
    // Birden fazla veli öncelikli işaretlenebilir; en az bir veli öncelikli kalır.
    const input = btn.closest('.guardian-card').querySelector('.is-primary-input');
    if (input.value === '1') {
        const activeCount = document.querySelectorAll('#guardianContainer .is-primary-input[value="1"]').length;
        if (activeCount <= 1) {
            return;
        }
        unmarkPrimary(btn);
    } else {
        markPrimary(btn);
    }
}

function markPrimary(btn) {
    btn.textContent = '★ Öncelikli';
    btn.style.color = 'var(--warning, #f59e0b)';
    btn.setAttribute('aria-pressed', 'true');
    btn.title = 'Öncelikli veli (SMS gider). Kaldırmak için tıklayın';
    btn.closest('.guardian-card').querySelector('.is-primary-input').value = '1';
}

function unmarkPrimary(btn) {
    btn.textContent = '☆ Öncelikli';
    btn.style.color = '';
    btn.setAttribute('aria-pressed', 'false');
    btn.title = 'Öncelikli veli olarak işaretle (SMS bu veliye gider)';
    btn.closest('.guardian-card').querySelector('.is-primary-input').value = '0';
}

function updateAddBtn() {
    const btn = document.getElementById('addGuardianBtn');
    if (btn) btn.disabled = guardianCount >= 3;
}

function updateGuardianLabels() {
    const cards  = document.querySelectorAll('#guardianContainer .guardian-card');
    const labels = ['1. Veli', '2. Veli', '3. Veli'];
    cards.forEach((card, i) => {
        const lbl = card.querySelector('.guardian-label');
        if (lbl) lbl.textContent = labels[i] || 'Veli';
    });
}

async function lookupGuardian(phoneInput) {
    const phone = (phoneInput.value || '').replace(/\D/g, '');
    if (phone.length < 10) return;

    const card   = phoneInput.closest('.guardian-card');
    const fnInput = card.querySelector('[name="veli_first_name[]"]');
    const lnInput = card.querySelector('[name="veli_last_name[]"]');

    try {
        const r    = await fetch(BASE + '/panel/ogrenci/veli-ara?telefon=' + encodeURIComponent(phone), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await r.json();
        if (data.found) {
            if (fnInput && !fnInput.value) fnInput.value = trUp(data.first_name);
            if (lnInput && !lnInput.value) lnInput.value = trUp(data.last_name);
            const tcInput = card.querySelector('[name="veli_tc_no[]"]');
            if (tcInput && !tcInput.value && data.tc_no) tcInput.value = data.tc_no;
            // Küçük bilgi göster
            phoneInput.style.borderColor = 'var(--success, #16a34a)';
            phoneInput.title = 'Kayıtlı veli: ' + data.first_name + ' ' + data.last_name;
        } else {
            phoneInput.style.borderColor = '';
            phoneInput.title = '';
        }
    } catch(e) { /* sessiz hata */ }
}

// Form submit yavaşlama önlemi
document.getElementById('studentForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Kaydediliyor...';
});

// Ad/Soyad büyük harf
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('cap-name')) {
        const pos = e.target.selectionStart;
        e.target.value = e.target.value.toLocaleUpperCase('tr-TR');
        e.target.setSelectionRange(pos, pos);
    }
});
document.addEventListener('blur', function(e) {
    if (e.target.classList.contains('cap-name')) {
        e.target.value = e.target.value.toLocaleUpperCase('tr-TR');
    }
}, true);

// Sayfa yüklenince mevcut velileri göster
if (EXISTING_GUARDIANS.length > 0) {
    EXISTING_GUARDIANS.forEach(g => addGuardianCard(g));
} else {
    // Yeni kayıt: tek boş kart ekle (öncelikli olarak)
    addGuardianCard({ is_primary: 1 });
}


window.addGuardianCard    = addGuardianCard;
window.removeGuardianCard = removeGuardianCard;
window.setPrimary         = setPrimary;
window.lookupGuardian     = lookupGuardian;
<?php if ($inWindow): ?>

// ── Düzenle penceresi (öğrenci kartı) ─────────────────────────────
// İptal / × kaydedilmemiş değişiklikleri geri alır; kayıt hatasında pencere kendiliğinden açılır.
(function () {
    const modal = document.getElementById('studentEditModal');
    const form  = document.getElementById('studentForm');
    if (!modal || !form) return;
    const ilceSel  = form.querySelector('select[data-il-sec]');
    const ilceHedef = ilceSel ? document.getElementById(ilceSel.getAttribute('data-ilce-hedef') || '') : null;
    const ilceHtml = ilceHedef ? ilceHedef.innerHTML : '';
    const ilceVal  = ilceHedef ? ilceHedef.value : '';
    const ilceOff  = ilceHedef ? ilceHedef.disabled : false;

    function resetForm() {
        form.reset();
        if (ilceHedef) { ilceHedef.innerHTML = ilceHtml; ilceHedef.value = ilceVal; ilceHedef.disabled = ilceOff; }
        document.getElementById('guardianContainer').innerHTML = '';
        guardianCount = 0;
        EXISTING_GUARDIANS.forEach(g => addGuardianCard(g));
        if (!EXISTING_GUARDIANS.length) addGuardianCard({ is_primary: 1 });
        updateAddBtn();
    }
    modal.addEventListener('click', e => {
        if (e.target.closest('[data-modal-close="studentEditModal"]')) setTimeout(resetForm, 0);
    });
<?php if (!empty($openNow)): ?>
    // panel.js (btModal) sayfa sonunda yüklenir: açmayı sayfa hazır olunca yap
    const openWin = () => { if (window.btModal) window.btModal.open('studentEditModal'); else modal.classList.add('open'); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', openWin); else openWin();
<?php endif; ?>
})();
<?php endif; ?>
})();

// ── TC ile kayıt yenileme ────────────────────────────────────────
(function () {
    const tcInput = document.querySelector('input[name="tc_no"]');
    const box     = document.getElementById('tcRenewBox');
    const form    = document.getElementById('tcRenewForm');
    if (!tcInput || !box || !form) return;
    let timer = null;

    async function lookup() {
        const tc = tcInput.value.replace(/\D/g, '');
        if (tc.length !== 11) { box.style.display = 'none'; return; }
        try {
            const r = await fetch(BASE + '/panel/ogrenci/tc-ara?tc=' + encodeURIComponent(tc), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const d = await r.json();
            if (!d.found) { box.style.display = 'none'; return; }

            const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
            let html = '<strong>' + esc(d.name) + '</strong> sistemde kayıtlı'
                     + (d.last_term ? ' (son kayıt: ' + esc(d.last_term) + (d.last_class ? ' · ' + esc(d.last_class) : '') + ')' : '')
                     + '.';
            if (d.school_grade) html += ' Sınıf: ' + esc(d.school_grade) + (d.next_grade && d.next_grade !== d.school_grade ? ' → ' + esc(d.next_grade) : '') + '.';
            const btn = document.getElementById('tcRenewBtn');
            if (d.enrolled_in_term) {
                html += '<br><span style="color:#b45309">Bu öğrenci <strong>' + esc(d.term_name) + '</strong> döneminde zaten kayıtlı; yeni kayıt açmak yerine düzenleyebilirsiniz.</span>';
                btn.textContent = 'Şube / Dönem Kaydını Güncelle';
            } else {
                html += '<br>Yeni kayıt açmak yerine <strong>' + esc(d.term_name) + '</strong> dönemine kaydını yenileyin; kimlik ve veli bilgileri yeniden yazılmaz.';
                btn.textContent = 'Bu Döneme Kaydı Yenile';
            }
            document.getElementById('tcRenewMsg').innerHTML = html;
            form.action = BASE + '/panel/ogrenci/' + d.id + '/kayit-yenile';
            box.style.display = 'block';
        } catch (e) { box.style.display = 'none'; }
    }
    tcInput.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(lookup, 350); });
    tcInput.addEventListener('blur', lookup);
    if (tcInput.value.replace(/\D/g, '').length === 11) lookup();
})();
</script>
