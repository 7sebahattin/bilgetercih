# Hata Yönetimi Kuralları (Error Handling)

## 1. Backend (PHP) Hata Yönetimi
- Tüm kritik veritabanı işlemleri (INSERT, UPDATE, DELETE) `try { ... } catch (PDOException $e)` blokları içinde yapılmalıdır.
- Hatalar ekrana basılmamalı (production'da), veritabanındaki `admin_logs` tablosuna veya sunucu error loglarına yazılmalıdır.
- AJAX isteklerinde hata oluşursa HTTP 500 dönülmemeli, HTTP 200 ile birlikte JSON formatında `{"success": false, "msg": "Kullanıcıya gösterilecek hata mesajı"}` dönülmelidir.

## 2. Güvenlik ve Validasyon
- Kullanıcıdan gelen her veri sisteme kaydedilmeden önce mutlaka projedeki `xss_clean()` fonksiyonundan geçirilmelidir.
- Veritabanı sorguları KESİNLİKLE PDO Prepared Statements (`?` işaretli binding) ile yazılacaktır. Değişkenler sorgu stringinin içine doğrudan yazılmayacaktır.

## 3. Frontend Hata Gösterimi
- Tarayıcının varsayılan `alert()` fonksiyonu KULLANILMAYACAKTIR.
- Hata ve başarı mesajları ekranın sağ alt veya üst köşesinde çıkan "Toast" bildirimleriyle veya form üstündeki `.alert.error` / `.alert.success` div'leri ile gösterilecektir.