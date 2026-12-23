<?php
/**
 * Halka açık «Ön Kayıt Formu» (tek kullanımlık link ya da $isWeb: web sitesindeki /panel/kayit) — kendi başına sayfa, panel yerleşimi yok.
 *
 * Değişkenler: $base, $token, $formAction, $institution (name, phone, email, address, web),
 * $studentDefs, $okulListesi, $parentNamesReady, $expiresText, $ogUrl, $ogImage, $ogTitle, $ogDescription.
 * İsteğe bağlı: $old (önceki POST), $errors (alan => mesaj; veli hataları 'guardians', genel 'general') —
 * JavaScript kapalıyken gönderilen form hatayla geri çizilirken kullanılır.
 *
 * JavaScript yoksa dört bölüm tek sayfada görünür ve form normal POST ile gider; adımlar form.js ile açılır.
 */
$base        = (string) ($base ?? (defined('APP_BASE') ? APP_BASE : ''));
$formAction  = (string) ($formAction ?? ($base . '/on-kayit/' . rawurlencode((string) ($token ?? ''))));
$institution = (is_array($institution ?? null) ? $institution : []) + ['name' => '', 'phone' => '', 'email' => '', 'address' => '', 'web' => ''];
$kurum       = trim((string) $institution['name']) !== '' ? trim((string) $institution['name']) : 'Bilge Tercih Eğitim Kurumu';
$studentDefs = is_array($studentDefs ?? null) ? $studentDefs : [];
// Düz ad listesi ya da SchoolList::names() biçimi (['n' => ad, 'i' => ilçe]) kabul edilir
$okulListesi = array_values(array_map(
    static fn($o): array => is_array($o) ? ['n' => (string) ($o['n'] ?? ''), 'i' => (string) ($o['i'] ?? '')] : ['n' => (string) $o, 'i' => ''],
    is_array($okulListesi ?? null) ? $okulListesi : []
));
$isWeb       = !empty($isWeb);
$expiresText = trim((string) ($expiresText ?? ''));
$ogTitle       = (string) ($ogTitle ?? ('Ön Kayıt Formu | ' . $kurum));
$ogDescription = (string) ($ogDescription ?? 'Ön kayıt bilgilerinizi bu formla bize iletin.');
$ogUrl         = (string) ($ogUrl ?? '');
$ogImage       = (string) ($ogImage ?? '');
$old    = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];

if (!class_exists('IlIlce')) {
    require_once APP_ROOT . '/core/IlIlce.php';
}
if (!class_exists('Phone')) {
    require_once APP_ROOT . '/core/Phone.php';
}

$e     = static fn($v): string => htmlspecialchars(is_scalar($v) ? (string) $v : '', ENT_QUOTES, 'UTF-8');
$val   = static fn(string $k): string => is_scalar($old[$k] ?? null) ? (string) $old[$k] : '';
$err   = static fn(string $k): string => is_scalar($errors[$k] ?? null) ? (string) $errors[$k] : '';
$asset = static fn(string $path): string => $e($base . $path . '?v=' . (int) @filemtime(APP_ROOT . $path));
$req   = '<span class="req" aria-hidden="true">*</span>';

