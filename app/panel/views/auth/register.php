<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Kayıt Ol — Bilge Tercih</title>
    <link rel="icon" type="image/png" href="<?= $base ?? '' ?>/assets/Logo.png">
    <link rel="apple-touch-icon" href="<?= $base ?? '' ?>/assets/Logo.png">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --primary:   #2563eb;
            --primary-h: #1d4ed8;
            --danger:    #dc2626;
            --success:   #16a34a;
            --gray-50:   #f9fafb;
            --gray-100:  #f3f4f6;
            --gray-200:  #e5e7eb;
            --gray-300:  #d1d5db;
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
            align-items: flex-start;
            justify-content: center;
            padding: 2rem 1rem;
        }

        .card {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            width: 100%;
            max-width: 560px;
            padding: 2rem 2rem 2.5rem;
        }

        .brand {
            text-align: center;
            margin-bottom: 1.75rem;
        }
        .brand img { width: 64px; height: 64px; object-fit: contain; margin-bottom: .625rem; }
        .brand h1 { font-size: 1.2rem; font-weight: 700; color: var(--gray-800); }
        .brand p  { font-size: .8rem; color: var(--gray-400); margin-top: .2rem; }

        .alert {
            border-radius: 8px;
            padding: .75rem 1rem;
            font-size: .875rem;
            margin-bottom: 1.25rem;
            line-height: 1.5;
        }
        .alert-error   { background:#fef2f2; border:1px solid #fecaca; color:var(--danger); }
        .alert-success { background:#f0fdf4; border:1px solid #bbf7d0; color:var(--success); }

        .section-title {
            font-size: .7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: var(--gray-400);
            margin: 1.25rem 0 .75rem;
            padding-bottom: .375rem;
            border-bottom: 1px solid var(--gray-200);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: .75rem;
        }
        @media (max-width: 480px) { .form-row { grid-template-columns: 1fr; } }

        .form-group { margin-bottom: .875rem; }
        label {
            display: block;
            font-size: .8125rem;
            font-weight: 500;
            color: var(--gray-600);
            margin-bottom: .3rem;
        }
        label .req { color: var(--danger); }

        input[type="text"],
        input[type="email"],
        input[type="tel"],
        input[type="date"],
        select,
        textarea {
            width: 100%;
            padding: .65rem .875rem;
            border: 1.5px solid var(--gray-200);
            border-radius: 8px;
            font-size: .9rem;
            color: var(--gray-800);
            background: var(--gray-50);
            transition: border-color .15s, box-shadow .15s;
            outline: none;
            font-family: inherit;
        }
        input:focus, select:focus, textarea:focus {
            border-color: var(--primary);
            background: var(--white);
            box-shadow: 0 0 0 3px rgba(37,99,235,.12);
        }
        input::placeholder { color: var(--gray-400); }
        textarea { resize: vertical; min-height: 64px; }

        .hint { font-size: .75rem; color: var(--gray-400); margin-top: .25rem; }

        .btn-submit {
            width: 100%;
            padding: .875rem;
            background: var(--primary);
            color: var(--white);
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background .15s;
            margin-top: 1.25rem;
        }
        .btn-submit:hover { background: var(--primary-h); }
        .btn-submit:disabled { background: var(--gray-400); cursor: not-allowed; }

        .footer-links {
            text-align: center;
            margin-top: 1.25rem;
            font-size: .8375rem;
            color: var(--gray-400);
        }
        .footer-links a { color: var(--primary); text-decoration: none; font-weight: 600; }
        .footer-links a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<?php $base = defined('APP_BASE') ? APP_BASE : ''; ?>

<div class="card">

    <div class="brand">
        <?php if (file_exists(APP_ROOT . '/assets/Logo.png')): ?>
            <img src="<?= $base ?>/assets/Logo.png" alt="Bilge Tercih">
        <?php else: ?>
            <div style="font-size:2.5rem;margin-bottom:.5rem">🎓</div>
        <?php endif; ?>
        <h1>Bilge Tercih Eğitim Kurumu</h1>
        <p>Yeni Öğrenci Kayıt Başvurusu</p>
    </div>

    <?php if (!empty($error)): ?>
    <div class="alert alert-error">
        <?= $error /* HTML içerebilir (link) — giriş validated */ ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if (empty($success)): ?>
    <form method="POST" action="<?= $base ?>/panel/kayit" id="regForm" novalidate>
        <?= $csrf_field ?>

        <!-- ── Kişisel Bilgiler ── -->
        <div class="section-title">Kişisel Bilgiler</div>

        <div class="form-row">
            <div class="form-group">
                <label>Ad <span class="req">*</span></label>
                <input type="text" name="first_name" placeholder="Adınız"
                       value="<?= htmlspecialchars($old['first_name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Soyad <span class="req">*</span></label>
                <input type="text" name="last_name" placeholder="Soyadınız"
                       value="<?= htmlspecialchars($old['last_name'] ?? '') ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>TC Kimlik No <span class="req">*</span></label>
                <input type="text" name="tc_no" placeholder="11 haneli TC no"
                       maxlength="11" pattern="\d{11}"
                       value="<?= htmlspecialchars($old['tc_no'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Doğum Tarihi <span class="req">*</span></label>
                <input type="date" name="birth_date"
                       value="<?= htmlspecialchars($old['birth_date'] ?? '') ?>" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Telefon <span class="req">*</span></label>
                <input type="tel" name="phone" placeholder="5xx xxx xx xx"
                       maxlength="13" pattern="5[0-9]{2} [0-9]{3} [0-9]{2} [0-9]{2}"
                       value="<?= htmlspecialchars($old['phone'] ?? '') ?>" required>
                <div class="hint">Kaydınız onaylanınca giriş bilgileriniz bu telefona iletilir</div>
            </div>
            <div class="form-group">
                <label>E-posta <span class="req">*</span></label>
                <input type="email" name="email" placeholder="ornek@mail.com"
                       value="<?= htmlspecialchars($old['email'] ?? '') ?>" required>
            </div>
        </div>

        <!-- ── Okul Bilgileri ── -->
        <div class="section-title">Okul Bilgileri</div>

        <div class="form-row">
            <div class="form-group">
                <label>Sınıf <span class="req">*</span></label>
                <select name="school_grade" required>
                    <option value="">Seçiniz...</option>
                    <?php foreach (['9','10','11','12','Mezun'] as $g): ?>
                    <option value="<?= $g ?>" <?= ($old['school_grade'] ?? '') === $g ? 'selected' : '' ?>>
                        <?= $g === 'Mezun' ? 'Mezun' : $g . '. Sınıf' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Şube</label>
                <input type="text" name="branch" placeholder="A, B, C..."
                       value="<?= htmlspecialchars($old['branch'] ?? '') ?>">
            </div>
        </div>

        <div class="form-group">
            <label>Okul Adı</label>
            <input type="text" name="school_name" placeholder="Okuduğunuz okul" maxlength="150" data-okul-sec autocomplete="off"
                   value="<?= htmlspecialchars($old['school_name'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label>Adres</label>
            <textarea name="address" placeholder="İkamet adresi (isteğe bağlı)"><?= htmlspecialchars($old['address'] ?? '') ?></textarea>
        </div>

        <!-- ── Veli Bilgileri ── -->
        <div class="section-title">Veli Bilgileri</div>

        <div class="form-row">
            <div class="form-group">
                <label>Veli Adı Soyadı <span class="req">*</span></label>
                <input type="text" name="guardian_name" placeholder="Veli adı soyadı"
                       value="<?= htmlspecialchars($old['guardian_name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Veli Telefon <span class="req">*</span></label>
                <input type="tel" name="guardian_phone" placeholder="5xx xxx xx xx"
                       maxlength="13" pattern="5[0-9]{2} [0-9]{3} [0-9]{2} [0-9]{2}"
                       value="<?= htmlspecialchars($old['guardian_phone'] ?? '') ?>" required>
                <div class="hint">Veli hesabı kaydınız onaylanırken kurum tarafından açılır</div>
            </div>
        </div>

        <button type="submit" class="btn-submit" id="submitBtn">Başvuruyu Gönder</button>
    </form>
    <?php endif; ?>

    <div class="footer-links">
        Zaten üye misiniz? <a href="<?= $base ?>/panel/giris">Giriş yapın</a>
    </div>

</div>

<script src="<?= $base ?>/assets/panel/js/tr-upper.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/panel/js/tr-upper.js') ?>"></script>
<script src="<?= $base ?>/assets/panel/js/phone-input.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/panel/js/phone-input.js') ?>"></script>
<?php if (!empty($okulListesi)): ?>
<script type="application/json" id="btOkulListe"><?= json_encode(['schools' => $okulListesi, 'can_add' => false], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= $base ?>/assets/panel/js/school-picker.js?v=<?= (int) @filemtime(APP_ROOT . '/assets/panel/js/school-picker.js') ?>"></script>
<?php endif; ?>
<script>
document.getElementById('regForm')?.addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.textContent = 'Gönderiliyor...';
});
</script>

</body>
</html>
