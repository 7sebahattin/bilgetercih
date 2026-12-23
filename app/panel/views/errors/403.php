<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= !empty($mobile) ? 'Telefondan Kapalı' : 'Yetkisiz Erişim — 403' ?></title>
    <link rel="icon" type="image/png" href="/assets/Logo.png">
    <style>
        body { font-family: sans-serif; background:#f9fafb; display:flex; align-items:center; justify-content:center; min-height:100vh; margin:0; }
        .box { text-align:center; padding:3rem 2rem; }
        .code { font-size:5rem; font-weight:800; color:#dc2626; line-height:1; }
        h1 { font-size:1.5rem; color:#1f2937; margin:.5rem 0; }
        p  { color:#6b7280; margin-bottom:1.5rem; }
        a  { background:#2563eb; color:#fff; padding:.65rem 1.5rem; border-radius:8px; text-decoration:none; font-weight:600; }
        a:hover { background:#1d4ed8; }
    </style>
</head>
<body>
<div class="box">
<?php if (!empty($mobile)): /* v118: bölüm bu hesapta telefondan kapalı */ ?>
    <h1>Bu bölüm telefondan kapalı</h1>
    <p>Bu bölümü yalnız bilgisayardan açabilirsiniz. Telefondan da gerekiyorsa yöneticinize başvurun.</p>
<?php else: ?>
    <div class="code">403</div>
    <h1>Yetkisiz Erişim</h1>
    <p>Bu sayfayı görüntülemek için gerekli yetkiye sahip değilsiniz.</p>
<?php endif; ?>
    <a href="<?= defined('APP_BASE') ? APP_BASE : '' ?>/panel">Ana Sayfaya Dön</a>
</div>
</body>
</html>
