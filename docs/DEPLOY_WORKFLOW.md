# Deploy Workflow — "Canlıya Al" Talimatı

**Proje:** Bilge Tercih (`https://bilgetercih.com`) — Bursluluk modülü dahil tek çatı
**GitHub Deposu:** `https://github.com/7sebahattin/bilgetercih`
**Ana Dal:** `main`
**cPanel Klasörü:** `/home/derspros/bilgetercih.com` (`talom.wlsrv.com`)

---

## Özet (Tek Cümle)

**`main`'e push / PR merge = canlıya çıktı.** GitHub push webhook'u `https://bilgetercih.com/deploy.php` adresini tetikler; sunucu `main.zip` arşivini indirir, korunan dosyalar hariç siteyi dakikalar içinde günceller.

---

## 1. Veritabanı ve Şifre Koruması

İki veritabanı canlı sunucuda aynen korunur:

| Kullanım | Veritabanı Adı | Bağlantı Dosyası |
|---|---|---|
| Ana Site & Panel | `derspros_bilgetercihcom` | `config/database.php` |
| Bursluluk Modülü (`/panel/bursluluk/*`) | `derspros_bilgetercih` | `core/BurslulukDatabase.php` |

- `deploy.php` koruma listesi (`DEPLOY_PROTECTED`):
  - `config/database.php` (sunucuda mevcutsa **ASLA ezilmez** — canlı şifre korunur)
  - `config/bursluluk.local.php` (isteğe bağlı ayrı Bursluluk DB ayarı)
  - `deploy.php`, `deploy.log`, `storage/deploy.log`, `.htaccess`, `uploads/*`
  - Kök `.htaccess` korunur, ancak **v64'ten beri** içindeki `# >>> BT-GUVENLIK-BASLA … # <<< BT-GUVENLIK-BITIR <<<` bloğu her deploy'da depodaki `.htaccess`'ten eşitlenir (`bt_htaccess_sync`; sunucuda blok yoksa dosyanın başına eklenir, elle eklenmiş öteki kurallar korunur). Blok `.md/.yml/.lock/.json` (manifest.json hariç) ve döküm/yedek dosyalarını web'e kapatır.
  - Geliştirme dosyaları (`*.md`, `*.yml`, `*.lock`, `.github/`, `.claude/`, `docs/`, manifest.json ve `assets/` dışındaki `*.json`) web köküne **yazılmaz**, sunucudaki eski kopyaları silinir (`bt_deploy_skip`; klasörlerin kendi `.htaccess` dosyası hariç).
  - **Sunucudaki `deploy.php` kendini güncellemez:** bu kurallar ancak sunucudaki `deploy.php`, `scripts/deploy_webhook.php`'nin güncel içeriğiyle (mevcut `DEPLOY_SECRET` değeri korunarak) bir kez değiştirildikten sonra çalışır. O zamana kadar aynı bloğu sunucudaki `.htaccess`'e elle ekleyin.
- `core/BurslulukDatabase.php`, varsayılan olarak `config/database.php` içindeki `DB_HOST`, `DB_USER` (`derspros_sebo`) ve `DB_PASS` bilgilerini kullanarak `derspros_bilgetercih` veritabanına bağlanır.
- Eğer Bursluluk veritabanı için farklı şifre/kullanıcı gerekirse sunucuda `/home/derspros/bilgetercih.com/config/bursluluk.local.php` oluşturulabilir:
  ```php
  <?php
  define('BURSLULUK_DB_HOST', 'localhost');
  define('BURSLULUK_DB_USER', 'derspros_sebo');
  define('BURSLULUK_DB_PASS', 'CANLI_SIFRE');
  define('BURSLULUK_DB_NAME', 'derspros_bilgetercih');
  ```

---

## 2. Tek Seferlik Sunucu ve Webhook Kurulumu

> Bu kurulum yalnızca bir kez yapılır. Sonrasında her `main` güncellemesi otomatik iner.

1. **cPanel Dosya Yöneticisi** → `/home/derspros/bilgetercih.com` klasörüne girin.
2. `deploy.php` adında yeni bir dosya oluşturun ve içine `scripts/deploy_webhook.php` içeriğini yapıştırın.
3. Dosyanın üst kısmındaki `const DEPLOY_SECRET = '';` satırına uzun rastgele bir parola yazın (ör. 32 karakter). Kaydedin.
4. **GitHub** → `https://github.com/7sebahattin/bilgetercih/settings/hooks` → **Add webhook**:
   - **Payload URL:** `https://bilgetercih.com/deploy.php`
   - **Content type:** `application/json`
   - **Secret:** 3. adımda yazdığınız değerin **birebir aynısı**
   - **Which events:** *Just the push event*
   - **Active:** İşaretli → **Add webhook**
5. **Doğrulama:**
   - GitHub → Webhook → **Recent Deliveries** → ilk `ping` teslimatında `200 OK` ve `pong — webhook bağlantısı çalışıyor.` görünmelidir.
   - İlk tam senkronizasyon için bir push yapın (veya son push teslimatında **Redeliver** tıklayın): yanıt `200 OK` ve `Deploy tamamlandı: N güncellendi, M atlandı` olmalıdır.

---

## 3. Geliştirme ve "Canlıya Al" Akışı

Kullanıcı **"canlıya al"** / **"yayına al"** / **"deploy et"** dediğinde:

1. **Kontroller:**
   - `php scripts/lint.php` hatasız geçmeli (`OK: ...`).
   - `config/version.php` (`APP_VERSION`) ve `sw.js` (`CACHE_NAME`) sürüm numarası bir üst sayıya çıkarılmış olmalı (ör. `v2` → `v3`).
   - `config/database.php` içinde gerçek şifre bulunmamalı (`DB_PASS = ''`).
2. **Git / PR / Merge:**
   - Değişiklikleri feature branch'te commit + push et, `main`'e PR aç ve merge et (veya doğrudan `main`'e push et).
3. **Otomatik Yayın:**
   - GitHub push webhook'u `https://bilgetercih.com/deploy.php` adresini otomatik tetikler.
   - Kullanıcıdan SSH'dan manuel komut çalıştırmasını isteme.
4. **Doğrulama:**
   - Tarayıcıda `Ctrl+Shift+R` (hard refresh) → panel sidebar altındaki sürüm etiketi (`APP_VERSION`) yeni sürümü göstermeli.
   - Sorun olursa sırayla kontrol et:
     1. GitHub → Settings → Webhooks → **Recent Deliveries** yanıtı
     2. Sunucu → `/home/derspros/bilgetercih.com/storage/deploy.log`
     3. Yedek CLI yolu (SSH varsa): `php scripts/deploy.php 7sebahattin/bilgetercih main`
