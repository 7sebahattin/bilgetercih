<?php
// Dosya: /app/views/home.php
?>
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