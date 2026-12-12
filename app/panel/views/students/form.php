<?php /* Öğrenci Kayıt / Düzenleme Formu */ ?>
<?php
$isEdit    = !empty($student);
$action    = $isEdit ? $base.'/panel/ogrenci/' . $student['id'] . '/guncelle' : $base.'/panel/ogrenci/kaydet';
$o         = $old ?: ($isEdit ? array_merge((array)$student, (array)$profile) : []);
$val       = fn($key, $def = '') => htmlspecialchars($o[$key] ?? $def);
$err       = fn($key) => isset($errors[$key]) ? '<div class="form-error">' . htmlspecialchars($errors[$key]) . '</div>' : '';
$req       = '<span class="req">*</span>';
$enrolled0 = $enrolled[0] ?? 0;

// Dönem: aktif dönem otomatik seç
$selTermId = (int)($o['term_id'] ?? $o['current_term_id'] ?? $termId ?? 0);

// Veli verileri: hata sonrası eski form verisi varsa onu öncelikle kullan
$formGuardians = $guardians ?? [];
if (!empty($old) && isset($old['veli_phone']) && is_array($old['veli_phone'])) {
    $formGuardians = [];
    foreach ($old['veli_phone'] as $gi => $gPhone) {
        $formGuardians[] = [
            'phone'        => $gPhone,
            'first_name'   => $old['veli_first_name'][$gi]   ?? '',
            'last_name'    => $old['veli_last_name'][$gi]    ?? '',
            'relationship' => $old['veli_relationship'][$gi] ?? 'diger',
            'is_primary'   => (int)($old['veli_is_primary'][$gi] ?? ($gi === 0 ? 1 : 0)),
        ];
    }
}
?>

<style>
/* ── Form sayfası renk şeması ─────────────────────────────────── */
#sfp {
    background: #ffffff;
    margin: -1.5rem -1.25rem;
    padding: 1.5rem 1.25rem;
    min-height: 100%;
}
@media (min-width: 1024px) {
    #sfp { margin: -1.75rem -2rem; padding: 1.75rem 2rem; }
}
/* Kartlar: beyazın bir ton koyusu */
#sfp .card {
    background: #f3f4f6;
    border-color: #dde1e7;
}
#sfp .card-header {
    background: #f3f4f6;
    border-bottom-color: #dde1e7;
}
#sfp .card-footer {
    background: #ebedf0;
    border-top-color: #dde1e7;
}
/* Input / select / textarea: beyaz */
#sfp .form-control {
    background: #ffffff;
    border-color: #d1d5db;
}
#sfp .form-control:focus {
    background: #ffffff;
    border-color: var(--primary);
}
#sfp .form-control:disabled {
    background: #ebedf0;
}
/* Veli kartları */
#sfp .guardian-card {
    background: #ffffff;
    border-color: #d1d5db !important;
}
/* Alert renklerini koruyalım */
#sfp .alert { background: revert; }
</style>

<div id="sfp">

<?php if (!empty($errors['general'])): ?>
<div class="alert alert-danger mb-3">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
    <span><?= $errors['general'] ?></span>
</div>
<?php endif; ?>

