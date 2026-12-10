# Bilge Tercih LMS & ERP - Mimari Kurallar (Architecture Guidelines)

## 1. Teknoloji Yığını (Tech Stack)
- **Backend:** PHP 8+ (Tamamen PDO kullanılarak, ilişkisel MySQL)
- **Frontend:** HTML5, CSS3 (Native, Custom Properties/Variables), Vanilla JavaScript (Fetch API). JS kütüphanesi kullanılmayacaktır.
- **Mimari:** Modüler, MVC benzeri klasör yapısı.

## 2. Klasör Yapısı
- `/admin` : Sadece yöneticilerin eriştiği kontrol paneli.
- `/app` : MVC yapısındaki Controllers, Models ve Views dosyaları.
- `/assets` : CSS, JS, Resim ve Video dosyaları.
- `/config` : Sadece veritabanı ve genel ayar dosyaları.
- `/sinav` : Öğrenci, Veli ve Öğretmenlerin giriş yapacağı portal.

## 3. Roller ve Yetkiler (RBAC)
Sistemde 8 rol bulunur. Veritabanı sorguları ve Session kontrolleri bu rollere göre yapılmalıdır:
1. Admin (Tam yetki, god mode)
2. Yönetici (Kurum müdürü, CRUD yetkisi var, sistem ayarı değiştiremez)
3. Muhasebe (Finans işlemleri, silme yetkisi YOK)
4. Kurucu / Ortak / Yatırımcı (tek rol: kurucu — Sadece okuma / Read-Only, analiz ve raporlama)
5. Rehberlik (Öğrenci CRM, analiz, not girişi)
6. Öğretmen (Kendi ders programı, yoklama, ödevlendirme)
7. Öğrenci (Sınavlar, ders programı, ödevler, PWA uyumlu arayüz)
8. Veli (Öğrenci verileri + Finansal durum, salt okunur)

## 4. Veri Akışı ve Routing
- Tüm asenkron işlemler Vanilla JS `fetch()` API ile yapılacaktır.
- Backend, AJAX isteklerine her zaman JSON formatında ve `['success' => boolean, 'msg' => string, 'data' => array]` yapısıyla dönmelidir.