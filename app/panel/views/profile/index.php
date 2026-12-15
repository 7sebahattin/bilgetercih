<?php /* Profil */ ?>

<h1 style="font-size:1.375rem;font-weight:700;margin:0 0 1.5rem">Profilim</h1>

<?php
$photoPath = $profile['photo_path'] ?? null;
$initials  = strtoupper(mb_substr($profile['first_name'] ?? '?', 0, 1) . mb_substr($profile['last_name'] ?? '', 0, 1));
?>
<!-- Profil Fotoğrafı -->
<div class="card mb-4">
    <div class="card-body" style="display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap">
        <div style="position:relative;width:96px;height:96px;flex-shrink:0">
            <div id="profileAvatarWrap" style="width:96px;height:96px;border-radius:50%;overflow:hidden;background:var(--t-blue-bg);display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:700;color:var(--t-blue-fg);cursor:pointer;border:3px solid var(--border)" title="Fotoğrafı değiştir" onclick="document.getElementById('profilePhotoInput').click()">
                <?php if ($photoPath): ?>
                    <img id="profileAvatarImg" src="<?= $base . '/' . htmlspecialchars($photoPath) ?>?v=<?= time() ?>" alt="Profil" style="width:100%;height:100%;object-fit:cover">
                <?php else: ?>
                    <span id="profileAvatarInitials"><?= htmlspecialchars($initials) ?></span>
                <?php endif; ?>
            </div>
            <div style="position:absolute;bottom:0;right:0;background:#2563eb;border-radius:50%;width:28px;height:28px;display:flex;align-items:center;justify-content:center;cursor:pointer;pointer-events:none">
                <svg width="14" height="14" fill="none" stroke="#fff" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 20h9M16.5 3.5a2.121 2.121 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
            </div>
        </div>
        <div>
            <div style="font-weight:600;font-size:1.1rem"><?= htmlspecialchars(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')) ?></div>
            <div style="color:#6b7280;font-size:.875rem;margin:.25rem 0 .75rem"><?= htmlspecialchars($profile['role_name'] ?? '') ?></div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('profilePhotoInput').click()">Fotoğraf Yükle</button>
                <?php if ($photoPath): ?>
                <button type="button" class="btn btn-sm" id="profilePhotoDelBtn" style="background:var(--t-red-bg);color:#dc2626;border:1px solid #fca5a5">Kaldır</button>
                <?php endif; ?>
            </div>
            <div style="font-size:.75rem;color:#9ca3af;margin-top:.5rem">JPG, PNG veya WebP — maks. 2 MB</div>
        </div>
        <input type="file" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp" style="display:none">
        <div id="profilePhotoMsg" style="font-size:.8rem;margin-top:.25rem"></div>
    </div>
</div>

<?php
// Masaüstü PIN (v20/v21): personel için profilde belirleme / değiştirme
$pinStaff = PinLock::isStaffPortal(Auth::portal()) && !Auth::isImpersonating();
$pinReady = $pinStaff && PinLock::schemaReady();
$pinIsSet = $pinReady && !empty($profile['pin_hash']);
?>
<?php if ($pinStaff): ?>
<div class="card mb-4" id="pin">
    <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
        <h3 class="card-title"><?= $pinIsSet ? 'PIN Değiştir' : 'PIN Belirle' ?></h3>
        <?php if ($pinReady): ?>
            <span class="badge <?= $pinIsSet ? 'badge-green' : 'badge-amber' ?>"><?= $pinIsSet ? 'PIN belirlendi' : 'PIN belirlenmedi' ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <p class="text-sm text-muted mb-3">
            Bilgisayarda panel <?= (int) (PinLock::clientIdleSeconds() / 60) ?> dakika boşta kalınca kilitlenir; kilidi ve finans ekranlarını bu PIN ile açarsınız.
            Telefon ve tablette PIN sorulmaz.
            <?php if ($pinIsSet && !empty($profile['pin_set_at'])): ?>
                Son değişiklik: <?= date('d.m.Y H:i', strtotime($profile['pin_set_at'])) ?>.
            <?php endif; ?>
        </p>
        <?php if (!$pinReady): ?>
            <div class="alert alert-info" style="margin:0">
                PIN özelliği henüz açılmadı. Süper Admin → Migrasyon Merkezi'nde
                «Giriş Bot Koruması &amp; Masaüstü PIN Kilidi» kartı çalıştırılınca burada PIN belirleyebilirsiniz.
                <?php if (Auth::role() === 'admin'): ?>
                    <a href="<?= $base ?>/panel/super-admin/migrasyon" style="font-weight:600">Migrasyon Merkezi'ni aç</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <form method="POST" action="<?= $base ?>/panel/profil/pin" autocomplete="off" data-buyuk-harf="hayir">
            <?= CSRF::field() ?>
            <div class="form-row cols-3">
                <div class="form-group mb-3">
                    <label class="form-label"><?= $pinIsSet ? 'Mevcut PIN veya şifre' : 'Şifreniz' ?> <span class="req">*</span></label>
                    <input type="text" name="current_secret" class="form-control pin-masked" required autocomplete="off"
                           autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Yeni PIN (4-6 rakam) <span class="req">*</span></label>
                    <input type="text" name="pin" class="form-control pin-masked" required inputmode="numeric"
                           pattern="[0-9]{4,6}" minlength="4" maxlength="6" autocomplete="off"
                           autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Yeni PIN (Tekrar) <span class="req">*</span></label>
                    <input type="text" name="pin_confirm" class="form-control pin-masked" required inputmode="numeric"
                           pattern="[0-9]{4,6}" minlength="4" maxlength="6" autocomplete="off"
                           autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other">
                </div>
            </div>
            <div class="d-flex justify-end" style="gap:.75rem;align-items:center">
                <span class="text-xs text-muted">1111 veya 1234 gibi kolay PIN'ler kabul edilmez.</span>
                <button type="submit" class="btn btn-primary"><?= $pinIsSet ? "PIN'i Değiştir" : "PIN'i Kaydet" ?></button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem" class="profile-grid">

    <!-- Kişisel Bilgiler -->
    <div class="card">
        <div class="card-header"><h3 class="card-title">Kişisel Bilgiler</h3></div>
        <div class="card-body">
            <form method="POST" action="<?= $base ?>/panel/profil/guncelle">
                <?= CSRF::field() ?>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Ad <span class="req">*</span></label>
                        <input type="text" name="first_name" class="form-control" required
                               value="<?= htmlspecialchars($profile['first_name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Soyad <span class="req">*</span></label>
                        <input type="text" name="last_name" class="form-control" required
                               value="<?= htmlspecialchars($profile['last_name'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">E-posta</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= htmlspecialchars($profile['email'] ?? '') ?>">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Telefon</label>
                    <input type="tel" name="phone" class="form-control"
                           value="<?= htmlspecialchars($profile['phone'] ?? '') ?>">
                </div>
                <div class="form-group mb-4">
                    <label class="form-label">Rol</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($profile['role_name'] ?? '') ?>" readonly
                           style="background:var(--surface-2,#f8fafc);cursor:not-allowed">
                </div>
                <div class="d-flex justify-end">
                    <button type="submit" class="btn btn-primary">Güncelle</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Şifre Değiştir -->
    <div class="card">
        <div class="card-header"><h3 class="card-title">Şifre Değiştir</h3></div>
        <div class="card-body">
            <form method="POST" action="<?= $base ?>/panel/profil/sifre" id="pwForm">
                <?= CSRF::field() ?>
                <div class="form-group mb-3">
                    <label class="form-label">Mevcut Şifre <span class="req">*</span></label>
                    <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Yeni Şifre <span class="req">*</span></label>
                    <input type="password" name="new_password" class="form-control" required
                           minlength="<?= Auth::PASSWORD_MIN_LENGTH ?>" pattern="<?= htmlspecialchars(Auth::passwordPattern(), ENT_QUOTES) ?>"
                           title="<?= htmlspecialchars(Auth::passwordHint(), ENT_QUOTES) ?>" autocomplete="new-password" id="newPw">
                    <div class="text-xs text-muted mt-1"><?= htmlspecialchars(Auth::passwordHint()) ?></div>
                </div>
                <div class="form-group mb-4">
                    <label class="form-label">Yeni Şifre (Tekrar) <span class="req">*</span></label>
                    <input type="password" name="confirm_password" class="form-control" required
                           minlength="<?= Auth::PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" id="confirmPw">
                    <div class="text-xs" id="pwMatch" style="margin-top:.25rem"></div>
                </div>
                <div class="d-flex justify-end">
                    <button type="submit" class="btn btn-primary" id="pwSubmit">Şifreyi Değiştir</button>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- Hesap Bilgisi -->
<div class="card mt-4">
    <div class="card-header"><h3 class="card-title">Hesap Bilgisi</h3></div>
    <div class="card-body">
        <div class="form-row cols-2">
            <div>
                <div class="text-xs text-muted">Kullanıcı Adı</div>
                <div style="font-weight:600"><?= htmlspecialchars($profile['username'] ?? '—') ?></div>
            </div>
            <div>
                <div class="text-xs text-muted">Hesap Oluşturma</div>
                <div><?= isset($profile['created_at']) ? date('d.m.Y', strtotime($profile['created_at'])) : '—' ?></div>
            </div>
            <div>
                <div class="text-xs text-muted">Durum</div>
                <?php if (($profile['status'] ?? 'active') === 'active'): ?>
                <span class="badge badge-green no-dot">Aktif</span>
                <?php else: ?>
                <span class="badge badge-red no-dot">Pasif</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
@media(max-width:768px){.profile-grid{grid-template-columns:1fr!important}}
</style>

<script>
// Profil fotoğrafı yükleme
(function () {
    const input   = document.getElementById('profilePhotoInput');
    const wrap    = document.getElementById('profileAvatarWrap');
    const msg     = document.getElementById('profilePhotoMsg');
    const delBtn  = document.getElementById('profilePhotoDelBtn');
    const csrf    = document.querySelector('meta[name="csrf-token"]')?.content ?? document.querySelector('input[name="_csrf_token"]')?.value ?? '';
    const base    = '<?= $base ?>';

    function setMsg(text, color) {
        msg.textContent = text;
        msg.style.color = color;
    }

    input.addEventListener('change', function () {
        if (!this.files[0]) return;
        const fd = new FormData();
        fd.append('photo', this.files[0]);
        fd.append('_csrf_token', csrf);
        setMsg('Yükleniyor…', '#6b7280');

        fetch(base + '/panel/profil/foto', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrf
            },
            body: fd
        })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    // Avatar güncelle
                    let img = document.getElementById('profileAvatarImg');
                    if (!img) {
                        wrap.innerHTML = '<img id="profileAvatarImg" style="width:100%;height:100%;object-fit:cover" alt="Profil">';
                        img = document.getElementById('profileAvatarImg');
                    }
                    img.src = data.url + '?v=' + Date.now();
                    setMsg('Fotoğraf güncellendi.', '#10b981');
                    // Kaldır butonu göster
                    const uploadBtn = document.querySelector('button[onclick*="profilePhotoInput"]');
                    if (!document.getElementById('profilePhotoDelBtn') && uploadBtn) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.id   = 'profilePhotoDelBtn';
                        btn.className = 'btn btn-sm';
                        btn.style = 'background:var(--t-red-bg);color:#dc2626;border:1px solid #fca5a5';
                        btn.textContent = 'Kaldır';
                        uploadBtn.after(btn);
                        attachDel(btn);
                    }
                } else {
                    setMsg(data.error ?? 'Hata oluştu.', '#dc2626');
                }
            })
            .catch(() => setMsg('Bağlantı hatası.', '#dc2626'));
        this.value = '';
    });

    function attachDel(btn) {
        btn.addEventListener('click', function () {
            if (!confirm('Profil fotoğrafı kaldırılsın mı?')) return;
            const fd = new FormData();
            fd.append('_csrf_token', csrf);
            fetch(base + '/panel/profil/foto-sil', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrf
                },
                body: fd
            })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        const initials = <?= json_encode($initials, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                        wrap.innerHTML = '';
                        const span = document.createElement('span');
                        span.id = 'profileAvatarInitials';
                        span.textContent = initials;
                        wrap.appendChild(span);
                        btn.remove();
                        setMsg('Fotoğraf kaldırıldı.', '#6b7280');
                    } else {
                        setMsg(data.error ?? 'Hata oluştu.', '#dc2626');
                    }
                })
                .catch(() => setMsg('Bağlantı hatası.', '#dc2626'));
        });
    }

    if (delBtn) attachDel(delBtn);
})();

// Şifre eşleşme kontrolü
const newPw     = document.getElementById('newPw');
const confirmPw = document.getElementById('confirmPw');
const pwMatch   = document.getElementById('pwMatch');
const pwSubmit  = document.getElementById('pwSubmit');

function checkMatch() {
    if (!confirmPw.value) { pwMatch.textContent = ''; return; }
    if (newPw.value === confirmPw.value) {
        pwMatch.style.color = '#10b981';
        pwMatch.textContent = '✓ Şifreler eşleşiyor';
        pwSubmit.disabled = false;
    } else {
        pwMatch.style.color = '#ef4444';
        pwMatch.textContent = '✗ Şifreler eşleşmiyor';
        pwSubmit.disabled = true;
    }
}
newPw.addEventListener('input', checkMatch);
confirmPw.addEventListener('input', checkMatch);

document.getElementById('pwForm').addEventListener('submit', () => {
    pwSubmit.disabled = true;
    pwSubmit.textContent = 'Değiştiriliyor...';
});
</script>
