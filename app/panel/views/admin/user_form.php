<?php /* Admin — Kullanıcı Formu (Yeni / Düzenle) */ ?>
<?php $sa_tab = 'users'; include APP_ROOT . '/app/panel/views/super_admin/_nav.php'; ?>
<div style="height:1.25rem"></div>

<?php $isEdit = !empty($editUser); $isSelf = $isEdit && (int) $editUser['id'] === (int) Auth::id(); ?>

<div class="d-flex align-center" style="gap:.75rem;margin-bottom:1.5rem">
    <a href="<?= $base ?>/panel/super-admin/kullanicilar" class="btn btn-secondary btn-sm">← Geri</a>
    <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= $isEdit ? 'Kullanıcı Düzenle' : 'Yeni Kullanıcı' ?></h1>
</div>

<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="post" action="<?= $isEdit ? $base.'/panel/super-admin/kullanici/'.$editUser['id'] : $base.'/panel/super-admin/kullanici/kaydet' ?>">
            <?= CSRF::field() ?>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Ad <span class="req">*</span></label>
                    <input type="text" name="first_name" class="form-control" required
                           value="<?= htmlspecialchars($editUser['first_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Soyad <span class="req">*</span></label>
                    <input type="text" name="last_name" class="form-control" required
                           value="<?= htmlspecialchars($editUser['last_name'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Kullanıcı Adı <span class="req">*</span></label>
                    <input type="text" name="username" class="form-control" required
                           value="<?= htmlspecialchars($editUser['username'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">E-posta</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= htmlspecialchars($editUser['email'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Şifre <?= $isEdit ? '' : '<span class="req">*</span>' ?></label>
                    <input type="password" name="password" class="form-control"
                           <?= $isEdit ? '' : 'required' ?> autocomplete="new-password"
                           minlength="<?= Auth::PASSWORD_MIN_LENGTH ?>" pattern="<?= htmlspecialchars(Auth::passwordPattern(), ENT_QUOTES) ?>"
                           title="<?= htmlspecialchars(Auth::passwordHint(), ENT_QUOTES) ?>"
                           placeholder="<?= $isEdit ? 'Değiştirmek için doldurun' : 'En az ' . Auth::PASSWORD_MIN_LENGTH . ' karakter, harf ve rakam' ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">TC Kimlik No <small class="text-muted">(girişte kullanılabilir)</small></label>
                    <input type="text" name="tc_no" class="form-control" inputmode="numeric" maxlength="11"
                           pattern="[0-9]{11}" value="<?= htmlspecialchars($editUser['tc_no'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Telefon</label>
                    <input type="tel" name="phone" class="form-control"
                           value="<?= htmlspecialchars($editUser['phone'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Rol <span class="req">*</span></label>
                    <select name="role_id" class="form-control" required <?= $isSelf ? 'disabled' : '' ?>>
                        <?php
                        $db    = Database::getInstance()->getConnection();
                        try {
                            $roles = $db->query("SELECT id, name, label, base_role FROM roles ORDER BY sort_order")->fetchAll();
                        } catch (\Throwable $e) {
                            $roles = $db->query("SELECT id, name, label, NULL AS base_role FROM roles ORDER BY sort_order")->fetchAll();
                        }
                        foreach ($roles as $r):
                        ?>
                        <option value="<?= $r['id'] ?>" data-family="<?= htmlspecialchars(TeacherAccounts::roleFamily((string) $r['name'], $r['base_role'] ?? null)) ?>" <?= ($editUser['role_id'] ?? '') == $r['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($r['label']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Durum</label>
                    <select name="status" class="form-control" <?= $isSelf ? 'disabled' : '' ?>>
                        <option value="active"   <?= ($editUser['status'] ?? 'active') === 'active'    ? 'selected' : '' ?>>Aktif</option>
                        <option value="passive"  <?= ($editUser['status'] ?? '') === 'passive'   ? 'selected' : '' ?>>Pasif</option>
                        <option value="suspended"<?= ($editUser['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Askıya Alındı</option>
                    </select>
                </div>
            </div>

            <?php if (TeacherAccounts::ready($db)):
                $branchCourses = $db->query("SELECT id, name FROM courses ORDER BY name")->fetchAll();
                $selBranches   = array_map('intval', $branchIds ?? []);
            ?>
            <div class="form-group" id="teachBox" style="display:none">
                <label style="display:flex;gap:.5rem;align-items:center;cursor:pointer;margin:0">
                    <input type="checkbox" name="also_teaches" id="alsoTeaches" value="1" <?= $selBranches ? 'checked' : '' ?>>
                    <span class="form-label" style="margin:0">Derse de giriyor</span>
                </label>
                <small class="text-muted">Rolü ve yetkileri değişmez; ders programında öğretmen olarak görünür, ders atanabilir.</small>
            </div>
            <div class="form-group" id="branchBox" style="display:none">
                <input type="hidden" name="branches_present" value="1">
                <label class="form-label">Branşlar <small class="text-muted">(Dersler tanımından; birden fazla seçilebilir)</small></label>
                <?php if (!$branchCourses): ?>
                <p class="text-xs text-muted">Henüz ders tanımı yok. Önce <a href="<?= $base ?>/panel/admin/dersler">Dersler</a> ekranından ekleyin.</p>
                <?php endif; ?>
                <div class="branch-chips">
                    <?php foreach ($branchCourses as $bc): ?>
                    <label class="branch-chip">
                        <input type="checkbox" name="branches[]" value="<?= (int) $bc['id'] ?>" <?= in_array((int) $bc['id'], $selBranches, true) ? 'checked' : '' ?>>
                        <span><?= htmlspecialchars($bc['name']) ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <script>
            (function () {
                var sel = document.querySelector('select[name="role_id"]');
                var box = document.getElementById('branchBox');
                var teach = document.getElementById('teachBox');
                var also = document.getElementById('alsoTeaches');
                if (!sel || !box) return;
                function sync() {
                    var opt = sel.options[sel.selectedIndex];
                    var fam = opt ? opt.getAttribute('data-family') : '';
                    var staff = ['ogretmen', 'ogrenci', 'veli', ''].indexOf(fam) < 0;
                    teach.style.display = staff ? '' : 'none';
                    box.style.display = fam === 'ogretmen' || (staff && also.checked) ? '' : 'none';
                }
                sel.addEventListener('change', sync);
                also.addEventListener('change', sync);
                sync();
            })();
            </script>
            <?php endif; ?>

            <?php if (MobileAccess::ready($db)):
                $mob = MobileAccess::parse($editUser['mobile_access'] ?? null);
            ?>
            <div class="form-group" id="mobileBox" style="display:none">
                <label class="form-label" for="mobileMode">Telefondan kullanım</label>
                <select name="mobile_mode" id="mobileMode" class="form-control">
                    <?php foreach (MobileAccess::MODES as $mKey => $mLabel): ?>
                    <option value="<?= $mKey ?>" <?= $mob['mode'] === $mKey ? 'selected' : '' ?>><?= htmlspecialchars($mLabel) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Tabletler de telefon sayılır. Bilgisayardan kullanım değişmez.</small>
                <div id="mobileClosed" style="display:none;margin-top:.75rem">
                    <div class="form-label">Telefonda kapalı olacak bölümler</div>
                    <div class="branch-chips">
                        <?php foreach (MobileAccess::SECTIONS as $sKey => $sDef): ?>
                        <label class="branch-chip" data-portals="<?= htmlspecialchars(implode(' ', $sDef[3])) ?>">
                            <input type="checkbox" name="mobile_closed[]" value="<?= $sKey ?>" <?= in_array($sKey, $mob['sections'], true) ? 'checked' : '' ?>>
                            <span><?= htmlspecialchars($sDef[0]) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <script>
            (function () {
                var sel = document.querySelector('select[name="role_id"]');
                var box = document.getElementById('mobileBox');
                var mode = document.getElementById('mobileMode');
                var closed = document.getElementById('mobileClosed');
                function sync() {
                    var opt = sel.options[sel.selectedIndex];
                    var fam = opt ? opt.getAttribute('data-family') : '';
                    box.style.display = fam === 'admin' ? 'none' : '';
                    closed.style.display = mode.value === 'kisitli' ? '' : 'none';
                    closed.querySelectorAll('.branch-chip').forEach(function (chip) {
                        var portal = fam === 'ogrenci' || fam === 'veli';
                        chip.style.display = !portal || chip.dataset.portals.split(' ').indexOf(fam) >= 0 ? '' : 'none';
                    });
                }
                sel.addEventListener('change', sync);
                mode.addEventListener('change', sync);
                sync();
            })();
            </script>
            <?php else: ?>
            <p class="text-xs text-muted">Telefondan kullanımı kısıtlamak için önce <a href="<?= $base ?>/panel/super-admin/migrasyon">Migrasyon Merkezi</a>'nde «Telefondan Kullanım Ayarı» kartını çalıştırın.</p>
            <?php endif; ?>

            <?php if ($isSelf): ?>
            <p class="text-xs text-muted">Kendi rolünüzü ve durumunuzu değiştiremezsiniz (Süper Admin kilidi).</p>
            <?php endif; ?>
            <label style="display:flex;gap:.5rem;align-items:center;font-size:.875rem;margin:.25rem 0 .75rem">
                <input type="checkbox" name="must_change_password" value="1"
                       <?= !empty($editUser['must_change_password']) ? 'checked' : '' ?>>
                İlk girişte şifreyi değiştirmeye zorla
            </label>

            <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:.5rem">
                <a href="<?= $base ?>/panel/super-admin/kullanicilar" class="btn btn-secondary">İptal</a>
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Güncelle' : 'Kaydet' ?></button>
            </div>
        </form>
    </div>
</div>
