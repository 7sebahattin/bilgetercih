<?php /* Zorunlu Şifre Değiştirme — ilk giriş */ ?>

<div style="max-width:460px;margin:3rem auto">
    <div class="card">
        <div class="card-body" style="padding:2rem">
            <div style="text-align:center;margin-bottom:1.5rem">
                <div style="width:56px;height:56px;border-radius:50%;background:var(--t-amber-bg);display:inline-flex;align-items:center;justify-content:center;margin-bottom:.75rem">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                </div>
                <h1 style="font-size:1.25rem;font-weight:700;margin:0 0 .375rem">Şifrenizi Değiştirin</h1>
                <p class="text-sm text-muted" style="margin:0">
                    İlk girişinizde güvenliğiniz için yeni bir şifre belirlemeniz gerekmektedir.
                </p>
            </div>

            <?php if ($flash = $_SESSION['flash'] ?? null): unset($_SESSION['flash']); ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> mb-3">
                <?= $flash['message'] ?>
            </div>
            <?php endif; ?>

            <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/sifre-degistir">
                <?= CSRF::field() ?>
                <div class="form-group">
                    <label class="form-label">Yeni Şifre <span class="req">*</span></label>
                    <input type="password" name="new_password" class="form-control"
                           minlength="<?= Auth::PASSWORD_MIN_LENGTH ?>" pattern="<?= htmlspecialchars(Auth::passwordPattern(), ENT_QUOTES) ?>"
                           title="<?= htmlspecialchars(Auth::passwordHint(), ENT_QUOTES) ?>"
                           required autofocus autocomplete="new-password" placeholder="Örn. ali2026">
                    <div class="text-xs text-muted mt-1"><?= htmlspecialchars(Auth::passwordHint()) ?></div>
                </div>
                <div class="form-group">
                    <label class="form-label">Yeni Şifre (Tekrar) <span class="req">*</span></label>
                    <input type="password" name="confirm_password" class="form-control"
                           minlength="<?= Auth::PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password" placeholder="Şifreyi tekrar girin">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;margin-top:.5rem">
                    Şifremi Güncelle ve Devam Et
                </button>
            </form>
        </div>
    </div>
</div>
