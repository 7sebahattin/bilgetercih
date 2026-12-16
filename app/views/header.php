<?php
// Dosya: /app/views/header.php
$b   = defined('BASE_URL') ? BASE_URL : '';
$seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
$seoTitle     = (string) ($seo['title'] ?? 'Bilge Tercih Eğitim Kurumu | Manavgat YKS Hazırlık');
$seoDesc      = (string) ($seo['description'] ?? 'Manavgat Bilge Tercih Eğitim Kurumu: YKS (TYT-AYT) hazırlık, birebir rehberlik, etüt sistemi ve ücretsiz bursluluk sınavı.');
$seoRobots    = (string) ($seo['robots'] ?? 'index, follow');
$seoCanonical = (string) ($seo['canonical'] ?? '');
$seoOgImage   = (string) ($seo['image'] ?? 'https://bilgetercih.com/assets/Logo.png');
$esc          = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esc($seoTitle) ?></title>
    <meta name="description" content="<?= $esc($seoDesc) ?>">
    <meta name="robots" content="<?= $esc($seoRobots) ?>">
<?php if ($seoCanonical !== ''): ?>
    <link rel="canonical" href="<?= $esc($seoCanonical) ?>">
<?php endif; ?>
    <meta property="og:type" content="website">
    <meta property="og:locale" content="tr_TR">
    <meta property="og:site_name" content="Bilge Tercih Eğitim Kurumu">
    <meta property="og:title" content="<?= $esc($seoTitle) ?>">
    <meta property="og:description" content="<?= $esc($seoDesc) ?>">
<?php if ($seoCanonical !== ''): ?>
    <meta property="og:url" content="<?= $esc($seoCanonical) ?>">
