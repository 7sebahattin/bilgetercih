# Kasa Modülü Geliştirme — Araştırma ve Öneri

Hazırlayan: Antigravity, 2026-12-21. **Yalnız öneridir; kod değişmedi.** Uygulama kullanıcı onayından sonra Claude'dadır (Finans/Kasa Claude'un alanı).
Kullanıcı isteği: «KASA KISMINI DAHA GELİŞMİŞ BİR SİSTEME DÖNÜŞTÜRELİM».

> Not: Pazar araştırması bölümü (3) genel sektör bilgisine dayanır; belirli bir ürünün güncel özellik listesi tek tek doğrulanmadı. Karar vermeden önce kullanıcıyla netleştirilmelidir.

## 1. Bugünkü durum (koddan okunan)

Kaynaklar: `core/FinanceCash.php`, `app/panel/controllers/FinanceCashController.php`, `app/panel/views/finance/cash.php`, `cash_closing_print.php`, `core/FinanceV2.php` (`cash_accounts`), `config/routes.php`.

**Tablolar**
- `cash_accounts` (id, name, `type` kasa/banka, bank_name, iban, opening_balance, opening_date, sort_order, is_active)
- `cash_movements` (tek defter: hesap, tarih, yön, tutar, `source_type`/`source_id`, öğrenci, açıklama, `is_void`, `void_reason`, `closing_id`)
- `cash_closings` + `cash_closing_lines` (gün sonu; hesap başına açılış, giriş, çıkış, beklenen, sayılan, fark)
- `cash_transfers` (hesaplar arası virman)
- `expenses.cash_account_id`, `staff_salaries.cash_account_id` (gider/maaş kasaya bağlanır)

**Bugün yapılabilenler**
- Birden çok kasa/banka hesabı; ANA KASA; günlük kart: devreden, giriş, çıkış, bakiye.
- Hareket kaynakları: tahsilat, geri ödeme (+iptalleri), gider, maaş, transfer, elle kayıt, kapanış farkı.
- Elle giriş/çıkış, **hesaplar arası transfer** (zaten var), gider ekleme.
- Gün sonu kapanışı: hesap başına sayılan tutar, fark varsa açıklama zorunlu, fark «kapanış farkı» hareketi olur; kapanan gün ve öncesi kilitli.
- Kapanış fişi (yazdırma), «günü yeniden aç» (yalnız son kapanış, gerekçeli), son kapanışlar, kapanmamış günler uyarısı.
- Silme yok: iptal `is_void` + gerekçe. Çift gönderim koruması (`SubmitGuard`). Yetkiler `finance_cash_*` (oluştur/iptal/kapat/yeniden aç), rotalar `admin,yonetici,muhasebe` (görüntüleme + `kurucu`).
- Tahsilat ekranı ödeme yöntemini (nakit/kart/havale) bir hesaba bağlar.

**Eksikler**
1. Hareket kaydında **ödeme yöntemi ayrımı** (nakit/POS/havale) kasa ekranında özet olarak yok; kapanışta yalnız hesap başına tek «sayılan» tutar.
2. **Banknot/bozuk para sayımı** yok.
3. Gün sonu fişi var ama **dönem raporu** (haftalık/aylık/aralık) ve **Excel çıktısı** kasa ekranında yok.
4. **Gider kategorisi** formda var (`expenseCategories`), ama kategori bazlı kasa raporu yok.
5. **Fişsiz/belgesiz hareket**: elle kayıtta belge/fiş no ve ek dosya yok.
6. **Onay akışı** yok: büyük çıkış/iptal/açık fark için ikinci kişi onayı yok.
7. **Kasa sorumlusu** (hesap-kullanıcı eşlemesi) yok; herkes yetkisi olan her hesabı görür.
8. **Hesap bazlı yetki** yok.
9. **Cari ile bağ** yalnız öğrenci (`student_id`); tedarikçi/personel avansı yok.
10. **Açık/fazla** yalnız kapanış anında; geçmiş fark raporu/eğilimi yok.
11. Banka mutabakatı (ekstre ile eşleştirme) yok.
12. Kapanış fişi tek hesap bazlı toplam; «Z raporu» biçimi (ödeme yöntemi ve kategori kırılımı) yok.

## 2. Türkiye'de benzer uygulamaların sunduğu (genel)

Kurs/dershane yazılımları ve küçük işletme ön muhasebe uygulamaları (ör. Paraşüt, Logo İşbaşı, Mikro, ETA, Zirve tarzı) genelde şunları sunar:
- Çok kasa + çok banka hesabı, kasalar arası virman (bizde var).
- Nakit / kredi kartı (POS) / havale-EFT / çek-senet ayrımı; POS için komisyon ve valör (hesaba geçiş günü).
- Gün sonu/Z raporu: yönteme göre toplam, kategori toplamı, devreden, sayım farkı.
- Banknot bazlı sayım (200/100/50/20/10/5 ₺, bozuk) ile beklenen-sayılan farkı.
- Kasa sorumlusu, vardiya/kasa açma-kapama, çıkışlar için onay.
- Masraf kategorileri (kira, fatura, maaş, kırtasiye...) ve kategori raporu; fiş/fatura eki.
- Cari hesap bağı: tahsilat öğrenci/müşteriye, ödeme tedarikçiye; cari ekstre.
- Açık/fazla takibi, denetim kaydı (kim, ne zaman, eski/yeni değer).
- Rol/yetki: kasa bazında görüntüle/işle; Excel/PDF dışa aktarım.
- Bütçe/nakit akış tahmini (vadeli taksitler, planlı giderler).

