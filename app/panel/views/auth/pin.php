<?php
/**
 * PIN ekranı (v20) — layout'suz, panel içeriği arkada görünmez.
 * $mode: 'lock' (kilit / finans PIN'i) | 'setup' (ilk PIN belirleme)
 */
$base    = $base ?? '';
$mode    = $mode ?? 'lock';
$finance = !empty($finance);
$e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$title = $mode === 'setup' ? 'PIN Belirleyin' : ($finance ? 'Finans Ekranı' : 'Panel Kilitli');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $e($title) ?> — Bilge Tercih Panel</title>
    <link rel="icon" type="image/png" href="<?= $base ?>/assets/icons/icon-192.png?v=2">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1rem;
            color: #1f2937;
        }
        .card { background: #fff; border-radius: 14px; box-shadow: 0 10px 40px rgba(0,0,0,.25);
                width: 100%; max-width: 380px; padding: 2rem 1.75rem; text-align: center; }
        .icon { width: 56px; height: 56px; border-radius: 50%; background: #eff6ff; color: #2563eb;
                display: inline-flex; align-items: center; justify-content: center; margin-bottom: .75rem; }
        h1 { font-size: 1.25rem; margin-bottom: .35rem; }
        .sub { font-size: .875rem; color: #6b7280; margin-bottom: 1.25rem; line-height: 1.45; }
        .who { font-size: .8125rem; color: #374151; font-weight: 600; margin-bottom: 1rem; }
        .alert { border-radius: 8px; padding: .65rem .85rem; font-size: .85rem; margin-bottom: 1rem; text-align: left; }
        .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
        .alert-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #15803d; }
        label { display: block; text-align: left; font-size: .8125rem; font-weight: 600; color: #4b5563; margin: 0 0 .35rem; }
        .pin-input { width: 100%; padding: .8rem; font-size: 1.5rem; letter-spacing: .5em; text-align: center;
                     border: 1.5px solid #e5e7eb; border-radius: 10px; background: #f9fafb; outline: none; margin-bottom: 1rem;
                     -webkit-text-security: disc; text-security: disc; }
        .pin-input:focus { border-color: #2563eb; background: #fff; box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
        .btn { width: 100%; padding: .8rem; border: none; border-radius: 10px; font-size: .95rem; font-weight: 600;
               cursor: pointer; background: #2563eb; color: #fff; }
        .btn:hover { background: #1d4ed8; }
        .links { margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #e5e7eb;
                 display: flex; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
        .link-btn { background: none; border: none; color: #2563eb; font-size: .8125rem; cursor: pointer; padding: .25rem 0;
                    text-decoration: none; font-family: inherit; }
        .link-btn:hover { text-decoration: underline; }
        .hint { font-size: .75rem; color: #9ca3af; margin-top: .75rem; line-height: 1.4; }
    </style>
</head>
<body>
<div class="card">
    <div class="icon">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
    </div>
    <h1><?= $e($title) ?></h1>

    <?php if ($mode === 'setup'): ?>
        <p class="sub">Bilgisayarda panel <?= (int) (PinLock::clientIdleSeconds() / 60) ?> dakika boşta kalınca kilitlenir ve finans ekranları bu PIN ile açılır.
            Telefon ve tablette PIN sorulmaz.</p>
    <?php elseif ($finance && !empty($student)): ?>
        <p class="sub">Bu öğrencinin finans bilgilerini açmak için PIN'inizi girin. PIN her öğrenci için bir kez sorulur.</p>
    <?php elseif ($finance): ?>
        <p class="sub">Finans ekranlarını açmak için PIN'inizi girin. Panel kilitlenene kadar tekrar sorulmaz.</p>
    <?php else: ?>
        <p class="sub">Panel <?= (int) (PinLock::clientIdleSeconds() / 60) ?> dakika boşta kaldığı için kilitlendi. Devam etmek için PIN'inizi girin.</p>
    <?php endif; ?>

    <?php if (!empty($full_name)): ?>
        <div class="who"><?= $e($full_name) ?></div>
    <?php endif; ?>

    <?php if (!empty($flash['message'])): ?>
        <div class="alert alert-<?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="alert">
            <?= $e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($mode === 'setup'): ?>
        <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/pin-belirle" autocomplete="off">
            <?= $csrf_field ?>
            <label for="pin">Yeni PIN (4-6 rakam)</label>
            <input class="pin-input" type="text" id="pin" name="pin" inputmode="numeric" pattern="[0-9]{4,6}"
                   minlength="4" maxlength="6" required autofocus autocomplete="off"
                   autocorrect="off" autocapitalize="off" spellcheck="false"
                   data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other">
            <label for="pinConfirm">PIN tekrar</label>
            <input class="pin-input" type="text" id="pinConfirm" name="pin_confirm" inputmode="numeric" pattern="[0-9]{4,6}"
                   minlength="4" maxlength="6" required autocomplete="off"
                   autocorrect="off" autocapitalize="off" spellcheck="false"
                   data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other">
            <button type="submit" class="btn">PIN'i Kaydet ve Devam Et</button>
        </form>
        <p class="hint">1111 veya 1234 gibi kolay tahmin edilen PIN'ler kabul edilmez.</p>
        <div class="links">
            <a class="link-btn" href="<?= $base ?>/panel/cikis">Çıkış yap</a>
        </div>
    <?php else: ?>
        <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/kilit/ac" autocomplete="off">
            <?= $csrf_field ?>
            <?php if ($finance): ?><input type="hidden" name="neden" value="finans"><?php endif; ?>
            <?php if (!empty($student)): ?><input type="hidden" name="ogrenci" value="<?= (int) $student ?>"><?php endif; ?>
            <label for="pin">PIN</label>
            <input class="pin-input" type="text" id="pin" name="pin" inputmode="numeric" pattern="[0-9]{4,6}"
                   minlength="4" maxlength="6" required autofocus autocomplete="off"
                   autocorrect="off" autocapitalize="off" spellcheck="false"
                   data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other">
            <button type="submit" class="btn"><?= $finance ? 'Devam Et' : 'Kilidi Aç' ?></button>
        </form>
        <?php if (isset($left) && (int) $left < 5): ?>
            <p class="hint">Kalan deneme: <?= (int) $left ?>. 5 hatalı denemede oturum kapanır.</p>
        <?php endif; ?>
        <div class="links">
            <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/kilit/unuttum"
                  onsubmit="return confirm('PIN sıfırlanacak ve oturum kapanacak. Şifrenizle girip yeni PIN belirleyeceksiniz. Devam edilsin mi?');">
                <?= $csrf_field ?>
                <button type="submit" class="link-btn">PIN'imi unuttum</button>
            </form>
            <a class="link-btn" href="<?= $base ?>/panel/cikis">Çıkış yap</a>
        </div>
    <?php endif; ?>
</div>
<script>
// Yalnızca rakam
document.querySelectorAll('.pin-input').forEach(function (el) {
    el.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); });
});
</script>
</body>
</html>
