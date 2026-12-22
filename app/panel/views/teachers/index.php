<?php
/**
 * Öğretmenler + toplu öğretmen ekleme (v23, Aşama 3)
 *
 * @var bool   $ready            teacher_bulk migrasyonu çalıştı mı
 * @var array  $courses          Branş listesi (aktif dersler)
 * @var array  $teachers         Öğretmen kullanıcıları
 * @var array  $branches         [uid => [courseId => ad]]
 * @var string $search
 * @var bool   $passive          Pasif öğretmenler listeleniyor mu (v32)
 * @var int    $passiveCount
 * @var ?array $checked          validateRows() sonucu (önizleme / Excel / kayıttan kalan)
 * @var ?string $source          excel | check | left
 * @var array  $created          Az önce eklenen öğretmenler
 * @var array  $createdBranches
 * @var bool   $isAdmin
 */
$h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$courseMap = [];
foreach ($courses as $c) {
    $courseMap[(int) $c['id']] = (string) $c['name'];
}

// Ekrandaki tabloya gelecek satırlar: kontrol edilen satırlar ya da 3 boş satır
$formRows = [];
if ($checked) {
    foreach ($checked['rows'] as $r) {
        $formRows[] = [
            'name'     => (string) ($r['name'] ?? ''),
            'phone'    => (string) ($r['phone'] ?? ''),
            'ids'      => array_map('intval', $r['branch_ids'] ?? []),
            'errors'   => $r['errors'] ?? [],
        ];
    }
}
while (count($formRows) < 3) {
    $formRows[] = ['name' => '', 'phone' => '', 'ids' => [], 'errors' => []];
}

$branchPicker = static function (string $field, array $selected) use ($courseMap, $h): string {
    $labels = [];
    foreach ($selected as $id) {
        if (isset($courseMap[$id])) {
            $labels[] = $courseMap[$id];
        }
    }
    $out  = '<details class="branch-pick">';
    $out .= '<summary class="form-control" data-empty="Branş seçin">' . ($labels ? $h(implode(', ', $labels)) : 'Branş seçin') . '</summary>';
    $out .= '<div class="branch-pick-list">';
    foreach ($courseMap as $id => $name) {
        $out .= '<label class="branch-chip"><input type="checkbox" name="' . $h($field) . '[]" value="' . (int) $id . '"'
              . (in_array($id, $selected, true) ? ' checked' : '') . '> ' . $h($name) . '</label>';
    }
    $out .= '</div></details>';
    return $out;
};

$sourceText = [
    'excel' => 'Excel dosyası okundu. Satırları kontrol edin; hatalı olanları düzeltip «Kaydet»e basın. Henüz hiçbir öğretmen eklenmedi.',
    'check' => 'Tablo kontrol edildi. Hatalı satırları düzeltip «Kaydet»e basın.',
    'left'  => 'Aşağıdaki satırlar hatalı olduğu için eklenmedi. Düzeltip yeniden kaydedebilirsiniz.',
];
?>

<div class="d-flex align-center justify-between mb-4" style="flex-wrap:wrap;gap:.75rem">
    <div>
        <h1 style="font-size:1.375rem;font-weight:700;margin:0">Öğretmenler</h1>
        <div class="text-sm text-muted">
            <?php if ($passive): ?>
            <?= count($teachers) ?> pasif öğretmen · <a href="<?= $base ?>/panel/ogretmenler">Aktif öğretmenlere dön</a>
            <?php else: ?>
            <?= count($teachers) ?> aktif öğretmen<?php if ($passiveCount > 0): ?> · <a href="<?= $base ?>/panel/ogretmenler?durum=pasif">Pasifler (<?= (int) $passiveCount ?>)</a><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php if (!empty($canCreate)): ?>
    <a href="#toplu" class="btn btn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Toplu öğretmen ekle
    </a>
    <?php endif; ?>
</div>

<?php if (!$ready): ?>
<div class="alert alert-warning mb-4">
    Toplu ekleme ve branşlar için önce Süper Admin → Migrasyon Merkezi'nden
    <strong>«Toplu Öğretmen &amp; Şifre Paylaş»</strong> kartının çalıştırılması gerekiyor.
    <?php if ($isAdmin): ?>
    <a href="<?= $base ?>/panel/super-admin/migrasyon">Migrasyon Merkezi'ni aç</a>
    <?php endif; ?>
