<?php
/**
 * Yeni Öğrenci Ekle penceresi (ortak parça).
 * Öğrenci listesi (/panel/ogrenciler) ve bursluluk «Kesin Kayda Aktar» ekranı aynı pencereyi kullanır.
 *
 * Beklenen değişkenler: $base, $classes, $terms, $studentDefs, $teachers, $activeTermId,
 * $modalOld (ön doldurma), $modalErrors, $openNewModal.
 * İsteğe bağlı $nsOpt: action, title, subtitle, submit, hidden (ad => değer), notice (HTML), tc_renew (bool),
 * close_url (Vazgeç / × bu adrese gider), success_url (yanıt yönlendirme vermezse).
 * Ön Kayıt ekranı için (varsayılanlar eski davranış):
 *   guardian_required (1. veli yakınlık/ad/soyad/telefon zorunlu), login_card (false: Giriş Bilgileri kartı yok),
 *   extra_buttons (alt çubukta Kaydet'ten önce HTML), footer_left (alt çubuğun soluna HTML),
 *   quick (v98; Ad, Soyad, Telefon, Okul Sınıfı 'notice' içinde çizilir, kalan kartlar açılır kapanır bölümde durur),
 *   more_title / more_hint / more_open (açılır bölümün başlığı, açıklaması, açık gelsin mi),
 *   readonly (alanlar kapalı, Kaydet yok), photo_url (yüklenmiş fotoğrafın küçük önizlemesi).
 * Pencere betiği: gönderen düğmede formaction varsa o adrese gider, data-onay varsa önce onay sorar.
 */
