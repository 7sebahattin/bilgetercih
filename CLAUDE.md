# Bilge Tercih — Proje Hafızası (`7sebahattin/bilgetercih`)

## Özet

PHP 8+ & MySQL (PDO), çerçevesiz (Vanilla PHP + Vanilla CSS/JS), PWA destekli kurum web sitesi, LMS/ERP paneli ve birleştirilmiş **Bursluluk Sonuç & Görüşme Sistemi**.

- **Canlı Adres:** `https://bilgetercih.com` (Panel: `/panel`, Bursluluk: `/panel/bursluluk`)
- **Depo:** `https://github.com/7sebahattin/bilgetercih` (`main`)
- **Sürüm / SW Cache:** `v4` (`config/version.php` `APP_VERSION` ↔ `sw.js` `CACHE_NAME = 'bilgetercih-v4'`)

## Mimari & Dosya Haritası

| Alan | Yollar | Açıklama |
|---|---|---|
| Genel Web Sitesi | `index.php`, `app/controllers/HomeController.php`, `app/models/HomeModel.php`, `app/views/*` | Tanıtım sitesi, galeri, YKS, iletişim, sınav |
| Panel Çekirdek | `panel/index.php`, `core/Router.php`, `core/PanelController.php`, `core/Auth.php`, `core/CSRF.php` | Session `BT_PANEL`, 8 rol (RBAC + granular ACL) |
| Panel Yapılandırma | `config/routes.php`, `config/navigation.php`, `config/database.php`, `config/version.php` | Rotalar, rol bazlı sidebar/bottom-nav, DB bağlantısı |
| Bursluluk Modülü | `core/BurslulukDatabase.php`, `app/panel/controllers/BurslulukController.php`, `app/panel/views/bursluluk/*`, `assets/panel/css/bursluluk.css`, `assets/bursluluk/bilge.png` | Eski `bilgetercih.derspros.com.tr` içeriğinin panel içine birleştirilmiş hâli (`/panel/bursluluk/*`) |
| Deploy & Araçlar | `scripts/deploy_webhook.php`, `scripts/deploy.php`, `scripts/lint.php`, `docs/DEPLOY_WORKFLOW.md` | GitHub push webhook → otomatik deploy; `scripts/` ve `docs/` web'e kapalı |

## Veritabanları (Canlıda Korunur)

1. **`derspros_bilgetercihcom`** — Ana site ve panel (`config/database.php`).
2. **`derspros_bilgetercih`** — Bursluluk modülü (`core/BurslulukDatabase.php`, `students` & `interviews` tabloları). Varsayılan olarak `config/database.php`'deki `DB_HOST / DB_USER / DB_PASS` değerlerini kullanır; istenirse `config/bursluluk.local.php` ile ezilebilir.

## Kritik Kurallar

- **DB şifreleri repoya GİRMEZ:** `config/database.php` repoda boş `DB_PASS = ''` ile durur. `deploy.php` sunucudaki mevcut `config/database.php` dosyasını **ASLA ezmez**.
- **Deploy öncesi lint zorunlu:** `php scripts/lint.php` tüm PHP dosyalarından geçmeli.
- **Sürüm senkronu:** Asset/kod deploy'larında `config/version.php` (`APP_VERSION`) ve `sw.js` (`CACHE_NAME`) birlikte artırılır (`v2` → `v3` ...).
- **"Canlıya al" = `main`'e merge/push:** Ayrıntılar `docs/DEPLOY_WORKFLOW.md` ve `.claude/skills/canliya-al/SKILL.md` dosyalarındadır.
- **CSRF & Prepared Statements:** Paneldeki her POST ucunda `CSRF::verifyOrFail()` ve PDO prepared statement kullanılır.
- **Bursluluk CSS izolasyonu:** Bursluluk stilleri `assets/panel/css/bursluluk.css` içinde `.burs-wrap` kapsamındadır; `panel.css`'i etkilemez.

## Planlanan Sıradaki Özel İşler
- **Faz 0–5 Yol Haritası** tamamlandıktan sonra: halka açık **Bursluluk Başvuru Ekranı** (`https://bilgetercih.com/bursluluk`) tasarlanacak ve alınan başvurular paneldeki Bursluluk modülüyle eşleştirilecek.
