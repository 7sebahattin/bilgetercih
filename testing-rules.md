# Test ve Kalite Kontrol Kuralları (Testing Rules)

## 1. Birim ve Entegrasyon Testleri
- Yeni bir PHP sınıfı veya fonksiyonu yazıldığında, edge case'ler (sınır durumlar) hesaba katılarak kod test edilebilir şekilde parçalara ayrılmalıdır (Separation of Concerns).
- Fonksiyonlar doğrudan global `$_POST` veya `$_SESSION` okumak yerine, parametre alacak şekilde tasarlanmalıdır.

## 2. Geliştirme Sırasında Kalite Kontrolü (AI İçin Talimat)
Kodu teslim etmeden önce kendi içinde şu kontrolleri yap:
1. SQL sorgusunda N+1 problemi var mı? (Gereksiz döngü içi sorgu atılıyor mu? JOIN kullanıldı mı?)
2. Silme işleminde Foreign Key Constraints (ON DELETE CASCADE) düzgün çalışacak mı?
3. Rol yetki kontrolü yapıldı mı? (Örn: Öğretmen, başka öğretmenin sınıfını silebilir mi?)

Kodu üretmeden önce düşünce sürecini (thinking process) yansıt, hataları öngör ve güvenli, test edilmiş gibi çalışan stabil kodu ver.