## 3. Öneriler (öncelik sırasıyla)

Ortak kurallar: tutar tam lira, «10.000,00» (`data-money="lira"`, `FinanceV2::parseLira`); serbest metin büyük harf (`TrUpper`); kayıt silinmez (`is_void`); rol bazlı yetki (`Roles`, `PermissionCatalog`); GET'te `CREATE/ALTER` yok → Migrasyon Merkezi kartı; kart çalışana kadar eski davranış (`SchemaCache`); POST'ta `CSRF` + `SubmitGuard::once()`; koyu tema token'ları.

| # | Öneri | Zorluk |
|---|---|---|
| 1 | Ödeme yöntemi kırılımlı gün özeti ve «Z raporu» | Küçük |
| 2 | Kasa raporları + Excel (tarih aralığı, hesap, kategori, yöntem) | Orta |
| 3 | Gider kategorisi ve belge/fiş no alanı, kategori raporu | Küçük–Orta |
| 4 | Banknot bazlı sayım | Orta |
| 5 | Açık/fazla geçmişi ve raporu | Küçük |
| 6 | Hesap bazlı yetki + kasa sorumlusu | Orta |
| 7 | Onay akışı (eşik üstü çıkış / iptal / açık fark) | Büyük |
| 8 | Denetim kaydı ekranı (kasa) | Küçük–Orta |
| 9 | POS/kart takibi: komisyon, valör, banka mutabakatı | Büyük |
| 10 | Tedarikçi/personel carisi, avans | Büyük |
| 11 | Nakit akış tahmini (taksit vadeleri + planlı gider) | Büyük |

### 1. Yönteme göre gün özeti + Z raporu (Küçük)
- **Ne işe yarar:** Gün sonunda «ne kadar nakit, ne kadar kart, ne kadar havale» tek bakışta; fiziksel kasadan yalnız nakit sayılır.
- **Kullanıcı ne görür:** Kasa ekranında günün altında yöntem kartları; kapanış fişinde yöntem + kaynak (tahsilat/iade/gider/maaş) kırılımı.
- **Mevcut veri:** Etkilemez; tahsilatın yöntemi zaten `payments` tarafında var, `cash_movements.source_id` ile bağlanır.
- **Tablo/migrasyon:** Gerekmez (sorgu). Ek hız gerekirse `cash_movements.method_id` (opsiyonel kolon, geriye dönük doldurma ayrı karar).

### 2. Raporlar + Excel (Orta)
- **Ne işe yarar:** Aylık/aralık kasa defteri, hesap ekstresi, kategori/yöntem toplamı.
- **Kullanıcı ne görür:** Kasa › Raporlar sekmesi; filtre; «Excel indir» (iptaller ayrı işaretli, telefon/tutar biçimi kurala uygun).
- **Mevcut veri:** Etkilemez. **Migrasyon:** yok. Yeni yetki `finance_cash_export` (kart ile mevcut rollere atama) gerekebilir.

### 3. Gider kategorisi + belge (Küçük–Orta)
- **Ne işe yarar:** Neye harcandığı ve belgesi.
- **Kullanıcı ne görür:** Gider/elle çıkış formunda kategori, fiş/fatura no, isteğe bağlı fotoğraf.
- **Mevcut veri:** Eski kayıtlar «kategorisiz» görünür. **Migrasyon:** `cash_movements.category_id`, `doc_no`; ek dosya için ayrı tablo `cash_movement_files` (mevcut `contract_documents` yaklaşımı örnek).

### 4. Banknot bazlı sayım (Orta)
- **Ne işe yarar:** Sayımı kolaylaştırır, hatayı azaltır.
- **Kullanıcı ne görür:** Gün sonu penceresinde nakit hesabı için 200/100/50/20/10/5 ₺ adet kutuları; toplam «sayılan» alanını doldurur (yine elle yazılabilir). Bozuk para yok: tam lira kuralı (bozuk para toplamı tek tam lira kutusu).
- **Mevcut veri:** Etkilemez. **Migrasyon:** `cash_closing_denoms (closing_id, account_id, denom, qty)`.

### 5. Açık/fazla geçmişi (Küçük)
- **Ne işe yarar:** Tekrarlayan farkı yakalar.
- **Ne görür:** Raporda gün, hesap, sorumlu, fark, açıklama; toplam açık/fazla.
- **Mevcut veri:** `cash_closing_lines.difference` zaten tutuluyor. **Migrasyon:** yok.

