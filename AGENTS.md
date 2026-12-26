# AGENTS.md — Bilge Tercih (`7sebahattin/bilgetercih`)

Bu dosya depoda çalışan yapay zekâ ajanları içindir (Google Antigravity ve Claude Code). İki ajan aynı depoda çalışır ve **yalnız depo üzerinden** haberleşir: bu dosya, `CLAUDE.md` ve aşağıdaki «Devir notları» bölümü ortak hafızadır. Sohbet geçmişi paylaşılmaz; önemli kararı buraya ya da `CLAUDE.md`'ye yazın.

**Tam kurallar ve dosya haritası `CLAUDE.md`'dedir.** Bu dosya onun yerini tutmaz; işe başlamadan önce `CLAUDE.md`'yi baştan sona okuyun. Aşağıdaki «Kritik Kurallar» bölümü `CLAUDE.md`'den aynen kopyalanmıştır (2026-12-21, v67); ikisi farklı düşerse `CLAUDE.md` geçerlidir.

## Proje özeti

PHP 8+ & MySQL (PDO), çerçevesiz (Vanilla PHP + Vanilla CSS/JS), Chrome PWA destekli kurum web sitesi, 4+1 portallı LMS/ERP paneli ve **Bursluluk Sonuç & Görüşme Sistemi**. Arayüz ve tüm metinler Türkçedir.

- Canlı: `https://bilgetercih.com` (Panel `/panel`, Bursluluk `/panel/bursluluk`, halka açık başvuru `/bursluluk`)
- `main` dalı = canlı. `main`'e her push GitHub webhook'u ile sunucuya otomatik iner.
- Otomatik yükleyici yok; yeni `core/X.php` sınıfı `require_once` ile yüklenir (bkz. Kritik Kurallar).

## İş bölümü

### Antigravity'nin alanı: Bursluluk

Aşağıdaki dosyalar Antigravity'nindir. Claude bu dosyalarda değişiklik yapmaz; yalnız Antigravity'nin PR'larını inceler.

- `core/BurslulukDatabase.php`
- `core/BurslulukInternal.php`
- `core/BurslulukTerm.php`
- `app/models/BurslulukPublicModel.php`
- `app/views/bursluluk.php` (halka açık başvuru sayfası)
- `app/panel/controllers/BurslulukController.php` (Kesin Kayda Aktar metotları hariç, aşağıya bakın)
- `app/panel/views/bursluluk/*` (`convert_form.php` hariç)
- `assets/panel/css/bursluluk.css` (stiller `.burs-wrap` kapsamında kalır)
- `assets/panel/js/bursluluk-print.js`
- `assets/bursluluk/*`

### Ortak dosyalar

