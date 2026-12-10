# Bilge Tercih — Web Sitesi, LMS/ERP Paneli ve Bursluluk Sistemi

`bilgetercih.com` ve `bilgetercih.derspros.com.tr` projelerinin tek çatı altında birleştirilmiş kaynak deposudur.

- **Canlı:** `https://bilgetercih.com`
- **Panel:** `https://bilgetercih.com/panel`
- **Bursluluk Modülü:** `https://bilgetercih.com/panel/bursluluk`
- **Deploy Akışı:** `main` push/merge → GitHub Webhook → `https://bilgetercih.com/deploy.php` (bkz. `docs/DEPLOY_WORKFLOW.md`)

## Yerel Geliştirme

```bash
# PHP sözdizimi testi
php scripts/lint.php

# Yerel geliştirme sunucusu
php -S localhost:8080 router.php
```

## Bursluluk Modülü Rotaları

| Adres | Açıklama | Yetkili Roller |
|---|---|---|
| `/panel/bursluluk` | Özet istatistikler, sınıf dağılımı, son görüşmeler | Admin, Yönetici, Rehberlik, Öğretmen, Kurucu |
| `/panel/bursluluk/ara` | Sınıf / ad soyad ile öğrenci arama | Admin, Yönetici, Rehberlik, Öğretmen, Kurucu |
| `/panel/bursluluk/ogrenci/{id}` | Sınav sonuç belgesi (yazdır), burs/ücret hesaplama, görüşme notu, kayıt | Admin, Yönetici, Rehberlik, Öğretmen (Kurucu: salt okunur) |
| `/panel/bursluluk/raporlar` | 6 sekmeli raporlama + yazdırma | Admin, Yönetici, Rehberlik, Öğretmen, Kurucu |
| `/panel/bursluluk/ogrenciler` | Tüm öğrenci listesi + toplu fiyat güncelleme | Admin, Yönetici |
| `/panel/bursluluk/excel-yukle` | `.xlsx` içe aktarma ve sınıf bazlı şablon indirme | Admin, Yönetici |
| `/panel/bursluluk/sinif-duzenle` | Toplu sınıf adı güncelleme | Admin, Yönetici |

## Dokümantasyon

- `docs/DEPLOY_WORKFLOW.md` — Webhook deploy kurulumu ve "canlıya al" süreci
- `CLAUDE.md` — AI geliştirme hafızası ve proje kuralları