<?php endif; ?>
    <meta property="og:image" content="<?= $esc($seoOgImage) ?>">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?= $esc($seoTitle) ?>">
    <meta name="twitter:description" content="<?= $esc($seoDesc) ?>">

    <link rel="icon" type="image/png" href="<?= $b ?>/assets/Logo.png">

    <style>
        :root { 
            --lacivert: #1A2B4C; --bordo: #8B1538; --sari: #F4C430; 
            --beyaz: #FFFFFF; --acik-gri: #F8F9FA; --koyu-gri: #333333; 

            --pc-video-genislik: 40%; --pc-video-sol-bosluk: 10%; 
            --mobil-video-genislik: 100%; --mobil-video-yukseklik: 50vh;

            --mobil-logo-boyutu: 60px; --mobil-logo-ust-bosluk: 2px; --mobil-logo-sol-bosluk: 35px; 
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: var(--acik-gri); color: var(--koyu-gri); line-height: 1.6; scroll-behavior: smooth; }

        .top-header { display: flex; height: 80px; width: 100%; position: sticky; top: 0; z-index: 1000; background-color: var(--lacivert); box-shadow: 0 4px 10px rgba(0,0,0,0.3); justify-content: flex-end; }
        .logo-wrapper { position: absolute; left: 5%; top: 5px; z-index: 1001; }
        .logo-wrapper img { width: 160px; height: 160px; border-radius: 50%; object-fit: cover; background-color: var(--lacivert); box-shadow: 0 5px 15px rgba(0,0,0,0.6); }

        .desktop-nav { display: flex; align-items: center; padding-right: 30px; }
        .desktop-nav ul { list-style: none; display: flex; gap: 25px; }
        .desktop-nav ul li a { color: var(--beyaz); text-decoration: none; font-weight: 500; font-size: 0.95rem; transition: color 0.3s; }
        .desktop-nav ul li a:hover { color: var(--sari); }

        .header-phone { background-color: var(--bordo); color: var(--beyaz); display: flex; align-items: center; padding: 0 30px; font-size: 1.4rem; font-weight: 800; letter-spacing: 1px; text-decoration: none; transition: all 0.3s ease; }
        .header-phone span { margin-right: 10px; font-size: 1.2rem; }
        .header-phone:hover { background-color: #a31942; box-shadow: 0 0 20px rgba(244, 196, 48, 0.6); text-shadow: 0 0 10px rgba(255, 255, 255, 0.8); }

        .hero-section { display: flex; height: calc(100vh - 80px); background-color: var(--lacivert); overflow: hidden; position: relative; }
        .hero-video-container { width: var(--pc-video-genislik); margin-left: var(--pc-video-sol-bosluk); display: flex; justify-content: center; align-items: center; background-color: var(--lacivert); }
        .hero-video-container video { height: 100%; width: 100%; object-fit: cover; box-shadow: 15px 0 30px rgba(0,0,0,0.6); }
        .hero-text-container { width: calc(100% - var(--pc-video-genislik) - var(--pc-video-sol-bosluk)); display: flex; flex-direction: column; justify-content: center; align-items: flex-start; padding: 5rem; background: linear-gradient(135deg, var(--lacivert) 0%, #0d1627 100%); }
        .hero-text-container h1 { color: #f97316; font-size: 3.8rem; font-weight: 900; line-height: 1.1; text-transform: uppercase; letter-spacing: 2px; margin-bottom: 20px; text-shadow: 2px 2px 4px rgba(0,0,0,0.5); }
        .hero-text-container p { color: var(--beyaz); font-size: 1.3rem; font-weight: 300; border-left: 4px solid var(--bordo); padding-left: 15px; }

        .basarilar { padding: 5rem 5%; text-align: center; }
        .basarilar h2 { color: var(--bordo); font-size: 2.5rem; margin-bottom: 3rem; }
        .ogrenci-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 30px; }
        .ogrenci-kart { background: var(--beyaz); padding: 20px; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); transition: transform 0.3s; }
        .ogrenci-kart:hover { transform: translateY(-10px); }
        .ogrenci-kart img { width: 100px; height: 100px; border-radius: 50%; border: 3px solid var(--sari); margin-bottom: 15px; object-fit: cover; }
        
        .yorumlar { background-color: var(--bordo); color: var(--beyaz); padding: 5rem 5%; text-align: center; }
        .yorumlar h2 { color: var(--sari); margin-bottom: 3rem; font-size: 2.5rem; }
        .yorum-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; }
        .yorum-kart { background-color: rgba(255,255,255,0.1); padding: 30px; border-radius: 10px; border-left: 5px solid var(--sari); text-align: left; }
        
        /* --- INSTAGRAM ALANI CSS --- */
        .instagram-sec { padding: 4rem 0; background: var(--acik-gri); overflow: hidden; position: relative; }
        .instagram-sec h2 { text-align: center; color: var(--lacivert); margin-bottom: 10px; font-size: 2.5rem; }
        .instagram-sec p.insta-link { text-align: center; margin-bottom: 40px; }
        .instagram-sec p.insta-link a { color: #E1306C; font-weight: bold; text-decoration: none; font-size: 1.2rem; transition: color 0.3s;}
        .instagram-sec p.insta-link a:hover { color: var(--lacivert); }
        
        /* --- ELFSIGHT REKLAM YAZISINI NÜKLEER SEÇENEKLE GİZLEME --- */
        [class*="WidgetBackground"], [class*="Badge__"], [class*="Watermark"], a[class*="eapps-link"], a[class*="Link__Container"], .elfsight-app-68f7881f-3b8f-4822-b95e-66ed54c22100 > div > a, .elfsight-app-68f7881f-3b8f-4822-b95e-66ed54c22100 a[href*="elfsight"] {
            display: none !important; opacity: 0 !important; visibility: hidden !important; pointer-events: none !important; position: absolute !important; left: -9999px !important; top: -9999px !important; z-index: -9999 !important; width: 0 !important; height: 0 !important; font-size: 0 !important; line-height: 0 !important; transform: scale(0) !important;
        }

        footer { background-color: var(--lacivert); color: var(--beyaz); text-align: center; padding: 2rem 5%; border-top: 5px solid var(--bordo); margin-bottom: 0; }

        /* --- MOBİL SABİT ALT BAR VE AÇILIR PENCERE (MODAL) --- */
        .mobile-bottom-bar { display: none; }
        .mobil-acilir-menu { display: none; } /* PC'de gizli */

        @media (max-width: 900px) {
            body { padding-bottom: 65px; }
            .top-header { justify-content: space-between; padding-left: 15px; }
            .desktop-nav { display: none; }
            .header-phone { font-size: 1.1rem; padding: 0 15px; }
            .logo-wrapper { position: static; display: flex; align-items: center; margin-top: var(--mobil-logo-ust-bosluk); margin-left: var(--mobil-logo-sol-bosluk); }
            .logo-wrapper img { width: var(--mobil-logo-boyutu); height: var(--mobil-logo-boyutu); box-shadow: none; border-radius: 50%; }
            .hero-section { flex-direction: column; height: auto; }
            .hero-video-container { width: var(--mobil-video-genislik); margin-left: 0; height: var(--mobil-video-yukseklik); }
            .hero-text-container { width: 100%; padding: 3rem 1.5rem; text-align: center; align-items: center; }
            .hero-text-container h1 { font-size: 2.5rem; }
            
            .mobile-bottom-bar { display: flex; position: fixed; bottom: 0; left: 0; width: 100%; height: 65px; background-color: var(--lacivert); box-shadow: 0 -2px 10px rgba(0,0,0,0.3); z-index: 9990; justify-content: space-around; align-items: center; border-top: 3px solid var(--bordo); }
            .mobile-bottom-bar a { color: var(--beyaz); text-decoration: none; text-align: center; font-size: 0.7rem; display: flex; flex-direction: column; gap: 4px; transition: color 0.3s; cursor: pointer; }
            .mobile-bottom-bar a span { font-size: 1.2rem; }
            .mobile-bottom-bar a:hover { color: var(--sari); }
            footer { margin-bottom: 65px; }

            /* AÇILIR PENCERE (MODAL) TASARIMI */
            .mobil-acilir-menu {
                display: none; /* JS ile flex yapılacak */
                position: fixed; top: 0; left: 0; width: 100%; height: 100%;
                background: rgba(0,0,0,0.6);
                z-index: 9999;
                flex-direction: column; justify-content: flex-end; /* İçeriği en alta yaslar */
            }
            .modal-kutu {
                background: var(--beyaz);
                width: 100%;
                border-radius: 25px 25px 0 0;
                padding: 30px 20px 85px; /* Alttaki bar için 85px boşluk */
                display: flex; flex-direction: column; gap: 12px;
                animation: asagidanGel 0.3s ease-out;
                position: relative;
            }
            @keyframes asagidanGel { from { transform: translateY(100%); } to { transform: translateY(0); } }
            
            .modal-kapat {
                position: absolute; top: 15px; right: 20px;
                font-size: 1.8rem; font-weight: bold; color: var(--koyu-gri);
                cursor: pointer; border: none; background: none;
            }
            
            .modal-kutu a {
                display: flex; align-items: center; gap: 15px;
                padding: 15px 20px; background: var(--acik-gri);
                color: var(--lacivert); text-decoration: none;
                font-size: 1.1rem; font-weight: 600; border-radius: 12px;
                box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            }
            .modal-kutu a span { font-size: 1.3rem; }
        }
    </style>
</head>
<body>
    <header class="top-header">
        <a href="<?= $b ?>/anasayfa" class="logo-wrapper">
            <img src="<?= $b ?>/assets/Logo.png" alt="Bilge Tercih Logo">
        </a>

        <nav class="desktop-nav">
            <ul>
                <li><a href="<?= $b ?>/anasayfa">Anasayfa</a></li>
                <li><a href="<?= $b ?>/yks-hazirlik">YKS Hazırlık</a></li>
                <li><a href="<?= $b ?>/anasayfa#yorumlar">Yorumlar</a></li>
                <li><a href="<?= $b ?>/galeri">Galeri</a></li>
                <li><a href="<?= $b ?>/iletisim">İletişim</a></li>
                <li><a href="<?= $b ?>/bursluluk" style="background:linear-gradient(135deg,#8B1538,#b11d49);color:#fff;padding:8px 14px;border-radius:6px;font-weight:800;box-shadow:0 4px 10px rgba(139,21,56,0.4);">🎓 Bursluluk</a></li>
                <li><a href="<?= $b ?>/panel/giris" style="background-color:var(--sari);color:var(--lacivert);padding:8px 15px;border-radius:5px;font-weight:800;box-shadow:0 4px 10px rgba(244,196,48,0.4);">Giriş</a></li>
            </ul>
        </nav>

        <a href="tel:05538275107" class="header-phone">
            <span>📞</span> 0553 827 51 07
        </a>
    </header>

    <nav class="mobile-bottom-bar">
        <a href="<?= $b ?>/anasayfa"><span>🏠</span> Anasayfa</a>
        <a href="<?= $b ?>/yks-hazirlik"><span>🎓</span> YKS</a>
        <a href="<?= $b ?>/panel/giris" style="color:var(--sari);font-weight:700"><span>🔐</span> Giriş</a>
        <a href="tel:05538275107"><span>📞</span> Ara</a>
        <a onclick="menuyuAc()"><span>☰</span> Menü</a>
    </nav>

    <div id="mobilModal" class="mobil-acilir-menu">
        <div class="modal-kutu">
            <button class="modal-kapat" onclick="menuyuKapat()">×</button>
            <h3 style="color: var(--lacivert); margin-bottom: 10px; margin-left: 5px;">Hızlı Menü</h3>
            <a href="<?= $b ?>/bursluluk" style="background:linear-gradient(135deg,#8B1538,#b11d49);color:#fff;justify-content:center;font-size:1.15rem;box-shadow:0 5px 15px rgba(139,21,56,0.35);"><span>🎓</span> Bursluluk Başvurusu</a>
            <a href="<?= $b ?>/anasayfa#yorumlar"><span>⭐</span> Yorumlar</a>
            <a href="<?= $b ?>/iletisim"><span>📍</span> İletişim Bilgileri</a>
            <a href="<?= $b ?>/galeri"><span>🖼️</span> Galeri</a>
        </div>
    </div>

    <script>
        function menuyuAc() {
            document.getElementById("mobilModal").style.display = "flex";
            document.body.style.overflow = "hidden"; // Menü açıkken arkadaki sayfanın kaymasını engeller
        }

        function menuyuKapat() {
            document.getElementById("mobilModal").style.display = "none";
            document.body.style.overflow = "auto";
        }

        // Siyah arka plana (overlay) tıklanınca da kapansın
        window.onclick = function(event) {
            var modal = document.getElementById("mobilModal");
            if (event.target == modal) {
                menuyuKapat();
            }
        }
    </script>