<form method="POST" action="<?= $action ?>" id="studentForm" enctype="multipart/form-data" novalidate>
    <?= CSRF::field() ?>

    <!-- ─── KİŞİSEL + OKUL (yan yana) ─── -->
    <div class="card-row">

    <!-- ─── KİŞİSEL BİLGİLER ─── -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Kişisel Bilgiler</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Ad <?= $req ?></label>
                    <input type="text" name="first_name" class="form-control cap-name <?= isset($errors['first_name']) ? 'is-error' : '' ?>"
                           value="<?= $val('first_name') ?>" required autocomplete="given-name" style="text-transform:uppercase">
                    <?= $err('first_name') ?>
                </div>
                <div class="form-group">
                    <label class="form-label">Soyad <?= $req ?></label>
                    <input type="text" name="last_name" class="form-control cap-name <?= isset($errors['last_name']) ? 'is-error' : '' ?>"
                           value="<?= $val('last_name') ?>" required autocomplete="family-name" style="text-transform:uppercase">
                    <?= $err('last_name') ?>
                </div>
                <div class="form-group">
                    <label class="form-label">TC Kimlik No <?= $req ?></label>
                    <input type="text" name="tc_no" class="form-control <?= isset($errors['tc_no']) ? 'is-error' : '' ?>"
                           value="<?= $val('tc_no') ?>" maxlength="11" pattern="\d{11}" inputmode="numeric" required>
                    <?= $err('tc_no') ?>
                    <?php if (!$isEdit): ?>
                    <!-- TC ile kayıt yenileme: kayıtlı öğrenci bulunursa kimlik/veli bilgisi yeniden yazılmadan yeni döneme bağlanır -->
                    <div id="tcRenewBox" style="display:none;margin-top:.5rem;padding:.75rem;border:1px solid #bfdbfe;background:#eff6ff;border-radius:8px;font-size:.85rem">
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
                </div>
                <div class="form-group">
                    <label class="form-label">Telefon <?= $req ?></label>
                    <input type="tel" name="phone" class="form-control <?= isset($errors['phone']) ? 'is-error' : '' ?>"
                           value="<?= $val('phone') ?>" required autocomplete="tel">
                    <?= $err('phone') ?>
                </div>
                <div class="form-group">
                    <label class="form-label">E-posta</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= $val('email') ?>" autocomplete="email">
                </div>
                <div class="form-group">
                    <label class="form-label">Doğum Tarihi <?= $req ?></label>
                    <input type="date" name="birth_date" class="form-control <?= isset($errors['birth_date']) ? 'is-error' : '' ?>"
                           value="<?= $val('birth_date') ?>" required>
                    <?= $err('birth_date') ?>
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
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Fotoğraf</label>
                    <?php if (!empty($o['photo_path'])): ?>
                    <div style="margin-bottom:.5rem">
                        <img src="<?= $base ?>/<?= htmlspecialchars($o['photo_path']) ?>" alt="Fotoğraf"
                             style="width:80px;height:80px;object-fit:cover;border-radius:8px;border:2px solid var(--border,#e2e8f0)">
                    </div>
                    <?php endif; ?>
                    <input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                    <small class="text-muted" style="font-size:.75rem">JPG, PNG veya WebP. Maks. 2MB.</small>
                </div>
                <?php if ($isEdit): ?>
                <div class="form-group">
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

    <!-- ─── OKUL BİLGİLERİ ─── -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Okul Bilgileri</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">

                <!-- Kurum No — düzenlenebilir, otomatik üretilir -->
                <?php if ($isEdit): ?>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Kurum No
                        <span class="badge badge-blue no-dot" style="font-size:.65rem;margin-left:.35rem">Benzersiz</span>
                    </label>
                    <input type="text" name="student_number" class="form-control <?= isset($errors['student_number']) ? 'is-error' : '' ?>"
                           value="<?= $val('student_number') ?>"
                           placeholder="Otomatik atanmış (değiştirebilirsiniz)">
                    <?= $err('student_number') ?>
                    <small class="text-muted" style="font-size:.75rem">Boş bırakılırsa değişmez.</small>
                </div>
                <?php endif; ?>

                <!-- Dönem: aktif dönem otomatik seçili -->
                <div class="form-group">
                    <label class="form-label">Dönem</label>
                    <select name="term_id" class="form-control">
                        <option value="0">— Otomatik Belirle —</option>
                        <?php foreach ($terms ?? [] as $term): ?>
                        <option value="<?= $term['id'] ?>"
                            <?= $selTermId === (int)$term['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($term['name']) ?><?= $term['is_active'] ? ' ✓' : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" style="font-size:.75rem">Boş bırakılırsa tarihe göre otomatik atanır.</small>
                </div>

                <!-- Okul Sınıfı ve Şube (yan yana) -->
                <div class="form-group">
                    <label class="form-label">Okul Sınıfı</label>
                    <select name="school_grade" class="form-control">
                        <option value="">— Seçiniz —</option>
                        <?php
                        $grades = ['5. Sınıf','6. Sınıf','7. Sınıf','8. Sınıf',
                                   '9. Sınıf','10. Sınıf','11. Sınıf','12. Sınıf','Mezun'];
                        foreach ($grades as $g):
                        ?>
                        <option value="<?= $g ?>" <?= ($o['school_grade'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Şube</label>
                    <select name="class_id" class="form-control">
                        <option value="0">— Atanmamış —</option>
                        <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= (int)($o['class_id'] ?? $enrolled0) === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Okul Adı -->
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Okul Adı</label>
                    <input type="text" name="school_name" class="form-control" value="<?= $val('school_name') ?>">
                </div>

            </div>
        </div>
    </div>
    </div><!-- /kisisel+okul card-row -->

    <!-- ─── ADRES + VELİ (yan yana) ─── -->
    <div class="card-row">

    <!-- ─── ADRES ─── -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Adres &amp; Sağlık</h2></div>
        <div class="card-body">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">İl</label>
                    <input type="text" name="city" class="form-control" value="<?= $val('city') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">İlçe</label>
                    <input type="text" name="district" class="form-control" value="<?= $val('district') ?>">
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Açık Adres</label>
                    <textarea name="address" class="form-control" rows="2"><?= $val('address') ?></textarea>
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Sağlık Notları</label>
                    <textarea name="health_notes" class="form-control" rows="2"
                              placeholder="Alerji, kronik hastalık vb."><?= $val('health_notes') ?></textarea>
                </div>
                <div class="form-group" style="grid-column:1/-1">
                    <label class="form-label">Not</label>
                    <textarea name="notes" class="form-control" rows="3"
                              placeholder="Öğrenciye ait genel notlar..."><?= $val('notes') ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <!-- ─── VELİ BİLGİLERİ ─── -->
    <div class="card">
        <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
            <h2 class="card-title" style="margin:0">Veli / Vasi Bilgileri</h2>
            <button type="button" class="btn btn-sm btn-secondary" id="addGuardianBtn" onclick="addGuardianCard()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                </svg>
                Veli Ekle
            </button>
        </div>
        <div class="card-body" style="padding-bottom:.5rem">
            <div id="guardianContainer">
                <!-- Veli kartları JS ile oluşturulur -->
            </div>
            <p class="text-muted" style="font-size:.75rem;margin-top:.5rem;margin-bottom:0">
                En fazla 3 veli. &nbsp;★ Öncelikli veli SMS ve bildirimler için kullanılır.
                Telefon girildiğinde sistemde kayıtlı veli bilgileri otomatik doldurulur.
            </p>
        </div>
    </div>
    </div><!-- /adres+veli card-row -->

    <!-- ─── GİRİŞ BİLGİLERİ (sadece yeni kayıtta göster) ─── -->
    <?php if (!$isEdit): ?>
    <div class="card mb-4">
        <div class="card-header">
            <h2 class="card-title">Giriş Bilgileri</h2>
            <span class="badge badge-blue no-dot">Otomatik</span>
        </div>
        <div class="card-body">
            <div class="alert alert-info" style="margin:0">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <div style="line-height:1.6">
                    <strong>Kullanıcı adı:</strong> TC kimlik numarası<br>
                    <strong>Şifre:</strong> Telefon numarasının <strong>son 4 hanesi</strong><br>
                    <span style="font-size:.8rem;color:var(--text-muted)">Öğrenci ilk girişte şifresini değiştirebilir.</span>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ─── BUTONLAR ─── (v35: solda kırmızı «Kaydı kapat», sağda İptal + yeşil Kaydet) -->
    <?php $finCloseOk = $isEdit && !empty($finClose); ?>
    <div class="sf-actions">
        <div class="sf-actions-left">
            <?php if ($finCloseOk): ?>
            <button type="button" class="btn btn-danger" data-modal-open="finCloseModal">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Kaydı kapat
            </button>
            <?php endif; ?>
        </div>
        <div class="sf-actions-right">
            <a href="<?= $isEdit ? $base.'/panel/ogrenci/' . $student['id'] : $base.'/panel/ogrenciler' ?>"
               class="btn btn-secondary">İptal</a>
            <button type="submit" class="btn btn-success" id="submitBtn">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                <?= $isEdit ? 'Kaydet' : 'Öğrenci Ekle' ?>
            </button>
        </div>
    </div>
</form>

<!-- Veli Kart Şablonu (hidden) -->
<template id="guardianCardTpl">
    <div class="guardian-card" style="border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:1rem;margin-bottom:.75rem;position:relative">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.75rem">
            <span class="guardian-label" style="font-weight:600;font-size:.875rem;color:var(--text-muted)">Veli</span>
            <div style="display:flex;gap:.5rem;align-items:center">
                <button type="button" class="btn btn-xs priority-btn"
                        onclick="setPrimary(this)"
                        title="Öncelikli veli olarak işaretle"
                        style="padding:.2rem .5rem;font-size:.75rem">
                    ☆ Öncelikli
                </button>
                <input type="hidden" name="veli_is_primary[]" class="is-primary-input" value="0">
                <button type="button" class="btn btn-xs btn-danger remove-guardian-btn"
                        onclick="removeGuardianCard(this)"
                        style="padding:.2rem .5rem;font-size:.75rem">
                    ✕ Kaldır
                </button>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.8rem">Yakınlık</label>
                <select name="veli_relationship[]" class="form-control form-control-sm">
                    <option value="anne">Anne</option>
                    <option value="baba">Baba</option>
                    <option value="kardes">Kardeş</option>
                    <option value="1derece">1. Derece Yakın</option>
                    <option value="2derece">2. Derece Yakın</option>
                    <option value="diger">Diğer</option>
                </select>
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.8rem">Telefon</label>
                <div style="display:flex;gap:.35rem">
                    <input type="tel" name="veli_phone[]" class="form-control form-control-sm veli-phone-input"
                           placeholder="05xx xxx xx xx" autocomplete="tel"
                           onblur="lookupGuardian(this)">
                    <button type="button" class="btn btn-sm btn-secondary" style="flex-shrink:0;padding:.35rem .6rem"
                            onclick="lookupGuardian(this.previousElementSibling)" title="Telefona göre ara">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                    </button>
                </div>
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.8rem">Ad</label>
                <input type="text" name="veli_first_name[]" class="form-control form-control-sm cap-name"
                       placeholder="Ad" style="text-transform:uppercase">
            </div>
            <div class="form-group" style="margin:0">
                <label class="form-label" style="font-size:.8rem">Soyad</label>
                <input type="text" name="veli_last_name[]" class="form-control form-control-sm cap-name"
                       placeholder="Soyad" style="text-transform:uppercase">
            </div>
        </div>
    </div>
</template>

</div><!-- /#sfp -->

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
const BASE     = '<?= $base ?>';
const CSRF_TOK = document.querySelector('meta[name="csrf-token"]')?.content || '';

// Mevcut veliler (edit modunda PHP'den gelir)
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
        if (fnIn) fnIn.value = (data.first_name || '').toUpperCase();
        const lnIn = card.querySelector('[name="veli_last_name[]"]');
        if (lnIn) lnIn.value = (data.last_name || '').toUpperCase();
    }

    document.getElementById('guardianContainer').appendChild(card);
    updateAddBtn();
    updateGuardianLabels();
}

function removeGuardianCard(btn) {
    const card = btn.closest('.guardian-card');
    const wasPrimary = card.querySelector('.is-primary-input').value === '1';
    card.remove();
    guardianCount--;
    updateAddBtn();
    updateGuardianLabels();
    // Silinen kart öncelikli ise ilk kalana öncelik ver
    if (wasPrimary) {
        const first = document.querySelector('#guardianContainer .guardian-card');
        if (first) markPrimary(first.querySelector('.priority-btn'));
    }
}

function setPrimary(btn) {
    // Tüm kartlardan önceliği kaldır
    document.querySelectorAll('#guardianContainer .priority-btn').forEach(b => {
        b.innerHTML = '☆ Öncelikli';
        b.style.color = '';
        b.closest('.guardian-card').querySelector('.is-primary-input').value = '0';
    });
    markPrimary(btn);
}

function markPrimary(btn) {
    btn.innerHTML  = '★ Öncelikli';
    btn.style.color = 'var(--warning, #f59e0b)';
    btn.closest('.guardian-card').querySelector('.is-primary-input').value = '1';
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
            if (fnInput && !fnInput.value) fnInput.value = data.first_name.toUpperCase();
            if (lnInput && !lnInput.value) lnInput.value = data.last_name.toUpperCase();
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