/** Alan kabuğu: etiket + kutu + ipucu + hata satırı. $attrs değerleri kaçışlanır, true = değersiz öznitelik. */
$input = static function (string $name, string $label, array $attrs = [], string $hint = '', string $class = '') use ($e, $val, $err, $req): void {
    $id    = 'ok-' . $name;
    $attrs += ['type' => 'text'];
    $error = $err($name);
    $tag   = $attrs['type'] === 'textarea' ? 'textarea' : 'input';
    $desc  = trim(($hint !== '' ? $id . '-ipucu ' : '') . $id . '-hata');
    $html  = '';
    foreach ($attrs as $k => $v) {
        if ($v === false || ($tag === 'textarea' && $k === 'type')) continue;
        $html .= ' ' . $k . ($v === true ? '' : '="' . $e($v) . '"');
    }
    ?>
    <div class="form-group <?= $e($class) ?>">
        <label class="form-label" for="<?= $id ?>"><?= $e($label) ?> <?= !empty($attrs['required']) ? $req : '' ?></label>
        <?php if ($tag === 'textarea'): ?>
        <textarea class="form-control" id="<?= $id ?>" name="<?= $e($name) ?>"<?= $html ?> aria-describedby="<?= $desc ?>"<?= $error !== '' ? ' aria-invalid="true"' : '' ?>><?= $e($val($name)) ?></textarea>
        <?php else: ?>
        <input class="form-control" id="<?= $id ?>" name="<?= $e($name) ?>"<?= $html ?> value="<?= $e($val($name)) ?>" aria-describedby="<?= $desc ?>"<?= $error !== '' ? ' aria-invalid="true"' : '' ?>>
        <?php endif; ?>
        <?php if ($hint !== ''): ?><p class="form-hint" id="<?= $id ?>-ipucu"><?= $e($hint) ?></p><?php endif; ?>
        <p class="form-error" id="<?= $id ?>-hata" data-err-for="<?= $e($name) ?>"><?= $e($error) ?></p>
    </div>
    <?php
};

/** Seçim kutusu; $options: değer => etiket. Seçenek yoksa alan hiç çizilmez. */
$select = static function (string $name, string $label, array $options, string $class = '', bool $required = false) use ($e, $val, $err, $req): void {
    if (!$options) return;
    $id  = 'ok-' . $name;
    $cur = $val($name);
    ?>
    <div class="form-group <?= $e($class) ?>">
        <label class="form-label" for="<?= $id ?>"><?= $e($label) ?> <?= $required ? $req : '' ?></label>
        <select class="form-control" id="<?= $id ?>" name="<?= $e($name) ?>"<?= $required ? ' required' : '' ?> aria-describedby="<?= $id ?>-hata">
            <option value="">Seçiniz</option>
            <?php foreach ($options as $v => $t): ?>
            <option value="<?= $e($v) ?>"<?= (string) $v === $cur ? ' selected' : '' ?>><?= $e($t) ?></option>
            <?php endforeach; ?>
        </select>
        <p class="form-error" id="<?= $id ?>-hata" data-err-for="<?= $e($name) ?>"><?= $e($err($name)) ?></p>
    </div>
    <?php
};
/** Az seçenekli, isteğe bağlı alan: tek dokunuşla seçilen düğmeler (radyo). Seçili düğmeye yeniden basmak seçimi kaldırır (form.js). */
$choices = static function (string $name, string $label, array $options, string $class = '') use ($e, $val, $err): void {
    $id  = 'ok-' . $name;
    $cur = $val($name);
    ?>
    <div class="form-group secim-grup <?= $e($class) ?>" role="radiogroup" aria-labelledby="<?= $id ?>-etiket" aria-describedby="<?= $id ?>-hata">
        <span class="form-label" id="<?= $id ?>-etiket"><?= $e($label) ?></span>
        <div class="secimler">
            <?php foreach ($options as $v => $t): ?>
            <label class="secim"><input type="radio" name="<?= $e($name) ?>" value="<?= $e($v) ?>"<?= (string) $v === $cur ? ' checked' : '' ?>><span><?= $e($t) ?></span></label>
            <?php endforeach; ?>
        </div>
        <p class="form-error" id="<?= $id ?>-hata" data-err-for="<?= $e($name) ?>"><?= $e($err($name)) ?></p>
    </div>
    <?php
};
$defOptions = static function (string $key) use ($studentDefs): array {
    $out = [];
    foreach ((array) ($studentDefs[$key] ?? []) as $row) {
        $n = trim((string) (is_array($row) ? ($row['name'] ?? '') : $row));
        if ($n !== '') $out[$n] = $n;
    }
    return $out;
};
$grades = StudentExcel::grades();
$bloods = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', '0+', '0-'];
$rels   = ['anne' => 'Anne', 'baba' => 'Baba', 'kardes' => 'Kardeş', '1derece' => '1. derece yakın', '2derece' => '2. derece yakın', 'diger' => 'Diğer'];

