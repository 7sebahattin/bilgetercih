<?php /* Admin — Kullanıcı Formu (Yeni / Düzenle) */ ?>

<?php $isEdit = !empty($editUser); ?>

<div class="d-flex align-center" style="gap:.75rem;margin-bottom:1.5rem">
    <a href="<?= $base ?>/panel/admin/kullanicilar" class="btn btn-secondary btn-sm">← Geri</a>
    <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= $isEdit ? 'Kullanıcı Düzenle' : 'Yeni Kullanıcı' ?></h1>
</div>

<div class="card" style="max-width:640px">
    <div class="card-body">
        <form method="post" action="<?= $isEdit ? $base.'/panel/admin/kullanici/'.$editUser['id'] : $base.'/panel/admin/kullanici/kaydet' ?>">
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
                           placeholder="<?= $isEdit ? 'Değiştirmek için doldurun' : '' ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Telefon</label>
                    <input type="tel" name="phone" class="form-control"
                           value="<?= htmlspecialchars($editUser['phone'] ?? '') ?>">
                </div>
            </div>

            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Rol <span class="req">*</span></label>
                    <select name="role_id" class="form-control" required>
                        <?php
                        $db    = Database::getInstance()->getConnection();
                        $roles = $db->query("SELECT id, label FROM roles ORDER BY sort_order")->fetchAll();
                        foreach ($roles as $r):
                        ?>
                        <option value="<?= $r['id'] ?>" <?= ($editUser['role_id'] ?? '') == $r['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($r['label']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Durum</label>
                    <select name="status" class="form-control">
                        <option value="active"   <?= ($editUser['status'] ?? 'active') === 'active'    ? 'selected' : '' ?>>Aktif</option>
                        <option value="passive"  <?= ($editUser['status'] ?? '') === 'passive'   ? 'selected' : '' ?>>Pasif</option>
                        <option value="suspended"<?= ($editUser['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Askıya Alındı</option>
                    </select>
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:.5rem">
                <a href="<?= $base ?>/panel/admin/kullanicilar" class="btn btn-secondary">İptal</a>
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Güncelle' : 'Kaydet' ?></button>
            </div>
        </form>
    </div>
</div>
