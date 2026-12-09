# UI / UX Tasarım Kuralları

## 1. Renk Paleti (CSS Variables)
Tüm yeni tasarımlarda sadece bu CSS değişkenleri kullanılacaktır:
- `--primary: #1A2B4C;` (Kurumsal Lacivert - Ana arka planlar, header, ana metinler)
- `--secondary: #8B1538;` (Kurumsal Bordo - Vurgular, kart kenarlıkları, alt menüler)
- `--accent: #F4C430;` (Kurumsal Sarı - Aksiyon butonları, uyarılar, ikonlar)
- `--bg: #f4f6f9;` (Açık Gri - Sayfa arka planı)
- `--text: #333333;` (Koyu Gri - Standart paragraf metinleri)

## 2. Tipografi ve Formlar
- Font ailesi: `'Segoe UI', Tahoma, Geneva, Verdana, sans-serif`
- Form elemanları (`input`, `select`, `textarea`) her zaman `%100` genişlikte, border-radius `8px` ve focus durumunda border rengi `--accent` olmalıdır.

## 3. Buton Standartları
Butonlar `btn` ana sınıfına sahip olmalıdır:
- `.btn-primary`: Lacivert arka plan, beyaz yazı. (Genel kaydetme)
- `.btn-warning` veya `.btn-accent`: Sarı arka plan, lacivert yazı. (Dikkat çeken aksiyonlar)
- `.btn-success`: Yeşil (`#28a745`) arka plan. (Onaylama, ödeme alındı)
- `.btn-danger`: Kırmızı (`#dc3545`) arka plan. (Silme, iptal etme)

## 4. Mobil Uyumluluk (Responsive)
- "Mobile-First" yaklaşımı veya en geç `@media (max-width: 900px)` breakpoint'i kullanılacaktır.
- Mobilde tablolar yatayda kaydırılabilir (`overflow-x: auto`) olmalıdır.