/** Veli bölümü; $i: 0,1,2 ya da yeni satır şablonu için '__I__'. */
$guardian = static function ($i, array $g = []) use ($e, $rels, $req): void {
    $id = 'ok-veli-' . $i;
    $no = is_int($i) ? $i + 1 : '__NO__';
    $first = $i === 0;
    $ac = 'section-veli' . $no . ' ';
    ?>
    <fieldset class="veli" data-veli>
        <legend><span data-veli-no><?= $e($no) ?></span>. veli</legend>
        <?php if (!$first): ?><button type="button" class="link-btn veli-kaldir" data-veli-kaldir>Kaldır</button><?php endif; ?>
        <input type="hidden" name="veli_is_primary[]" value="<?= $first ? '1' : '0' ?>">
        <div class="fields">
            <div class="form-group tam">
                <label class="form-label" for="<?= $id ?>-yakinlik">Öğrenciye yakınlığı <?= $req ?></label>
                <select class="form-control" id="<?= $id ?>-yakinlik" name="veli_relationship[]" required aria-describedby="<?= $id ?>-yakinlik-hata">
                    <option value="">Seçiniz</option>
                    <?php foreach ($rels as $v => $t): ?>
                    <option value="<?= $e($v) ?>"<?= (string) ($g['relationship'] ?? '') === (string) $v ? ' selected' : '' ?>><?= $e($t) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="form-error" id="<?= $id ?>-yakinlik-hata"></p>
            </div>
            <div class="form-group">
                <label class="form-label" for="<?= $id ?>-ad">Ad <?= $req ?></label>
                <input class="form-control" type="text" id="<?= $id ?>-ad" name="veli_first_name[]" value="<?= $e($g['first_name'] ?? '') ?>" required maxlength="100"
                       autocomplete="<?= $ac ?>given-name" autocapitalize="characters" spellcheck="false" enterkeyhint="next" aria-describedby="<?= $id ?>-ad-not <?= $id ?>-ad-hata">
                <p class="form-hint" id="<?= $id ?>-ad-not" role="status" data-dolduruldu></p>
                <p class="form-error" id="<?= $id ?>-ad-hata"></p>
            </div>
            <div class="form-group">
                <label class="form-label" for="<?= $id ?>-soyad">Soyad <?= $req ?></label>
                <input class="form-control" type="text" id="<?= $id ?>-soyad" name="veli_last_name[]" value="<?= $e($g['last_name'] ?? '') ?>" required maxlength="100"
                       autocomplete="<?= $ac ?>family-name" autocapitalize="characters" spellcheck="false" enterkeyhint="next" aria-describedby="<?= $id ?>-soyad-hata">
                <p class="form-error" id="<?= $id ?>-soyad-hata"></p>
            </div>
            <div class="form-group">
                <label class="form-label" for="<?= $id ?>-telefon">Cep telefonu <?= $req ?></label>
                <input class="form-control" type="tel" id="<?= $id ?>-telefon" name="veli_phone[]" value="<?= $e($g['phone'] ?? '') ?>" required
                       inputmode="numeric" placeholder="5xx xxx xx xx" autocomplete="<?= $ac ?>tel-national" enterkeyhint="next" aria-describedby="<?= $id ?>-telefon-not <?= $id ?>-telefon-hata">
                <p class="form-warn" id="<?= $id ?>-telefon-not" role="status" data-uyari></p>
                <p class="form-error" id="<?= $id ?>-telefon-hata"></p>
            </div>
            <div class="form-group">
                <label class="form-label" for="<?= $id ?>-tc">TC kimlik no <span class="opt">(isteğe bağlı)</span></label>
                <input class="form-control" type="text" id="<?= $id ?>-tc" name="veli_tc_no[]" value="<?= $e($g['tc_no'] ?? '') ?>" data-tc
                       inputmode="numeric" maxlength="11" pattern="[0-9]{11}" title="11 rakam" autocomplete="off" enterkeyhint="done" aria-describedby="<?= $id ?>-tc-not <?= $id ?>-tc-hata">
                <p class="form-warn" id="<?= $id ?>-tc-not" role="status" data-uyari></p>
                <p class="form-error" id="<?= $id ?>-tc-hata"></p>
            </div>
        </div>
    </fieldset>
    <?php
};
$guardians = [];
foreach (array_slice((array) ($old['veli_phone'] ?? []), 0, 3, true) as $i => $gPhone) {
    $guardians[] = [
        'phone'        => $gPhone,
        'relationship' => $old['veli_relationship'][$i] ?? '',
        'first_name'   => $old['veli_first_name'][$i] ?? '',
        'last_name'    => $old['veli_last_name'][$i] ?? '',
        'tc_no'        => $old['veli_tc_no'][$i] ?? '',
    ];
}
if (!$guardians) $guardians[] = [];