</div>
<?php elseif (!$courses): ?>
<div class="alert alert-warning mb-4">
    Branşlar Dersler tanımından seçilir ve henüz ders tanımlanmamış.
    <?php if ($isAdmin): ?>
    <a href="<?= $base ?>/panel/admin/dersler">Dersler'e branş ekleyin</a>.
    <?php else: ?>
    Süper Admin'den Dersler'e branşları eklemesini isteyin.
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($created): ?>
<!-- AZ ÖNCE EKLENENLER -->
<div class="card mb-4" id="eklenenler">
    <div class="card-header">
        <h3 class="card-title">Az önce eklenen öğretmenler (<?= count($created) ?>)</h3>
    </div>
    <div class="card-body" style="padding-bottom:0">
        <p class="text-sm text-muted" style="margin:0 0 .75rem">
            Kullanıcı adı telefon numarasıdır. Giriş şifresini «Şifre paylaş» ile oluşturup WhatsApp'tan iletin;
            öğretmen ilk girişte kendi şifresini belirler.
        </p>
    </div>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Ad Soyad</th><th>Kullanıcı adı</th><th>Branşlar</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($created as $u): $name = trim($u['first_name'] . ' ' . $u['last_name']); ?>
                <tr>
                    <td data-label="Ad Soyad" style="font-weight:600"><?= $h($name) ?></td>
                    <td data-label="Kullanıcı adı" class="text-sm"><?= $h(TeacherAccounts::displayPhone((string) $u['username'])) ?></td>
                    <td data-label="Branşlar" class="text-sm"><?= $h(implode(', ', $createdBranches[(int) $u['id']] ?? [])) ?></td>
                    <td class="td-actions" data-label="İşlem">
                        <?php if (!empty($canSharePass)): ?>
                        <button type="button" class="btn btn-success btn-xs" data-share-user="<?= (int) $u['id'] ?>" data-share-name="<?= $h($name) ?>">Şifre paylaş</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ÖĞRETMEN LİSTESİ -->
<div class="card mb-4">
    <form data-anlik-filtre method="GET" action="<?= $base ?>/panel/ogretmenler" class="card-body d-flex" style="gap:.5rem;flex-wrap:wrap;align-items:flex-end">
        <?php if ($passive): ?><input type="hidden" name="durum" value="pasif"><?php endif; ?>
        <div style="flex:1;min-width:200px">
            <label class="form-label" for="tSearch">Ad, telefon veya kullanıcı adı</label>
            <input type="text" id="tSearch" name="ara" value="<?= $h($search) ?>" class="form-control" placeholder="Öğretmen ara...">
        </div>
    </form>
    <?php if (!$teachers): ?>
    <div class="empty-state">
        <h3><?= $search !== '' ? 'Aramaya uyan öğretmen yok' : ($passive ? 'Pasif öğretmen yok' : 'Henüz öğretmen yok') ?></h3>
        <p>Aşağıdaki toplu ekleme bölümünden Excel ile ya da tabloya yazarak öğretmen ekleyebilirsiniz.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead><tr><th>Ad Soyad</th><th>Kullanıcı adı</th><th>Telefon</th><th>Branşlar</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($teachers as $t):
                $tid = (int) $t['id'];
                $name = trim($t['first_name'] . ' ' . $t['last_name']);
                $tb = $branches[$tid] ?? [];
                $isT = !empty($t['is_teacher']); // değilse: derse giren kurucu/idari personel, hesabı Kullanıcılar ekranından yönetilir
            ?>
                <tr>
                    <td data-label="Ad Soyad" style="font-weight:600"><?= $h($name) ?><?php if (!$isT): ?> <span class="badge badge-blue no-dot"><?= $h($t['role_label'] ?? '') ?></span><?php endif; ?></td>
                    <td data-label="Kullanıcı adı" class="text-sm text-muted"><?= $h($t['username']) ?></td>
                    <td data-label="Telefon" class="text-sm nowrap"><?= $t['phone'] ? $h(TeacherAccounts::normalizePhone((string) $t['phone']) !== null ? TeacherAccounts::displayPhone((string) $t['phone']) : $t['phone']) : '—' ?></td>
                    <td data-label="Branşlar" class="text-sm"><?= $tb ? $h(implode(', ', $tb)) : '<span class="text-muted">—</span>' ?></td>
                    <td data-label="Durum" class="text-sm">
                        <?php if (($t['status'] ?? 'active') !== 'active'): ?>
                        <span class="badge badge-gray">Pasif</span>
                        <?php elseif (!empty($t['must_change_password'])): ?>
                        <span class="badge badge-amber">İlk giriş bekliyor</span>
                        <?php elseif (!empty($t['last_login_at'])): ?>
                        <span class="text-muted">Son giriş <?= $h(date('d.m.Y', strtotime((string) $t['last_login_at']))) ?></span>
                        <?php else: ?>
                        <span class="text-muted">Giriş yok</span>
                        <?php endif; ?>
                    </td>
                    <td class="td-actions" data-label="İşlem">
                        <div class="d-flex align-center" style="gap:.3rem;flex-wrap:wrap">
                            <?php if (!$isT && $isAdmin): ?>
                            <a href="<?= $base ?>/panel/super-admin/kullanici/<?= $tid ?>" class="btn btn-secondary btn-xs">Düzenle</a>
                            <?php endif; ?>
                            <?php if ($isT && !empty($canUpdate) && $tid !== (int) Auth::id()):
                                $tPhone = TeacherAccounts::normalizePhone((string) ($t['phone'] ?? ''));
                                $uPhone = TeacherAccounts::normalizePhone((string) $t['username']);
                                $edit = [
                                    'id'        => $tid,
                                    'name'      => $name,
                                    'phone'     => $tPhone !== null ? TeacherAccounts::displayPhone($tPhone) : (string) ($t['phone'] ?? ''),
                                    'username'  => (string) $t['username'],
                                    'phoneUser' => $uPhone !== null,
                                    'status'    => ($t['status'] ?? 'active') === 'active' ? 'active' : 'passive',
                                    'branches'  => array_map('intval', array_keys($tb)),
                                ];
                            ?>
                            <button type="button" class="btn btn-secondary btn-xs" data-teacher-edit="<?= $h(json_encode($edit, JSON_UNESCAPED_UNICODE)) ?>">Düzenle</button>
                            <?php endif; ?>
                            <?php if (($isT || $isAdmin) && !empty($canSharePass) && $tid !== (int) Auth::id() && ($t['status'] ?? 'active') === 'active'): ?>
                            <button type="button" class="btn btn-success btn-xs" data-share-user="<?= $tid ?>" data-share-name="<?= $h($name) ?>">Şifre paylaş</button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($canCreate)): ?>