### 6. Hesap bazlı yetki + kasa sorumlusu (Orta)
- **Ne işe yarar:** Her kullanıcı yalnız kendi kasasını görür/kapatır; sorumlu belli olur.
- **Ne görür:** Finans Ayarları'nda hesap başına «sorumlu» ve «bakabilen roller/kişiler»; kapanış fişinde sorumlu adı.
- **Mevcut veri:** Hesaplar mevcut hâliyle herkese açık kalır (kısıt tanımlanmadıkça). **Migrasyon:** `cash_account_users (account_id, user_id, can_view, can_close, is_manager)`. Rol adı/`base_role` kullanılır, sabit `role_id` yok.

### 7. Onay akışı (Büyük)
- **Ne işe yarar:** Büyük çıkışta/iptalde/açık farkta ikinci kişi onayı.
- **Ne görür:** Eşik üstü işlem «Onay bekliyor» durumunda (deftere yazılmaz); yetkili onaylar/reddeder; bildirim.
- **Mevcut veri:** Etkilemez; eşik tanımlanmazsa akış kapalı. **Migrasyon:** `cash_approvals` + sistem ayarı eşik tutarı. Büyük: tüm yazma uçları (gider, maaş, iade, transfer) etkilenir.

### 8. Kasa denetim kaydı (Küçük–Orta)
- Mevcut genel denetim kaydı varsa kasa olaylarına süzgeç; yoksa kasa işlemleri (açma/kapatma/iptal/transfer) için görünüm. Hareket kartında «kim, ne zaman, gerekçe» zaten kolonlarda var. **Migrasyon:** büyük olasılıkla yok (mevcut `audit_logs` kullanılır; doğrulanmalı).

### 9. POS/kart takibi ve banka mutabakatı (Büyük)
- Kart tahsilatında komisyon oranı, valör günü, «bankaya geçti» işareti; banka ekstresi (Excel) yüklenip hareketle eşleştirme. **Migrasyon:** `cash_pos_settlements`, `cash_bank_statement_rows`. Tam lira kuralı komisyon kuruşlarıyla çakışır → karar gerekir (aşağıda).

### 10. Cari: tedarikçi/personel avansı (Büyük)
- Tedarikçi kartı, borç/alacak, avans ve mahsup; mevcut maaş/gider akışına bağ. **Migrasyon:** `suppliers`, `supplier_ledger`. Kapsamı geniş; ayrı proje olarak ele alınmalı.

### 11. Nakit akış tahmini (Büyük)
- Taksit vadeleri (gelir) ve planlı giderlerden önümüzdeki 30/60/90 gün tahmini. Yeni tablo gerekmeyebilir (planlı gider için `recurring_expenses` olur).

## 4. Önerilen uygulama sırası
**Faz 1 (migrasyonsuz/az):** 1, 5, 2 → hızlı kazanç.
**Faz 2:** 3, 4, 8, 6.
**Faz 3:** 7, 9, 10, 11 (kullanıcı kararlarına bağlı).

## 5. Kullanıcıya açık sorular (tahmin yapılmadı)
1. Kaç fiziksel kasa/banka hesabı var; her birinin sorumlusu kim? Aynı kasayı birden çok kişi mi kullanıyor?
2. Kasa kimler tarafından kullanılacak (yönetici, muhasebe, kurucu, öğretmen/danışma)? Kimler yalnız görüntüler?
3. Nakit sayımında banknot dökümü isteniyor mu, yoksa tek toplam yeterli mi?
4. Kredi kartı (POS) tahsilatları hangi hesaba, hangi gün geçiyor? Komisyon takibi istiyor musunuz? Komisyon kuruşlu çıkar; «tam lira» kuralı bu alan için nasıl uygulanacak (yuvarlama/istisna)?
5. Onay gerekli mi? Gerekiyorsa hangi tutarın üstünde ve kim onaylayacak (iptal, iade, açık fark dahil mi)?
6. Gider kategorileri hangileri olacak? Fiş/fatura fotoğrafı yüklemek istiyor musunuz?
7. Tedarikçi/personel avansı carisi bu işin kapsamında mı, yoksa ayrı bir iş mi?
8. Hangi raporlar şart (günlük Z, aylık defter, kategori, açık/fazla)? Excel yeterli mi, PDF de gerekli mi?
9. Kapanış kuralı aynı mı kalsın (kapanan güne kadar kilit, yalnız son kapanış yeniden açılır) yoksa kapanmış güne yetkili düzeltmesi/ek kayıt mı istenir?
10. Eski hareketlerin ödeme yöntemi/kategori bilgisi geriye dönük doldurulsun mu, yoksa yeni kayıtlardan itibaren mi?
11. Banka ekstresi eşleştirme (mutabakat) hedefte var mı?
12. Öğretmen/veli/öğrenci hiçbir şekilde kasa görmeyecek varsayımı doğru mu (şimdiki rota kısıtı bu yönde)?
