<?php
// Dosya: /app/views/iletisim.php
?>
<style>
    .iletisim-sayfasi { padding: 4rem 5%; background-color: var(--acik-gri); min-height: 70vh; }
    .iletisim-baslik { text-align: center; color: var(--lacivert); font-size: 2.8rem; margin-bottom: 10px; }
    .iletisim-alt-baslik { text-align: center; color: var(--koyu-gri); font-size: 1.2rem; margin-bottom: 40px; }
    .iletisim-baslik span { color: var(--bordo); }
    
    /* Üst Taraf: İletişim Bilgi Kartları */
    .bilgi-grid { 
        display: grid; 
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); 
        gap: 30px; 
        margin-bottom: 40px; 
    }
    
    .bilgi-kart { 
        background: var(--beyaz); 
        padding: 40px 20px; 
        border-radius: 15px; 
        text-align: center; 
        box-shadow: 0 5px 20px rgba(0,0,0,0.05); 
        transition: transform 0.3s ease; 
        border-bottom: 4px solid var(--lacivert);
    }
    
    .bilgi-kart:hover { transform: translateY(-10px); border-bottom-color: var(--sari); }
    
    .bilgi-ikon { 
        background: var(--acik-gri); 
        color: var(--lacivert); 
        width: 70px; 
        height: 70px; 
        margin: 0 auto 20px; 
        display: flex; 
        justify-content: center; 
        align-items: center; 
        border-radius: 50%; 
        font-size: 2rem; 
    }
    
    .bilgi-kart h3 { color: var(--bordo); margin-bottom: 10px; font-size: 1.4rem; }
    .bilgi-kart p, .bilgi-kart a { color: var(--koyu-gri); font-size: 1.1rem; text-decoration: none; font-weight: 500; }
    .bilgi-kart a:hover { color: var(--sari); }

    /* Alt Taraf: Dev Google Haritası */
    .harita-kapsayici { 
        width: 100%; 
        height: 500px; 
        border-radius: 15px; 
        overflow: hidden; 
        box-shadow: 0 10px 30px rgba(0,0,0,0.1); 
        background: #ddd; /* Harita yüklenene kadar gri arka plan */
    }
    
    /* iframe'i kutuya tam oturtmak için CSS */
    .harita-kapsayici iframe { 
        width: 100% !important; 
        height: 100% !important; 
        border: none; 
    }
</style>

<section class="iletisim-sayfasi">
    <h1 class="iletisim-baslik">Bizimle <span>İletişime Geçin</span></h1>
    <p class="iletisim-alt-baslik">Geleceğinizi planlamak için bir kahve içmeye bekliyoruz.</p>
    
    <div class="bilgi-grid">
        <div class="bilgi-kart">
            <div class="bilgi-ikon">📞</div>
            <h3>Telefon</h3>
            <a href="tel:05538275107">0553 827 51 07</a>
        </div>
        
        <div class="bilgi-kart">
            <div class="bilgi-ikon">✉️</div>
            <h3>E-Posta</h3>
            <a href="mailto:bilgetercih@gmail.com">bilgetercih@gmail.com</a>
        </div>
        
        <div class="bilgi-kart">
            <div class="bilgi-ikon">📍</div>
            <h3>Adres</h3>
            <p>Aşağı Pazarcı Mahallesi 1003. Sk. No.:11 Manavgat / Antalya</p>
        </div>
    </div>

    <div class="harita-kapsayici">
        <iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3195.320147912619!2d31.447724076269267!3d36.78687376845006!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x14c357307c575a5f%3A0x2b95bee861aac654!2sBilge%20Tercih%20E%C4%9Fitim%20Kurumu!5e0!3m2!1str!2str!4v1774461133032!5m2!1str!2str" width="100%" height="100%" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
    </div>
</section>