<!-- TOPLU EKLEME -->
<div class="card mb-4" id="toplu">
    <div class="card-header">
        <h3 class="card-title">Toplu öğretmen ekle</h3>
    </div>
    <div class="card-body">
        <p class="text-sm text-muted" style="margin:0 0 1rem">
            Her öğretmen için ad soyad, cep telefonu ve branş yeterli. Kullanıcı adı telefon numarası olur;
            giriş şifresini ekledikten sonra «Şifre paylaş» ile WhatsApp'tan iletirsiniz. Branşlar Dersler tanımından seçilir,
            bir öğretmenin birden fazla branşı olabilir.
        </p>

        <?php if ($ready && $courses): ?>
        <!-- Excel -->
        <div class="bulk-box mb-4">
            <div class="bulk-box-title">1. Excel ile</div>
            <p class="text-sm text-muted" style="margin:.25rem 0 .75rem">
                Şablonu indirin, doldurun ve yükleyin. Dosya önce kontrol edilir; «Kaydet»e basmadan kimse eklenmez.
                En fazla <?= TeacherAccounts::MAX_ROWS ?> satır.
            </p>
            <div class="d-flex" style="gap:.5rem;flex-wrap:wrap;align-items:center">
                <a href="<?= $base ?>/panel/ogretmenler/sablon" class="btn btn-secondary btn-sm">Şablonu indir (.xlsx)</a>
                <form method="POST" action="<?= $base ?>/panel/ogretmenler/excel" enctype="multipart/form-data" class="d-flex" style="gap:.5rem;flex-wrap:wrap;align-items:center">
                    <?= CSRF::field() ?>
                    <input type="file" name="excel" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="form-control" required style="max-width:280px">
                    <button type="submit" class="btn btn-primary btn-sm">Yükle ve kontrol et</button>
                </form>
            </div>
        </div>

        <!-- Ekranda tablo -->
        <div class="bulk-box">
            <div class="bulk-box-title">2. Tabloya yazarak</div>

            <?php if ($checked): ?>
            <div class="alert <?= $checked['invalid'] ? 'alert-warning' : 'alert-success' ?> mt-2 mb-2">
                <?= $h($sourceText[$source] ?? $sourceText['check']) ?>
                <br><strong><?= (int) $checked['valid'] ?></strong> satır hazır<?php if ($checked['invalid']): ?>,
                <strong><?= (int) $checked['invalid'] ?></strong> satırda düzeltme gerekiyor<?php endif; ?>.
            </div>
            <?php endif; ?>

            <form method="POST" action="<?= $base ?>/panel/ogretmenler/kaydet" id="bulkForm">
                <?= CSRF::field() ?>
                <div class="table-wrap">
                    <table class="table bulk-table">
                        <thead><tr><th style="width:2rem">#</th><th>Ad Soyad</th><th>Telefon</th><th>Branş</th><th style="width:2.5rem"></th></tr></thead>
                        <tbody id="bulkRows" data-next="<?= count($formRows) ?>">
                        <?php foreach ($formRows as $i => $r): ?>
                            <tr class="<?= $r['errors'] ? 'bulk-row-error' : '' ?>">
                                <td class="text-muted text-sm" data-row-no><?= $i + 1 ?></td>
                                <td><input type="text" name="name[<?= $i ?>]" value="<?= $h($r['name']) ?>" class="form-control" placeholder="Ad Soyad" maxlength="100" autocomplete="off"></td>
                                <td><input type="tel" name="phone[<?= $i ?>]" value="<?= $h($r['phone']) ?>" class="form-control" placeholder="5XX XXX XX XX" maxlength="20" inputmode="tel" autocomplete="off"></td>
                                <td>
                                    <?= $branchPicker('branches[' . $i . ']', $r['ids']) ?>
                                    <?php if ($r['errors']): ?>
                                    <ul class="bulk-errors"><?php foreach ($r['errors'] as $e): ?><li><?= $h($e) ?></li><?php endforeach; ?></ul>
                                    <?php endif; ?>
                                </td>
                                <td><button type="button" class="btn btn-icon btn-xs btn-secondary" data-row-remove title="Satırı sil" aria-label="Satırı sil">×</button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <template id="bulkRowTpl">
                    <tr>
                        <td class="text-muted text-sm" data-row-no></td>
                        <td><input type="text" name="name[__i__]" class="form-control" placeholder="Ad Soyad" maxlength="100" autocomplete="off"></td>
                        <td><input type="tel" name="phone[__i__]" class="form-control" placeholder="5XX XXX XX XX" maxlength="20" inputmode="tel" autocomplete="off"></td>
                        <td><?= $branchPicker('branches[__i__]', []) ?></td>
                        <td><button type="button" class="btn btn-icon btn-xs btn-secondary" data-row-remove title="Satırı sil" aria-label="Satırı sil">×</button></td>
                    </tr>
                </template>
                <div class="d-flex justify-between mt-3" style="gap:.5rem;flex-wrap:wrap">
                    <button type="button" class="btn btn-secondary btn-sm" data-row-add>+ Satır ekle</button>
                    <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                        <button type="submit" class="btn btn-secondary btn-sm" formaction="<?= $base ?>/panel/ogretmenler/onizle">Kontrol et</button>
                        <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
                    </div>
                </div>
                <p class="text-xs text-muted mt-2" style="margin-bottom:0">«Kaydet» hatasız satırları ekler; hatalı satırlar nedenleriyle bu tabloda kalır.</p>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ÖĞRETMEN DÜZENLE (v32) -->
