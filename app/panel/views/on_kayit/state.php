<?php
/**
 * Ön kayıt linkinin form dışındaki ekranları (halka açık, kendi başına sayfa).
 *
 * Değişkenler: $state ('yok' | 'suresi_doldu' | 'kullanildi' | 'iptal' | 'tesekkur'), $institution, $base,
 * $firstName (yalnız tesekkur), $ogUrl, $ogImage, $ogTitle, $ogDescription.
 */
$base        = (string) ($base ?? (defined('APP_BASE') ? APP_BASE : ''));
$state       = (string) ($state ?? 'yok');
$institution = (is_array($institution ?? null) ? $institution : []) + ['name' => '', 'phone' => '', 'email' => '', 'address' => '', 'web' => ''];
$kurum       = trim((string) $institution['name']) !== '' ? trim((string) $institution['name']) : 'Bilge Tercih Eğitim Kurumu';
$ogTitle       = (string) ($ogTitle ?? ('Ön Kayıt Formu | ' . $kurum));
$ogDescription = (string) ($ogDescription ?? 'Ön kayıt bilgilerinizi bu formla bize iletin.');
$ogUrl         = (string) ($ogUrl ?? '');
$ogImage       = (string) ($ogImage ?? '');
if (!class_exists('Phone')) {
    require_once APP_ROOT . '/core/Phone.php';
}

$e     = static fn($v): string => htmlspecialchars(is_scalar($v) ? (string) $v : '', ENT_QUOTES, 'UTF-8');
$asset = static fn(string $path): string => $e($base . $path . '?v=' . (int) @filemtime(APP_ROOT . $path));

