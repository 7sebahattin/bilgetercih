<?php
// Dosya: /app/views/kvkk.php — 6698 Sayılı KVKK Aydınlatma Metni ve Gizlilik Politikası
$b = defined('BASE_URL') ? BASE_URL : '';
?>
<style>
    .kvkk-page {
        padding: 3.5rem 5%;
        background-color: var(--acik-gri);
        min-height: 70vh;
    }
    .kvkk-wrap {
        max-width: 920px;
        margin: 0 auto;
        background: var(--beyaz);
        border-radius: 16px;
        box-shadow: 0 8px 28px rgba(26, 43, 76, 0.08);
        border-top: 5px solid var(--bordo);
        padding: 2.5rem 2.75rem;
    }
    .kvkk-head {
        border-bottom: 2px solid #edf0f5;
        padding-bottom: 1.25rem;
        margin-bottom: 1.75rem;
    }
    .kvkk-badge {
        display: inline-block;
        background: rgba(139, 21, 56, 0.1);
        color: var(--bordo);
        font-size: 0.82rem;
        font-weight: 700;
        padding: 4px 12px;
        border-radius: 999px;
        margin-bottom: 0.65rem;
        letter-spacing: 0.3px;
    }
    .kvkk-head h1 {
        color: var(--lacivert);
        font-size: 2rem;
        line-height: 1.25;
        margin-bottom: 0.5rem;
    }
    .kvkk-meta {
        color: #64748b;
        font-size: 0.92rem;
    }
    .kvkk-sec {
        margin-bottom: 1.6rem;
    }
    .kvkk-sec h2 {
        color: var(--lacivert);
        font-size: 1.2rem;
        margin-bottom: 0.6rem;
        padding-left: 12px;
        border-left: 4px solid var(--bordo);
    }
    .kvkk-sec p {
        color: #334155;
        font-size: 0.98rem;
        line-height: 1.7;
        margin-bottom: 0.65rem;
    }
    .kvkk-sec ul {
        margin: 0.4rem 0 0.75rem 1.35rem;
        color: #334155;
        font-size: 0.97rem;
        line-height: 1.7;
    }
    .kvkk-sec li {
        margin-bottom: 0.35rem;
    }
    .kvkk-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 1rem 1.25rem;
        margin-top: 0.5rem;
        font-size: 0.95rem;
        color: #334155;
    }
    .kvkk-box strong {
        color: var(--lacivert);
    }
    .kvkk-box a {
        color: var(--bordo);
        text-decoration: none;
        font-weight: 600;
    }
    .kvkk-box a:hover {
        text-decoration: underline;
    }
    .kvkk-actions {
        margin-top: 2rem;
        padding-top: 1.25rem;
        border-top: 1px solid #edf0f5;
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
    }
    .kvkk-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 18px;
        border-radius: 8px;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.95rem;
        transition: opacity 0.2s ease;
    }
    .kvkk-btn-primary {
        background: var(--bordo);
        color: var(--beyaz);
    }
    .kvkk-btn-secondary {
        background: var(--lacivert);
        color: var(--beyaz);
    }
    .kvkk-btn:hover {
        opacity: 0.9;
    }
    @media (max-width: 700px) {
        .kvkk-page { padding: 2rem 1rem; }
        .kvkk-wrap { padding: 1.5rem 1.25rem; }
        .kvkk-head h1 { font-size: 1.5rem; }
    }
</style>

