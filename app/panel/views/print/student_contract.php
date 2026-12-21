<?php
/**
 * Öğrenci Kayıt Sözleşmesi çıktısı (v68) — kurumun kâğıt sözleşmesinin sistem verisiyle dolu hali, A4 tek sayfa.
 * Beklenen: $doc (StudentContract::data), $auto (bool: açılınca yazdır), $back (öğrenci kartı yolu)
 * Yazdırma sayfası: tema yüklemez (ThemeLint::THEMELESS → views/print/).
 */
$h    = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = defined('APP_BASE') ? APP_BASE : '';
$s    = $doc['student'];
$g    = $doc['guardian'];
$f    = $doc['fee'];
$in   = $doc['institution'];
$inst = StudentContract::ARTICLE_INSTITUTION;
$mark = static fn(bool $on): string => '<span class="ring' . ($on ? ' on' : '') . '" aria-label="' . ($on ? 'işaretli' : 'boş') . '"></span>';
?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $h('Kayıt Sözleşmesi - ' . ($s['name'] !== '' ? $s['name'] : 'Öğrenci')) ?></title>
<style>
    @page { size: A4 portrait; margin: 8mm 10mm; }
    * { box-sizing: border-box; }
    html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { margin: 0; font-family: Arial, "Helvetica Neue", Helvetica, sans-serif; color: #111; background: #e2e8f0; }
    .sheet { background: #fff; width: 210mm; min-height: 297mm; margin: 14px auto; padding: 8mm 10mm; box-shadow: 0 2px 14px rgba(15,23,42,.18); }

    .head { display: flex; align-items: center; justify-content: center; gap: 7mm; margin-bottom: 4mm; }
    .head img { width: 30mm; height: 30mm; object-fit: contain; }
    .brand { line-height: 1.05; }
    .brand .l1 { font-size: 24pt; font-weight: 900; color: #1e2f5c; letter-spacing: .02em; }
    .brand .l2 { font-size: 17pt; color: #1e2f5c; letter-spacing: .03em; margin-top: 1mm; }
    .brand .addr { font-size: 11.5pt; color: #333; margin-top: 1.5mm; }
    .brand .tel { font-size: 19pt; font-weight: 900; color: #1e2f5c; margin-top: 1mm; letter-spacing: .03em; }

    .pair { display: flex; gap: 5mm; margin-bottom: 3.5mm; }
    .pair > table { flex: 1; }
    table.f { border-collapse: collapse; width: 100%; font-size: 9pt; table-layout: fixed; }
    table.f td { border: 1px solid #222; padding: 1.1mm 1.6mm; height: 6.4mm; vertical-align: middle; overflow-wrap: anywhere; }
    table.f td.k { font-weight: 700; width: 36%; white-space: nowrap; }
    table.f.r td.k { text-align: right; width: 34%; }
    table.f td.v { font-weight: 700; font-size: 9.5pt; }
    table.f td.v.small { font-size: 8pt; line-height: 1.15; }
    .ring { display: inline-block; width: 4.2mm; height: 4.2mm; border: 1.3px solid #111; border-radius: 50%; vertical-align: -1mm; margin: 0 4mm 0 1.2mm; }
    .ring.on { background: #111; box-shadow: inset 0 0 0 .7mm #fff; }

    table.fee { border-collapse: collapse; width: 100%; font-size: 9.5pt; table-layout: fixed; }
    table.fee th { border: 1px solid #222; padding: 1.2mm 2mm; font-style: italic; font-weight: 800; text-align: left; }
    table.fee th + th { text-align: center; }
    table.fee td { border: 1px solid #222; height: 9mm; text-align: center; font-weight: 700; font-size: 10.5pt; }

    h1 { text-align: center; font-size: 14pt; margin: 4mm 0 3mm; letter-spacing: .03em; }
    .art { font-size: 8.6pt; line-height: 1.3; text-align: justify; }
    .art p { margin: 0 0 1.6mm; }
    .art .sub { margin-left: 9mm; }
    .art .ttl { font-weight: 700; margin-left: 4mm; }
    .art .ind { text-indent: 9mm; }
    .decl { text-align: center; font-weight: 700; font-size: 9pt; margin: 3mm 0 2.5mm; }
    .sign { break-inside: avoid; display: flex; justify-content: space-between; text-align: center; font-size: 9pt; gap: 4mm; }
    .sign div { flex: 1; }
    .sign .who { font-weight: 700; margin-bottom: 1.2mm; }
    .sign .nm { font-weight: 700; min-height: 4.5mm; font-size: 9pt; }
    .sign .cap { color: #333; margin-top: 1mm; font-size: 8.5pt; }

    .bar { text-align: center; margin: 14px auto 0; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }
    .bar a, .bar button { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; text-decoration: none; cursor: pointer; }
    .bar button.primary { background: #0f2d5c; color: #fff; border-color: #0f2d5c; }
    .bar .note { flex-basis: 100%; font-size: 12px; color: #475569; }
    @media print {
        body { background: #fff; }
        .sheet { margin: 0; box-shadow: none; width: auto; min-height: 0; padding: 0; }
        .bar { display: none; }
    }
    @media screen and (max-width: 820px) {
        .sheet { width: auto; min-height: 0; margin: 8px; padding: 5mm; }
        .pair { flex-direction: column; }
    }
</style>
</head>
<body>
<div class="bar">
    <button type="button" class="primary" onclick="window.print()">Yazdır / PDF</button>
    <a href="<?= $h($base . $back) ?>">Öğrenci kartına dön</a>
    <span class="note">Yazdırma penceresinde kâğıt A4, «Üstbilgi ve altbilgi» kapalı, ölçek «Varsayılan» olmalı.</span>
</div>

<div class="sheet">
    <div class="head">
        <img src="<?= $h($base) ?>/assets/Logo.png" alt="">
        <div class="brand">
            <div class="l1"><?= $h($in['line1']) ?></div>
            <?php if ($in['line2'] !== ''): ?><div class="l2"><?= $h($in['line2']) ?></div><?php endif; ?>
            <div class="addr"><?= $h($in['address']) ?></div>
            <div class="tel"><?= $h($in['phone']) ?></div>
        </div>
    </div>

    <div class="pair">
        <table class="f">
            <tr><td class="k">TC NO:</td><td class="v"><?= $h($s['tc']) ?></td></tr>
            <tr><td class="k">AD SOYAD:</td><td class="v"><?= $h($s['name']) ?></td></tr>
            <tr><td class="k">DOĞUM TARİHİ:</td><td class="v"><?= $h($s['birth_date']) ?></td></tr>
            <tr><td class="k">ANNE ADI:</td><td class="v"><?= $h($s['anne']) ?></td></tr>
            <tr><td class="k">BABA ADI:</td><td class="v"><?= $h($s['baba']) ?></td></tr>
            <tr><td class="k">ÖĞRENCİ TELEFON:</td><td class="v"><?= $h($s['phone']) ?></td></tr>
            <tr><td class="k">OKULU:</td><td class="v<?= mb_strlen($s['school'], 'UTF-8') > 34 ? ' small' : '' ?>"><?= $h($s['school']) ?></td></tr>
            <tr><td class="k">SINIFI / ALAN:</td><td class="v"><?= $h($s['grade']) ?></td></tr>
        </table>
        <table class="f r">
            <tr><td class="k">YAKINLIĞI:</td><td class="v"><?= $h($g['relation']) ?></td></tr>
            <tr><td class="k">VELİ TC NO:</td><td class="v"><?= $h($g['tc']) ?></td></tr>
            <tr><td class="k">VELİ AD SOYAD:</td><td class="v"><?= $h($g['name']) ?></td></tr>
            <tr><td class="k">VELİ TELEFON:</td><td class="v"><?= $h($g['phone']) ?></td></tr>
            <tr><td class="k">VELİ TELEFON 2:</td><td class="v"><?= $h($g['phone2']) ?></td></tr>
            <tr><td class="k">ADRES:</td><td class="v<?= mb_strlen($g['address'], 'UTF-8') > 40 ? ' small' : '' ?>"><?= $h($g['address']) ?></td></tr>
            <tr><td class="k">DÖNEM:</td><td class="v">YAZ<?= $mark($doc['season']['yaz']) ?>KIŞ<?= $mark($doc['season']['kis']) ?></td></tr>
            <tr><td class="k">TARİH:</td><td class="v"><?= $h($doc['date']) ?></td></tr>
        </table>
    </div>

    <div class="pair">
        <table class="fee">
            <tr><th>KAYNAK BEDELİ</th><th>KURS ÜCRETİ</th></tr>
            <tr><td><?= $h($f['kaynak']) ?></td><td><?= $h($f['kurs']) ?></td></tr>
        </table>
        <table class="fee">
            <tr><th>TAKSİT SAYISI</th><th>TOPLAM TUTAR</th></tr>
            <tr><td><?= $h($f['installments']) ?></td><td><?= $h($f['total']) ?></td></tr>
        </table>
    </div>

    <h1>ÖĞRENCİ KAYIT SÖZLEŞMESİ</h1>

    <div class="art">
        <p><b>1.</b> Öğrenci, Milli Eğitim Bakanlığı'nın Özel Öğretim Kurumları Kanunu Yönergeleri ve Kurs Disiplin Yönetmeliğine harfiyen uymak zorundadır.</p>
        <p><b>2.</b> <?= $h($inst) ?>'nun eğitim - öğretim yaptığı şube binalarına müstehcen içerikli sesli, sessiz, görüntülü ve yazılı yayınlar getiremez. Hiçbir şekilde siyasi propaganda yapamaz.</p>
        <p><b>3.</b> <?= $h($inst) ?>'nun Eğitim - Öğretim yaptığı şube binalarına alkollü giremez, bina içinde alkollü içecek ve sigara kullanamaz.</p>
        <p><b>4.</b> <?= $h($inst) ?>'nun eğitim - öğretim yaptığı şube binalarına, demirbaşlarına veya diğer araçlara zarar veremez. Aksi halde zararı, günün koşullarına göre öğrenci veya velisi karşılamakla yükümlüdür.</p>
        <p><b>5.</b> <?= $h($inst) ?>'ndaki kurslardan herhangi birine kayıt yaptıran öğrencilerin, aşağıda belirtilen nedenler dışında kayıt sildirmeyi istemeleri halinde, yıllık ilan edilen liste fiyatı üzerinden devam ettiği programın tüm ücretini (süre + yayın ücreti + yaz kursu) sözleşme şartları içinde ödemekle yükümlüdür.</p>
        <p class="ttl">Kayıt Silme Koşulları (5580 Sayılı MEB. Özel Öğretim Kurumları Yönetmeliği):</p>
        <p class="sub">a) Öğrencinin sağlık sorunları nedeniyle, dönem sonuna kadar kursa devam edemeyecek durumda olması (Resmi rapor çerçevesinde),</p>
        <p class="sub">b) Öğrenci velisinin, öğrenciyi kurumda okutamayacak duruma düşmesi (iflas, İşten Uzaklaştırılma vb. durumların resmi makamlarca belgelendirilmesi ile),</p>
        <p class="sub">c) Öğrenci velisinin tayin ya da diğer nedenlerle il değiştirmesi (Resmi makamlarca belgelendirilmesi ile),</p>
        <p class="sub">d) Kurumun öğretime başlamadan önceki bir tarihte, öğrencinin ayrılmak istediğini Kurum Müdürlüğüne bir dilekçe ile ibraz etmesi.</p>
        <p class="ind">Yukarıda belirlenen koşulların oluşması durumunda; kayıt sözleşmesine göre anlaşma yapılan kurs ücretinin kuruma devam ettiği süre ve aldığı yayın materyalinin dışında, geri kalan kısmı, öğrenci ya da velisinden talep edilmez.</p>
        <p><b>6.</b> Kurumumuzca her yıl yapılmakta olan Bilge Tercih Bursluluk Sınavlarında (SBS), öğrencilere kazandıkları çeşitli derecelerde eğitim indirim oranları burs olarak verilmektedir. Bu oranların ve kaç kişiye verileceğinin, ne kadar süre ile geçerli olacağının tespitinde Kurum Yönetimimiz tek taraflı olarak sorumludur ve yetkilidir. Bursların sene içinde tek taraflı olarak feshine yine Kurum Yönetimimiz yetkilidir. Ancak, 5. maddede belirtilen nedenlerden dolayı ayrılan öğrencinin bursu kesilir ve herhangi bir ücret iadesi yapmaz, burs dışında almış olduğu materyalleri ya da eşdeğeri bedeli tam ve eksiksiz olarak iade eder. Yayınlardan ve aldığı eğitimden dolayı herhangi bir bedel ödemez. Ancak mazeretsiz ayrılan öğrenci, kazandığı tüm hakları indirimsiz bedelleri üzerinden hesaplanan rakamlarla ödemekle yükümlüdür. Kurum Yönetimi, öğrencilerin fotoğraf ve görüntüleri ile video görüntülerini herhangi bir bedel talep edilmeden kullanabilir. Bu konuda öğrenci ve veli tam anlamıyla izin verdiğini şimdiden kabul ve beyan eder.</p>
        <p><b>7.</b> İşbu sözleşme bu madde ile birlikte 7 (yedi) maddeden ibaret olup ihtilaf halinde T.C. Yerel Mahkemeleri yetkilidir.</p>
    </div>

    <div class="decl">Yukarıdaki şartları okuduğumu ve hiçbir baskı altında kalmadan tamamen kendi rızamla kabul ettiğimi beyan ederim.</div>

    <div class="sign">
        <div><div class="who">VELİ</div><div class="nm"><?= $h($g['name']) ?></div><div class="cap">AD-SOYAD / İMZA</div></div>
        <div><div class="who">ÖĞRENCİ</div><div class="nm"><?= $h($s['name']) ?></div><div class="cap">AD-SOYAD / İMZA</div></div>
        <div><div class="who">KURUM YETKİLİSİ</div><div class="nm"></div><div class="cap">AD-SOYAD / UNVAN / İMZA</div></div>
    </div>
</div>
<?php if (!empty($auto)): ?>
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 350); });</script>
<?php endif; ?>
</body>
</html>