$tel     = trim((string) $institution['phone']);
$telHref = $tel !== '' ? Phone::telHref($tel) : '';
$steps   = [1 => 'Öğrenci', 2 => 'Okul', 3 => 'Veli', 4 => 'Onay'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Ön Kayıt Formu | <?= $e($kurum) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#1A2B4C">
    <meta name="color-scheme" content="light">
    <meta name="format-detection" content="telephone=no">
    <meta name="csrf-token" content="<?= $e(CSRF::token()) ?>">
    <meta name="bt-base" content="<?= $e($base) ?>">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="tr_TR">
    <meta property="og:site_name" content="<?= $e($kurum) ?>">
    <meta property="og:title" content="<?= $e($ogTitle) ?>">
    <meta property="og:description" content="<?= $e($ogDescription) ?>">
    <?php if ($ogUrl !== ''): ?><meta property="og:url" content="<?= $e($ogUrl) ?>"><?php endif; ?>
    <?php if ($ogImage !== ''): ?>
    <meta property="og:image" content="<?= $e($ogImage) ?>">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= $e($kurum) ?> logosu, Ön Kayıt Formu">
    <meta name="twitter:image" content="<?= $e($ogImage) ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $e($ogTitle) ?>">
    <meta name="twitter:description" content="<?= $e($ogDescription) ?>">
    <link rel="icon" type="image/png" href="<?= $e($base) ?>/assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="<?= $e($base) ?>/assets/icons/apple-touch-icon-180.png">
    <link rel="stylesheet" href="<?= $asset('/assets/on-kayit/form.css') ?>">
    <script>document.documentElement.className = 'js';</script>
</head>
<body>
<a class="atla" href="#okForm">Forma geç</a>

<header class="kapak">
    <div class="kapak-ic">
        <div class="kapak-kimlik">
            <svg class="kapak-s" viewBox="0 0 400 800" aria-hidden="true" focusable="false">
                <path class="kapak-s-alan" d="M200 -400A200 200 0 0 1 200 0A200 200 0 0 0 200 400A200 200 0 0 1 200 800A200 200 0 0 0 200 1200H1400V-400Z"/>
                <path class="kapak-s-cizgi" d="M200 -400A200 200 0 0 1 200 0A200 200 0 0 0 200 400A200 200 0 0 1 200 800A200 200 0 0 0 200 1200"/>
            </svg>
            <img class="kapak-logo" src="<?= $e($base) ?>/assets/Logo.png" alt="<?= $e($kurum) ?>" width="875" height="875">
            <div>
                <h1>Ön Kayıt Formu</h1>
                <p class="kapak-kurum"><?= $e($kurum) ?></p>
            </div>
        </div>
        <div class="kapak-giris">
            <p>Dört kısa adımda bilgilerinizi bize iletin, kayıt görüşmesi için sizi arayalım. TC kimlik numarası ve veli telefonu yanınızda olsun.</p>
            <?php if ($isWeb): ?>
            <p class="kapak-sure">Kaydınız, bilgileriniz kurumumuzca onaylandıktan sonra açılır.</p>
            <?php else: ?>
            <p class="kapak-sure">Bu link size özeldir ve bir kez kullanılır.<?php if ($expiresText !== ''): ?> Son kullanım: <strong><?= $e($expiresText) ?></strong><?php endif; ?></p>
            <?php endif; ?>
        </div>
        <?php if ($tel !== '' || trim((string) $institution['address']) !== ''): ?>
        <address class="kapak-iletisim">
            <?php if ($tel !== ''): ?><a href="tel:<?= $e($telHref) ?>"><?= $e(Phone::displayWithZero($tel)) ?></a><?php endif; ?>
            <?php if (trim((string) $institution['address']) !== ''): ?><span><?= $e($institution['address']) ?></span><?php endif; ?>
        </address>
        <?php endif; ?>
    </div>
</header>

<main class="sayfa">
    <nav class="adimlar" aria-label="Form adımları">
        <ol>
            <?php foreach ($steps as $n => $t): ?>
            <li><button type="button" data-adim-git="<?= $n ?>"<?= $n === 1 ? ' aria-current="step"' : ' disabled' ?>><span class="adim-no" aria-hidden="true"><?= $n ?></span><span class="adim-ad"><?= $e($t) ?></span></button></li>
            <?php endforeach; ?>
        </ol>
    </nav>

    <form id="okForm" method="POST" action="<?= $e($formAction) ?>" enctype="multipart/form-data">
        <?= CSRF::field() ?>

        <div class="bildirim" id="okBildirim" role="alert" tabindex="-1"<?= $err('general') === '' ? ' hidden' : '' ?>><p><?= $e($err('general')) ?></p></div>

        <!-- 1. Öğrenci -->
        <section class="adim is-aktif" data-adim="1" aria-labelledby="ad1">
            <h2 id="ad1" tabindex="-1">Öğrenci bilgileri</h2>
            <p class="adim-aciklama">Yıldızlı (<span class="req">*</span>) alanlar zorunludur.</p>
            <div class="fields">
                <?php
                $input('first_name', 'Ad', ['required' => true, 'maxlength' => 100, 'autocomplete' => 'given-name', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'enterkeyhint' => 'next']);
                $input('last_name', 'Soyad', ['required' => true, 'maxlength' => 100, 'autocomplete' => 'family-name', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'enterkeyhint' => 'next']);
                ?>
                <div class="form-group">
                    <label class="form-label" for="ok-tc_no">TC kimlik no <?= $req ?></label>
                    <input class="form-control" type="text" id="ok-tc_no" name="tc_no" value="<?= $e($val('tc_no')) ?>" required data-tc
                           inputmode="numeric" maxlength="11" pattern="[0-9]{11}" title="11 rakam" autocomplete="off" enterkeyhint="next"
                           aria-describedby="ok-tc_no-not ok-tc_no-hata"<?= $err('tc_no') !== '' ? ' aria-invalid="true"' : '' ?>>
                    <p class="form-warn" id="ok-tc_no-not" role="status" data-uyari></p>
                    <p class="form-error" id="ok-tc_no-hata" data-err-for="tc_no"><?= $e($err('tc_no')) ?></p>
                </div>
                <?php
                $input('phone', 'Cep telefonu', ['type' => 'tel', 'required' => true, 'inputmode' => 'numeric', 'placeholder' => '5xx xxx xx xx', 'autocomplete' => 'tel-national', 'enterkeyhint' => 'next']);
                $input('birth_date', 'Doğum tarihi', ['type' => 'date', 'required' => true, 'min' => (date('Y') - 80) . '-01-01', 'max' => date('Y-m-d'), 'autocomplete' => 'bday'], '', 'tam');
                ?>
            </div>

            <h3>Ek bilgiler <span class="opt">(isteğe bağlı)</span></h3>
            <div class="fields">
                <?php if (!empty($parentNamesReady)) {
                    $input('anne_adi', 'Anne adı', ['maxlength' => 100, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'enterkeyhint' => 'next']);
                    $input('baba_adi', 'Baba adı', ['maxlength' => 100, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'enterkeyhint' => 'next']);
                }
                $input('email', 'E-posta', ['type' => 'email', 'maxlength' => 150, 'inputmode' => 'email', 'autocomplete' => 'email', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'enterkeyhint' => 'done'], '', 'tam');
                $select('blood_type', 'Kan grubu', array_combine($bloods, $bloods));
                $choices('gender', 'Cinsiyet', ['female' => 'Kız', 'male' => 'Erkek'], 'secim-kutu');
                ?>
                <div class="form-group foto-grup tam">
                    <label class="form-label" for="ok-photo">Fotoğraf</label>
                    <div class="foto">
                        <span class="foto-onizleme" data-foto-onizleme aria-hidden="true">
                            <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="24" cy="18" r="8"/><path d="M9 42c1.6-8.6 7.4-13 15-13s13.4 4.4 15 13"/></svg>
                        </span>
                        <div class="foto-secim">
                            <input class="foto-input" type="file" id="ok-photo" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="ok-photo-ipucu ok-photo-hata">
                            <label class="btn btn-ikincil" for="ok-photo" data-foto-dugme>Fotoğraf seç</label>
                            <button type="button" class="link-btn" data-foto-kaldir hidden>Kaldır</button>
                            <p class="form-hint" id="ok-photo-ipucu" role="status">Yüzün net göründüğü bir fotoğraf. JPG, PNG ya da WebP, en çok 2 MB.</p>
                        </div>
                    </div>
                    <p class="form-error" id="ok-photo-hata" data-err-for="photo"><?= $e($err('photo')) ?></p>
                </div>
            </div>
        </section>

        <!-- 2. Okul -->
        <section class="adim" data-adim="2" aria-labelledby="ad2">
            <h2 id="ad2" tabindex="-1">Okul bilgileri</h2>
            <p class="adim-aciklama">Sınıf dışındakileri bildiğiniz kadar doldurmanız yeterli.</p>
            <div class="fields">
                <?php
                $select('school_grade', 'Okul sınıfı', array_combine($grades, $grades), '', true);
                $select('department_field', 'Alan', $defOptions('alan_bolum_dal'));
                $input('school_name', 'Okul adı', ['maxlength' => 150, 'data-okul-sec' => true, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'enterkeyhint' => 'next'],
                    $okulListesi ? 'Birkaç harf yazın, listeden seçin. Okulunuz listede yoksa adını yazmanız yeterli.' : '', 'tam');
                $choices('reference_source', 'Bizi nereden duydunuz?', OnKayit::PUBLIC_REFERENCES, 'tam');
                // Betikle: yalnız «Arkadaş Tavsiyesi» ve «Diğer» seçilince görünür, etiketi seçime göre değişir
                $input('reference_detail', 'Arkadaş tavsiyesiyse adı soyadı, diğerse açıklama', ['maxlength' => 100, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'enterkeyhint' => 'done',
                    'data-referans-ek' => json_encode(OnKayit::REFERENCE_DETAILS, JSON_UNESCAPED_UNICODE)], '', 'tam');
                ?>
            </div>
        </section>

        <!-- 3. Veli -->
        <section class="adim" data-adim="3" aria-labelledby="ad3">
            <h2 id="ad3" tabindex="-1">Veli bilgileri</h2>
            <p class="adim-aciklama">Kayıt görüşmesi için önce 1. veliyi ararız.</p>
            <p class="form-error form-error-genel" id="ok-guardians-hata" data-err-for="guardians" role="alert"><?= $e($err('guardians')) ?></p>
            <div data-veliler>
                <?php foreach ($guardians as $i => $g) $guardian($i, $g); ?>
            </div>
            <button type="button" class="btn btn-ikincil veli-ekle" data-veli-ekle>+ Veli ekle</button>
            <template id="veliSablon"><?php $guardian('__I__'); ?></template>
        </section>

        <!-- 4. Adres & Onay -->
        <section class="adim" data-adim="4" aria-labelledby="ad4">
            <h2 id="ad4" tabindex="-1">Adres ve onay</h2>
            <p class="adim-aciklama">Son adım. Bilgilerinizi kontrol edip formu gönderin.</p>
            <div class="fields">
                <?php
                $ilIlceCity     = array_key_exists('city', $old) ? $val('city') : IlIlce::DEFAULT_IL;
                $ilIlceDistrict = array_key_exists('district', $old) ? $val('district') : IlIlce::DEFAULT_ILCE;
                $ilIlceErrors   = $errors;
                $ilIlceId       = 'ok';
                require __DIR__ . '/../students/_il_ilce_fields.php';
                $input('address', 'Açık adres', ['type' => 'textarea', 'rows' => 2, 'maxlength' => 500, 'autocomplete' => 'street-address', 'autocapitalize' => 'characters'], '', 'tam');
                $input('health_notes', 'Bilmemiz gereken bir sağlık durumu var mı?', ['type' => 'textarea', 'rows' => 2, 'maxlength' => 1000, 'autocapitalize' => 'characters'], 'Alerji, kronik hastalık ya da düzenli ilaç gibi. Yoksa boş bırakın.', 'tam');
                ?>
                <div class="form-group onay-grup tam" data-saglik-onay>
                    <label class="onay">
                        <input type="checkbox" name="saglik_onay" value="1" id="ok-saglik_onay" aria-describedby="ok-saglik_onay-hata"<?= $val('saglik_onay') !== '' ? ' checked' : '' ?>>
                        <span><span class="jssiz">Sağlık bilgisi yazdıysanız: </span>Yazdığım sağlık bilgisinin, öğrencinin kurumdaki güvenliği için kaydedilmesine açık rıza veriyorum. <?= $req ?></span>
                    </label>
                    <p class="form-error" id="ok-saglik_onay-hata" data-err-for="saglik_onay"><?= $e($err('saglik_onay')) ?></p>
                </div>
            </div>

            <div class="ozet" data-ozet hidden>
                <h3>Bilgilerinizi kontrol edin</h3>
                <div data-ozet-icerik></div>
            </div>

            <div class="form-group onay-grup onay-kvkk">
                <label class="onay">
                    <input type="checkbox" name="kvkk_onay" value="1" id="ok-kvkk_onay" required aria-describedby="ok-kvkk_onay-hata"<?= $val('kvkk_onay') !== '' ? ' checked' : '' ?>>
                    <span><a href="<?= $e($base) ?>/kvkk" target="_blank" rel="noopener">KVKK Aydınlatma Metni</a>’ni okudum. Ön kayıt için verdiğim bilgilerin işlenmesini onaylıyorum. <?= $req ?></span>
                </label>
                <p class="form-error" id="ok-kvkk_onay-hata" data-err-for="kvkk_onay"><?= $e($err('kvkk_onay')) ?></p>
                <p class="form-hint">Öğrenci 18 yaşından küçükse formu velisiyle birlikte doldurmasını rica ederiz.</p>
            </div>
        </section>

        <div class="gecis">
            <button type="button" class="btn btn-ikincil" data-geri hidden>Geri</button>
            <button type="button" class="btn btn-ana" data-devam>Devam et</button>
            <button type="submit" class="btn btn-gonder" data-gonder>Formu gönder</button>
        </div>
        <p class="sr-only" role="status" data-durum></p>
    </form>
</main>

<footer class="alt">
    <p class="alt-ad"><?= $e($kurum) ?></p>
    <?php if (trim((string) $institution['address']) !== ''): ?><p><?= $e($institution['address']) ?></p><?php endif; ?>
    <?php if ($tel !== ''): ?><p><a href="tel:<?= $e($telHref) ?>"><?= $e(Phone::displayWithZero($tel)) ?></a></p><?php endif; ?>
    <?php if ($isWeb): ?><p>Hesabınız var mı? <a href="<?= $e($base) ?>/panel/giris">Giriş yapın</a></p><?php endif; ?>
</footer>

<?php if ($okulListesi): ?>
<script type="application/json" id="btOkulListe"><?= json_encode(['schools' => $okulListesi, 'can_add' => false], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= $asset('/assets/panel/js/school-picker.js') ?>"></script>
<?php endif; ?>
<script src="<?= $asset('/assets/panel/js/tr-upper.js') ?>"></script>
<script src="<?= $asset('/assets/panel/js/phone-input.js') ?>"></script>
<script src="<?= $asset('/assets/on-kayit/form.js') ?>" onerror="document.documentElement.className=''"></script>
</body>
</html>