<main class="kvkk-page">
    <article class="kvkk-wrap">
        <header class="kvkk-head">
            <span class="kvkk-badge">6698 Sayılı KVKK</span>
            <h1>Kişisel Verilerin Korunması Aydınlatma Metni ve Gizlilik Politikası</h1>
            <p class="kvkk-meta">Veri Sorumlusu: Bilge Tercih Eğitim Kurumu &bull; Son Güncelleme: <?= date('Y') ?></p>
        </header>

        <section class="kvkk-sec">
            <h2>1. Veri Sorumlusu</h2>
            <p>
                6698 sayılı Kişisel Verilerin Korunması Kanunu (“KVKK”) uyarınca kişisel verileriniz,
                veri sorumlusu sıfatıyla <strong>Bilge Tercih Eğitim Kurumu</strong> tarafından aşağıda
                açıklanan kapsamda hukuka ve dürüstlük kurallarına uygun olarak işlenmektedir.
            </p>
            <div class="kvkk-box">
                <strong>Adres:</strong> Aşağı Pazarcı Mahallesi 1003. Sk. No.:11 Manavgat / Antalya<br>
                <strong>Telefon:</strong> <a href="tel:05538275107">0553 827 51 07</a><br>
                <strong>E-Posta:</strong> <a href="mailto:bilgetercih@gmail.com">bilgetercih@gmail.com</a>
            </div>
        </section>

        <section class="kvkk-sec">
            <h2>2. İşlenen Kişisel Veriler</h2>
            <p>Web sitemiz, online bursluluk sınavı başvuru formu ve kurum içi eğitim-öğretim süreçleri kapsamında aşağıdaki kişisel veriler işlenebilmektedir:</p>
            <ul>
                <li><strong>Kimlik Bilgileri:</strong> Öğrenci ve veli adı-soyadı, T.C. kimlik numarası.</li>
                <li><strong>İletişim Bilgileri:</strong> Veli ve öğrenci cep telefonu numarası, e-posta adresi, ikamet adresi.</li>
                <li><strong>Eğitim ve Sınav Bilgileri:</strong> Sınıf düzeyi, mevcut okul adı, tercih edilen sınav günü/seansı, başvuru notları, sınav sonuç ve devam kayıtları.</li>
                <li><strong>İşlem Güvenliği Bilgileri:</strong> Başvuru/oturum zamanı, IP adresi ve güvenlik log kayıtları.</li>
            </ul>
        </section>

        <section class="kvkk-sec">
            <h2>3. Kişisel Verilerin İşlenme Amaçları</h2>
            <p>Toplanan kişisel verileriniz aşağıdaki amaçlarla sınırlı ve ölçülü olarak işlenir:</p>
            <ul>
                <li>Bursluluk sınavı başvurularının alınması, seans planlamasının yapılması ve sınav giriş belgesinin oluşturulması,</li>
                <li>Sınav sonuçlarının değerlendirilmesi, burs oranlarının belirlenmesi ve sonuç bilgilendirmesinin yapılması,</li>
                <li>Veli ve öğrencilerle telefon veya SMS yoluyla sınav, kayıt, devamsızlık ve eğitim bilgilendirmesi kurulması,</li>
                <li>Kurum içi eğitim-öğretim, rehberlik, ölçme-değerlendirme ve muhasebe süreçlerinin yürütülmesi,</li>
                <li>Bilgi güvenliği süreçlerinin sağlanması ve ilgili mevzuattan doğan yasal yükümlülüklerin yerine getirilmesi.</li>
            </ul>
        </section>

        <section class="kvkk-sec">
            <h2>4. Toplama Yöntemi ve Hukuki Sebep</h2>
            <p>
                Kişisel verileriniz; <code>bilgetercih.com</code> üzerindeki online bursluluk başvuru formu,
                kurum içi kayıt formları, telefon ve yüz yüze görüşmeler aracılığıyla elektronik veya fiziki
                ortamda toplanmaktadır. Bu veriler KVKK’nın 5. maddesinde belirtilen; bir sözleşmenin kurulması
                veya ifası, veri sorumlusunun hukuki yükümlülüğünü yerine getirmesi, ilgili kişinin temel hak ve
                özgürlüklerine zarar vermemek kaydıyla meşru menfaat ve gerekli hallerde açık rıza hukuki
                sebeplerine dayanılarak işlenmektedir.
            </p>
        </section>

        <section class="kvkk-sec">
            <h2>5. Kişisel Verilerin Aktarılması</h2>
            <p>
                Kişisel verileriniz üçüncü kişilere ticari amaçla satılmaz veya paylaşılmaz. Veriler yalnızca
                yasal zorunluluk bulunması halinde yetkili kamu kurum ve kuruluşlarına (ör. Millî Eğitim
                Bakanlığı veya adli/idari merciler) ve bilgilendirme SMS’lerinin iletilmesi amacıyla
                sözleşmeli ileti hizmet sağlayıcısına, gerekli güvenlik tedbirleri alınarak aktarılabilir.
            </p>
        </section>

        <section class="kvkk-sec">
            <h2>6. Veri Güvenliği ve Saklama Süresi</h2>
            <p>
                Kişisel verileriniz, işlenme amacının gerektirdiği süre ve ilgili mevzuatta öngörülen zamanaşımı
                süreleri boyunca saklanır; süre sonunda silinir, yok edilir veya anonim hale getirilir.
                Web sitemizde veri iletimi HTTPS (SSL/TLS) şifrelemesi ile korunmakta; kurum yönetim panelinde
                rol tabanlı erişim kontrolü, T.C. kimlik numarası maskelemesi ve denetim günlüğü uygulanmaktadır.
            </p>
        </section>

        <section class="kvkk-sec">
            <h2>7. KVKK 11. Madde Kapsamındaki Haklarınız</h2>
            <p>KVKK’nın 11. maddesi gereğince veri sorumlusuna başvurarak aşağıdaki haklara sahipsiniz:</p>
            <ul>
                <li>Kişisel verilerinizin işlenip işlenmediğini öğrenme ve işlenmişse buna ilişkin bilgi talep etme,</li>
                <li>İşlenme amacını ve amacına uygun kullanılıp kullanılmadığını öğrenme,</li>
                <li>Eksik veya yanlış işlenmiş verilerin düzeltilmesini isteme,</li>
                <li>KVKK’nın 7. maddesinde öngörülen şartlar çerçevesinde silinmesini veya yok edilmesini talep etme,</li>
                <li>İşlenen verilerin münhasıran otomatik sistemler aracılığıyla analiz edilmesi suretiyle aleyhinize bir sonucun ortaya çıkmasına itiraz etme.</li>
            </ul>
            <p>
                Bu haklarınıza ilişkin taleplerinizi kimliğinizi doğrulayıcı bilgilerle birlikte
                <a href="mailto:bilgetercih@gmail.com" style="color:var(--bordo);font-weight:600">bilgetercih@gmail.com</a>
                adresine e-posta göndererek veya kurum adresimize yazılı olarak iletebilirsiniz. Başvurularınız
                en geç 30 gün içinde ücretsiz olarak sonuçlandırılır.
            </p>
        </section>

        <div class="kvkk-actions">
            <a href="<?= $b ?>/bursluluk" class="kvkk-btn kvkk-btn-primary">🎓 Bursluluk Başvuru Sayfasına Dön</a>
            <a href="<?= $b ?>/iletisim" class="kvkk-btn kvkk-btn-secondary">📍 İletişim Bilgileri</a>
        </div>
    </article>
</main>
