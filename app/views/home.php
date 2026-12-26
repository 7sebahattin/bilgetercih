<?php
// Dosya: /app/views/home.php
$b            = defined('BASE_URL') ? BASE_URL : '';
$bursPopup    = is_array($data['bursPopup'] ?? null) ? $data['bursPopup'] : [];
$showBursPop  = !empty($bursPopup['enabled']);
$posterRel    = (string) ($bursPopup['poster'] ?? 'assets/bursluluk/afis-2027.png');
$posterDisk   = __DIR__ . '/../../' . ltrim($posterRel, '/');
$posterVer    = file_exists($posterDisk) ? (string) filemtime($posterDisk) : '1';
$posterUrl    = $b . '/' . ltrim($posterRel, '/') . '?v=' . $posterVer;
$bursApplyUrl = $b . '/bursluluk';
?>
<?php if ($showBursPop && file_exists($posterDisk)): ?>
<style>
    .btb-afis-backdrop {
        position: fixed;
        inset: 0;
        z-index: 10050;
        background: rgba(13, 22, 39, 0.82);
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
        opacity: 1;
        transition: opacity 0.22s ease;
    }
    .btb-afis-backdrop.is-hidden {
        opacity: 0;
        pointer-events: none;
    }
    .btb-afis-dialog {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 14px;
        max-width: min(94vw, 450px);
        max-height: 94vh;
        max-height: 94dvh;
        animation: btbAfisIn 0.28s ease-out;
    }
    @keyframes btbAfisIn {
        from { opacity: 0; transform: scale(0.94) translateY(10px); }
        to   { opacity: 1; transform: scale(1) translateY(0); }
    }
    .btb-afis-frame {
        position: relative;
        display: inline-flex;
        justify-content: center;
        align-items: center;
        max-width: 100%;
    }
    .btb-afis-link {
        display: block;
        line-height: 0;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
        background: #ffffff;
    }
    .btb-afis-img {
        display: block;
        width: auto;
        height: auto;
        max-width: min(92vw, 430px);
        max-height: calc(92vh - 92px);
        max-height: calc(92dvh - 92px);
        object-fit: contain;
    }
    .btb-afis-close {
        position: absolute;
        top: -12px;
        right: -12px;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        border: 2.5px solid #ffffff;
        background: #1A2B4C;
        color: #ffffff;
        font-size: 24px;
        font-weight: 800;
        line-height: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.48);
        transition: transform 0.18s ease, background-color 0.18s ease;
        z-index: 3;
    }
    .btb-afis-close:hover {
        background: #8B1538;
        transform: scale(1.08);
    }
    .btb-afis-cta {
        position: relative;
        overflow: hidden;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 14px 40px;
        border-radius: 999px;
        border: 2.5px solid #F4C430;
        background: linear-gradient(135deg, #8B1538 0%, #c41d4e 50%, #8B1538 100%);
        color: #ffffff;
        font-size: 1.12rem;
        font-weight: 900;
        letter-spacing: 0.9px;
        text-transform: uppercase;
        text-decoration: none;
        white-space: nowrap;
        flex-shrink: 0;
        animation: btbAfisPulse 1.35s ease-in-out infinite;
    }
    .btb-afis-cta::after {
        content: "";
        position: absolute;
        top: 0;
        left: -75%;
        width: 50%;
        height: 100%;
        background: linear-gradient(120deg, rgba(255,255,255,0) 0%, rgba(255,255,255,0.42) 50%, rgba(255,255,255,0) 100%);
        transform: skewX(-22deg);
        animation: btbAfisShine 2.4s ease-in-out infinite;
        pointer-events: none;
    }
    .btb-afis-cta:hover {
        filter: brightness(1.08);
    }
    @keyframes btbAfisPulse {
        0%, 100% {
            transform: scale(1);
            box-shadow: 0 8px 24px rgba(139, 21, 56, 0.55), 0 0 0 0 rgba(244, 196, 48, 0.78);
        }
        50% {
            transform: scale(1.07);
            box-shadow: 0 12px 34px rgba(244, 196, 48, 0.72), 0 0 0 14px rgba(244, 196, 48, 0);
        }
    }
    @keyframes btbAfisShine {
        0%, 55% { left: -75%; }
        100%    { left: 135%; }
    }
    @media (max-width: 600px) {
        .btb-afis-backdrop {
            padding: 12px;
        }
        .btb-afis-dialog {
            gap: 12px;
            max-width: 96vw;
            max-height: 94dvh;
        }
        .btb-afis-img {
            max-width: 94vw;
            max-height: calc(92dvh - 82px);
            border-radius: 14px;
        }
        .btb-afis-link {
            border-radius: 14px;
        }
        .btb-afis-close {
            top: 8px;
            right: 8px;
            width: 36px;
            height: 36px;
            font-size: 22px;
        }
        .btb-afis-cta {
            padding: 12px 32px;
            font-size: 1rem;
        }
    }
    @media (prefers-reduced-motion: reduce) {
        .btb-afis-dialog,
        .btb-afis-cta,
        .btb-afis-cta::after {
            animation: none !important;
        }
    }
</style>

<div id="btbAfisModal" class="btb-afis-backdrop" role="dialog" aria-modal="true" aria-label="Bilge Tercih Bursluluk Sınavı Duyurusu">
    <div class="btb-afis-dialog">
        <div class="btb-afis-frame">
            <button type="button" class="btb-afis-close" id="btbAfisClose" aria-label="Duyuruyu kapat">&times;</button>
            <a href="<?= htmlspecialchars($bursApplyUrl, ENT_QUOTES, 'UTF-8') ?>" class="btb-afis-link" aria-label="Bursluluk Sınavına Başvur">
                <img src="<?= htmlspecialchars($posterUrl, ENT_QUOTES, 'UTF-8') ?>"
                     alt="Bilge Tercih Eğitim Kurumu Ücretsiz Bursluluk Sınavı — 20-21 Şubat 2027"
                     width="724" height="1024" class="btb-afis-img">
            </a>
        </div>
        <a href="<?= htmlspecialchars($bursApplyUrl, ENT_QUOTES, 'UTF-8') ?>" class="btb-afis-cta">
            <span>🎓</span> HEMEN BAŞVUR
        </a>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('btbAfisModal');
    if (!modal) return;
    var prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    function closeAfis() {
        modal.classList.add('is-hidden');
        document.body.style.overflow = prevOverflow;
        setTimeout(function () {
            if (modal.parentNode) modal.parentNode.removeChild(modal);
        }, 240);
    }

    var closeBtn = document.getElementById('btbAfisClose');
    if (closeBtn) closeBtn.addEventListener('click', closeAfis);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) closeAfis();
    });
    document.addEventListener('keydown', function onKey(e) {
        if (e.key === 'Escape') {
            document.removeEventListener('keydown', onKey);
            closeAfis();
        }
    });
})();
</script>
<?php endif; ?>

    <section id="anasayfa" class="hero-section">
        <div class="hero-video-container">
            <video autoplay loop muted playsinline>
                <source src="assets/videos/EYLL_88.mp4" type="video/mp4">
                Tarayıcınız video etiketini desteklemiyor.
            </video>
        </div>
        <div class="hero-text-container">
            <h1>BİLGE TERCİH<br>EĞİTİM KURUMU</h1>
            <p>Manavgat'ın Kalbinde Başarıya Giden Yol</p>
        </div>
    </section>

    <section id="yks" class="basarilar">
        <h2>Gurur Tablomuz - Derece Öğrencilerimiz</h2>
        <div class="ogrenci-grid">
            <?php foreach($data['students'] as $student): ?>
            <div class="ogrenci-kart">
                <img src="<?= htmlspecialchars($student['image_path']) ?>" alt="Öğrenci">
                <h3><?= htmlspecialchars($student['name']) ?></h3>
                <p style="color: var(--lacivert); font-weight: bold;"><?= htmlspecialchars($student['rank_text']) ?></p>
                <p><?= htmlspecialchars($student['university']) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="yorumlar" class="yorumlar">
        <h2>Mezunlarımız ve Rehberlik Kadromuz Ne Diyor?</h2>
        <div class="yorum-grid">
            <?php foreach($data['testimonials'] as $testimonial): ?>
            <div class="yorum-kart">
                <p>"<?= htmlspecialchars($testimonial['content']) ?>"</p>
                <br>
                <strong>- <?= htmlspecialchars($testimonial['author']) ?></strong>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="instagram" class="instagram-sec">
        <h2><span style="color: #E1306C;">Instagram'da</span> Bizi Takip Edin!</h2>
        <p class="insta-link"><a href="https://instagram.com/bilgetercih" target="_blank">@bilgetercih</a> Takip Et!</p>
        
        <div style="max-width: 1200px; margin: 0 auto; padding: 0 20px;">
            <script src="https://elfsightcdn.com/platform.js" async></script>
            <div class="elfsight-app-68f7881f-3b8f-4822-b95e-66ed54c22100" data-elfsight-app-lazy></div>
            </div>
    </section>