<div id="teacherEditModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px">
        <div class="modal-header">
            <h3 class="modal-title">Öğretmeni düzenle</h3>
            <button type="button" class="modal-close" data-modal-close="teacherEditModal" aria-label="Kapat">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" action="" data-teacher-form data-action-base="<?= $h($base . '/panel/ogretmenler/') ?>">
            <?= CSRF::field() ?>
            <div class="modal-body">
                <div class="form-group mb-3">
                    <label class="form-label" for="teName">Ad Soyad <span class="req">*</span></label>
                    <input type="text" id="teName" name="name" class="form-control" maxlength="100" required autocomplete="off">
                </div>
                <div class="form-group mb-2">
                    <label class="form-label" for="tePhone">Cep telefonu</label>
                    <input type="tel" id="tePhone" name="phone" class="form-control" maxlength="20" inputmode="tel" placeholder="5XX XXX XX XX" autocomplete="off">
                </div>
                <div class="form-group mb-3">
                    <label class="d-flex align-center" style="gap:.4rem;cursor:pointer;font-size:.875rem">
                        <input type="checkbox" name="phone_username" value="1" id="tePhoneUser">
                        Kullanıcı adı telefon numarası olsun
                    </label>
                    <div class="text-xs text-muted mt-1">Şu anki kullanıcı adı: <strong data-te-username></strong></div>
                </div>
                <?php if ($ready && $courses): ?>
                <div class="form-group mb-3">
                    <label class="form-label">Branşlar <span class="req">*</span></label>
                    <div class="branch-chips">
                        <?php foreach ($courseMap as $id => $cname): ?>
                        <label class="branch-chip"><input type="checkbox" name="branches[]" value="<?= (int) $id ?>"> <?= $h($cname) ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label class="form-label" for="teStatus">Durum</label>
                    <select id="teStatus" name="status" class="form-control">
                        <option value="active">Aktif</option>
                        <option value="passive">Pasif (giriş yapamaz)</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="teacherEditModal">İptal</button>
                <button type="submit" class="btn btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>

<?php include APP_ROOT . '/app/panel/views/admin/_password_share.php'; ?>
<script src="<?= $base ?>/assets/panel/js/teachers.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/teachers.js') ?>" defer></script>