/** «ELİF NAZ» → «Elif Naz» (kayıtlar BÜYÜK HARF; Türkçe I/İ korunur) */
$hitap = implode(' ', array_map(
    static fn(string $w): string => mb_substr($w, 0, 1) . mb_strtolower(strtr(mb_substr($w, 1), ['İ' => 'i', 'I' => 'ı']), 'UTF-8'),
    preg_split('/\s+/u', trim((string) ($firstName ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: []
));

$tel     = trim((string) $institution['phone']);
$telHref = $tel !== '' ? Phone::telHref($tel) : '';
$waNo    = Phone::intl($tel); // sabit hatta WhatsApp düğmesi çıkmaz

$screens = [
    'yok' => [
        'Bu link açılamadı',
        'Link eksik kopyalanmış olabilir. WhatsApp’ta size gönderilen mesajdaki linke yeniden dokunun. Yine açılmazsa bizden yeni bir link isteyin.',
        'Merhaba, ön kayıt formu linkim açılmıyor. Yeni bir link gönderebilir misiniz?',
    ],
    'suresi_doldu' => [
        'Bu linkin süresi doldu',
        'Kişisel bilgilerinizi korumak için ön kayıt linkleri sınırlı süre açık kalır. Bizden yeni bir link isteyin, formu onunla doldurun.',
        'Merhaba, ön kayıt formu linkimin süresi dolmuş. Yeni bir link gönderebilir misiniz?',
    ],
    'kullanildi' => [
        'Bu form daha önce gönderildi',
        'Her link bir kez kullanılır ve bu linkle doldurulan form bize ulaştı. Yeniden doldurmanız gerekmez. Değiştirmek istediğiniz bir bilgi varsa bize yazın ya da bizi arayın.',
        'Merhaba, gönderdiğim ön kayıt formuyla ilgili yazıyorum.',
    ],
    'iptal' => [
        'Bu link artık kullanılmıyor',
        'Size yeni bir link göndermiş olabiliriz. WhatsApp’taki son mesajımıza bakın. Bulamazsanız bizden yeni bir link isteyin.',
        'Merhaba, ön kayıt formu linkim artık açılmıyor. Yeni bir link gönderebilir misiniz?',
    ],
    'tesekkur' => [
        $hitap !== '' ? 'Teşekkürler, ' . $hitap : 'Teşekkürler',
        'Ön kayıt formunuz bize ulaştı.',
        'Merhaba, gönderdiğim ön kayıt formuyla ilgili yazıyorum.',
    ],
];
if (!isset($screens[$state])) $state = 'yok';
[$title, $text, $waText] = $screens[$state];
$tesekkur  = $state === 'tesekkur';
$yeniLink  = in_array($state, ['yok', 'suresi_doldu', 'iptal'], true);
$waUrl     = $waNo !== null ? 'https://wa.me/' . $waNo . '?text=' . rawurlencode($waText) : '';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $e($tesekkur ? 'Formunuz ulaştı' : $title) ?> | <?= $e($kurum) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#1A2B4C">
    <meta name="color-scheme" content="light">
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
    <meta name="twitter:image" content="<?= $e($ogImage) ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $e($ogTitle) ?>">
    <meta name="twitter:description" content="<?= $e($ogDescription) ?>">
    <link rel="icon" type="image/png" href="<?= $e($base) ?>/assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="<?= $e($base) ?>/assets/icons/apple-touch-icon-180.png">
    <link rel="stylesheet" href="<?= $asset('/assets/on-kayit/form.css') ?>">
</head>
<body class="durum durum-<?= $e($state) ?>">

<header class="kapak">
    <div class="kapak-ic">
        <div class="kapak-kimlik">
            <svg class="kapak-s" viewBox="0 0 400 800" aria-hidden="true" focusable="false">
                <path class="kapak-s-alan" d="M200 -400A200 200 0 0 1 200 0A200 200 0 0 0 200 400A200 200 0 0 1 200 800A200 200 0 0 0 200 1200H1400V-400Z"/>
                <path class="kapak-s-cizgi" d="M200 -400A200 200 0 0 1 200 0A200 200 0 0 0 200 400A200 200 0 0 1 200 800A200 200 0 0 0 200 1200"/>
            </svg>
            <img class="kapak-logo" src="<?= $e($base) ?>/assets/Logo.png" alt="" width="875" height="875">
            <div>
                <h1><?= $e($kurum) ?></h1>
                <p class="kapak-kurum">Ön kayıt</p>
            </div>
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
    <h2><?= $e($title) ?></h2>
    <p class="durum-metin"><?php if ($tesekkur): ?><svg class="durum-tik" viewBox="0 0 28 28" aria-hidden="true"><circle cx="14" cy="14" r="14"/><path d="m8 14.5 4.2 4.2L20.4 10"/></svg><?php endif; ?><?= $e($text) ?></p>

    <?php if ($tesekkur): ?>
    <ol class="sonraki">
        <li><strong>Bilgilerinizi inceleriz</strong>Eksik ya da anlaşılmayan bir şey varsa size sorarız.</li>
        <li><strong>Sizi ararız</strong>Yazdığınız veli telefonundan ulaşıp görüşme için uygun zamanı birlikte belirleriz.</li>
        <li><strong>Kayıt görüşmesi yaparız</strong>Program, ders saatleri ve ücret konusunda sorularınızı yanıtlarız. Kesin kayıt bu görüşmede tamamlanır.</li>
    </ol>
    <p class="durum-not">Bu form bir ön kayıttır, kesin kayıt yerine geçmez. Bu sayfayı kapatabilirsiniz.</p>
    <?php endif; ?>

    <?php if ($tel !== ''): ?>
    <div class="gecis">
        <?php if ($waUrl !== ''): ?>
        <a class="btn <?= $tesekkur ? 'btn-ikincil' : 'btn-ana' ?>" href="<?= $e($waUrl) ?>" rel="noopener noreferrer"><?= $yeniLink ? 'WhatsApp’tan yeni link isteyin' : 'WhatsApp’tan yazın' ?></a>
        <?php endif; ?>
        <a class="btn <?= $waUrl === '' && !$tesekkur ? 'btn-ana' : 'btn-ikincil' ?>" href="tel:<?= $e($telHref) ?>">Bizi arayın: <?= $e(Phone::displayWithZero($tel)) ?></a>
    </div>
    <?php endif; ?>
</main>

<footer class="alt">
    <p class="alt-ad"><?= $e($kurum) ?></p>
    <?php if (trim((string) $institution['address']) !== ''): ?><p><?= $e($institution['address']) ?></p><?php endif; ?>
</footer>

</body>
</html>
