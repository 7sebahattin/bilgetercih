# SMS / WhatsApp Geliştirme Planı

Tarih: 22.12.2026 · Durum: **Aşama 1 ve 2 yapıldı (v97)**; Aşama 3, 4 ve 5 henüz yapılmadı. 1. ve 2. bölüm v95'teki durumu anlatır.

## 1. Bugünkü durum

| Konu | Şu an nasıl |
|---|---|
| Sağlayıcı | Tek sağlayıcı: ilksms.com (`core/SmsService.php`). SMS ve WhatsApp aynı kullanıcı bilgisiyle gider. |
| Nerelerden SMS çıkar | Elle gönderim, duyuru, devamsızlık (`AttendanceNotify`), taksit hatırlatma (`FinanceReminders`), etüt «gelmedi». |
| WhatsApp | İki ayrı yol var: servis üzerinden otomatik (kapalı/açık anahtarlı) ve kullanıcının kendi WhatsApp'ından elle (makbuz, şifre paylaşma, etüt). |
| Şablonlar | v95: 18 hazır şablon, düğmeyle alan ekleme, örnek görünüm. Elle gönderimde her veliye kendi bilgisi yazılır. |
| Kayıt | Her mesaj `sms_logs` tablosuna yazılır: telefon, metin, kanal, gönderildi/başarısız, gönderen. |

## 2. Eksikler (önem sırasıyla)

1. **«Gönderildi» ulaştı demek değil.** Sağlayıcı isteği kabul edince «Gönderildi» yazılıyor. Kapalı telefon, yanlış numara görünmüyor.
2. **Toplu gönderimde hata 250 kişilik parça için tek.** Bir parça hata alırsa kime gittiği, kime gitmediği ayrılamıyor.
3. **Göndermeden önce özet yok.** Kaç kişi, kaç SMS, kaç kredi gideceği ve kalan bakiye görünmüyor. Bakiye yalnız Ayarlar'da düğmeyle sorgulanıyor.
4. **Alıcı seçimi dar.** Yalnız «tüm veliler», tek sınıf veya elle numara. Birden çok sınıf, tek öğrenci, öğretmenler, borçlular, bugün gelmeyenler seçilemiyor.
5. **Başarısızı yeniden gönderme yok.** Loglardan bakıp elle tekrar yazmak gerekiyor.
6. **İleri tarihe gönderim yok.** Gece hazırlanan mesaj sabaha bırakılamıyor.
7. **Uzun gönderim tarayıcıyı bekletiyor.** WhatsApp'ta her alıcı ayrı istek; 300 kişide sayfa dakikalarca bekler.
8. **Log öğrenciye bağlı değil.** Öğrenci kartında «bu veliye hangi mesajlar gitti» görülemiyor; loglarda isim ve tarih araması yok.
9. **API şifresi ayar sayfasının kaynağında açık duruyor.** Ayarı görebilen kişi şifreyi okuyabilir (Sistem Ayarları'ndaki gizli alan kuralı burada uygulanmamış).
10. **«Mesaj istemiyorum» işareti yok.** İzin durumunu tutan alan bulunmuyor.

## 3. Aşamalar

### Aşama 1 — Güvenli ve anlaşılır gönderim — ✅ YAPILDI (v97)
- Gönder düğmesinden önce özet penceresi: alıcı sayısı, eksik bilgi yüzünden atlanacaklar, SMS adedi, tahmini kredi, kalan bakiye, 3 örnek mesaj.
- Çoklu alıcı: solda işaretlenen sınıflar (duyurudaki gibi) + veli / öğrenci / öğretmen + öğrenci arayıp tek tek ekleme.
- Hazır listeler: ödemesi gecikenler, bugün gelmeyenler, çok devamsızlar (Anasayfa kutularıyla aynı kaynak: `FrontDesk`).
- API şifresi ekrana basılmaz; boş bırakılırsa eskisi korunur.
- Migrasyon gerekmez.

### Aşama 2 — Gönderim geçmişi ve takip — ✅ YAPILDI (v97; `provider_id` Aşama 4'e kaldı)
- Yeni tablo `sms_batches` (kim, ne zaman, hangi şablon, kaç alıcı, sonuç); `sms_logs`'a `batch_id`, `student_id`, `user_id`, `provider_id` kolonları.
- Her gönderim tek satır; tıklanınca alıcı listesi, «Başarısızlara tekrar gönder».
- Öğrenci kartına «Mesajlar» bölümü: bu öğrencinin velisine giden SMS/WhatsApp'lar.
- Loglarda isim, telefon ve tarih süzgeci; Excel.
- Migrasyon kartı gerekir.

### Aşama 3 — Sıraya alma ve ileri tarih
- Mesajlar önce sıraya yazılır, dakikalık zamanlayıcı küçük parçalarla gönderir. Sayfa beklemez, bağlantı kopsa da gönderim sürer.
- «Şimdi gönder / şu gün şu saatte gönder», bekleyeni iptal etme.
- Gece saatlerinde (ör. 21:00–08:00) toplu gönderim engeli; acil için onayla geçiş.
- Hosting'de dakikalık cron satırı gerekir (ders öncesi bildirimin satırı kullanılabilir).

### Aşama 4 — Ulaştı bilgisi ve WhatsApp
- Sağlayıcı teslim raporu veriyorsa «Ulaştı / Ulaşmadı / Bekliyor» durumu; üst üste ulaşmayan numara öğrenci kartında «numarayı kontrol edin» uyarısı.
- WhatsApp: önce WhatsApp, olmazsa SMS seçeneği (kredi tasarrufu).
- «Mesaj istemiyorum» işareti; toplu duyuru ve tanıtım mesajlarında o veli atlanır.
- Bakiye belirlenen sayının altına düşünce müdüre bildirim.

### Aşama 5 — Otomatik mesajlar tek ekranda
- Devamsızlık, geç kalma, taksit, etüt, sınav sonucu, doğum günü, kayıt yenileme: her biri aç/kapa, şablonu seçilebilir, tek listede.
- Bugünkü ayrı ayarlar (taksit hatırlatma vb.) bu ekrana bağlanır, davranışları değişmez.

## 4. Başlamadan önce kurumdan gereken bilgiler

1. ilksms panelinde **teslim raporu (rapor/gönderim sorgulama) API'si** açık mı? Aşama 4 buna bağlı.
2. ilksms'in WhatsApp hizmeti resmî WhatsApp Business hattı mı, telefon eşleştirmeli mi? Resmî hatta mesaj metinlerinin önceden onaylanması gerekebilir; bu, şablon düzenini etkiler.
3. Tanıtım amaçlı SMS (kayıt kampanyası gibi) gönderilecek mi? Bu tür mesajlar için ileti izni (İYS) gerekir; bilgilendirme mesajlarından ayrı tutulmalı. Kuralları sağlayıcıdan teyit edin.

## 5. Öneri

Aşama 1 ve 2 v97'de yapıldı. Aşama 3 WhatsApp toplu gönderimi kullanılacaksa öne alınmalı. Aşama 4, sağlayıcıdan gelecek cevaba göre planlanmalı.