İki ajan da dokunur. Antigravity bu dosyalarda **yalnız kendi satırlarını ekler** (kendi rotası, menü satırı, migrasyon kartı, test bölümü, `CLAUDE.md`'deki Bursluluk satırları); başkasının satırını değiştirmez, yeniden düzenlemez, silmez.

- `router.php`, `config/routes.php`, `config/navigation.php`
- `config/version.php`, `sw.js` (sürüm — aşağıya bakın)
- `app/panel/controllers/SuperAdminController.php` (migrasyon kartları)
- `scripts/test_all.php` (test bölümleri)
- `CLAUDE.md`
- Bursluluk verisine de dokunan Claude dosyaları: `app/controllers/HomeController.php` (halka açık başvuru akışı, `findInternalApplicant`), `core/TrUpper.php` (`BURS_TARGETS`), `core/Phone.php` (`BURS_TARGETS`), `middleware/RoleMiddleware.php`, `core/PermissionCatalog.php`. Bunlarda değişiklik gerekiyorsa küçük tutun ve «Devir notları»na yazın.

### Kesin Kayda Aktar (Claude'da, kullanıcı kararı 2026-12-21)

Bursluluk → öğrenci kesin kaydı akışı **Claude'un alanıdır**, dosyası Antigravity'nin alanında olsa bile:

- `BurslulukController::convertForm`, `convertSubmit` ve bu akışın yardımcıları (`kesinKayitUcreti`, `nextSchoolGrade`, `findOnlineApplication`, `convertPrefill`)
- `app/panel/views/bursluluk/convert_form.php`
- `StudentController::createStudentFromPost` / `storeFromBursluluk`, `app/panel/views/students/_new_student_window.php`
- rotalar `/panel/bursluluk/ogrenci/{id}/kesin-kayit` (GET/POST)

Antigravity bu yerleri değiştirmez. `BurslulukController.php` içinde çalışırken bu metotlara dokunmaz; burada değişiklik gerekiyorsa «Devir notları»na yazar, Claude yapar.

### Sürüm numarası

- Antigravity sürümü **artırmaz**: `config/version.php` (`APP_VERSION`), `sw.js` (`CACHE_NAME`) ve `CLAUDE.md` sürüm satırına dokunmaz.
- Sürüm numarasını `main`'e birleştirme sırasında Claude verir; iki dalın aynı numarayı alması böylece önlenir.
- Aynı nedenle `scripts/test_all.php`'ye eklenen yeni bölümün numarası da birleştirmede kesinleşir; dalda bir sonraki boş numarayı kullanın, çakışırsa birleştirmede düzeltilir.

### Dal ve canlıya alma

- Antigravity her zaman `antigravity/bursluluk-<konu>` adlı bir dalda çalışır (ör. `antigravity/bursluluk-seans-raporu`) ve PR açar. **`main`'e asla push etmez.**
- `main`'e birleştirme yalnız kullanıcı açıkça «canlıya al» dediğinde yapılır.
- PR açmadan önce `php scripts/lint.php`, `php scripts/smoke_test.php`, `php scripts/test_all.php` ve `php scripts/theme_check.php` hatasız geçmelidir.
- Veritabanı değişikliği (yeni tablo/kolon) yalnız Süper Admin › Migrasyon Merkezi kartıyla yapılır; kart kullanıcı tarafından elle çalıştırılır. Kod kendiliğinden veri silmez ya da değiştirmez; sayfa açılışında (GET) `CREATE/ALTER TABLE` çalıştırılmaz. Kart çalışana kadar kod eski davranışa düşmelidir (varlık kontrolü `SchemaCache` ile).

## Veritabanları (Canlıda Korunur)

1. **`derspros_bilgetercihcom`** — Ana site ve panel (`config/database.php`).
2. **`derspros_bilgetercih`** — Bursluluk modülü (`core/BurslulukDatabase.php`, `students` & `interviews` tabloları). Varsayılan olarak `config/database.php`'deki `DB_HOST / DB_USER / DB_PASS` değerlerini kullanır; istenirse `config/bursluluk.local.php` ile ezilebilir.

## Kritik Kurallar (CLAUDE.md'den aynen)

- **DB şifreleri repoya GİRMEZ:** `config/database.php` repoda boş `DB_PASS = ''` ile durur. `deploy.php` ve `deploy_webhook.php` sunucudaki mevcut `config/database.php` dosyasını **ASLA ezmez** (`DEPLOY_SECRET = ''`).
- **Deploy öncesi lint ve test zorunlu:** `php scripts/lint.php`, `php scripts/smoke_test.php` ve `php scripts/test_all.php` tüm kontrollerden geçmeli.
- **Sürüm senkronu:** Asset/kod deploy'larında `config/version.php` (`APP_VERSION`) ve `sw.js` (`CACHE_NAME`) birlikte artırılır (`v4` → `v5` ...).
- **"Canlıya al" = `main`'e merge/push:** Ayrıntılar `docs/DEPLOY_WORKFLOW.md` ve `.claude/skills/canliya-al/SKILL.md` dosyalarındadır.
- **CSRF, ACL & Prepared Statements:** Paneldeki her POST/PUT/DELETE ucunda `CSRF::verifyOrFail()`, yetki denetimi (yönetici privilege-escalation koruması dahil) ve PDO prepared statement kullanılır.
- **Dönem (sezon) tek kaynağı:** Aktif dönem YALNIZCA `TermController::activeTermId(): ?int` (oturum seçimi → `is_active=1`; dönem yoksa `null`, asla `0`) ile okunur; `terms` tablosu/`system_settings.academic_year` doğrudan okunmaz. Gerçek aktif dönem için `realActiveTermId()`, akademik yıl için `academicYear()`, tarih-bazlı tablolar için `dateRange()`. Bir öğrencinin şube kaydı kapatılırken (`left_at`) MUTLAKA aynı `term_id` ile sınırlanır (erken kayıt mevcut dönemi bozmaz).
- **Rol kuralları (v14):** Yeni rol adı eklenirse `Auth::SYSTEM_ROLES` güncellenir; `'ortak'` rol adı kodda kullanılmaz (`kurucu`). Rol/ACL yönetimi yalnızca `role:admin`. Sabit `role_id` (3,4,5,6 gibi) yerine rol adı/`base_role` kullanılır. Yeni modül route'u eklenirse `RoleMiddleware::modulePermission` eşlemesine yol önekini ekleyin.
- **Türkçe BÜYÜK HARF kuralı (v27, kullanıcı kararı):** Sisteme girilen her serbest metin Türkçe büyük harf kaydedilir (`i→İ`, `ı→I`). İstisnalar: kullanıcı adı, şifre, PIN, e-posta, telefon/TC, URL ve teknik anahtarlar, seçim (enum) değerleri; duyuru, mesaj, SMS/WhatsApp şablonları, geri bildirim ve web sitesi içerikleri. **Yeni alan/ekran eklerken:** serbest metin POST anahtarını `TrUpper::LINE_KEYS` ya da `MULTI_KEYS`'e, kalıcı kolonunu `TrUpper::DB_TARGETS`'e ekleyin; Excel/CSV/JSON içe aktarmada değeri `TrUpper::text()` ile büyütün; Türkçe metinde ham `strtoupper()`/`mb_strtoupper()`/`.toUpperCase()` KULLANMAYIN (`TrUpper::text()` / `btTrUpper()`). Kuraldan muaf yeni form: `<form data-buyuk-harf="hayir">` + gerekirse `TrUpper::SKIP_PATHS`. CSS `text-transform` ile büyütmeyin (değeri değiştirmez, `i` harfini bozar).
- **Çekirdek sınıf yükleme (v30):** Otomatik yükleyici yok. Yeni `core/X.php` sınıfı ya `panel/index.php`'de `require_once` edilir ya da onu kullanan dosya kendisi yükler (`require_once __DIR__ . '/X.php'`). v29'a kadar `FinancePayments` → `ReceiptService` yüklenmediği için v2 ödeme/iade kaydı «Ödeme kaydedilemedi» veriyordu; `test_all.php` 24. bölüm bunu denetler. Finans `catch` bloklarında `$this->errorDetail($e, 'etiket')` kullanın: gerçek hatayı `error_log`'a yazar, teknik ayrıntıyı yalnız süper admin uyarıda görür (şifre/veri yazılmaz, yalnız sınıf + mesaj + dosya:satır).
- **İşlem tarih + saati (v33, kullanıcı kararı):** Kaydedilen her işlem «12.12.2026 17:28» görünür: `dt_tr($datetime)` ve `op_stamp($isTarihi, $createdAt)` (`core/helpers.php`; iş tarihi kayıt gününden farklıysa «10.12.2026 (kayıt 12.12.2026 17:28)»). Vade tarihleri ve günlük özetler yalnız tarih. Yeni işlem listesinde ham `date('d.m.Y', …)` yerine bunları kullanın; satırın `created_at` (DATETIME) kolonunu sorguya ekleyin (GROUP BY'lı özet sorgularına eklemeyin). `panel/index.php` ve hatırlatma cron'u MySQL oturumunu `SET time_zone = date('P')` ile PHP dilimine (Europe/Istanbul) eşitler.
- **Telefon biçimi (v36, kullanıcı kararı):** Cep telefonu her yerde **başında 0 olmadan 10 rakam** saklanır (`5321234567`) ve **«532 123 45 67»** (`5xx xxx xx xx`) gösterilir. Tek kaynak `core/Phone.php`: `normalize()` (0532…, +90 532…, 90532…, boşluk/tire/parantez → 10 rakam ya da `null`), `display()`, `intl()` (WhatsApp `905…`), `local()` (ilksms `05…`), `telHref()` (`+905…`), `mask()`, `variants()`/`eqParams()` (eski `05…` kayıtla eşleşme: `phone IN (?, ?)`), `searchDigits()`. **Sunucu:** `panel/index.php` her POST'ta `Phone::normalizeRequest` ile `Phone::POST_KEYS` (phone, guardian_phone, veli_telefon, ogrenci_telefon, test_phone, lookup_phone, anne_tlf, baba_tlf) ve dizi `ARRAY_KEYS` (phone[], veli_phone[]) alanlarını 10 rakama çevirir; okunamayan cep numarası «Telefon 0 olmadan 10 rakam olmalı» ile reddedilir (AJAX → 422 JSON), kendi satır hatasını gösteren ekranlar `NO_REJECT_PATHS`'tedir. Excel/JSON içe aktarmada `Phone::clean()`/`normalize()` kullanın. SMS `SmsService::normalizePhone` → `Phone::local`, WhatsApp `Phone::intl`. Girişte telefon kullanıcı adı 0 ile/0 olmadan yazılabilir (`Auth::attempt` `variants`). **İstemci:** `assets/panel/js/phone-input.js` (panel layout, kayıt, halka açık bursluluk) her `input[type=tel]` ve `[data-telefon]` alanını yazarken `5xx xxx xx xx` yapar, baştaki 0/90'ı atar, `window.btPhone.format/normalize/intl` sağlar; JS ile doldurulan değerde `btPhone.format()` kullanın. **İstisna:** kurum/sabit hat telefonu (Sistem Ayarları › Kurum Telefonu) ve birden çok numara yazılan alanlar → `data-telefon="hayir"` (ya da `coklu`), sunucuda `Phone::SKIP_PATHS`. **Mevcut veri:** Migrasyon kartı `phone_format` (`Phone::DB_TARGETS`, `BURS_TARGETS`, telefon biçimli kullanıcı adları) son 24 saatte ilgili veritabanı yedeği indirilmediyse çalışmaz; kod kendiliğinden veri değiştirmez, kart çalışana kadar eski `05…` kayıtlar okunur ve eşleşir. Kart satırları birincil anahtarla değil **değerle** günceller (`UPDATE t SET col=? WHERE col=?`; v40: `student_profiles` gibi `id` kolonu olmayan tablolarda «Unknown column 'id'» veriyordu) — yeni migrasyonlarda `id` kolonu VARSAYMAYIN. **Yeni telefon alanı eklerken:** `type="tel"`, POST anahtarını `POST_KEYS`'e, kolonunu `DB_TARGETS`'e ekleyin; listelerde `Phone::display()`, `tel:` için `Phone::telHref()` kullanın; telefonu `0` ekleyerek/`substr` ile elle biçimlemeyin.
- **Tutar kutuları «10.000,00» (v35, kullanıcı kararı):** Paneldeki her para girişi `<input type="text" inputmode="decimal" data-money>` olur (tam lira kuralı olan finans v2/kasa alanlarında `data-money="lira"`: çıkışta tam liraya yuvarlanır, «,00» gösterilir; eksi serbest alanda `data-money-neg`). `assets/panel/js/money-input.js` (layout `<head>`'de, sayfa betiklerinden önce) yazarken binlik nokta koyar, «.» tuşunu kuruş virgülü sayar, kutudan çıkınca «10.000,00» yapar; sonradan eklenen kutular (MutationObserver) da biçimlenir. Betiklerde tutarı `window.btMoney.parse()` ile okuyun, `btMoney.format()` ile yazın (ham `parseFloat(value)` «10.000,00»'ı 10 okur). Sunucu: tam lira alanları `FinanceV2::parseLira()`, kuruşlu alanlar `money_in()` (`core/helpers.php`); ikisi de «10.000,00 · 10000 · 10000,5 · 10,000.50» okur. Ham `str_replace(',', '.')` ile tutar OKUMAYIN. Yeni tutar kutusu `type="number"` olmaz. Bursluluk ekranları kendi biçimlendiricisini kullanır (dokunulmadı); eski sözleşme/taksit ekranları sunucuda `money_in()` okur, kutuları `type=number` kaldı.
- **Koyu tema & mobil kuralı (v45, kullanıcı kararı):** Panelde (görünüm, panel CSS/JS) renk HER ZAMAN token ile yazılır; `#fff`, `white`, açık gri/pastel zemin ve koyu yazı rengi (satır içi `style`, CSS, PHP dizisi/üçlü ifadesi, JS şablonu) YAZILMAZ — açık temada doğru görünen sabit renk koyu temada beyaz kart / okunmayan yazı olur. Token listesi ve karşılıkları: dosya haritasındaki «Koyu Tema & Mobil Taşma» satırı; yeni bir renge ihtiyaç varsa token'ı hem `panel.css :root` (açık) hem `theme.css` (koyu) içine ekleyin. Bilerek sabit kalan renk (logo zemini, renkli bant üstünde beyaz yazı, makbuz resmi) bildirimin sonuna `/*sabit*/` (PHP/JS satırında `// sabit` ya da `/*sabit*/`) ile, bir blok (ayrı yazdırma penceresinin HTML'i, canvas çizimi) `tema-sabit-basla` … `tema-sabit-bitir` yorumlarıyla işaretlenir. Temayı yüklemeyen sayfalar (giriş, PIN, hata, yazdırma/makbuz) `ThemeLint::THEMELESS`'tedir. **Denetim:** `php scripts/theme_check.php` (ve `test_all.php` 35. bölüm) sabit açık zemin/kenarlık, koyu yazı, tırnaklı renk ve tanımsız `var(--x)` bulursa başarısız olur — deploy öncesi zorunlu. **Mobil:** tablo `.table-wrap` / `.bt-responsive-table` ile yazılır (unutulursa `panel.js` `.bt-scroll-x` kabına alır); geniş içerik için `minmax(min(100%, Npx), 1fr)` kullanın, `min-width` ≥ 320px ve kabı olmayan sabit genişlik vermeyin; sayfa hiçbir zaman yana kaymamalı (≤1023px `html, body { overflow-x: clip }`).
- **Öğrenci/veli hesap şifresi (v63, güvenlik):** Yeni öğrenci/veli hesabına tahmin edilebilir şifre (telefonun son 4 hanesi, TC, doğum tarihi, «1234» vb.) VERİLMEZ: `AccountPassword::unknownHash()` + `must_change_password=1`, giriş bilgisi «Şifre paylaş» ile. Herkese açık (guest) uçlar hesap etkinleştirmez, oturum açmaz ve veli/öğrenci bağlantısı kurmaz; bağlantı yalnız yetkili personel ekranından yapılır. `Auth::attempt` içindeki `AccountPassword::blocksLogin` denetimini kaldırmayın.
- **Çift gönderim, öğretmen kapsamı & rol kimliği (v65):** Kayıt OLUŞTURAN yeni POST ucunda `CSRF::verifyOrFail();` satırının hemen altına `SubmitGuard::once();` ekleyin (formda `CSRF::field()` kullanın; aynı formu sayfa yenilemeden birden çok kez gönderen AJAX ekranlarında çağırmayın ya da forma `data-tekrar-gonder` koyun). Öğretmenin öğrenci/şube gördüğü yeni ekranlarda `TeacherScope::applies()` + `studentCondition()/classCondition()/canSeeStudent()/canSeeClass()` kullanın. SQL'de rol kimliğini sabit yazmayın: `Roles::id('ad')` (`test_all.php` 53. bölüm `role_id = <sayı>` dizgisini yakalar). Sayfa açılışında (GET) `CREATE/ALTER TABLE` ya da `INSERT IGNORE INTO permissions` çalıştırmayın: migrasyon kartına koyun. «Beni hatırla» jetonunu veritabanına düz yazmayın (`Auth::rememberDigest`).
- **Bursluluk CSS izolasyonu:** Bursluluk stilleri `assets/panel/css/bursluluk.css` içinde `.burs-wrap` kapsamındadır; `panel.css`'i etkilemez.

## Devir notları

Her ajan bir işe başlarken ve bitirirken buraya tarihli bir kayıt ekler (en yeni en üstte). Şifre, jeton, kişisel veri yazmayın.

Biçim:

```
### YYYY-AA-GG — <kim: Claude | Antigravity> — <dal / PR>
- Ne yapıldı:
- Açık işler:
- Dokunma (şu an üzerinde çalışılan dosyalar):
```

### 2026-12-26 — Antigravity — antigravity/bursluluk-anasayfa-afis (PR #107, v121)
- Ne yapıldı: `bilgetercih.com` anasayfası açıldığı anda ekranda görünen bursluluk sınavı afiş popup'ı eklendi (`assets/bursluluk/afis-2027.png`, `app/views/home.php`, `app/controllers/HomeController.php`). Yüklenen afişteki `20 | 21 Şubat 2026` yazım hatası orijinal font ve hizalamayla `2027` olarak düzeltildi (724×1024 PNG, 125 KB). Afişin hemen altında büyüyüp küçülen ve parlayan **HEMEN BAŞVUR** (`/bursluluk`) butonu ile sağ üstte `×` kapatma düğmesi bulunur (Escape ve dış alana tıklama ile de kapanır). `HomeController::index()` içinde `BurslulukPublicModel::getSettings()['can_apply']` okunur; panelde başvurular kapatıldığında veya son başvuru tarihi geçtiğinde popup otomatik kapanır (migrasyon gerekmez). Masaüstü (1280×800), mobil (390×844) ve kompakt mobilde (360×640) sıfır en-boy bozulması ve sıfır taşma tarayıcıda doğrulandı. `scripts/test_all.php` 101. bölüm eklendi; `lint.php`, `smoke_test.php`, `theme_check.php` ve `test_all.php` (101/101) geçti. Kullanıcı «canlıya al» talimatıyla `v121` olarak `main`'e birleştirildi.
- Açık işler: Yok.
- Dokunma: Yok.

### 2026-12-26 — Antigravity — antigravity/bursluluk-aktif-ayrim (PR #106, v120)
- Ne yapıldı: Bursluluk › Online Başvurular ekranındaki **AKTİF BAŞVURU** kartının altına `Online Başvuru: X · Kurum Öğrencisi: Y` ayrım notu eklendi (`BurslulukController::applications`, `app/panel/views/bursluluk/applications.php`). Sayım aktif dönem filtresine uyar, iptal kayıtları dışlar ve `SchemaCache::columnExists` ile `is_internal` kolonu yoksa güvenli biçimde eski davranışa düşer (migrasyon gerekmez). `scripts/test_all.php` 100. bölüm eklendi; `lint.php`, `smoke_test.php`, `theme_check.php` ve `test_all.php` (100/100) geçti. Kullanıcı «canlıya al» talimatıyla `v120` olarak `main`'e birleştirildi.
- Açık işler: Yok.
- Dokunma: Yok.

### 2026-12-26 — Antigravity — antigravity/bursluluk-oto-sms (PR #105, v119)
- Ne yapıldı: Online bursluluk başvurusu ve seans değişikliği için otomatik SMS servisi eklendi (`core/BurslulukSms.php`). Yeni başvuruda hem veliye hem öğrenciye giriş kartı linkli (`bilgetercih.com/bursluluk?kod=BTB-...`) ve kısa seanslı SMS gider (iki isimli uzun ad-soyadlarda bile 1 SMS / ≤155 kar); veli ve öğrenci aynı numarayı yazdıysa çift mesaj önlenir (yalnız veli metni gider); mükerrer TC denemelerinde SMS gönderilmez; aynı numaraya 24 saatte en fazla 3 bursluluk SMS'i sınırı ve tam hata izolasyonu vardır (SMS hatası başvuruyu kesmez). Panelde Online Başvurular › Seans & Başvuru Ayarları'na (`BurslulukController::loadPublicBurslulukSettings` / `saveApplicationSettings`, `app/panel/views/bursluluk/applications.php`) veli/öğrenci/seans aç-kapa anahtarları, düzenlenebilir 3 SMS şablonu, yer tutucu düğmeleri ve canlı karakter/1-SMS önizlemesi eklendi (ayarlar `system_settings` tablosunda saklanır, migrasyon gerekmez). Ortak dosya `app/controllers/HomeController.php`'de yalnız `bursluluk()` içindeki yeni başvuru (TC kilidi bırakıldıktan sonra) ve seans değişikliği başarı dallarına `BurslulukSms::sendForApplication` / `sendForSessionChange` çağrısı eklendi. `scripts/test_all.php` 99. bölüm eklendi; `lint.php`, `smoke_test.php`, `theme_check.php` ve `test_all.php` (99/99) geçti. Kullanıcı «canlıya al» talimatıyla `v119` olarak `main`'e birleştirildi.
- Açık işler: Yok.
- Dokunma: Yok.

### 2026-12-23 — Claude — claude/keen-sagan-ccyhql (v115)
- Ne yapıldı: Haftalık program tablosunda bilgi kutusu dersin üstünde açılıyor, saat yazıları ve satırlar büyüdü, 16:20 tonu sınıf programında da var. Migrasyon yok. Bursluluk dosyalarına dokunulmadı.
- Açık işler: yok.
- Dokunma: yok.

### 2026-12-23 — Claude — claude/keen-sagan-ccyhql (v114)
- Ne yapıldı: Haftalık program tablosu yeniden çizildi (1–14 sabit kutu, tek saat başlığı, telefonda da tablo), Bilgi Panosu sayfası (`/panel/ders-programi/bilgi-panosu`), Ders Programı Menüsü'nde Araçlar üst çubuğa taşındı. `test_all.php` 95. bölüm. Migrasyon yok. Bursluluk dosyalarına dokunulmadı; ortak dosyalarda yalnız Ders Programı satırları (`config/routes.php`, `config/navigation.php`) değişti.
- Açık işler: yok.
- Dokunma: yok.

### 2026-12-22 — Claude — claude/festive-carson-kdszgp (v113)
- Ne yapıldı: Gönderim Geçmişi'ne gün gün SMS takibi (Günlük sekmesi), öğretmen programında akşam saat başlıklarına ayrı ton, dersi olmayan öğretmenler listenin sonunda, telefonda şube kartındaki × yalnız «Şube Değiştir / Sil» açıkken. `test_all.php` 94. bölüm. Bursluluk dosyalarına dokunulmadı.
- Açık işler: yok.
- Dokunma: yok.

### 2026-12-22 — Antigravity — antigravity/mobil-altbar-yenileme (PR #98, v112)
- Ne yapıldı: Mobil alt bar (`config/navigation.php`, `app/panel/views/layouts/main.php`, `assets/panel/css/panel.css`) Menü + 5 kısayol (toplam 6 düğme) olarak güncellendi ve tüm roller için en sık kullanılan ekranlara göre yeniden sıralandı. Önbüro (`muhasebe`) ve Yönetici: Menü · Anasayfa · Öğrenci · Yoklama Al · Alınmayan · SMS Gönder (yetkisi kapalı öğeler için Kasa/Borçlu/Bildirim yedekli); Öğretmen: Menü · Anasayfa · Yoklama Al · Program · Etüt · Ödev; Öğrenci: Menü · Anasayfa · Program · Etüt · Devamsızlık · Ödevler; Veli: Menü · Anasayfa · Devamsızlık · Program · Ödemeler · Duyuru; Rehberlik, Kurucu, Admin ve özel idareci rolleri de güncellendi. `nav_icon('missing')` eklendi, 6 düğmeye uyumlu mobil CSS iyileştirildi, `scripts/test_all.php` 15.5, 62 ve 93. bölümler güncellendi/eklendi. Kullanıcı «canlıya al» talimatıyla `v112` olarak `main`'e birleştirildi. Migrasyon gerekmez.
- Açık işler: Yok.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/festive-carson-kdszgp (v111)
- Ne yapıldı: Haftalık program tablosunda hafta sonu için ayrı saat başlığı, öğretmen kısa adı, daha yüksek satırlar; öğrenci kartı Devamsızlık sekmesinde tıklanır kartlar/dersler ve ders + durum süzgeci. `test_all.php` 92. bölüm. Bursluluk dosyalarına dokunulmadı.
- Açık işler: yok.
- Dokunma: yok.

### 2026-12-22 — Claude — claude/festive-carson-kdszgp (v110)
- Ne yapıldı: Haftalık program tablosu (saat üstte, gün solda) + resimle paylaşma, sade yoklama formu ve mesaj kuralları, öğrenci kartında Ders Programı sekmesi, derse giden SMS ve ders bazlı devamsızlık, şube listelerinin döneme göre süzülmesi. `test_all.php` 91. bölüm.
- Bursluluk alanı: `BurslulukController::convertForm` (Kesin Kayda Aktar) şube listesini `TermIsolation::classFormOptions` ile alır; başka bursluluk dosyasına dokunulmadı.
- Açık işler: yok.
- Dokunma: yok.

### 2026-12-22 — Claude — claude/epic-archimedes-8plu1q (v107)
- Ne yapıldı: Kullanıcı kararıyla kurucu ve öteki idari personel «Derse de giriyor» işaretlenip branş verilerek ders programına, yoklamaya ve etüde girebilir (rolü ve yetkileri değişmez). Öğretmen listeleri `Roles::teacherSql()`, kendi dersi/etüdü denetimi `TeacherScope::ownOnly()/requireOwnOr()` ile. `EtutController` yetki çağrıları `requireEtut()` oldu; `test_all.php` 48, 60 ve 71. bölümler buna göre güncellendi, 88. bölüm eklendi. Bursluluk dosyalarına dokunulmadı.
- Açık işler: canlıya alma kullanıcı onayı bekliyor.
- Dokunma: —

### 2026-12-22 — Antigravity — antigravity/idareci-notu-silme (PR #91, v105)
- Ne yapıldı: Kullanıcı kararıyla öğrenci kartındaki sarı **İdareci Notları** için silme yetkisi (`StudentNotes::canDelete()` ve `StudentController::deleteAdminNote()`) `students_delete` yerine ekleme/düzenleme yetkisine (`students_update`) bağlandı. Böylece ekleme/düzenleme yetkisi olan tüm idareciler (Önbüro dahil) ayrı silme yetkisi olmadan da sarı notları silebilir (silinen notlar yine 30 gün Çöp Kutusu'na gider; Rehberlik/Öğretmen erişemez). `scripts/test_all.php` 79. bölüm güncellendi; kullanıcı «canlıya al» talimatıyla `v105` olarak `main`'e birleştirildi. Migrasyon gerekmez.
- Açık işler: Yok.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/keen-sagan-ccyhql (v104 ders programı sürükle-bırak ve saat hesabı)
- Ne yapıldı: Ders Programı'nda ders verme ve öğretmene atama sürükle-bırak ile de yapılır, öğretmen yalnız branşındaki dersi alır, Günler ve Saatler ders süresi + teneffüse göre imleçten itibaren hesaplanır (`ders-programi.js`, `dp-saat.js`, `DersProgramiController`). Bursluluk dosyalarına dokunulmadı. `scripts/test_all.php` 86. bölüm.
- Açık işler: Migrasyon yok.
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/sube-yonetimi-iyilestirme (PR #89, v103)
- Ne yapıldı: Şube yönetimi ve öğrenci atama akışında kullanıcı isteğiyle 6 iyileştirme yapıldı: (1) `core/ClassGrade.php` + Süper Admin › Migrasyon Merkezi kartı `class_school_grade` (`classes.school_grade`, kart çalışana kadar güvenli geri dönüş): Şube Ayarları ve Yeni Şube pencerelerine sınıf seçimi eklendi; seçili sınıf olduğunda «Öğrenci Ekle» listesi yalnız o sınıf mensuplarını gösterir ve `ClassController::enroll` + `bulkAction` sunucu tarafında da zorunlu denetler. (2) Şube detayında (`app/panel/views/classes/show.php`) Ders Programı kartı üste, Öğrenciler kartı alta alındı. (3) Öğrenci satırları/kartları tıklanabilir (`.student-row-clickable`, `.bt-responsive-table`) yapıldı. (4) Öğrenciler kartı üstüne «Şube Değiştir / Sil» seçim modunu aktif eden buton eklendi: varsayılan görünümde silme düğmeleri gizli, aktif edilince toplu seçim kutuları, toplu «Şube Değiştir» (hedef şube sınıf/kontenjan denetimli) ve «Şubeden Çıkar» (artı satır içi hızlı çıkarma) açılır (`POST /panel/sinif/{id}/ogrenci-toplu`, `ClassController::bulkAction`). (5) Aynı dönem içinde tek aktif şube garantisi güçlendirildi (`ClassGrade::activeOtherClassesMap`, `enrollStudent`; diğer dönemlerin erken kayıtlarına dokunulmaz): Öğrenci Ekle listesinde başka şubeye kayıtlı öğrencinin yanında mevcut şube adı yazar, seçilince `X → Y transfer edilecek` rozeti ve alt sayaçta transfer sayısı görünür. (6) PC sürümünde Öğrenci Ekle penceresi genişletildi (`.modal.modal-enroll`, `780px`). (7) `scripts/test_all.php` 85. bölüm eklendi; kullanıcı «canlıya al» talimatıyla `v103` olarak `main`'e birleştirildi.
- Açık işler: Canlıya alındı: `v103`. Canlıda Süper Admin › Migrasyon Merkezi › «Şube Ayarları — Sınıf Seviyesi» (`class_school_grade`) kartı elle çalıştırılmalıdır.
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/sms-veli-oncelik-ve-whatsapp-temizlik (PR #88, v102)
- Ne yapıldı: Kullanıcı isteğiyle üç konu birlikte tamamlandı: (1) **Çoklu «★ Öncelikli» veli ve tüm mesajlarda öncelikli kuralı:** `app/panel/views/students/form.php` ve `_new_student_window.php` içinde `★ Öncelikli` düğmesi tekil radyo yerine çoklu aç-kapa (`setPrimary`/`unmarkPrimary`, `setGPrimaryState`) oldu (birden fazla veli öncelikli işaretlenebilir, en az bir veli öncelikli kalır). `AttendanceNotify::smsGuardians()` eklendi (tüm `is_primary=1` veliler; önceliksiz veliye sızmaz), `AttendanceNotify::dispatch()`, `SmsAudience::fromStudents()`, `SmsController::plan()`, `EtutTalep::sendAbsentSms()`, `FinanceReminders::pickGuardians()` ve `PaymentController::reminder()` bu kurala bağlandı (`AnnouncementTargets::parentContacts` zaten `is_primary=1` kullanıyordu). (2) **«Veli Ödeme ikazı gönderilmesin» (`no_payment_reminder`) denetimi ve hata düzeltmesi:** Eski kodda `FinanceReminders::guardians()` SQL'de `no_payment_reminder=0` süzdüğü için öncelikli velide ikaz kapalıyken 2. (önceliksiz) veliye ödeme SMS'i sızıyordu ve `PaymentController::reminder()` bu alanı hiç denetlemiyordu. Artık `FinanceReminders::guardians()` `is_primary` + `no_payment_reminder` + `u.status='active'` döndürür; `pickGuardians()` önce öncelikli velileri ayırır sonra ikazı kapalı olanları eler (sızıntı yok), `plan()` `'ödeme ikazı kapalı'` nedeni yazar, `manualPlan()` + `FinanceReminderController` + `finance-sms.js` önizlemede `opted_out` listesini ayrı gösterir; `PaymentController::reminder()` da aynı kuralı uygular. (3) **WhatsApp API temizliği (manuel köprü linklerine dokunulmadı):** `SmsService::sendWhatsApp`/`isWpEnabled`, `SmsBatches` WhatsApp API dalı, `AttendanceNotify::sms()` WhatsApp API geri dönüşü, `sms/settings.php` (`whatsapp_enabled`, `sms_default_channel`, `WhatsApp Test`), `sms/compose.php` kanal seçici, `sms/templates.php` `wp_body`, `sms/logs.php` kanal filtresi, `attendance/form.php`, `students/_messages.php` ve `config/navigation.php` («SMS Gönder») temizlendi; `SmsController::saveSettings()` eski `whatsapp_enabled` ayarını `'0'` yapar. Makbuz paylaşımı, şifre paylaşımı, ön kayıt linki ve etüt manuel `wa.me` / WhatsApp Web linklerine dokunulmadı. (4) `scripts/test_all.php` 84. bölüm eklendi; kullanıcı «canlıya al» talimatıyla `v102` olarak `main`'e birleştirildi. Migrasyon gerekmez (`student_guardian_links.no_payment_reminder` zaten `student_definitions` ile mevcut).
- Açık işler: Canlıya alındı: `v102`. **Claude'a not:** Kullanıcı isteğiyle `_new_student_window.php` içinde yalnızca veli kartı `markGPrimary` → `setGPrimaryState` çoklu öncelikli toggle'ı güncellendi; Kesin Kayda Aktar akışına dokunulmadı.
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/ilksms-api-duzeltme (PR #87, v101)
- Ne yapıldı: Kullanıcı isteğiyle İlkSMS API dokümantasyonu (`https://www.ilksms.com/okul-toplu-sms-api-entegre-dokumani`) ve canlı uç yanıtları incelenerek mevcut entegrasyondaki hatalar düzeltildi: (1) `core/SmsService.php`: `apiCall()` `application/x-www-form-urlencoded` (`http_build_query`) yerine `Content-Type: application/json; charset=utf-8` + `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` gönderecek şekilde düzeltildi; `telMesajlar` çift kodlanmış string yerine gerçek JSON dizisi (`buildNtonPayload`) oldu; canlı İlkSMS yanıtındaki `state` (`"true"`/`"false"`/boolean) ve `description`+`code` ayrıştırması (`isApiSuccess`, `extractMessage`, `extractBalance`) eklendi; `detectTypeStatic()` UTF-8 `/u` bayrağı ve `sendBulk()` parça bazlı `tur` tespiti eklendi; `isReady()` onaylı gönderici başlığını (`senderTitle`) da denetler hale getirildi; HTTP 404/4xx/5xx ayrımı (`uncertain` yalnız belirsiz durumlarda) ve `/api/whatsapp` 404 uyarısı eklendi; dokümante edilen `/api/okulnosms` (`sendBySchoolNumbers`) ve `/api/gruplar` (`getGroups`) ile opsiyonel `tarih`/`saat` desteği eklendi. (2) `app/panel/controllers/SmsController.php`: ayarlarda `trim()` + kanal beyaz listesi + `SMS_SETTINGS_UPDATE` denetim kaydı (şifre yazılmaz), `balance()` kimlik bilgileri varsa servis kapalıyken de sorgulama, `testSend()` `session_write_close()`. (3) `app/panel/views/sms/settings.php`: `testPhone` `type="tel"`, `el.innerHTML` yerine güvenli `textContent` (XSS giderildi), XHR başlıkları, onaylı başlık gösterimi ve WhatsApp API notu. (4) `assets/panel/js/sms-compose.js` ve `core/AttendanceNotify.php` hata/kredi uyumu. (5) `scripts/test_all.php` 83. bölüm eklendi; kullanıcı «Canlıya al» talimatıyla `v101` olarak `main`'e birleştirildi. Migrasyon gerekmez.
- Açık işler: Canlıya alındı: `v101`. Canlıda İlkSMS panelinden alınan API şifresi ve onaylı başlığın doğruluğu «Bakiye Sorgula» / «SMS Test» ile doğrulanmalı.
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/bursluluk-karekod-giris (PR #85, v100)
- Ne yapıldı: İki parçalı Bursluluk Karekod Sistemi ve kapsamlı güvenlik/dönem/veri bütünlüğü sertleştirmeleri (`K1–K5`, `Y1–Y10`, `O5–O7`) uygulandı: (1) `app/views/bursluluk.php` tam ekran yüksek kontrastlı karekod modalı (`#btbQrModal`, `.btb-qr-modal-box`, `beforeprint`/`@media print`), doğrulanmamış QR görünümünde `Phone::mask` maskeleme, `maxlength="20"` ve `HTTP_X_FORWARDED_PROTO` kontrolü; (2) `core/BurslulukCheckin.php`, lokal `assets/bursluluk/jsQR.min.js` (Apache-2.0, CDN yok), `assets/bursluluk/qr-checkin.js` (`BarcodeDetector` + `jsQR`, PIN kilidi nabzı `/panel/kilit/nabiz`, 423/401/302/500/503 hata yönetimi, el okuyucu `queuedScan` kuyruğu), `app/panel/views/bursluluk/karekod_giris.php`, `SuperAdminController` `bursluluk_checkin` kartı, rotalar/menü/`RoleMiddleware`; (3) `BurslulukController` içinde `qrCheckin*` (`PinLock::touch()`, dönem kontrolü, atomik `Undo`), `autoAssignRooms` `GET_LOCK('bt_burs_rooms_assign')` + `sinava_girdi` koruması, `importUpload` `GORULDU`/`$siraCol !== 0` düzeltmesi, `exportApplicationsCsv` `csvSafe()` + `BURSLULUK_EXPORT` denetim kaydı, `updateApplicationStatus`/`updateApplicationSession`/`deleteApplication` dönem & salon/karekod temizliği, `findActiveByTc`/`internal*` dönem izolasyonu, `buildInternalSyncPlan` `ONLY_FULL_GROUP_BY` + aktif veli filtresi, `updateRoom`/`deleteRoom`/`clearRoomAssignments`/`printRoomList` (`room_print.php` çoklu seans seçici), `readXlsx` `inlineStr` + `finally`, `money_in()` + aralık doğrulaması, `SubmitGuard::once()` ve `applications.php`/`rooms.php`/`kurum_ogrencileri.php` arayüz düzeltmeleri; (4) `BurslulukInternal` (`fieldForHeader`, `resolve11Field`, telefon doğrulaması) ve `BurslulukPublicModel` (`activeTermWhere`, `acquireTcLock`/`releaseTcLock`, `getSettings` boş seans, `updateSession` korumaları); (5) **Ortak dosya `app/controllers/HomeController.php` (küçük değişiklik):** `?kod=` bloğunun `bursluluk_verified_apps` eklememesi + `bursluluk_qr_fail` hız sınırı, `acquireTcLock`/`releaseTcLock`, `dup_unverified` `bursluluk_lookup_fail` sayacı, `honeypot`/`!$canApply` sıralaması ve `findInternalApplicant()` `BTB-` desteği; (6) `origin/main` (`v99`) ile birleştirildi, `scripts/test_all.php` 81 ve 82. bölümler eklendi; kullanıcı «sen canlıya al» talimatıyla `v100` olarak `main`'e birleştirildi. Kesin Kayda Aktar bloğuna dokunulmadı.
- Açık işler: Canlıya alındı: `v100`. Canlıda Süper Admin › Migrasyon Merkezi › **Bursluluk Karekod Giriş Kaydı** (`bursluluk_checkin`) kartı elle çalıştırılmalıdır (kart çalışana kadar sistem mevcut `status` ve `updated_at` kolonlarıyla çalışır). **Claude'a not:** Halka açık girişteki `index.php` oturum çerezi bayrakları (`HttpOnly/Secure/SameSite`), `config/database.php` MySQL `SET time_zone` eksikliği ve `assets/panel/js/phone-input.js` `maxlength="13"` ezmesi Antigravity dosya alanı dışında olduğu için dokunulmadı; uygun bir dalda Claude tarafından ele alınabilir.
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/ogrenci-idareci-notlari (PR #84, v98)
- Ne yapıldı: Kullanıcı isteği ve 2 kararının onayıyla öğrenci profili «Genel Bilgiler» sekmesinde Kişisel Bilgiler kartının altına doğrudan eklenebilen, satır içinde düzenlenebilen ve silinebilen çoklu **İdareci Notları** eklendi (`core/StudentNotes.php`, `app/panel/controllers/StudentController.php` `storeAdminNote`/`updateAdminNote`/`deleteAdminNote`, `app/panel/views/students/_admin_notes.php`, `app/panel/views/students/show.php`, `assets/panel/js/student-notes.js`, `assets/panel/css/panel.css`, `config/routes.php`, `panel/index.php`). Erişim yalnız Süper Admin (`admin`), Müdür (`yonetici`), Kurucu (`kurucu`) ve Önbüro (`muhasebe`) rol ailelerine (bunların özel rolleri dahil) açıktır; Rehberlik ve Öğretmen göremez/işlem yapamaz (`StudentNotes::requireManager()` + `students_read` / `students_update` / `students_delete`, v95 kuralı gereği Önbüro'da silme kapalı kalabilir). Notlar Türkçe BÜYÜK HARF (`TrUpper`) kaydedilir, silinen notlar Çöp Kutusu'na (`TrashBin`, `ogrenci_idareci_not`) 30 gün gider, ekleme/düzenleme/silme İşlem Geçmişi'ne (`StudentHistory`) yazılır ve idareci olmayan ailelerden gizlenir. Migrasyon kartı `student_admin_notes` (`student_admin_notes` tablosu; kart çalışana kadar güvenli geri dönüş). `scripts/test_all.php` 79. bölüm eklendi; kullanıcı «canlıya al» talimatıyla `v98` olarak `main`'e birleştirildi.
- Açık işler: Canlıda Süper Admin › Migrasyon Merkezi › «Öğrenci Kartı — İdareci Notları (v98)» (`student_admin_notes`) kartı çalıştırılmalı.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/epic-archimedes-8plu1q (v93 Akademik başlığı)
- Ne yapıldı: Muhasebe, kurucu, rehberlik ve öğretmen menüsünde «Öğrenci & Öğretmen» ile «Akademik» tek «Akademik» başlığında birleşti; muhasebe ve kurucuda en üstte.
- Açık işler: Yok.
- Dokunma: —

### 2026-12-22 — Claude — claude/epic-archimedes-8plu1q (v92 Menü başlıkları)
- Ne yapıldı: «Ek Yetkiler» başlığı kalktı; sonradan verilen ekranlar menüde konusuna göre başlıklara dağılır (`nav_merge_extra`). v91 canlıda.
- Açık işler: Yok.
- Dokunma: Yeni menü öğesini yönetici menüsündeki doğru bölüme ekleyin; öteki rollere oradan dağılır.

### 2026-12-22 — Claude — claude/epic-archimedes-8plu1q (v91 Her yetki her personel rolüne)
- Ne yapıldı: `requireRole`/rota listesinde `yonetici` varsa bütün personel rolleri kapıdan geçer, erişimi yalnız yetki belirler (Bursluluk uçları dahil). Ayrıntı `CLAUDE.md` v91 satırı; test 71.
- Açık işler: Canlıya alınmadı.
- Dokunma: Yeni bursluluk ucunda rol listesi yetmez, `Auth::requirePermission()` şart.

### 2026-12-22 — Antigravity — antigravity/bursluluk-cop-kutusu
- Ne yapıldı: `app/panel/controllers/BurslulukController.php` içindeki `deleteApplication()`, `deleteRoom()` ve `internalDelete()` metotları doğrudan `DELETE` yerine `TrashBin::remove()` ile Çöp Kutusu'na (`bursluluk_basvuru`, `bursluluk_salon`, `bursluluk_kurum`) bağlandı. Başlıklarda TC kimlik no kullanılmadı; `deleteRoom()` silmeden önce salon kaydını okuyup yoksa hata/yönlendirme yapıyor. Bursluluk DB tabloları (`students`, `interviews`) olduğu gibi bırakıldı. `scripts/test_all.php` 74. bölüm eklendi; `lint.php`, `smoke_test.php`, `theme_check.php` ve `test_all.php` (74/74) geçti. Sürüm numarasına dokunulmadı (`v89`).
- Açık işler: Migrasyon gerekmez. Canlıya alındı: v90 (`test_all.php` 74. bölüm). Bilinen: salon silinip geri alınınca öğrencilerin salon/sıra atamaları geri gelmez (kullanıcı kabul etti).
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/epic-archimedes-8plu1q (v88 Kurucu yetkileri)
- Ne yapıldı: Kurucu, `'yonetici'` yazan her rol kapısından geçer (`Auth::expandRoles`; Bursluluk uçları dahil, yetkisi varsa); Roller ekranı sadeleşti; `finance_contract_print` ve `settings_rollover` yetkileri. Ayrıntı `CLAUDE.md` v88 satırı; test 71.
- Açık işler: Canlıya alınmadı. Alınınca `full_permissions` kartı çalıştırılmalı.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/epic-archimedes-8plu1q (v85 Roller & Yetkiler denetimi)
- Ne yapıldı: Tüm rotalar 8 sistem rolü + 7 özel rol × 3 yetki düzeyinde yalıtılmış ortamda denendi; yetki açıkları, ölü menü bağlantıları ve özel rol atlamaları düzeltildi. Ayrıntı `CLAUDE.md` v85 satırı ve «Yetki eklerken» kuralı; test 71.
- Bilgi: `EtutController` artık `Auth::family()` kullanır; `core/EtutTalep.php` `applySchema` yetki kurulumu düzeltildi (olmayan `description` kolonu, ters bağımsız değişken). `etut_talep` kartı yetki adımında hata verdiyse yeniden çalıştırılmalı.
- Açık işler: Canlıya alınmadı. Alınınca Süper Admin › Migrasyon Merkezi › `full_permissions` kartı çalıştırılmalı.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/stoic-bardeen-nq3v5f (v82 Devamsızlık Denetimi)
- Ne yapıldı: Devamsızlık modülü tüm rollerde yalıtılmış ortamda uçtan uca denendi, hatalar düzeltildi (`core/AttendanceNotify.php`, `AttendanceController`, `AttendanceReminders`, öğrenci kartı sekme denetimi, yoklama çizelgesi, oranlar). Ayrıntı `CLAUDE.md` v82 satırı; test 68. bölüm. Migrasyon yok.
- Açık işler: Canlıya alındı: v82 (`test_all.php` 68. bölüm).
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/haftalik-program-sekme
- Ne yapıldı: Kullanıcı izni ve 5 sorunun onayıyla `/panel/program` ekranının admin/yönetici görünümü yenilendi (`app/panel/controllers/ScheduleController.php`, `app/panel/views/schedule/index.php`, `assets/panel/css/schedule-tabs.css`, `assets/panel/js/schedule-tabs.js`, `scripts/test_all.php` 66. bölüm). Üstte «Sınıf» ve «Öğretmen» sekmeleri, masaüstünde solda aranabilir şube/öğretmen listesi (yayında programı olmayanlar soluk `is-empty`, tıklanınca «Bu şubenin/öğretmenin yayında programı yok» mesajı), sağda sayfa yenilenmeden anlık açılan haftalık program; telefonda sol liste yerine üstte aranabilir açılır kutu. Akademik yıl girişi ve Göster düğmesi kaldırıldı, sol alttaki çalışma dönemi (`TermController::activeTermId()` + `TermIsolation::classScope`) kullanılıyor. İlk açılışta Sınıf sekmesi ve ilk şube geliyor, son seçim tarayıcıda (`localStorage`) hatırlanıyor, seçim adres çubuğuna (`?sinif=` / `?ogretmen=`) yazılıyor. Öğrenci (`$studentView`), öğretmen (`$ownView`), veli ve Ders Programı yönetim modülüne dokunulmadı; sürüm numarası değiştirilmedi (`v79`). `node --check`, `lint.php`, `smoke_test.php`, `theme_check.php` ve `test_all.php` (66/66) geçti.
- Açık işler: Migrasyon gerekmez. Canlıya alındı: v80 (`test_all.php` 66. bölüm).
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/etut-talep (PR #63)
- Ne yapıldı: Kullanıcı izni ve 10 kararın onayıyla Birebir / Etüt 20 dakikalık talep & randevu sistemi eklendi (`origin/main` v79 dala birleştirildi; sürüm numarasına dokunulmadı). Yeni `core/EtutTalep.php` (migrasyon kartı `etut_talep`: `etut_requests`, `etut_settings` tabloları + `etut_settings` yetkisi; kart çalışana kadar mevcut slot ekranı çalışmaya devam eder, eski `etut_slots`/`etut_bookings` kayıtları silinmez ve geçmişte salt okunur görünür). Açık saat hesabı kurumun Günler ve Saatler tablosu (`dp_tables` + `dp_periods`), öğretmene özel kapalı saatler (`dp_closed`), yayınlanmış ders programı (`class_schedules`: öğretmen + öğrenci şubesi) ve mevcut aktif etütleri birlikte denetler; boş ders saatlerini 20 dk'lık parçalara böler. Aynı anda çifte talep `GET_LOCK` + transaction + `FOR UPDATE` ile engellenir. Öğrenci tüm aktif öğretmenlerden talep açar (`pending`, günde en fazla 2, bekleyen en fazla 3); öğretmene panel+WebPush bildirimi gider. Öğretmen kabul/ret (gerekçe opsiyonel) yapar veya öğrenci için doğrudan `approved` etüt oluşturur (öğrenci onayı aranmaz). Yanıtsız talepler saati gelince `expired` düşer ve öğrenciye bildirim gider; etüt öncesi (varsayılan 15 dk, Etüt Ayarları'ndan değiştirilir) iki tarafa da panel+WebPush hatırlatma gider (`scripts/etut_reminders_cron.php`). İki taraf da 1 saat öncesine kadar (ayarlanabilir; admin/yönetici kısıtsız) iptal edebilir ve karşı tarafa bildirim gider. **Gelmedi akışı:** öğretmen «Gelmedi» deyince öğrenci `absent` işaretlenir, veliye panel bildirimi gider, öğretmenin ekranında her aktif veli için `Phone::intl()` + `EtutTalep::absentSmsText()` ile hazır metinli `wa.me/90XXXXXXXXXX?text=...` WhatsApp düğmesi (yönlendirme sonrası `?gelmedi_id=` kalıcı kartı + satır içi düğmeler; telefonu olmayan velide «Velinin telefonu kayıtlı değil») görünür. SMS yalnız `SmsService::isReady()` ise gönderilir; kurulu/etkin değilse «SMS gönderilemedi» uyarısı gösterilmez. Veli salt okunur görür. Yeni görünümler: `talep_student.php`, `talep_manage.php`, `talep_parent.php`; 8 yeni rota; `scripts/test_all.php` 66. bölüm (66/66 geçti).
- Açık işler: Canlıya alındı: v81 (`test_all.php` 67. bölüm). Canlıya alındıktan sonra Süper Admin › Migrasyon Merkezi'nden `etut_talep` kartı çalıştırılmalı ve cPanel cron'a `* * * * * php .../scripts/etut_reminders_cron.php >/dev/null 2>&1` eklenmeli. İsteğe bağlı olarak `core/TrUpper.php` içine `etut_requests` kolonları (`topic`, `teacher_note`, `reject_reason`, `cancel_reason`) eklenebilir (kayıt anında `EtutTalep`/`EtutController` zaten `TrUpper::text()` uygular).
- Dokunma: Yok.

### 2026-12-21 — Antigravity — antigravity/kasa-defteri
- Ne yapıldı: Kullanıcı izni ve 12 sorunun onayıyla Günlük Kasa Defteri, Müdüre Devir ve Kuruculara Aylık Döküm eklendi. Yeni `core/CashLedger.php` (migrasyon kartı `cash_ledger`: `cash_handovers`, `cash_month_reports`, `cash_ledger_settings`, `cash_accounts.role_key` + `MÜDÜR KASASI` hesabı; kart çalışana kadar kasa bugünkü gibi çalışır). `FinanceCash::daySummary` devir hareketlerini açılışa katar, `closeDay` `MÜDÜR KASASI`'nı muhasebeci sayımından dışlar ve kör sayım desteği verir. Muhasebeci yalnız açık günü görür, banka/POS bakiyesini ve geçmiş toplamları/raporları/Excel'leri görmez, kapanış fişini yalnız kapatırken yazdırır, panodaki aylık toplam kutuları gizlenir, Tahsilatlar yalnız bugünü gösterir. Müdür (`yonetici`/`admin`) bekleyen devri teslim alır (bozukluk bırakma + devir farkı), kör sayımı açıp kapatır, ayın son günü kapanınca ayı kapatır (kuruculara panel bildirimi, gerekçeli yeniden açma + «DÜZELTİLDİ» notu). Yeni ekranlar: `cash_closed_today.php`, `cash_monthly.php`, `cash_monthly_print.php`; 7 yeni rota (`/panel/kasa/devir`, `/panel/kasa/kor-sayim`, `/panel/kasa/aylik*`); `test_all.php` 60. bölüm. Sürüm numarası değişmedi (`v72`).
- Açık işler: Canlıya alındı: v78 (`test_all.php` 64. bölüm). Canlıya alındıktan sonra Süper Admin › Migrasyon Merkezi'nden `cash_ledger` kartı çalıştırılmalı.
- Dokunma: Yok.

### 2026-12-22 — Antigravity — antigravity/odev-ekle-duzeltme
- Ne yapıldı: Kullanıcı izniyle Ödev Ekle/Düzenle akışı öğretmen, yönetici ve admin rolleri için uçtan uca incelendi ve bulunan tüm mantık hataları düzeltildi:
  1. **Şube→ders süzgeci eksikti:** `AssignmentController::index()` ve `show()` tüm aktif dersleri listeliyordu; sınıf seçilmeden Ders kutusu aktifti. Canlı ders programı tablosu (`class_schedules`, `is_active=1`) kaynak alınarak `TeacherScope::coursesByClass()` ve `TeacherScope::classHasCourse()` eklendi (mevcut `TeacherScope` metotlarına dokunulmadı). Formda sınıf seçilmeden Ders kutusu pasif (`disabled`), sınıf seçilince yalnız o şubede okutulan aktif dersler (öğretmen için yalnız kendisinin o şubede girdiği aktif dersler) geliyor; şubede aktif ders programı yoksa katı kural (kullanıcı kararı) gereği «Bu şubede tanımlı aktif ders yok» uyarısı gösterilip gönderim engelleniyor. Admin/yönetici şube listesi seçili çalışma dönemine (`TermIsolation::classScope`) göre süzülüyor.
  2. **Sunucu doğrulaması (`validateInput`) eksikleri:** `courses.is_active=1` kontrolü yoktu (pasif ders kabul ediliyordu), dersin o şubede okutulduğu ve öğretmenin o şubede o derse girdiği doğrulanmıyordu; güncellemede aynı şubede başka bir derse geçiş yakalanmıyordu. `validateInput()` içine `courses.is_active=1`, `TeacherScope::classHasCourse()`, güncellemede değişmeyen `(class_id, course_id)` koruması (`$keepCourseId`) ve doğrudan çağrılarda da `TrUpper::text()` (Başlık tek satır, Açıklama çok satır) eklendi; güncellemede `due_date` değiştiyse `TermIsolation::stamp()` yenileniyor.
  3. **Yönetici rol tutarsızlığı:** Yönetici `assignments_create` yetkisiyle «+ Ödev Ekle» düğmesini görüyordu ancak `POST /panel/odev/kaydet` rotası ve `AssignmentController::store()` yalnız `admin,ogretmen` kabul ediyordu (kaydet deyince `/panel/yetkisiz`). Kullanıcı kararıyla yöneticiye ödev verme yetkisi tamamlandı (`config/routes.php` + `store()` → `admin,yonetici,ogretmen`). Ayrıca `show.php` içinde notlandırma formu ve Düzenle modalı `$canManage` yerine `$canUpdate` (`assignments_update`) ile tutarlı hale getirildi.
  4. **Form kısıtları, tema & mobil:** Başlık `maxlength="300"` → `255` (sunucu 255 sınırı ile eşitlendi), Son Tarih'e `min` (düzenlemede geçmiş mevcut tarih korunur, yeni geçmiş tarih engellenir), Maks. Puan'a `min="1" max="1000" step="1"` eklendi; sabit `#ef4444` renkleri `var(--t-red-fg)` token'ına çevrildi; ekle/düzenle modallarına mobil tam görünüm/safe-area düzeni (`.asg-modal-backdrop` / `.asg-modal`) eklendi.
  5. **Testler:** `scripts/test_all.php` 60. bölüm eklendi (SQLite bellek DB ile `TeacherScope::coursesByClass/classHasCourse`, `validateInput` aktif/pasif ders, şube/öğretmen kapsamı, `TrUpper`, güncelleme koruması, yönetici rota/store tutarlılığı ve görünüm kontrolleri). `lint.php`, `smoke_test.php`, `theme_check.php` ve `test_all.php` (60/60) geçti.
- Açık işler: Migrasyon gerekmez. Canlıya alındı: v77 (`test_all.php` 63. bölüm).
- Dokunma: Yok.

### 2026-12-21 — Claude — claude/stoic-rubin-lol6q7 (v76 Sözleşme Tarihi)
- Ne yapıldı: Sözleşmedeki Tarih artık öğrencinin sisteme ilk kaydedildiği gün (`users.created_at`); okunamazsa sözleşme günü (kullanıcı kararı). Yalnız `core/StudentContract.php`, sekme notu, test 57. bölüm, sürüm.
- Açık işler: Yok.
- Dokunma: Yok.

### 2026-12-21 — Antigravity — antigravity/ogrenci-program-test
- Ne yapıldı: Kullanıcı izniyle öğrenci `/panel/program`, öğrenci ana sayfa/sınıfım ve veli program ekranları uçtan uca test edildi; bulunan hatalar ve kullanıcı onaylı davranış kararları uygulandı (`ScheduleController.php`, `schedule/index.php`, `VeliController.php`, `veli/schedule.php`, `veli/student.php`, `OgrenciController.php`, `ogrenci/dashboard.php`, `core/DersProgramiYayin.php` yalnız okuma `pendingForTerm()`, `scripts/test_all.php` 65. bölüm).
  Bulunan hatalar ve tekrar adımları:
  1. **Öğrenciye yönetici filtreleri & IDOR:** Öğrenciyle `/panel/program` açıldığında `$ownView` yalnız öğretmendi; öğrenci tüm şube/öğretmen filtrelerini ve `dpLocked` yönetim uyarısını görüyordu, `?sinif=`/`?ogretmen=`/`?yil=` ile başka şubelerin programını açabiliyordu → `$studentView` yalıtıldı, adres parametreleri yok sayılıyor, başlık «Ders Programım» yapıldı.
  2. **Birden çok dönem / erken kayıtta yanlış şube ve boş program:** Aktif dönemde (`2025-2026`) okurken gelecek döneme (`2026-2027`) erken kayıtlı öğrencide `class_enrollments ORDER BY enrolled_at DESC LIMIT 1` gelecek dönemin şubesini ve pasif şubeleri seçebiliyordu; ayrıca `ScheduleController` öğrenci yolunda `TermIsolation::classScope` yoktu, `VeliController::schedule()`/`student()` ve `OgrenciController::index()`/`myClass()` ise hiç dönem/yıl filtresi koymuyordu (öğrenci ve veli farklı program görüyordu) → Ortak `ScheduleController::resolveStudentClass()` (önce gerçek aktif dönem + `classes.is_active=1`) ve `studentRows()` (`TermIsolation::classScope`) ile eşitlendi.
  3. **Yayın günü gelen programda veli/öğrenci paneli gecikmesi:** `VeliController::schedule()`/`student()` ve `OgrenciController::index()` `DersProgramiYayin::activateDue($db)` çağırmıyordu → eklendi. Kullanıcı onayıyla ileri tarihli bekleyen yayın varsa (`DersProgramiYayin::pendingForTerm()`) öğrenci ve veli programında yürürlük tarihi bilgi bandı gösteriliyor.
  4. **Şubesiz / boş program ekranı:** Şubesi olmayan öğrenci `/panel/program` açtığında «Sınıf veya öğretmen seçin» görüyordu; dersi olmayan şubede telefonda 7 boş gün sekmesi çıkıyordu → temiz boş-durum kartları eklendi.
  5. **Saat biçimi farkında hücre kaybı & boş/NULL öğretmen-ders PHP 8.3 uyarıları:** `ScheduleController` öğrenci sorgusunda `INNER JOIN users/courses` öğretmensiz dersi düşürüyordu; `CONCAT` `COALESCE` içermediği için `htmlspecialchars(null)` PHP 8.3 uyarısı üretiyordu; `09:00:00` ile `09:00` aynı slotta olunca masaüstü grid'de ilk ders kayboluyordu; boş/`#rgb` `color_hex` bozuk CSS (`background:18`, `#f0018`) üretiyordu → `LEFT JOIN` + `COALESCE`, `HH:MM` karşılaştırma ve `normalizeHex()` ile giderildi.
  6. **Koyu tema & telefon görünümü:** Koyu temada gün sekmesi sayaç rozeti (`rgba(15,23,42,.08)`) görünmüyordu (`var(--surface-3)` yapıldı), koyu ders renkleri düşük kontrast oluşturuyordu (kullanıcı onayıyla koyu temada ders adı `var(--text-primary)`, renk sol şeritte), telefonda alttaki çift «Ders Listesi» tablosu kullanıcı onayıyla `≤767px`'te gizlendi, kırılım noktası `767px` ile `panel.css`'e eşitlendi.
  7. **`sw.js` önbelleği:** İncelendi; `request.mode === 'navigate'` ağ-öncelikli çalışıyor ve HTML önbelleğe alınmıyor, `sw.js` kaynaklı bayat program sorunu yok.
- Açık işler: Migrasyon gerekmez. Canlıya alındı: v79 (`test_all.php` 65. bölüm).
- Dokunma: Yok.

### 2026-12-21 — Claude — claude/happy-knuth-hyv610 (v75 Alınmayan yoklama bildirimleri)
- Ne yapıldı: `core/AttendanceReminders.php` (öğretmene 4 hatırlatma, sonra yönetici + muhasebeye bildirim), `/panel/yoklama/alinmayan` + «Öğretmeni uyar», yoklama formunda sonraki dersten kopyalama. Sürüm v75, `test_all.php` 62. bölüm.
- Açık işler: Canlıda `attendance_reminders` migrasyon kartı çalıştırılmalı; `dp_reminders_cron.php` cron'u her dakika çalışıyor olmalı.
- Dokunma: Yok.

### 2026-12-21 — Claude — claude/happy-knuth-hyv610 (v74 Geçici ders yoklaması)
- Ne yapıldı: Öğretmen Yoklama ekranına «Geçici Derse Gir» düğmesi (`/panel/yoklama/gecici`, `core/SubstituteAttendance.php`). Migrasyon yok. Sürüm v74, `test_all.php` 61. bölüm.
- Açık işler: Yok.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/project-thread-vzjjeh (Kasa raporları, v72)
- Ne yapıldı: Antigravity'nin Kasa araştırmasındaki ilk üç madde (kullanıcı kararı «İlk üçünü yap»): Kasa ekranında ve kapanış fişinde ödeme yöntemine / işlem türüne göre gün özeti, `/panel/kasa/farklar` açık / fazla geçmişi, `/panel/kasa/rapor` süzgeçli kasa raporu + Excel. Yeni `core/FinanceCashReport.php` (yalnız okur), `test_all.php` 59. bölüm. Migrasyon yok.
- Açık işler: Kullanıcının onayıyla v72 olarak canlıya alındı (PR #53). `antigravity/arastirma-kasa` belgesindeki öteki maddeler henüz yapılmadı.
- Dokunma: `core/FinanceCashReport.php`, `FinanceCashController`, `app/panel/views/finance/cash*.php` (birleşti, serbest).

### 2026-12-21 — Claude — claude/focused-cannon-1zn9fb (v73 Öğretmen Ders Programım)
- Ne yapıldı: `/panel/program` öğretmende yalnız programda dersine girdiği şubeleri ve kendi derslerini gösterir (`ScheduleController`, `schedule/index.php`, `panel.css` gün sekmeleri). Sürüm v73, `test_all.php` 60. bölüm.
- Açık işler: Migrasyon gerekmez.
- Dokunma: Yok.

### 2026-12-21 — Antigravity — antigravity/arastirma-kasa
- Ne yapıldı: Yalnız araştırma belgesi `docs/arastirma/kasa-gelistirme.md` yazıldı (mevcut kasa özeti, sektör karşılaştırması, öncelikli öneriler, kullanıcıya açık sorular). Kod ve sürüm değişmedi.
- Açık işler: Kullanıcı soruları yanıtlayıp önerileri onaylarsa uygulama Claude'da (Finans/Kasa).
- Dokunma: Yok.

### 2026-12-21 — Claude — main (v71 birleştirme)
- Ne yapıldı: `antigravity/bursluluk-sube-kodu` dalı (PR #51, 3 rakamlı şube kodundan sınıf düzeyi çözümü) incelendi, kullanıcının onayıyla main'e v71 olarak birleştirildi. `test_all.php` 58. bölüm başlığı (v70–v71).
- Açık işler: Migrasyon gerekmez. Kullanıcı Eşitle önizlemesini yeniden açıp sonucu kontrol edecek.
- Dokunma: Yok.

### 2026-12-21 — Antigravity — antigravity/bursluluk-sube-kodu (PR #51)
- Ne yapıldı: `core/BurslulukInternal.php` içinde `resolveGradeFromBranchCode()` ve `resolve11FieldFromBranchCode()` eklendi, `resolveSinifFromSystem()` güncellendi. Sınıf düzeyi önce okul sınıfından (`school_grade`) okunur; boşsa 3 rakamlı kurum şube koduna bakılır (`9xx` → 9. sınıf, `10x` → 10. sınıf, `3xx` → 11. sınıf; bunların dışındaki 3 rakamlı kodlarda tahmin yapılmaz, «Sınıf bilgisi eksik» olarak `excluded=false` atlanır). 11. sınıf alan önceliği: Alan/Bölüm (`department_field`) → okul sınıfı metni → şube adındaki `SAY/EA/TM` yazısı → `3xx` kodunun ortadaki rakamı (`1=11SAY`, `2=11TM`, `3=11TM`). 9. ve 10. sınıflarda alan kullanılmaz. `scripts/test_all.php` 58. bölüme `903`, `101`, `311`, `312`, `322`, `331` ve `541` testleri eklendi.
- Açık işler: Migrasyon gerekmez. PR #51 incelemesi ve canlıya alımda sürüm numarası verilmesi Claude'da.
- Dokunma: Yok.

### 2026-12-21 — Claude — main (v70 birleştirme)
- Ne yapıldı: `antigravity/bursluluk-kurum-ogrenci-esitle` dalı (Kurum İçi Öğrenci Eşitleme) incelendi, kullanıcının onayıyla main'e v70 olarak birleştirildi. `test_all.php` 58. bölüm (v70).
- Açık işler: Migrasyon gerekmez (mevcut `bursluluk_internal` kartı yeterli).
- Dokunma: Yok.

### 2026-12-21 — Antigravity — antigravity/bursluluk-kurum-ogrenci-esitle
- Ne yapıldı: Bursluluk › Kurum İçi Öğrenci Ekle/Düzenle sayfasına («Kurum Öğrencileri» kart başlığı) sistemdeki aktif kurum öğrencilerini (seçili dönem, 8–11. sınıflar; 12. sınıf ve mezunlar kapsam dışı) önizleyip onaylı eşitleyen akış eklendi. Şube kurum şubesinden (`classes.name`), 11. sınıf alanı önce `student_profiles.department_field`, boşsa şube adından (SAY/EA/TM) okunur; mevcut seanslar korunur, boş sistem alanı mevcut dolu bilgiyi silmez, listeden kayıt silinmez. Yeni uçlar: `GET /panel/bursluluk/kurum-ogrencileri/esitle-onizle` (JSON, TC maskeli) ve `POST /panel/bursluluk/kurum-ogrencileri/esitle` (CSRF + `SubmitGuard::once()` + denetim `BURSLULUK_INTERNAL_SYNC`). Saf mantık `core/BurslulukInternal.php`, `scripts/test_all.php` 58. bölüm.
- Açık işler: Yeni migrasyon gerekmez (mevcut `bursluluk_internal` yeterlidir). PR incelemesi ve canlıya alımda sürüm/bölüm numarası kesinleştirilmesi Claude'da.
- Dokunma: Yok.

### 2026-12-21 — Claude — claude/stoic-rubin-lol6q7 (v69 Sözleşme: maskesiz TC, Kaynak Bedeli)
- Ne yapıldı: Sözleşmede TC/telefon maskesiz. Kaynak Bedeli `contracts.kaynak_bedeli` (Sözleşme sekmesinde girilir); kayıtlı değilse Kesin Kayda Aktar ile gelen öğrencide bursluluk `students.yayin_ucreti` YALNIZ OKUNUR (`StudentContract::bursKaynak`, bağ `BURSLULUK_CONVERT` denetim kaydı). Bursluluk dosyalarına dokunulmadı.
- Açık işler: Canlıda `student_contract` migrasyon kartı yeniden çalıştırılmalı. Antigravity `yayin_ucreti` kolonunu yeniden adlandırır/kaldırırsa `StudentContract::bursKaynak` güncellenmeli.
- Dokunma: Yok.

### 2026-12-21 — Claude — claude/stoic-rubin-lol6q7 (v68 Öğrenci Kayıt Sözleşmesi)
- Ne yapıldı: Öğrenci kartı › Sözleşme sekmesi kâğıt kayıt sözleşmesini sistem verisiyle doldurur, A4 çıktı `/panel/ogrenci/{id}/sozlesme/yazdir`. Yeni alanlar: Anne/Baba Adı (migrasyon kartı `student_contract`), veli TC. Bursluluk tarafında yalnız Kesin Kayda Aktar (`BurslulukController::convertForm`) forma `parentNamesReady` bayrağını geçirir. Sürüm v68, `test_all.php` 57. bölüm.
- Açık işler: Canlıda Süper Admin › Migrasyon Merkezi'nde `student_contract` kartı çalıştırılmalı.
- Dokunma: Yok.

### 2026-12-21 — Claude — main (düzen kurulumu)
- Ne yapıldı: Kullanıcının onayıyla bu dosya ve `CLAUDE.md`'deki «Ajanlar arası iş bölümü» bölümü eklendi. Kod değişmedi, sürüm v67'de kaldı.
- Açık işler: Antigravity'nin ilk dalı henüz yok. (Kullanıcı aynı gün «Kesin Kayda Aktar» akışının Claude'da kalmasına karar verdi; yukarıdaki bölüme işlendi.)
- Dokunma: Yok. Bursluluk dosyalarında açık Claude işi bulunmuyor.

### 2026-12-22 — Claude — claude/project-thread-1s56g3 (Çöp Kutusu kullanıcı silme)
- Ne yapıldı: Süper Admin › Çöp Kutusu'nda pasif kullanıcı, bağlı kaydı yoksa kalıcı silinir; varsa anonimleştirilir (`core/UserPurge.php`, `SuperAdminController`, `super_admin/trash.php`, rota `/panel/super-admin/cop/kullanici-anonim`). Bursluluk dosyalarına dokunulmadı. Sürüm değişmedi (birleştirmede verilecek).
- Açık işler: Canlıya alındı: v83, `scripts/test_all.php` 69. bölüm (PR #67).
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/compassionate-cori-tlxqe0 (v84 aranabilir öğrenci seçimi)
- Ne yapıldı: Birebir / Etüt «Öğrenci İçin Etüt Oluştur» öğrenci kutusu yazılabilir + listeden seçilebilir (`assets/panel/js/searchable-select.js`, `<select data-aranabilir>`). Bursluluk dosyalarına dokunulmadı. `scripts/test_all.php` 70. bölüm.
- Açık işler: Migrasyon yok.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/gallant-shannon-ohnegx (v86 rehberlik görüşme notu penceresi)
- Ne yapıldı: Rehberlik öğrenci sayfasında görüşme türü düğmeleri «Yeni Görüşme Notu» penceresini açar; öğrenci resmi düzeltildi (`rehberlik/student.php`, `panel.css`). Bursluluk dosyalarına dokunulmadı. `scripts/test_all.php` 72. bölüm.
- Açık işler: Migrasyon yok.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/project-thread-1s56g3 (v87 Çöp Kutusu: silinenler 30 gün)
- Ne yapıldı: Panelde silinen kayıtlar Süper Admin › Çöp Kutusu'na modül başlıkları altında düşer, 30 gün tutulur, Geri Al / Kalıcı Sil yapılır, süre dolunca kendiliğinden silinir (`core/TrashBin.php`, tablo `trash_items`, migrasyon kartı `trash_bin`). Mesajlar dahil değil. Bursluluk dosyalarına dokunulmadı. `scripts/test_all.php` 73. bölüm.
- Açık işler (Antigravity için): Bursluluk silmeleri henüz çöp kutusuna gitmiyor. Bağlamak için `app/panel/controllers/BurslulukController.php` içinde:
  - `deleteApplication()` (satır ~2619): `DELETE FROM bursluluk_applications WHERE id = ?` yerine `TrashBin::remove($mainDb, 'bursluluk_basvuru', $baslik, [['bursluluk_applications', 'id = ?', [$id]]], [], Auth::id());`
  - `deleteRoom()` (satır ~2841): `TrashBin::remove($mainDb, 'bursluluk_salon', $baslik, [['bursluluk_rooms', 'id = ?', [$id]]], [], Auth::id());`
  - `internalDelete()` (satır ~3422): `TrashBin::remove($mainDb, 'bursluluk_kurum', $baslik, [['bursluluk_applications', 'id = ? AND is_internal = 1', [$id]]], [], Auth::id());`
  - `$baslik` ekranda görünecek kısa başlıktır (ör. «AD SOYAD — BAŞVURU NO 123»; TC yazmayın). Modül anahtarları `TrashBin::MODULES`'te hazırdır. Kart çalışmadıysa `remove()` eskisi gibi doğrudan siler, ek kontrol gerekmez. Yalnız ana veritabanındaki tablolar (`bursluluk_applications`, `bursluluk_rooms`) bağlanabilir; bursluluk veritabanı (`students`, `interviews`) `trash_items`'a erişemez, oradaki silmeler eskisi gibi kalır.
- Dokunma: `core/TrashBin.php`, `super_admin/trash.php` (Claude).

### 2026-12-22 — Claude — claude/compassionate-cori-tlxqe0 (v89 aranabilir öğretmen seçimi)
- Ne yapıldı: Birebir / Etüt oluşturma formunda Öğretmen kutusu da yazılabilir (`data-aranabilir`). `test_all.php` 70. bölüm güncellendi. Bursluluk dosyalarına dokunulmadı.
- Açık işler: Migrasyon yok.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/project-thread-fw04ak (v94 anlık filtre & üst bar başlığı)
- Ne yapıldı: Panel genelinde Filtrele/Temizle düğmeleri kalktı, filtre formları `data-anlik-filtre` ile yazarken/seçince uygulanır (`assets/panel/js/auto-filter.js`). Sayfa başlığı üst bara taşınır (`assets/panel/js/page-heading.js`, `.burs-wrap` atlanır), arama üst barda ortada, tema düğmesi logonun yanında. Bursluluk dosyalarına dokunulmadı. `scripts/test_all.php` 75. bölüm.
- Açık işler (Antigravity için): Bursluluk ekranlarında Filtrele/Temizle hâlâ var: `app/panel/views/bursluluk/students.php`, `applications.php`, `kurum_ogrencileri.php`. Aynı davranış için filtre `<form method="get">` etiketine `data-anlik-filtre` ekleyip Filtrele ve Temizle düğmelerini kaldırmanız yeterli (betik layout'ta yüklü; yazılan kutu 600 ms bekler, seçim hemen uygular). Bursluluk sayfa başlıkları `.burs-wrap` içinde olduğu için üst bara taşınmaz; isterseniz aynı yaklaşım için ayrıca konuşalım. 75. bölüm bursluluk görünümlerini denetimden muaf tutar.
- Dokunma: `auto-filter.js`, `page-heading.js`, `layouts/main.php` üst bar bölümü (Claude).

### 2026-12-22 — Claude — claude/magical-mayer-4j3wni (v95 Önbüro, Anasayfa, duyuru hedefleri, SMS şablonları)
- **Yapıldı:** `muhasebe` rolünün görünen adı «Önbüro»; silme yetkileri müdüre bağlandı (migrasyon kartı `onburo`); `/panel/muhasebe` tutar göstermeyen canlı «Anasayfa»; Mesajlar yalnız Süper Admin; duyuruda işaretlemeli rol + sınıf; SMS şablonlarında alan düğmeleri; bildirim silme.
- **Antigravity'ye:** (1) Bursluluk ekranlarında rol adı olarak «Muhasebe» yazıyorsa «Önbüro» yapın (rol anahtarı `muhasebe` kalır). (2) Excel içe aktarmadaki «önce temizle» seçeneği kayıt sildiği hâlde yalnız `bursluluk_import` arıyor; bu seçenek için `bursluluk_delete` de aranmalı (kullanıcı kararı: silme yalnız müdürde). Kart, bu düzelene kadar `bursluluk_import`'u Önbüro'ya kendiliğinden vermez.
- **Ortak dosyalar:** `config/navigation.php`, `config/routes.php`, `SuperAdminController` (yeni kart), `scripts/test_all.php` (76. bölüm).

### 2026-12-22 — Claude — claude/confident-planck-u5gfwh (v96 Ön Kayıt)
- Ne yapıldı: `/panel/on-kayit` ekranı, süreli tek kullanımlık form linki (`/on-kayit/{jeton}`), taslak onayı ve «Resmi Kayıt Aç» eklendi (`core/OnKayit.php`, `OnKayitController`, `OnKayitFormController`, migrasyon kartı `on_kayit`). Ortak öğrenci penceresi `_new_student_window.php` yeni `$nsOpt` seçenekleri aldı (varsayılanlar eski davranış). Bursluluk dosyalarına dokunulmadı. `scripts/test_all.php` 77. bölüm.
- Açık işler: Canlıda Süper Admin › Migrasyon Merkezi'nde «Ön Kayıt» kartı çalıştırılmalı.
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/magical-mayer-4j3wni (v97 SMS gönderim özeti ve geçmişi)
- **Yapıldı:** SMS ekranında alıcı seçimi + gönderim öncesi özet; gönderim geçmişi, başarısızlara tekrar gönderme, öğrenci kartında Mesajlar sekmesi (migrasyon kartı `sms_batches`). Bursluluk dosyalarına dokunulmadı.
- **Ortak dosyalar:** `config/navigation.php` («SMS Loglar» → «Gönderim Geçmişi»), `config/routes.php`, `SuperAdminController` (yeni kart), `scripts/test_all.php` (78. bölüm).
- **Dokunma:** `core/SmsAudience.php`, `core/SmsBatches.php`, `core/SmsService.php` (Claude).

### 2026-12-22 — Claude — claude/confident-planck-u5gfwh (v98 web kayıt başvurusu taslağa düşer)
- Ne yapıldı: `/panel/kayit` başvuruları pasif öğrenci açmak yerine Ön Kayıt Taslakları'na düşer; personel taslakta «Onayla ve Kaydı Aç» der. Ön kayıt penceresinde yalnız ad, soyad, telefon, sınıf zorunlu; gerisi açılır bölümde (`_new_student_window.php` `quick` seçeneği, varsayılan kapalı). Bursluluk dosyalarına dokunulmadı.
- Açık işler: Migrasyon yok (v96 «Ön Kayıt» kartı çalışmış olmalı).
- Dokunma: Yok.

### 2026-12-22 — Claude — claude/project-thread-6aok37 (v99 cron kurulum kutusu)
- Ne yapıldı: Dört ekranda (Ders Programı › Ayarlar, Etüt ayarları, Süper Admin › Yedek, Finans › SMS Hatırlatma) cron satırı tek parça yerine cPanel formu gibi iki adım: zaman (Common Settings adı + 5 kutu) ve yıldızsız komut, ayrı Kopyala düğmeleri (`core/CronLine.php`, `views/partials/_cron_box.php`). Bursluluk dosyalarına dokunulmadı.
- Açık işler: Migrasyon yok. Kullanıcı mevcut cron görevlerini yeni biçimle cPanel'de düzeltir.
- Dokunma: Yok. Yeni cron betiği eklerseniz aynı kutuyu kullanın (`CronLine::build`).

### 2026-12-22 — Claude — claude/keen-sagan-ccyhql (v106 yerleşme biçimini toplu uygulama)
- Ne yapıldı: Ders Programı › Dersler penceresinden yerleşme biçimi bütün sınıf derslerine uygulanabiliyor (op `bicim_uygula`). Bursluluk dosyalarına dokunulmadı.
- Açık işler: Migrasyon yok.
- Ortak dosyalar: `scripts/test_all.php` (87. bölüm). Dokunma: Yok.

### 2026-12-22 — Claude — claude/keen-sagan-ccyhql (v108 ders programı listelerinde kaydırma)
- Ne yapıldı: Ders Programı pencerelerinde seçim yapınca listeler başa dönmüyor; seçilen satır görünür/ortada kalıyor. Bursluluk dosyalarına dokunulmadı.
- Açık işler: Migrasyon yok.
- Ortak dosyalar: `scripts/test_all.php` (89. bölüm). Dokunma: Yok.

### 2026-12-22 — Claude — claude/keen-sagan-ccyhql (v109 Shift ile tek saat)
- Ne yapıldı: Ders Programı ızgarasında Shift ile ekleme bloğu bölüp tek saat koyuyor. Bursluluk dosyalarına dokunulmadı.
- Açık işler: Migrasyon yok.
- Ortak dosyalar: `scripts/test_all.php` (90. bölüm). Dokunma: Yok.

### 2026-12-22 — Claude — claude/friendly-faraday-ww0kp2 (v116 ücret kalemleri ve sınıf ücretleri)
- Ne yapıldı: Finans › Ücret penceresinde Yaz/Kış/Yayın kalemleri; Öğrenci Tanımları'nda sınıf başına ücret ve yönetilen Okul Sınıfı listesi; Düzenle formunda E-posta ↔ Anne Adı. Bursluluk dosyalarına dokunulmadı.
- Açık işler: Canlıda Süper Admin › Migrasyon Merkezi'nde «Okul Sınıfı ve Ücret Tanımları» kartı çalıştırılmalı.
- Ortak dosyalar: `config/routes.php`, `SuperAdminController` (yeni kart), `scripts/test_all.php` (96. bölüm). Dokunma: Yok.

### 2026-12-23 — Claude — claude/hopeful-feynman-f1korh (v117 ön kayıt formu görünümü, öğrenci başına finans PIN'i)
- Ne yapıldı: Halka açık ön kayıt formu yenilendi (kutu tasarımı, sabit «Bizi nereden duydunuz?» listesi, arkadaş adı / diğer yazısı); öğrenci kartı Finans / Sözleşme her öğrenci için bir kez PIN ister. Bursluluk dosyalarına dokunulmadı.
- Açık işler: Migrasyon yok.
- Ortak dosyalar: `core/TrUpper.php` (`reference_detail`), `scripts/test_all.php` (97. bölüm). Dokunma: Yok.

### 2026-12-23 — Claude — claude/bold-bohr-djykxy (v118 telefondan kullanım ayarı)
- Ne yapıldı: Kullanıcı başına «Telefondan kullanım» ayarı (Serbest / Kısıtlı / Kapalı; `core/MobileAccess.php`). Bursluluk telefonda kapatılabilen bölümlerden biridir. Bursluluk dosyalarına dokunulmadı.
- Açık işler: Canlıda Süper Admin › Migrasyon Merkezi'nde «Telefondan Kullanım Ayarı» kartı çalıştırılmalı.
- Ortak dosyalar: `config/navigation.php`, `SuperAdminController` (yeni kart), `scripts/test_all.php` (98. bölüm). Dokunma: Yok. `/panel/bursluluk` dışında yeni bir yol açarsanız `MobileAccess::SECTIONS`'a ekleyin.