$nsOpt = ($nsOpt ?? []) + [
    'action'   => $base . '/panel/ogrenci/kaydet',
    'title'    => 'Yeni Öğrenci Ekle',
    'subtitle' => 'Öğrenci Kayıt Formu',
    'submit'   => 'Öğrenci Ekle',
    'hidden'   => [],
    'notice'   => '',
    'tc_renew' => true,
    'close_url' => null,
    'guardian_required' => false,
    'login_card'    => true,
    'extra_buttons' => '',
    'footer_left'   => '',
    'readonly'      => false,
    'quick'         => false,
    'more_title'    => 'Diğer bilgiler',
    'more_hint'     => '',
    'more_open'     => false,
    'photo_url'     => null,
];
    $nsReadonly = !empty($nsOpt['readonly']);
    $nsQuick    = !empty($nsOpt['quick']);
    $nsGReq     = !empty($nsOpt['guardian_required']);
    $nsGStar    = $nsGReq ? ' <span class="req ns-g-req" hidden>*</span>' : '';
    $mOld  = $modalOld ?? [];
    $mErr  = $modalErrors ?? [];
    $mVal  = static fn(string $k, string $def = '') => htmlspecialchars((string) ($mOld[$k] ?? $def));
    $mTermId = (int) ($mOld['term_id'] ?? $activeTermId ?? 0);
    $mReq  = '<span class="req">*</span>';

    $mGuardians = [];
    if (!empty($mOld['veli_phone']) && is_array($mOld['veli_phone'])) {
        foreach ($mOld['veli_phone'] as $gi => $gPhone) {
            $mGuardians[] = [
                'phone'               => $gPhone,
                'first_name'          => $mOld['veli_first_name'][$gi]          ?? '',
                'last_name'           => $mOld['veli_last_name'][$gi]           ?? '',
                'relationship'        => $mOld['veli_relationship'][$gi]        ?? 'diger',
                'is_primary'          => (int) ($mOld['veli_is_primary'][$gi]   ?? ($gi === 0 ? 1 : 0)),
                'no_payment_reminder' => !empty($mOld['veli_no_payment_reminder'][$gi]) ? 1 : 0,
                'tc_no'               => $mOld['veli_tc_no'][$gi]               ?? '',
            ];
        }
    }
    $nsDefs     = $studentDefs ?? ['referans' => [], 'kurs_tipi' => [], 'alan_bolum_dal' => []];
    $nsTeachers = $teachers ?? [];
    $nsRenderOpts = static function (array $list, string $selected): string {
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
<!-- ── YENİ ÖĞRENCİ EKLE — SÜRÜKLENEBİLİR & BOYUTLANDIRILABİLİR PENCERE ── -->
<div id="newStudentModal" class="modal-backdrop ns-window-backdrop" data-static-backdrop="1" aria-hidden="true">
    <div id="newStudentWindow" class="ns-window" role="dialog" aria-modal="true" aria-labelledby="nsWinTitle">

        <!-- Pencere Başlığı (sürükleme tutamacı) -->
        <div class="ns-window-header" id="nsWinHeader">
            <div class="ns-window-title-wrap">
                <h3 class="ns-window-title" id="nsWinTitle"><?= htmlspecialchars((string) $nsOpt['title']) ?></h3>
                <div class="ns-window-subtitle"><?= htmlspecialchars((string) $nsOpt['subtitle']) ?></div>
            </div>
            <button type="button" class="modal-close" data-ns-close aria-label="Pencereyi Kapat" title="Kapat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>

        <!-- Form Gövdesi -->
        <form method="POST" action="<?= htmlspecialchars((string) $nsOpt['action']) ?>" id="nsStudentForm" enctype="multipart/form-data" novalidate
              style="display:flex;flex-direction:column;flex:1;min-height:0">
            <?= CSRF::field() ?>
            <?php foreach ((array) $nsOpt['hidden'] as $nsHk => $nsHv): ?>
            <input type="hidden" name="<?= htmlspecialchars((string) $nsHk) ?>" value="<?= htmlspecialchars((string) $nsHv) ?>">
            <?php endforeach; ?>

            <?php if ((string) $nsOpt['extra_buttons'] !== '' && !$nsReadonly): ?>
            <!-- Enter tuşu her zaman Kaydet demek olsun (ek gönderim düğmeleri değil) -->
            <button type="submit" tabindex="-1" aria-hidden="true" style="position:absolute;width:1px;height:1px;opacity:0;pointer-events:none"></button>
            <?php endif; ?>

            <div class="ns-window-body" id="nsWinBody">
                <?php if ($nsReadonly): ?><fieldset disabled style="border:0;margin:0;padding:0;min-width:0"><?php endif; ?>
                <?php if ((string) $nsOpt['notice'] !== ''): ?>
                <div class="alert alert-info mb-3 ns-window-notice"><?= $nsOpt['notice'] ?></div>
                <?php endif; ?>
                <div id="nsGeneralError" class="alert alert-danger mb-3" style="<?= empty($mErr['general']) ? 'display:none' : '' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    <span id="nsGeneralErrorText"><?= htmlspecialchars((string) ($mErr['general'] ?? '')) ?></span>
                </div>

                <?php if ($nsQuick): ?>
                <details class="ns-more" id="nsMore"<?= !empty($nsOpt['more_open']) ? ' open' : '' ?>>
                    <summary>
                        <svg class="ns-more-ok" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="9 6 15 12 9 18"/></svg>
                        <span class="ns-more-text"><strong><?= htmlspecialchars((string) $nsOpt['more_title']) ?></strong>
                        <small><?= htmlspecialchars((string) $nsOpt['more_hint']) ?></small></span>
                    </summary>
                <?php endif; ?>
                <div class="ns-form-grid">
                    <!-- SOL KOLON: Kişisel Bilgiler + Adres & Sağlık -->
                    <div class="ns-form-col">
                        <!-- Kişisel Bilgiler -->
                        <div class="ns-card">
                            <div class="ns-card-head blue">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                    Kişisel Bilgiler
                                </span>
                            </div>
                            <div class="ns-card-body">
                                <div class="form-row cols-2">
                                    <?php if (!$nsQuick): ?>
                                    <div class="form-group">
                                        <label class="form-label">Ad <?= $mReq ?></label>
                                        <input type="text" name="first_name" class="form-control cap-name <?= isset($mErr['first_name']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('first_name') ?>" required autocomplete="given-name" style="text-transform:uppercase">
                                        <div class="form-error" data-err-for="first_name"><?= htmlspecialchars((string) ($mErr['first_name'] ?? '')) ?></div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Soyad <?= $mReq ?></label>
                                        <input type="text" name="last_name" class="form-control cap-name <?= isset($mErr['last_name']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('last_name') ?>" required autocomplete="family-name" style="text-transform:uppercase">
                                        <div class="form-error" data-err-for="last_name"><?= htmlspecialchars((string) ($mErr['last_name'] ?? '')) ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="form-group">
                                        <label class="form-label">TC Kimlik No <?= $mReq ?></label>
                                        <input type="text" name="tc_no" id="nsTcInput" class="form-control <?= isset($mErr['tc_no']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('tc_no') ?>" maxlength="11" pattern="\d{11}" inputmode="numeric" required>
                                        <div class="form-error" data-err-for="tc_no"><?= htmlspecialchars((string) ($mErr['tc_no'] ?? '')) ?></div>
                                    </div>
                                    <?php if (!$nsQuick): ?>
                                    <div class="form-group">
                                        <label class="form-label">Telefon <?= $mReq ?></label>
                                        <input type="tel" name="phone" class="form-control <?= isset($mErr['phone']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('phone') ?>" required autocomplete="tel">
                                        <div class="form-error" data-err-for="phone"><?= htmlspecialchars((string) ($mErr['phone'] ?? '')) ?></div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($nsOpt['tc_renew'])): ?>
                                    <div class="form-group" id="nsTcRenewWrap" style="grid-column:1/-1;display:none">
                                        <div id="nsTcRenewBox" style="padding:.75rem;border:1px solid var(--t-blue-bd);background:var(--t-blue-bg);border-radius:8px;font-size:.82rem">
                                            <div id="nsTcRenewMsg" style="margin-bottom:.5rem"></div>
                                            <div class="d-flex" style="gap:.5rem;flex-wrap:wrap;align-items:center">
                                                <select name="class_id" form="nsTcRenewForm" class="form-control form-control-sm" style="max-width:190px">
                                                    <option value="0">Şube seçmeden</option>
                                                    <?php foreach ($classes as $c): ?>
                                                    <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <label style="display:flex;align-items:center;gap:.25rem;margin:0;font-size:.8rem">
                                                    <input type="checkbox" name="bump_grade" value="1" form="nsTcRenewForm" checked> Sınıf seviyesini +1 yükselt
                                                </label>
                                                <button type="submit" form="nsTcRenewForm" class="btn btn-primary btn-sm" id="nsTcRenewBtn">Bu Döneme Kaydı Yenile</button>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <div class="form-group">
                                        <label class="form-label">E-posta</label>
                                        <input type="email" name="email" class="form-control"
                                               value="<?= $mVal('email') ?>" autocomplete="email">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Doğum Tarihi <?= $mReq ?></label>
                                        <input type="date" name="birth_date" class="form-control <?= isset($mErr['birth_date']) ? 'is-error' : '' ?>"
                                               value="<?= $mVal('birth_date') ?>" required>
                                        <div class="form-error" data-err-for="birth_date"><?= htmlspecialchars((string) ($mErr['birth_date'] ?? '')) ?></div>
                                    </div>
                                    <?php if (!empty($parentNamesReady)): ?>
                                    <!-- v68: kayıt sözleşmesi için (boşsa sözleşmede yakınlığı Anne/Baba olan velinin adı yazılır) -->
                                    <div class="form-group">
                                        <label class="form-label">Anne Adı</label>
                                        <input type="text" name="anne_adi" class="form-control cap-name" value="<?= $mVal('anne_adi') ?>" maxlength="100">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Baba Adı</label>
                                        <input type="text" name="baba_adi" class="form-control cap-name" value="<?= $mVal('baba_adi') ?>" maxlength="100">
                                    </div>
                                    <?php endif; ?>
                                    <div class="form-group">
                                        <label class="form-label">Cinsiyet</label>
                                        <select name="gender" class="form-control">
                                            <option value="">— Seçiniz —</option>
                                            <option value="male"   <?= ($mOld['gender'] ?? '') === 'male'   ? 'selected' : '' ?>>Erkek</option>
                                            <option value="female" <?= ($mOld['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Kız</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Kan Grubu</label>
                                        <select name="blood_type" class="form-control">
                                            <option value="">— Seçiniz —</option>
                                            <?php foreach (['A+','A-','B+','B-','AB+','AB-','0+','0-'] as $bt): ?>
                                            <option value="<?= $bt ?>" <?= ($mOld['blood_type'] ?? '') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Referans</label>
                                        <select name="reference_source" class="form-control">
                                            <?= $nsRenderOpts($nsDefs['referans'] ?? [], (string) ($mOld['reference_source'] ?? '')) ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Fotoğraf</label>
                                        <input type="file" name="photo" class="form-control <?= isset($mErr['photo']) ? 'is-error' : '' ?>" accept="image/jpeg,image/png,image/webp">
                                        <div class="form-error" data-err-for="photo"><?= htmlspecialchars((string) ($mErr['photo'] ?? '')) ?></div>
                                        <small class="text-muted" style="font-size:.72rem">JPG, PNG veya WebP. Maks. 2MB.</small>
                                        <?php if (!empty($nsOpt['photo_url'])): ?>
                                        <div style="margin-top:.4rem">
                                            <a href="<?= htmlspecialchars((string) $nsOpt['photo_url']) ?>" target="_blank" rel="noopener">
                                                <img src="<?= htmlspecialchars((string) $nsOpt['photo_url']) ?>" alt="Yüklenen fotoğraf"
                                                     style="width:64px;height:64px;object-fit:cover;border-radius:8px;border:1px solid var(--border)">
                                            </a>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Adres & Sağlık -->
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
                                    $ilIlceCity     = empty($mOld) ? IlIlce::DEFAULT_IL : (string) ($mOld['city'] ?? '');
                                    $ilIlceDistrict = empty($mOld) ? IlIlce::DEFAULT_ILCE : (string) ($mOld['district'] ?? '');
                                    $ilIlceErrors   = $mErr;
                                    $ilIlceId       = 'ns';
                                    require __DIR__ . '/_il_ilce_fields.php';
                                    ?>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Açık Adres</label>
                                        <textarea name="address" class="form-control" rows="2"><?= $mVal('address') ?></textarea>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Sağlık Notları</label>
                                        <textarea name="health_notes" class="form-control" rows="2" placeholder="Alerji, kronik hastalık vb."><?= $mVal('health_notes') ?></textarea>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Not</label>
                                        <textarea name="notes" class="form-control" rows="2" placeholder="Öğrenciye ait genel notlar..."><?= $mVal('notes') ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SAĞ KOLON: Okul Bilgileri + Veli / Vasi + Giriş Bilgileri -->
                    <div class="ns-form-col">
                        <!-- Okul Bilgileri -->
                        <div class="ns-card">
                            <div class="ns-card-head teal">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                                    Okul Bilgileri
                                </span>
                            </div>
                            <div class="ns-card-body">
                                <div class="form-row cols-2">
                                    <div class="form-group">
                                        <label class="form-label">Dönem</label>
                                        <select name="term_id" class="form-control">
                                            <option value="0">— Otomatik Belirle —</option>
                                            <?php foreach ($terms ?? [] as $term): ?>
                                            <option value="<?= (int) $term['id'] ?>" <?= $mTermId === (int) $term['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($term['name']) ?><?= !empty($term['is_active']) ? ' ✓' : '' ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted" style="font-size:.72rem">Boş bırakılırsa tarihe göre atanır.</small>
                                    </div>
                                    <?php if (!$nsQuick): ?>
                                    <div class="form-group">
                                        <label class="form-label">Okul Sınıfı</label>
                                        <select name="school_grade" class="form-control">
                                            <option value="">— Seçiniz —</option>
                                            <?php foreach (['5. Sınıf','6. Sınıf','7. Sınıf','8. Sınıf','9. Sınıf','10. Sınıf','11. Sınıf','12. Sınıf','Mezun'] as $g): ?>
                                            <option value="<?= $g ?>" <?= ($mOld['school_grade'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php endif; ?>
                                    <div class="form-group">
                                        <label class="form-label">Kurum Şubesi</label>
                                        <select name="class_id" class="form-control">
                                            <option value="0">— Atanmamış —</option>
                                            <?php foreach ($classes as $c): ?>
                                            <option value="<?= (int) $c['id'] ?>" <?= (int) ($mOld['class_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($c['name']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Kurs Tipi</label>
                                        <select name="course_type" class="form-control">
                                            <?= $nsRenderOpts($nsDefs['kurs_tipi'] ?? [], (string) ($mOld['course_type'] ?? '')) ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Danışman Öğretmen</label>
                                        <select name="advisor_teacher_id" class="form-control">
                                            <option value="0">— Seçiniz —</option>
                                            <?php $nsSelAdv = (int) ($mOld['advisor_teacher_id'] ?? 0); ?>
                                            <?php foreach ($nsTeachers as $t): ?>
                                            <option value="<?= (int) $t['id'] ?>" <?= $nsSelAdv === (int) $t['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($t['name']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Alan Bölüm Dal</label>
                                        <select name="department_field" class="form-control">
                                            <?= $nsRenderOpts($nsDefs['alan_bolum_dal'] ?? [], (string) ($mOld['department_field'] ?? '')) ?>
                                        </select>
                                    </div>
                                    <div class="form-group" style="grid-column:1/-1">
                                        <label class="form-label">Okul Adı</label>
                                        <input type="text" name="school_name" class="form-control" value="<?= $mVal('school_name') ?>" maxlength="150" data-okul-sec>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Veli / Vasi Bilgileri -->
                        <div class="ns-card">
                            <div class="ns-card-head purple">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    Veli / Vasi Bilgileri
                                </span>
                                <button type="button" class="btn btn-xs" id="nsAddGuardianBtn"
                                        style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.35)">
                                    + Veli Ekle
                                </button>
                            </div>
                            <div class="ns-card-body">
                                <div id="nsGuardianContainer"></div>
                                <div class="form-error" data-err-for="guardians"><?= htmlspecialchars((string) ($mErr['guardians'] ?? '')) ?></div>
                                <p class="text-muted" style="font-size:.72rem;margin:.35rem 0 0">
                                    En fazla 3 veli. SMS ve bildirimler yalnızca ★ Öncelikli işaretli velilere gönderilir (birden fazla veli öncelikli işaretlenebilir).
                                </p>
                            </div>
                        </div>

                        <?php if (!empty($nsOpt['login_card'])): ?>
                        <!-- Giriş Bilgileri -->
                        <div class="ns-card">
                            <div class="ns-card-head slate">
                                <span class="ns-card-head-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                    Giriş Bilgileri
                                </span>
                                <span style="font-size:.7rem;background:rgba(255,255,255,.18);padding:.15rem .55rem;border-radius:999px">Otomatik</span>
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
                </div>
                <?php if ($nsQuick): ?></details><?php endif; ?>
                <?php if ($nsReadonly): ?></fieldset><?php endif; ?>
            </div>

            <!-- Sağ Alt: Vazgeç + Yeşil Öğrenci Ekle yan yana -->
            <div class="ns-window-footer">
                <?php if ((string) $nsOpt['footer_left'] !== ''): ?>
                <div class="ns-footer-left" style="margin-right:auto"><?= $nsOpt['footer_left'] ?></div>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary" data-ns-close><?= $nsReadonly ? 'Kapat' : 'Vazgeç' ?></button>
                <?= $nsOpt['extra_buttons'] ?>
                <?php if (!$nsReadonly): ?>
                <button type="submit" class="btn btn-success" id="nsSubmitBtn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                    <?= htmlspecialchars((string) $nsOpt['submit']) ?>
                </button>
                <?php endif; ?>
            </div>
        </form>

        <!-- 8 yönlü boyutlandırma tutamakları -->
        <div class="ns-resize-handle ns-resize-n"  data-ns-resize="n"></div>
        <div class="ns-resize-handle ns-resize-s"  data-ns-resize="s"></div>
        <div class="ns-resize-handle ns-resize-e"  data-ns-resize="e"></div>
        <div class="ns-resize-handle ns-resize-w"  data-ns-resize="w"></div>
        <div class="ns-resize-handle ns-resize-ne" data-ns-resize="ne"></div>
        <div class="ns-resize-handle ns-resize-nw" data-ns-resize="nw"></div>
        <div class="ns-resize-handle ns-resize-sw" data-ns-resize="sw"></div>
        <div class="ns-resize-handle ns-resize-se" data-ns-resize="se" title="Boyutlandırmak için sürükleyin"></div>
    </div>
</div>

<?php if (!empty($nsOpt['tc_renew'])): ?>
<!-- TC Yenileme gizli formu -->
<form id="nsTcRenewForm" method="POST" action="" style="display:none">
    <?= CSRF::field() ?>
    <input type="hidden" name="term_id" value="<?= (int) $mTermId ?>">
</form>
<?php endif; ?>

<!-- Veli Kart Şablonu -->
<template id="nsGuardianCardTpl">
    <div class="guardian-card" style="border:1px solid var(--border);border-radius:8px;padding:.75rem;margin-bottom:.625rem;background:var(--surface-2)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.55rem">
            <span class="guardian-label" style="font-weight:600;font-size:.8rem;color:var(--text-muted)">1. Veli</span>
            <div style="display:flex;gap:.35rem;align-items:center">
                <button type="button" class="btn btn-xs btn-secondary priority-btn" title="Öncelikli veli olarak işaretle">☆ Öncelikli</button>
                <input type="hidden" name="veli_is_primary[]" class="is-primary-input" value="0">
                <button type="button" class="btn btn-xs btn-danger remove-guardian-btn">✕ Kaldır</button>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.55rem">
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Yakınlık<?= $nsGStar ?></label>
                <select name="veli_relationship[]" class="form-control">
                    <option value="anne">Anne</option>
                    <option value="baba">Baba</option>
                    <option value="kardes">Kardeş</option>
                    <option value="1derece">1. Derece Yakın</option>
                    <option value="2derece">2. Derece Yakın</option>
                    <option value="diger">Diğer</option>
                </select>
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Telefon<?= $nsGStar ?></label>
                <div style="display:flex;gap:.3rem">
                    <input type="tel" name="veli_phone[]" class="form-control veli-phone-input" placeholder="5xx xxx xx xx" autocomplete="tel">
                    <button type="button" class="btn btn-sm btn-secondary veli-lookup-btn" style="flex-shrink:0;padding:.3rem .5rem" title="Telefona göre ara">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </button>
                </div>
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Ad<?= $nsGStar ?></label>
                <input type="text" name="veli_first_name[]" class="form-control cap-name" placeholder="AD" style="text-transform:uppercase">
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.75rem">Soyad<?= $nsGStar ?></label>
                <input type="text" name="veli_last_name[]" class="form-control cap-name" placeholder="SOYAD" style="text-transform:uppercase">
            </div>
            <div class="form-group" style="grid-column:1/-1;margin:0">
                <label class="form-label" style="font-size:.75rem">TC Kimlik No <small class="text-muted">(isteğe bağlı, sözleşme için)</small></label>
                <input type="text" name="veli_tc_no[]" class="form-control" maxlength="11" pattern="[0-9]{11}" inputmode="numeric" autocomplete="off" title="11 rakam">
            </div>
            <div class="form-group" style="grid-column:1/-1;margin:.15rem 0 0">
                <input type="hidden" name="veli_no_payment_reminder[]" class="no-payment-reminder-input" value="0">
                <label style="display:inline-flex;align-items:center;gap:.45rem;font-size:.78rem;cursor:pointer;margin:0;color:var(--text-secondary)">
                    <input type="checkbox" class="no-payment-reminder-cb">
                    <span>Veli Ödeme ikazı gönderilmesin</span>
                </label>
            </div>
        </div>
    </div>
</template>

<script>
(function () {
    const BASE = '<?= $base ?>';
    const backdrop = document.getElementById('newStudentModal');
    const winEl    = document.getElementById('newStudentWindow');
    const headerEl = document.getElementById('nsWinHeader');
    const openBtn  = document.getElementById('openNewStudentBtn');
    const formEl   = document.getElementById('nsStudentForm');
    if (!backdrop || !winEl || !formEl) return;

    function getUiZoom() {
        const z = parseFloat(getComputedStyle(document.documentElement).zoom);
        return (!isNaN(z) && z > 0) ? z : 1;
    }

    function getViewport() {
        const z = getUiZoom();
        return { w: window.innerWidth / z, h: window.innerHeight / z };
    }

    const moreEl = document.getElementById('nsMore'); // açılır kapanır «diğer bilgiler» (yalnız quick)
    let userSized = false;
    let positioned = false;
    function centerWindow() {
        const vp = getViewport();
        const w  = Math.min(1120, Math.max(420, Math.round(vp.w * 0.88)));
        let h    = Math.min(820,  Math.max(400, Math.round(vp.h * 0.88)));
        if (moreEl && !moreEl.open) {
            // Kısa form: pencere içeriği kadar
            const body = document.getElementById('nsWinBody');
            winEl.style.height = '0px';
            h = Math.min(h, Math.max(400, headerEl.offsetHeight + body.scrollHeight + winEl.querySelector('.ns-window-footer').offsetHeight + 4));
        }
        winEl.style.width  = w + 'px';
        winEl.style.height = h + 'px';
        winEl.style.left   = Math.max(12, Math.round((vp.w - w) / 2)) + 'px';
        winEl.style.top    = Math.max(12, Math.round((vp.h - h) / 2)) + 'px';
        positioned = true;
    }

    function openWindow() {
        backdrop.classList.add('open');
        backdrop.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        if (!positioned) centerWindow();
    }

    moreEl?.addEventListener('toggle', () => {
        if (!userSized && backdrop.classList.contains('open')) centerWindow();
    });

    const CLOSE_URL = <?= json_encode($nsOpt['close_url'] !== null ? (string) $nsOpt['close_url'] : null) ?>;
    function closeWindow() {
        if (CLOSE_URL) { window.location.href = CLOSE_URL; return; }
        backdrop.classList.remove('open');
        backdrop.setAttribute('aria-hidden', 'true');
        if (window.btModal) window.btModal.close(backdrop);
        else document.body.style.overflow = '';
    }

    openBtn?.addEventListener('click', openWindow);
    backdrop.querySelectorAll('[data-ns-close]').forEach(btn => {
        btn.addEventListener('click', closeWindow);
    });

    // ── SÜRÜKLEME (Drag) ─────────────────────────────────────────
    let dragState = null;
    headerEl.addEventListener('mousedown', function (e) {
        if (e.button !== 0 || e.target.closest('button, a, input, select')) return;
        e.preventDefault();
        const z = getUiZoom();
        userSized = true;
        dragState = {
            startX: e.clientX,
            startY: e.clientY,
            origLeft: parseFloat(winEl.style.left) || 0,
            origTop:  parseFloat(winEl.style.top)  || 0,
            zoom: z,
        };
        winEl.classList.add('is-dragging');
    });

    // ── BOYUTLANDIRMA (8-yönlü Resize) ──────────────────────────
    let resizeState = null;
    winEl.querySelectorAll('[data-ns-resize]').forEach(handle => {
        handle.addEventListener('mousedown', function (e) {
            if (e.button !== 0) return;
            e.preventDefault();
            e.stopPropagation();
            const z = getUiZoom();
            userSized = true;
            resizeState = {
                dir: handle.dataset.nsResize,
                startX: e.clientX,
                startY: e.clientY,
                origLeft:   parseFloat(winEl.style.left)   || 0,
                origTop:    parseFloat(winEl.style.top)    || 0,
                origWidth:  parseFloat(winEl.style.width)  || winEl.offsetWidth,
                origHeight: parseFloat(winEl.style.height) || winEl.offsetHeight,
                zoom: z,
            };
            winEl.classList.add('is-resizing');
        });
    });

    document.addEventListener('mousemove', function (e) {
        if (dragState) {
            const vp = getViewport();
            const dx = (e.clientX - dragState.startX) / dragState.zoom;
            const dy = (e.clientY - dragState.startY) / dragState.zoom;
            const w  = parseFloat(winEl.style.width) || winEl.offsetWidth;
            const minLeft = -(w - 120);
            const maxLeft = vp.w - 120;
            const maxTop  = vp.h - 60;
            const newLeft = Math.min(maxLeft, Math.max(minLeft, dragState.origLeft + dx));
            const newTop  = Math.min(maxTop,  Math.max(8,       dragState.origTop  + dy));
            winEl.style.left = Math.round(newLeft) + 'px';
            winEl.style.top  = Math.round(newTop)  + 'px';
            return;
        }
        if (resizeState) {
            const vp = getViewport();
            const dx = (e.clientX - resizeState.startX) / resizeState.zoom;
            const dy = (e.clientY - resizeState.startY) / resizeState.zoom;
            const minW = 420, minH = 380;
            const maxW = vp.w - 24, maxH = vp.h - 24;
            let l = resizeState.origLeft;
            let t = resizeState.origTop;
            let w = resizeState.origWidth;
            let h = resizeState.origHeight;
            const dir = resizeState.dir;

            if (dir.includes('e')) {
                w = Math.min(maxW, Math.max(minW, resizeState.origWidth + dx));
            }
            if (dir.includes('s')) {
                h = Math.min(maxH, Math.max(minH, resizeState.origHeight + dy));
            }
            if (dir.includes('w')) {
                const nextW = Math.min(maxW, Math.max(minW, resizeState.origWidth - dx));
                l = resizeState.origLeft + (resizeState.origWidth - nextW);
                w = nextW;
            }
            if (dir.includes('n')) {
                const nextH = Math.min(maxH, Math.max(minH, resizeState.origHeight - dy));
                t = Math.max(8, resizeState.origTop + (resizeState.origHeight - nextH));
                h = nextH;
            }

            winEl.style.left   = Math.round(l) + 'px';
            winEl.style.top    = Math.round(t) + 'px';
            winEl.style.width  = Math.round(w) + 'px';
            winEl.style.height = Math.round(h) + 'px';
        }
    });

    document.addEventListener('mouseup', function () {
        if (dragState) {
            dragState = null;
            winEl.classList.remove('is-dragging');
        }
        if (resizeState) {
            resizeState = null;
            winEl.classList.remove('is-resizing');
        }
    });

    // ── VELİ KARTLARI ───────────────────────────────────────────
    const gContainer = document.getElementById('nsGuardianContainer');
    const gTpl       = document.getElementById('nsGuardianCardTpl');
    const addGBtn    = document.getElementById('nsAddGuardianBtn');
    const initialGuardians = <?= json_encode(array_values($mGuardians), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const gRequired = <?= $nsGReq ? 'true' : 'false' ?>;
    let gCount = 0;

    function updateGControls() {
        if (addGBtn) addGBtn.disabled = gCount >= 3;
        const labels = ['1. Veli', '2. Veli', '3. Veli'];
        gContainer.querySelectorAll('.guardian-card').forEach((card, i) => {
            const lbl = card.querySelector('.guardian-label');
            if (lbl) lbl.textContent = labels[i] || 'Veli';
            if (gRequired) {
                card.querySelectorAll('[name="veli_relationship[]"], [name="veli_phone[]"], [name="veli_first_name[]"], [name="veli_last_name[]"]')
                    .forEach(el => { el.required = i === 0; });
                card.querySelectorAll('.ns-g-req').forEach(el => { el.hidden = i !== 0; });
            }
        });
    }

    function setGPrimaryState(btn, on) {
        btn.textContent = on ? '★ Öncelikli' : '☆ Öncelikli';
        btn.style.color = on ? 'var(--warning, #d97706)' : '';
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.title = on ? 'Öncelikli veli (SMS gider). Kaldırmak için tıklayın' : 'Öncelikli veli olarak işaretle (SMS bu veliye gider)';
        btn.closest('.guardian-card').querySelector('.is-primary-input').value = on ? '1' : '0';
    }

    function markGPrimary(btn) {
        const input = btn.closest('.guardian-card').querySelector('.is-primary-input');
        if (input.value === '1') {
            const activeCount = gContainer.querySelectorAll('.is-primary-input[value="1"]').length;
            if (activeCount <= 1) return;
            setGPrimaryState(btn, false);
        } else {
            setGPrimaryState(btn, true);
        }
    }

    async function lookupG(phoneInput) {
        const phone = (phoneInput.value || '').replace(/\D/g, '');
        if (phone.length < 10) return;
        const card = phoneInput.closest('.guardian-card');
        const fnIn = card.querySelector('[name="veli_first_name[]"]');
        const lnIn = card.querySelector('[name="veli_last_name[]"]');
        try {
            const r = await fetch(BASE + '/panel/ogrenci/veli-ara?telefon=' + encodeURIComponent(phone), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await r.json();
            if (data.found) {
                if (fnIn && !fnIn.value) fnIn.value = data.first_name.toLocaleUpperCase('tr-TR');
                if (lnIn && !lnIn.value) lnIn.value = data.last_name.toLocaleUpperCase('tr-TR');
                const tcIn = card.querySelector('[name="veli_tc_no[]"]');
                if (tcIn && !tcIn.value && data.tc_no) tcIn.value = data.tc_no;
                phoneInput.style.borderColor = 'var(--success, #16a34a)';
                phoneInput.title = 'Kayıtlı veli: ' + data.first_name + ' ' + data.last_name;
            } else {
                phoneInput.style.borderColor = '';
                phoneInput.title = '';
            }
        } catch (err) {}
    }

    function addGCard(data) {
        if (gCount >= 3) return;
        const card = gTpl.content.cloneNode(true).querySelector('.guardian-card');
        const idx = gCount++;
        const priBtn   = card.querySelector('.priority-btn');
        const remBtn   = card.querySelector('.remove-guardian-btn');
        const phoneIn  = card.querySelector('.veli-phone-input');
        const lookupBt = card.querySelector('.veli-lookup-btn');

        priBtn.addEventListener('click', () => markGPrimary(priBtn));
        remBtn.addEventListener('click', () => {
            card.remove();
            gCount--;
            updateGControls();
            if (!gContainer.querySelector('.is-primary-input[value="1"]')) {
                const first = gContainer.querySelector('.guardian-card .priority-btn');
                if (first) setGPrimaryState(first, true);
            }
        });
        phoneIn.addEventListener('blur', () => lookupG(phoneIn));
        lookupBt.addEventListener('click', () => lookupG(phoneIn));
        const noRemCb = card.querySelector('.no-payment-reminder-cb');
        const noRemIn = card.querySelector('.no-payment-reminder-input');
        if (noRemCb && noRemIn) {
            noRemCb.addEventListener('change', () => { noRemIn.value = noRemCb.checked ? '1' : '0'; });
        }

        if (data) {
            const relSel = card.querySelector('[name="veli_relationship[]"]');
            if (relSel && data.relationship) relSel.value = data.relationship;
            if (data.phone) phoneIn.value = data.phone;
            const fnIn = card.querySelector('[name="veli_first_name[]"]');
            if (fnIn && data.first_name) fnIn.value = data.first_name.toLocaleUpperCase('tr-TR');
            const lnIn = card.querySelector('[name="veli_last_name[]"]');
            if (lnIn && data.last_name) lnIn.value = data.last_name.toLocaleUpperCase('tr-TR');
            const tcIn = card.querySelector('[name="veli_tc_no[]"]');
            if (tcIn && data.tc_no) tcIn.value = data.tc_no;
            const noRem = data.no_payment_reminder == 1;
            if (noRemCb) noRemCb.checked = noRem;
            if (noRemIn) noRemIn.value = noRem ? '1' : '0';
        }

        gContainer.appendChild(card);
        if ((data && data.is_primary == 1) || (!data && idx === 0)) {
            setGPrimaryState(priBtn, true);
        }
        updateGControls();
    }

    addGBtn?.addEventListener('click', () => addGCard(null));
    if (initialGuardians.length > 0) {
        initialGuardians.forEach(g => addGCard(g));
    } else {
        addGCard({ is_primary: 1 });
    }

    // ── AD/SOYAD BÜYÜK HARF ─────────────────────────────────────
    formEl.addEventListener('input', function (e) {
        if (e.target.classList.contains('cap-name')) {
            const pos = e.target.selectionStart;
            e.target.value = e.target.value.toLocaleUpperCase('tr-TR');
            try { e.target.setSelectionRange(pos, pos); } catch (err) {}
        }
    });

    // ── TC İLE KAYIT YENİLEME ───────────────────────────────────
    const tcInput = document.getElementById('nsTcInput');
    const tcWrap  = document.getElementById('nsTcRenewWrap');
    const tcForm  = document.getElementById('nsTcRenewForm');
    let tcTimer = null;
    async function lookupTc() {
        if (!tcInput || !tcWrap || !tcForm) return;
        const tc = tcInput.value.replace(/\D/g, '');
        if (tc.length !== 11) { tcWrap.style.display = 'none'; return; }
        try {
            const r = await fetch(BASE + '/panel/ogrenci/tc-ara?tc=' + encodeURIComponent(tc), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const d = await r.json();
            if (!d.found) { tcWrap.style.display = 'none'; return; }
            const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
            let html = '<strong>' + esc(d.name) + '</strong> sistemde kayıtlı'
                     + (d.last_term ? ' (son kayıt: ' + esc(d.last_term) + (d.last_class ? ' · ' + esc(d.last_class) : '') + ')' : '') + '.';
            if (d.school_grade) html += ' Sınıf: ' + esc(d.school_grade) + (d.next_grade && d.next_grade !== d.school_grade ? ' → ' + esc(d.next_grade) : '') + '.';
            const btn = document.getElementById('nsTcRenewBtn');
            if (d.enrolled_in_term) {
                html += '<br><span style="color:#b45309">Bu öğrenci <strong>' + esc(d.term_name) + '</strong> döneminde zaten kayıtlı.</span>';
                btn.textContent = 'Şube / Dönem Kaydını Güncelle';
            } else {
                html += '<br>Yeni kayıt açmak yerine <strong>' + esc(d.term_name) + '</strong> dönemine kaydını yenileyin.';
                btn.textContent = 'Bu Döneme Kaydı Yenile';
            }
            document.getElementById('nsTcRenewMsg').innerHTML = html;
            tcForm.action = BASE + '/panel/ogrenci/' + d.id + '/kayit-yenile';
            tcWrap.style.display = 'block';
        } catch (err) { tcWrap.style.display = 'none'; }
    }
    tcInput?.addEventListener('input', () => { clearTimeout(tcTimer); tcTimer = setTimeout(lookupTc, 350); });
    tcInput?.addEventListener('blur', lookupTc);

    // ── AJAX FORM GÖNDERİMİ (hata olursa pencere kapanmaz) ──────
    function clearErrors() {
        const gen = document.getElementById('nsGeneralError');
        if (gen) gen.style.display = 'none';
        formEl.querySelectorAll('.form-error[data-err-for]').forEach(el => { el.textContent = ''; });
        formEl.querySelectorAll('.form-control.is-error').forEach(el => el.classList.remove('is-error'));
    }

    function showErrors(errors) {
        let firstEl = null;
        Object.keys(errors || {}).forEach(key => {
            if (key === 'general') {
                const gen = document.getElementById('nsGeneralError');
                const txt = document.getElementById('nsGeneralErrorText');
                if (gen && txt) { txt.textContent = errors[key]; gen.style.display = 'flex'; }
                if (!firstEl) firstEl = gen;
                return;
            }
            const errBox = formEl.querySelector('.form-error[data-err-for="' + key + '"]');
            const input  = formEl.querySelector('[name="' + key + '"]');
            if (errBox) errBox.textContent = errors[key];
            if (input)  input.classList.add('is-error');
            if (moreEl && moreEl.contains(input || errBox)) moreEl.open = true;
            if (!firstEl && (input || errBox)) firstEl = input || errBox;
        });
        if (firstEl && typeof firstEl.scrollIntoView === 'function') {
            // Bölüm yeni açıldıysa pencere boyu değişir; kaydırma ondan sonra yapılır
            setTimeout(() => firstEl.scrollIntoView({ behavior: 'smooth', block: 'center' }), moreEl ? 60 : 0);
        }
    }

    // Hatalı gönderimden sonra yeni çift gönderim jetonu (aynı jeton ikinci kez 409 alır)
    function renewSubmitId() {
        const inp = formEl.querySelector('input[name="_submit_id"]');
        if (!inp) return;
        const a = new Uint8Array(16);
        (window.crypto || window.msCrypto).getRandomValues(a);
        inp.value = Array.from(a, b => b.toString(16).padStart(2, '0')).join('');
    }

    formEl.addEventListener('submit', async function (e) {
        e.preventDefault();
        // Ek düğme (ör. «Resmi Kayıt Aç»): formaction adresine gider, data-onay varsa önce sorar
        const sub = e.submitter || null;
        if (sub && sub.dataset.onay && !window.confirm(sub.dataset.onay)) return;
        const url = sub && sub.hasAttribute('formaction') ? sub.getAttribute('formaction') : formEl.getAttribute('action');
        const defBtn = document.getElementById('nsSubmitBtn');
        const btn = sub && (sub.hasAttribute('formaction') || !defBtn) ? sub : defBtn;
        const buttons = Array.from(formEl.querySelectorAll('button[type="submit"]')).filter(b => b.form === formEl);
        if (btn && btn.disabled) return;
        clearErrors();
        const origHtml = btn ? btn.innerHTML : '';
        const fd = new FormData(formEl);
        buttons.forEach(b => { b.disabled = true; });
        if (btn) btn.innerHTML = '<span class="spinner"></span> Kaydediliyor...';

        let leaving = false;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd,
                credentials: 'same-origin',
            });
            const data = await res.json();
            if (data.success) {
                leaving = true;
                window.location.href = data.redirect || (BASE + '/panel/ogrenciler');
                return;
            }
            renewSubmitId();
            showErrors(data.errors || { general: data.error || 'Kayıt sırasında hata oluştu.' });
        } catch (err) {
            renewSubmitId();
            showErrors({ general: 'Sunucuya bağlanılamadı. Lütfen tekrar deneyin.' });
        } finally {
            // Yönlendirme başladıysa düğmeler kapalı kalır (ikinci tıklama olmasın)
            if (!leaving) {
                buttons.forEach(b => { b.disabled = false; });
                if (btn) btn.innerHTML = origHtml;
            }
        }
    });

    <?php if (!empty($openNewModal)): ?>
    openWindow();
    <?php endif; ?>
})();
</script>
