<?php
// Dosya: /app/views/yks.php
?>
<style>
    .yks-sayfasi { 
        /* Üst boşluğu 4rem'den 8rem'e çıkardık ki logodan kurtulsun */
        padding: 8rem 5% 4rem; 
        background-color: var(--acik-gri); 
        display: flex; 
        gap: 50px; 
        min-height: 70vh; 
    }
    
    .yks-sol { flex: 6; }
    .yks-sag { flex: 4; }

    .yks-baslik { 
        color: var(--lacivert); 
        font-size: 3rem; 
        margin-bottom: 2rem; 
        border-bottom: 4px solid var(--sari); 
        display: inline-block; 
        padding-bottom: 10px; 
    }

    /* Şatafatlı Alıntı (Quote) Kartları */
    .renkli-alinti {
        background: linear-gradient(135deg, var(--bordo) 0%, #a31942 100%);
        color: var(--beyaz);
        padding: 35px 30px 30px 40px;
        border-radius: 15px;
        margin-bottom: 40px;
        box-shadow: 0 10px 25px rgba(139, 21, 56, 0.3);
        position: relative;
    }
    .renkli-alinti::before {
        content: "“";
        font-size: 7rem;
        color: rgba(255, 255, 255, 0.15);
        position: absolute;
        top: -20px;
        left: 10px;
        font-family: Georgia, serif;
    }
    .renkli-alinti p { font-size: 1.3rem; font-style: italic; position: relative; z-index: 1; line-height: 1.8; }
    .renkli-alinti h4 { margin-top: 20px; color: var(--sari); position: relative; z-index: 1; font-size: 1.1rem; }

    /* Blog Tarzı Bilgi Kartları */
    .blog-kart {
        background: var(--beyaz);
        padding: 30px;
        border-left: 6px solid var(--lacivert);
        border-radius: 0 15px 15px 0;
        margin-bottom: 30px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.06);
    }
    .blog-kart h3 { color: var(--lacivert); margin-bottom: 15px; font-size: 1.5rem; }
    .blog-kart p { color: var(--koyu-gri); font-size: 1.1rem; }

    /* Sağ Taraf - Öğrenci Fotoğrafları Grid */
    .sag-baslik { color: var(--bordo); font-size: 1.8rem; margin-bottom: 20px; text-align: center; }
    .ogrenci-vitrin { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }
    
    .vitrin-kart { 
        position: relative; 
        border-radius: 12px; 
        overflow: hidden; 
        box-shadow: 0 5px 15px rgba(0,0,0,0.15); 
        aspect-ratio: 1 / 1; 
    }
    .vitrin-kart img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease; display: block; }
    .vitrin-kart:hover img { transform: scale(1.1); }
    
    .vitrin-bilgi { 
        position: absolute; 
        bottom: 0; 
        left: 0; 
        width: 100%; 
        background: linear-gradient(to top, rgba(26, 43, 76, 0.95), rgba(26, 43, 76, 0.7)); 
        color: var(--beyaz); 
        padding: 15px 10px; 
        text-align: center; 
    }
    .vitrin-bilgi h4 { font-size: 1rem; color: var(--sari); margin-bottom: 5px; }
    .vitrin-bilgi p { font-size: 0.85rem; font-weight: bold; }

    /* Mobil Uyumluluk */
    @media (max-width: 900px) {
        .yks-sayfasi { flex-direction: column; padding: 2rem 5%; }
        .yks-baslik { font-size: 2.2rem; }
        .ogrenci-vitrin { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); }
    }
</style>

<section class="yks-sayfasi">
    <div class="yks-sol">
        <h1 class="yks-baslik">YKS Hazırlık Sürecimiz</h1>
        
        <div class="renkli-alinti">
            <p>Hiçbir başarı tesadüf değildir. Doğru strateji, disiplinli çalışma ve uzman bir kadroyla hayallerinize giden köprüyü birlikte inşa ediyoruz.</p>
            <h4>- Bilge Tercih Eğitim Kurumu</h4>
        </div>

        <div class="blog-kart">
            <h3>Kişiye Özel Rehberlik</h3>
            <p>Her öğrencinin öğrenme hızı ve tarzı farklıdır. Deneme analizleriniz sonucunda sadece size özel ders çalışma programları hazırlıyor, eksik olduğunuz konulara nokta atışı müdahaleler yapıyoruz.</p>
        </div>

        <div class="blog-kart" style="border-left-color: var(--sari);">
            <h3>Yeni Nesil Soru Çözümleri</h3>
            <p>ÖSYM'nin yeni soru formatlarına tam uyumlu, ezberden uzak ve mantık yürüterek çözüme ulaştıran tekniklerle öğrencilerimizi sınavın her sürprizine karşı hazırlıyoruz.</p>
        </div>
        
        <div class="renkli-alinti" style="background: linear-gradient(135deg, var(--lacivert) 0%, #0d1627 100%);">
            <p>Manavgat'ın kalbinde, sadece ders anlatan değil, öğrencinin psikolojik sürecini de yöneten bir sistem kurduk. Stresle başa çıkmayı öğrenen öğrenci, sınavı kazanır.</p>
            <h4 style="color: var(--bordo);">#BaşarıyaGidenYol</h4>
        </div>
    </div>

    <div class="yks-sag">
        <h2 class="sag-baslik">Gurur Tablomuz</h2>
        <div class="ogrenci-vitrin">
            <?php if(empty($data['students'])): ?>
                <p>Henüz öğrenci eklenmemiş.</p>
            <?php else: ?>
                <?php foreach($data['students'] as $student): ?>
                    <div class="vitrin-kart">
                        <img src="<?= htmlspecialchars($student['image_path']) ?>" alt="<?= htmlspecialchars($student['name']) ?>">
                        <div class="vitrin-bilgi">
                            <h4><?= htmlspecialchars($student['name']) ?></h4>
                            <p><?= htmlspecialchars($student['rank_text']) ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>