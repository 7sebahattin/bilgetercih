<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Bilge Tercih">
    <title>Giriş Yap — Bilge Tercih Panel</title>
    <link rel="icon" type="image/png" href="<?= $base ?? '' ?>/assets/icons/icon-192.png?v=2">
    <link rel="shortcut icon" type="image/png" href="<?= $base ?? '' ?>/assets/icons/icon-192.png?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $base ?? '' ?>/assets/icons/apple-touch-icon-180.png?v=2">
    <link rel="manifest" href="<?= $base ?? '' ?>/manifest.json?v=2">
    <style>
        /* ── Reset & Base ─────────────────────────────────── */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --primary:   #2563eb;
            --primary-h: #1d4ed8;
            --danger:    #dc2626;
            --gray-50:   #f9fafb;
            --gray-100:  #f3f4f6;
            --gray-200:  #e5e7eb;
            --gray-400:  #9ca3af;
            --gray-600:  #4b5563;
            --gray-800:  #1f2937;
            --white:     #ffffff;
            --radius:    12px;
            --shadow:    0 4px 24px rgba(0,0,0,.10);
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #1e3a8a 0%, #1e40af 50%, #2563eb 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        /* ── Kart ─────────────────────────────────────────── */
        .card {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            width: 100%;
            max-width: 420px;
            padding: 2.5rem 2rem;
        }

        /* ── Logo / Başlık ───────────────────────────────── */
        .brand {
            text-align: center;
            margin-bottom: 2rem;
        }
        .brand-logo {
            width: 72px;
            height: 72px;
            object-fit: contain;
            margin-bottom: .75rem;
        }
        .brand-logo-placeholder {
            width: 72px;
            height: 72px;
            background: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto .75rem;
            font-size: 2rem;
        }
        .brand h1 {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-800);
            line-height: 1.3;
        }
        .brand p {
            font-size: .85rem;
            color: var(--gray-400);
            margin-top: .25rem;
        }

        /* ── Hata Kutusu ─────────────────────────────────── */
        .alert {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: var(--danger);
            border-radius: 8px;
            padding: .75rem 1rem;
            font-size: .875rem;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: flex-start;
            gap: .5rem;
        }
        .alert svg { flex-shrink: 0; margin-top: .1rem; }
        .alert-info { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }

        /* ── Doğrulama sorusu (v20) ───────────────────────── */
        .check-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 8px;
            padding: .75rem .875rem;
            margin-bottom: 1.25rem;
        }
        .check-box label { color: #92400e; margin-bottom: .5rem; }
        .check-row { display: flex; align-items: center; gap: .75rem; }
        .check-q { font-size: 1.125rem; font-weight: 700; color: var(--gray-800); white-space: nowrap; }
        .check-row input[type="text"] { padding-left: .875rem; max-width: 7rem; text-align: center; font-weight: 600; }

        /* ── Form ─────────────────────────────────────────── */
        .form-group {
            margin-bottom: 1.25rem;
        }
        label {
            display: block;
            font-size: .875rem;
            font-weight: 500;
            color: var(--gray-600);
            margin-bottom: .4rem;
        }
        .input-wrap {
            position: relative;
        }
        .input-icon {
            position: absolute;
            left: .875rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-400);
            pointer-events: none;
        }
        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: .75rem .875rem .75rem 2.5rem;
            border: 1.5px solid var(--gray-200);
            border-radius: 8px;
            font-size: .9375rem;
            color: var(--gray-800);
            background: var(--gray-50);
            transition: border-color .15s, box-shadow .15s;
            outline: none;
        }
        input:focus {
            border-color: var(--primary);
            background: var(--white);
            box-shadow: 0 0 0 3px rgba(37,99,235,.12);
        }
        input::placeholder { color: var(--gray-400); }

        /* Şifre göster/gizle */
        .toggle-pass {
            position: absolute;
            right: .875rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: var(--gray-400);
            padding: 0;
            line-height: 1;
        }
        .toggle-pass:hover { color: var(--gray-600); }

        /* ── Hatırla & Şifremi unuttum ───────────────────── */
        .form-options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
            font-size: .875rem;
        }
        .checkbox-wrap {
            display: flex;
            align-items: center;
            gap: .4rem;
            cursor: pointer;
            color: var(--gray-600);
        }
        .checkbox-wrap input[type="checkbox"] {
            width: 16px;
            height: 16px;
            border-radius: 4px;
            accent-color: var(--primary);
            padding: 0;
        }

        /* ── Buton ────────────────────────────────────────── */
        .btn-login {
            width: 100%;
            padding: .875rem;
            background: var(--primary);
            color: var(--white);
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background .15s, transform .1s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: .5rem;
        }
        .btn-login:hover { background: var(--primary-h); }
        .btn-login:active { transform: scale(.98); }
        .btn-login:disabled {
            background: var(--gray-400);
            cursor: not-allowed;
        }

        /* Loading spinner */
        .spinner {
            display: none;
            width: 18px;
            height: 18px;
            border: 2px solid rgba(255,255,255,.4);
            border-top-color: white;
            border-radius: 50%;
            animation: spin .6s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── Alt bilgi ────────────────────────────────────── */
        .footer-note {
            text-align: center;
            margin-top: 1.5rem;
            font-size: .8rem;
            color: var(--gray-400);
        }

        /* ── Mobil ────────────────────────────────────────── */
        @media (max-width: 480px) {
            .card { padding: 2rem 1.25rem; }
        }
    </style>
</head>
<body>

<div class="card">

    <!-- Marka -->
    <div class="brand">
        <?php
        $logoPath = APP_ROOT . '/assets/Logo.png';
        if (file_exists($logoPath)): ?>
            <img src="<?= $base ?? '' ?>/assets/Logo.png" alt="Bilge Tercih" class="brand-logo">
        <?php else: ?>
            <div class="brand-logo-placeholder">🎓</div>
        <?php endif; ?>
        <h1>Bilge Tercih<br>Eğitim Kurumu</h1>
        <p>Personel &amp; Öğrenci Paneli</p>
    </div>

    <!-- Hata mesajı -->
    <?php if (!empty($error)): ?>
    <div class="alert" role="alert">
        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/>
            <line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($info)): ?>
    <div class="alert alert-info" role="status">
        <?= htmlspecialchars($info, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <!-- Giriş formu -->
    <form data-buyuk-harf="hayir" method="POST" action="<?= ($base ?? '') ?>/panel/giris" id="loginForm" novalidate>
        <?= $csrf_field ?>
        <input type="hidden" name="bt_touch" id="btTouch" value="0">

        <div class="form-group">
            <label for="identifier">TC Kimlik No / Kullanıcı Adı</label>
            <div class="input-wrap">
                <svg class="input-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
                <input
                    type="text"
                    id="identifier"
                    name="identifier"
                    placeholder="TC no, kullanıcı adı veya e-posta"
                    value="<?= htmlspecialchars($old['identifier'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="username"
                    autofocus
                    required
                >
            </div>
        </div>

        <div class="form-group">
            <label for="password">Şifre</label>
            <div class="input-wrap">
                <svg class="input-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Şifrenizi girin"
                    autocomplete="current-password"
                    required
                >
                <button type="button" class="toggle-pass" id="togglePass" aria-label="Şifreyi göster/gizle">
                    <svg id="eyeIcon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </button>
            </div>
        </div>

        <?php if (!empty($question)): ?>
        <div class="check-box">
            <label for="btCheck">Güvenlik sorusu: işlemin sonucunu yazın</label>
            <div class="check-row">
                <span class="check-q"><?= htmlspecialchars($question, ENT_QUOTES, 'UTF-8') ?> =</span>
                <input type="text" id="btCheck" name="bt_check" inputmode="numeric" pattern="[0-9]*"
                       maxlength="3" autocomplete="off" required aria-label="Sorunun cevabı">
            </div>
        </div>
        <?php endif; ?>

        <div class="form-options">
            <label class="checkbox-wrap">
                <input type="checkbox" name="remember" value="1"> Beni hatırla
            </label>
        </div>

        <button type="submit" class="btn-login" id="submitBtn">
            <div class="spinner" id="spinner"></div>
            <span id="btnText">Giriş Yap</span>
        </button>
    </form>

    <div style="text-align:center;margin-top:1.25rem;padding-top:1.25rem;border-top:1px solid var(--gray-200)">
        <p style="font-size:.8375rem;color:var(--gray-400)">
            Henüz kayıtlı değil misiniz?
            <a href="<?= ($base ?? '') ?>/panel/kayit"
               style="color:var(--primary);font-weight:600;text-decoration:none">
                Kayıt Başvurusu
            </a>
        </p>
        <div data-pwa-install-container style="margin-top:.85rem">
            <button type="button" data-pwa-install
                    style="width:100%;padding:.65rem 1rem;border-radius:8px;border:1.5px solid #0f172a;background:#f8fafc;color:#0f172a;font-weight:600;font-size:.85rem;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:.45rem">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
                </svg>
                Mobil Uygulama Olarak İndir (Chrome App)
            </button>
        </div>
    </div>

    <p class="footer-note" style="margin-top:.75rem">
        &copy; <?= date('Y') ?> Bilge Tercih Eğitim Kurumu
    </p>

</div>

<script>
// Şifre göster/gizle
document.getElementById('togglePass').addEventListener('click', function () {
    const input = document.getElementById('password');
    const isPass = input.type === 'password';
    input.type = isPass ? 'text' : 'password';
    this.style.color = isPass ? 'var(--primary)' : 'var(--gray-400)';
});

// Dokunmatik cihaz bilgisi (PIN kilidi yalnızca masaüstünde çalışır)
try {
    var coarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    var touch = !!coarse && (navigator.maxTouchPoints || 0) > 0;
    document.getElementById('btTouch').value = touch ? '1' : '0';
    // v118: «Beni hatırla» ile açılan oturumda da cihaz bilinsin (core/MobileAccess.php)
    document.cookie = 'bt_dokunmatik=' + (touch ? '1; max-age=31536000' : '; max-age=0') + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
} catch (e) {}

// Form submit: buton disabled + spinner
document.getElementById('loginForm').addEventListener('submit', function () {
    const btn     = document.getElementById('submitBtn');
    const spinner = document.getElementById('spinner');
    const text    = document.getElementById('btnText');
    btn.disabled  = true;
    spinner.style.display = 'block';
    text.textContent      = 'Giriş yapılıyor...';
});
</script>
<script src="<?= ($base ?? '') ?>/assets/panel/js/pwa-install.js?v=<?= filemtime(APP_ROOT . '/assets/panel/js/pwa-install.js') ?>"></script>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('<?= ($base ?? '') ?>/sw.js', {scope: '<?= ($base ?? '') ?>/'}).catch(function () {});
    });
}
</script>

</body>
</html>
